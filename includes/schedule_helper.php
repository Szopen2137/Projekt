<?php
/**
 * Wspólne funkcje obsługi kalendarza dyżurów i sprawdzania wolnych terminów zabiegów.
 */
function getPolishWeekdayName(int $isoDay): string
{
    $names = [
        1 => 'Poniedziałek',
        2 => 'Wtorek',
        3 => 'Środa',
        4 => 'Czwartek',
        5 => 'Piątek',
        6 => 'Sobota',
        7 => 'Niedziela'
    ];
    return $names[$isoDay] ?? '';
}

function timeToMinutes(string $timeStr): int
{
    $parts = explode(':', $timeStr);
    return ((int)($parts[0] ?? 0)) * 60 + ((int)($parts[1] ?? 0));
}

function minutesToTime(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d:%02d', $h, $m);
}

function getEmployeeShiftsForDate(PDO $pdo, int $employeeId, string $date): array
{
    $stmt = $pdo->prepare('
        SELECT day_of_week, start_time, end_time
        FROM employee_availability
        WHERE employee_id = :emp_id
        ORDER BY day_of_week DESC, start_time ASC
    ');
    $stmt->execute(['emp_id' => $employeeId]);
    $rows = $stmt->fetchAll();

    $exactShifts = [];
    foreach ($rows as $row) {
        if ($row['day_of_week'] === $date) {
            $exactShifts[] = [
                'start_time' => substr($row['start_time'], 0, 5) . ':00',
                'end_time'   => substr($row['end_time'], 0, 5) . ':00'
            ];
        }
    }

    if (!empty($exactShifts)) {
        return $exactShifts;
    }

    $ts = strtotime($date);
    if ($ts === false) {
        return [];
    }
    $targetWeekday = (int)date('N', $ts);
    $weekdayShifts = [];
    $seen = [];

    foreach ($rows as $row) {
        $rowTs = strtotime($row['day_of_week']);
        if ($rowTs !== false && (int)date('N', $rowTs) === $targetWeekday) {
            $start = substr($row['start_time'], 0, 5) . ':00';
            $end = substr($row['end_time'], 0, 5) . ':00';
            $key = $start . '-' . $end;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $weekdayShifts[] = [
                    'start_time' => $start,
                    'end_time'   => $end
                ];
            }
        }
    }

    usort($weekdayShifts, fn($a, $b) => strcmp($a['start_time'], $b['start_time']));
    return $weekdayShifts;
}

function getEmployeeUpcomingDates(PDO $pdo, int $employeeId, int $limit = 8): array
{
    $upcoming = [];
    $todayTs = strtotime(date('Y-m-d'));

    for ($i = 0; $i < 28 && count($upcoming) < $limit; $i++) {
        $candidateTs = strtotime("+$i days", $todayTs);
        $candidateDate = date('Y-m-d', $candidateTs);
        $shifts = getEmployeeShiftsForDate($pdo, $employeeId, $candidateDate);

        if (!empty($shifts)) {
            $hoursList = array_map(
                fn($s) => substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5),
                $shifts
            );
            $upcoming[] = [
                'date'  => $candidateDate,
                'label' => getPolishWeekdayName((int)date('N', $candidateTs)) . ', ' . date('d.m.Y', $candidateTs),
                'hours' => implode(', ', $hoursList)
            ];
        }
    }

    return $upcoming;
}

function getEmployeeCalendarRules(PDO $pdo, int $employeeId): array
{
    $stmt = $pdo->prepare('
        SELECT day_of_week, start_time, end_time
        FROM employee_availability
        WHERE employee_id = :emp_id
        ORDER BY day_of_week DESC, start_time ASC
    ');
    $stmt->execute(['emp_id' => $employeeId]);
    $rows = $stmt->fetchAll();

    $exactMap = [];
    $weekdayMap = [];

    foreach ($rows as $row) {
        $d = $row['day_of_week'];
        $range = substr($row['start_time'], 0, 5) . '–' . substr($row['end_time'], 0, 5);

        if (!isset($exactMap[$d])) {
            $exactMap[$d] = [];
        }
        if (!in_array($range, $exactMap[$d], true)) {
            $exactMap[$d][] = $range;
        }

        $ts = strtotime($d);
        if ($ts !== false) {
            $isoDay = (int)date('N', $ts);
            if (!isset($weekdayMap[$isoDay])) {
                $weekdayMap[$isoDay] = [];
            }
            if (!in_array($range, $weekdayMap[$isoDay], true)) {
                $weekdayMap[$isoDay][] = $range;
            }
        }
    }

    $exactFormatted = [];
    foreach ($exactMap as $d => $ranges) {
        $exactFormatted[$d] = implode(', ', $ranges);
    }

    $weekdayFormatted = [];
    foreach ($weekdayMap as $iso => $ranges) {
        $weekdayFormatted[(string)$iso] = implode(', ', $ranges);
    }

    return [
        'exact_dates'   => $exactFormatted,
        'weekday_hours' => $weekdayFormatted
    ];
}

function calculateTimeSlots(PDO $pdo, int $employeeId, string $date, int $durationMinutes, int $excludeReservationId = 0): array
{
    $shifts = getEmployeeShiftsForDate($pdo, $employeeId, $date);
    if (empty($shifts)) {
        return ['shifts' => [], 'slots' => []];
    }

    $resStmt = $pdo->prepare("
        SELECT id, start_time, end_time
        FROM reservations
        WHERE employee_id = :emp_id
          AND reservation_date = :r_date
          AND status != 'anulowana'
          AND id != :exc_id
        ORDER BY start_time ASC
    ");
    $resStmt->execute([
        'emp_id' => $employeeId,
        'r_date' => $date,
        'exc_id' => $excludeReservationId
    ]);
    $existingReservations = $resStmt->fetchAll();

    $today = date('Y-m-d');
    $nowMinutes = timeToMinutes(date('H:i'));
    $slots = [];
    $stepMinutes = 15;

    foreach ($shifts as $shift) {
        $shiftStartMin = timeToMinutes($shift['start_time']);
        $shiftEndMin = timeToMinutes($shift['end_time']);

        for ($slotStart = $shiftStartMin; $slotStart + $durationMinutes <= $shiftEndMin; $slotStart += $stepMinutes) {
            $slotEnd = $slotStart + $durationMinutes;
            $slotStartStr = minutesToTime($slotStart);
            $slotEndStr = minutesToTime($slotEnd);
            $status = 'available';
            $reason = 'Wolny termin';

            if ($date < $today || ($date === $today && $slotStart <= $nowMinutes)) {
                $status = 'past';
                $reason = 'Termin minął';
            } else {
                foreach ($existingReservations as $res) {
                    $resStart = timeToMinutes($res['start_time']);
                    $resEnd = timeToMinutes($res['end_time']);

                    if ($slotStart < $resEnd && $slotEnd > $resStart) {
                        $status = 'conflict';
                        $reason = 'Zajęte (' . substr($res['start_time'], 0, 5) . '–' . substr($res['end_time'], 0, 5) . ')';
                        break;
                    }
                }
            }

            $slots[] = [
                'start'  => $slotStartStr,
                'end'    => $slotEndStr,
                'status' => $status,
                'reason' => $reason
            ];
        }
    }

    $formattedShifts = array_map(
        fn($s) => substr($s['start_time'], 0, 5) . ' – ' . substr($s['end_time'], 0, 5),
        $shifts
    );

    return [
        'shifts' => $formattedShifts,
        'slots'  => $slots
    ];
}

/**
 * Sprawdza, czy dana usługa ma przynajmniej 1 wolny termin u aktywnego specjalisty w wybranym dniu.
 * Zwraca liczbę wolnych slotów w tym dniu.
 */
function countServiceAvailableSlotsOnDate(PDO $pdo, int $serviceId, int $durationMinutes, string $date): int
{
    $stmt = $pdo->prepare('
        SELECT e.id
        FROM employee_services es
        JOIN employees e ON es.employee_id = e.id
        JOIN users u ON e.user_id = u.id
        WHERE es.service_id = :srv_id AND e.active = 1 AND u.active = 1
    ');
    $stmt->execute(['srv_id' => $serviceId]);
    $empIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $availableCount = 0;
    foreach ($empIds as $empId) {
        $calc = calculateTimeSlots($pdo, (int)$empId, $date, $durationMinutes);
        foreach ($calc['slots'] as $slot) {
            if ($slot['status'] === 'available') {
                $availableCount++;
            }
        }
    }
    return $availableCount;
}
