<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/schedule_helper.php';

// Wspólny moduł zaplecza z interfejsem zależnym od roli (admin vs employee)
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'employee'], true)) {
    header('Location: login.php');
    exit;
}

$isAdmin = ($_SESSION['role'] === 'admin');
$currentUserId = (int)$_SESSION['user_id'];
$myEmployeeId = 0;

if (!$isAdmin) {
    $empStmt = $pdo->prepare('SELECT id FROM employees WHERE user_id = :uid LIMIT 1');
    $empStmt->execute(['uid' => $currentUserId]);
    $myEmployeeId = (int)$empStmt->fetchColumn();
}

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_shift') {
        $targetEmpId = $isAdmin ? (int)($_POST['employee_id'] ?? 0) : $myEmployeeId;
        $dayDate = trim($_POST['day_of_week'] ?? '');
        $startTime = trim($_POST['start_time'] ?? '');
        $endTime = trim($_POST['end_time'] ?? '');

        if ($targetEmpId <= 0 || empty($dayDate) || empty($startTime) || empty($endTime)) {
            $errorMsg = 'Wybierz pracownika, datę oraz godziny dyżuru.';
        } elseif ($startTime >= $endTime) {
            $errorMsg = 'Godzina zakończenia musi być późniejsza niż godzina rozpoczęcia.';
        } else {
            try {
                $ins = $pdo->prepare('
                    INSERT INTO employee_availability (employee_id, day_of_week, start_time, end_time)
                    VALUES (:emp_id, :day, :start_t, :end_t)
                ');
                $ins->execute([
                    'emp_id'  => $targetEmpId,
                    'day'     => $dayDate,
                    'start_t' => $startTime,
                    'end_t'   => $endTime
                ]);
                $successMsg = 'Dodano dyżur w kalendarzu na dzień ' . $dayDate . '.';
            } catch (\PDOException $e) {
                $errorMsg = 'Nie udało się zapisać dyżuru w kalendarzu.';
            }
        }
    } elseif ($action === 'delete_shift') {
        $availId = (int)($_POST['avail_id'] ?? 0);
        try {
            if ($isAdmin) {
                $del = $pdo->prepare('DELETE FROM employee_availability WHERE id = :id');
                $del->execute(['id' => $availId]);
            } else {
                $del = $pdo->prepare('DELETE FROM employee_availability WHERE id = :id AND employee_id = :emp_id');
                $del->execute(['id' => $availId, 'emp_id' => $myEmployeeId]);
            }
            if ($del->rowCount() > 0) {
                $successMsg = 'Wpis dyżuru został usunięty z kalendarza.';
            } else {
                $errorMsg = 'Brak uprawnień lub nie znaleziono wpisu.';
            }
        } catch (\PDOException $e) {
            $errorMsg = 'Nie udało się usunąć wpisu z kalendarza.';
        }
    }
}

$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
if ($month < 1 || $month > 12) {
    $month = (int)date('n');
}
if ($year < 2024 || $year > 2032) {
    $year = (int)date('Y');
}

$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

$prevMonth = $month - 1;
$prevYear = $year;
if ($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}
$nextMonth = $month + 1;
$nextYear = $year;
if ($nextMonth > 12) {
    $nextMonth = 1;
    $nextYear++;
}

$polishMonths = [
    1 => 'Styczeń', 2 => 'Luty', 3 => 'Marzec', 4 => 'Kwiecień',
    5 => 'Maj', 6 => 'Czerwiec', 7 => 'Lipiec', 8 => 'Sierpień',
    9 => 'Wrzesień', 10 => 'Październik', 11 => 'Listopad', 12 => 'Grudzień'
];

$employeesList = [];
if ($isAdmin) {
    $employeesList = $pdo->query('
        SELECT e.id, u.name, u.surname
        FROM employees e
        JOIN users u ON e.user_id = u.id
        WHERE e.active = 1
        ORDER BY u.surname ASC
    ')->fetchAll();
} else {
    $stmt = $pdo->prepare('
        SELECT e.id, u.name, u.surname
        FROM employees e
        JOIN users u ON e.user_id = u.id
        WHERE e.id = :emp_id
    ');
    $stmt->execute(['emp_id' => $myEmployeeId]);
    $employeesList = $stmt->fetchAll();
}

// Liczba zamówień w poszczególnych dniach wybranego miesiąca
$monthStart = sprintf('%04d-%02d-01', $year, $month);
$daysInMonth = (int)date('t', strtotime($monthStart));
$monthEnd = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);

if ($isAdmin) {
    $cntStmt = $pdo->prepare("
        SELECT reservation_date, COUNT(*) AS cnt
        FROM reservations
        WHERE reservation_date BETWEEN :m_start AND :m_end AND status != 'anulowana'
        GROUP BY reservation_date
    ");
    $cntStmt->execute(['m_start' => $monthStart, 'm_end' => $monthEnd]);
} else {
    $cntStmt = $pdo->prepare("
        SELECT reservation_date, COUNT(*) AS cnt
        FROM reservations
        WHERE employee_id = :emp_id AND reservation_date BETWEEN :m_start AND :m_end AND status != 'anulowana'
        GROUP BY reservation_date
    ");
    $cntStmt->execute(['emp_id' => $myEmployeeId, 'm_start' => $monthStart, 'm_end' => $monthEnd]);
}

$visitsPerDay = [];
foreach ($cntStmt->fetchAll() as $r) {
    $visitsPerDay[$r['reservation_date']] = (int)$r['cnt'];
}

// Wizyty w wybranym dniu (z widoku v_reservations_details)
if ($isAdmin) {
    $dayResStmt = $pdo->prepare('
        SELECT * FROM v_reservations_details
        WHERE reservation_date = :d
        ORDER BY start_time ASC
    ');
    $dayResStmt->execute(['d' => $selectedDate]);
} else {
    $dayResStmt = $pdo->prepare('
        SELECT * FROM v_reservations_details
        WHERE reservation_date = :d AND employee_id = :emp_id
        ORDER BY start_time ASC
    ');
    $dayResStmt->execute(['d' => $selectedDate, 'emp_id' => $myEmployeeId]);
}
$dayReservations = $dayResStmt->fetchAll();

// Wpisy grafiku w bazie
if ($isAdmin) {
    $shiftsList = $pdo->query('
        SELECT ea.*, u.name, u.surname
        FROM employee_availability ea
        JOIN employees e ON ea.employee_id = e.id
        JOIN users u ON e.user_id = u.id
        ORDER BY ea.day_of_week DESC, ea.start_time ASC
        LIMIT 20
    ')->fetchAll();
} else {
    $shStmt = $pdo->prepare('
        SELECT ea.*, u.name, u.surname
        FROM employee_availability ea
        JOIN employees e ON ea.employee_id = e.id
        JOIN users u ON e.user_id = u.id
        WHERE ea.employee_id = :emp_id
        ORDER BY ea.day_of_week DESC, ea.start_time ASC
        LIMIT 20
    ');
    $shStmt->execute(['emp_id' => $myEmployeeId]);
    $shiftsList = $shStmt->fetchAll();
}

$firstIsoWeekday = (int)date('N', strtotime($monthStart));
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zarządzanie Kalendarzem - Zaplecze FizjoMed</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <?php require_once '../includes/admin_header.php'; ?>

    <main class="panel-container">
        <div class="panel-welcome">
            <div class="badge-role <?php echo $isAdmin ? 'badge-admin' : 'badge-employee'; ?>">
                <?php echo $isAdmin ? 'Widok Administratora (Pełny Kalendarz Placówki)' : 'Widok Pracownika (Twój Kalendarz)'; ?>
            </div>
            <h1>Zarządzanie Kalendarzem Dyżurów i Wizyt</h1>
            <p>
                <?php if ($isAdmin): ?>
                    Jako <strong>Administrator</strong> widzisz dyżury i wizyty wszystkich pracowników oraz możesz planować grafik całej placówki.
                <?php else: ?>
                    Jako <strong>Pracownik</strong> widzisz wyłącznie swój własny kalendarz wizyt oraz zarządzasz własnymi godzinami dostępności.
                <?php endif; ?>
            </p>
        </div>

        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
        <?php endif; ?>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
        <?php endif; ?>

        <div class="calendar-layout">
            <div class="calendar-widget">
                <div class="calendar-header">
                    <a href="admin_calendar.php?year=<?php echo $prevYear; ?>&month=<?php echo $prevMonth; ?>&date=<?php echo urlencode($selectedDate); ?>" class="calendar-nav-btn" style="text-decoration:none;">&larr; Poprzedni</a>
                    <div class="calendar-title"><?php echo htmlspecialchars($polishMonths[$month] . ' ' . $year); ?></div>
                    <a href="admin_calendar.php?year=<?php echo $nextYear; ?>&month=<?php echo $nextMonth; ?>&date=<?php echo urlencode($selectedDate); ?>" class="calendar-nav-btn" style="text-decoration:none;">Następny &rarr;</a>
                </div>

                <div class="calendar-weekdays">
                    <div>Pon</div><div>Wt</div><div>Śr</div><div>Czw</div><div>Pt</div><div>Sob</div><div>Nd</div>
                </div>

                <div class="calendar-grid">
                    <?php for ($empty = 1; $empty < $firstIsoWeekday; $empty++): ?>
                        <div class="cal-day cal-day-empty"></div>
                    <?php endfor; ?>

                    <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                        <?php
                        $dStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
                        $visitCnt = $visitsPerDay[$dStr] ?? 0;
                        $hasAnyShift = false;
                        foreach ($employeesList as $emp) {
                            if (!empty(getEmployeeShiftsForDate($pdo, (int)$emp['id'], $dStr))) {
                                $hasAnyShift = true;
                                break;
                            }
                        }
                        $isSelected = ($dStr === $selectedDate);
                        $dayClass = $hasAnyShift ? 'cal-day-available' : 'cal-day-off';
                        if ($isSelected) {
                            $dayClass .= ' cal-day-selected';
                        }
                        ?>
                        <a href="admin_calendar.php?year=<?php echo $year; ?>&month=<?php echo $month; ?>&date=<?php echo $dStr; ?>"
                           class="cal-day <?php echo $dayClass; ?>" style="text-decoration:none;">
                            <span class="cal-day-num"><?php echo $d; ?></span>
                            <span class="cal-day-hours">
                                <?php if ($visitCnt > 0): ?>
                                    Wizyt: <?php echo $visitCnt; ?>
                                <?php elseif ($hasAnyShift): ?>
                                    Dyżur
                                <?php else: ?>
                                    Wolne
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Dodaj Dyżur w Kalendarzu</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="admin_calendar.php?year=<?php echo $year; ?>&month=<?php echo $month; ?>&date=<?php echo urlencode($selectedDate); ?>">
                        <input type="hidden" name="action" value="add_shift">

                        <?php if ($isAdmin): ?>
                            <div class="form-group">
                                <label for="employee_id">Pracownik *</label>
                                <select id="employee_id" name="employee_id" class="form-control" required>
                                    <?php foreach ($employeesList as $emp): ?>
                                        <option value="<?php echo (int)$emp['id']; ?>">
                                            <?php echo htmlspecialchars($emp['name'] . ' ' . $emp['surname']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="day_of_week">Data dyżuru *</label>
                            <input type="date" id="day_of_week" name="day_of_week" class="form-control"
                                   value="<?php echo htmlspecialchars($selectedDate); ?>" required>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="start_time">Od godziny *</label>
                                <input type="time" id="start_time" name="start_time" class="form-control" value="08:00" required>
                            </div>
                            <div class="form-group">
                                <label for="end_time">Do godziny *</label>
                                <input type="time" id="end_time" name="end_time" class="form-control" value="16:00" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">Zapisz w kalendarzu</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header">
                <h2>Zaplanowane wizyty w dniu <?php echo htmlspecialchars($selectedDate); ?> (<?php echo count($dayReservations); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Godzina</th>
                                <th>Klient</th>
                                <?php if ($isAdmin): ?>
                                    <th>Pracownik</th>
                                <?php endif; ?>
                                <th>Usługa</th>
                                <th>Cena</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($dayReservations)): ?>
                                <tr>
                                    <td colspan="<?php echo $isAdmin ? 7 : 6; ?>" class="text-center text-muted">Brak zamówionych wizyt w wybranym dniu.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($dayReservations as $res): ?>
                                    <tr>
                                        <td>#<?php echo (int)$res['id']; ?></td>
                                        <td><strong><?php echo htmlspecialchars(substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5)); ?></strong></td>
                                        <td><?php echo htmlspecialchars($res['client_name'] . ' ' . $res['client_surname']); ?></td>
                                        <?php if ($isAdmin): ?>
                                            <td><?php echo htmlspecialchars($res['emp_name'] . ' ' . $res['emp_surname']); ?></td>
                                        <?php endif; ?>
                                        <td><?php echo htmlspecialchars($res['service_name']); ?></td>
                                        <td><?php echo number_format((float)$res['final_price'], 2, ',', ' '); ?> zł</td>
                                        <td><span class="status-badge status-active"><?php echo htmlspecialchars($res['status']); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header">
                <h2>Zdefiniowane dyżury w kalendarzu</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Pracownik</th>
                                <th>Data / Wzorzec dnia</th>
                                <th>Godziny przyjęć</th>
                                <th>Akcja</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($shiftsList)): ?>
                                <tr><td colspan="4" class="text-center text-muted">Brak zdefiniowanych dyżurów.</td></tr>
                            <?php else: ?>
                                <?php foreach ($shiftsList as $sh): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($sh['name'] . ' ' . $sh['surname']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($sh['day_of_week']); ?></td>
                                        <td><?php echo htmlspecialchars(substr($sh['start_time'], 0, 5) . ' – ' . substr($sh['end_time'], 0, 5)); ?></td>
                                        <td>
                                            <form method="POST" action="admin_calendar.php?year=<?php echo $year; ?>&month=<?php echo $month; ?>&date=<?php echo urlencode($selectedDate); ?>"
                                                  onsubmit="return confirm('Usunąć ten dyżur z kalendarza?');">
                                                <input type="hidden" name="action" value="delete_shift">
                                                <input type="hidden" name="avail_id" value="<?php echo (int)$sh['id']; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Usuń</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <?php require_once '../includes/footer.php'; ?>
</body>
</html>
