<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/schedule_helper.php';
require_once '../includes/mailer.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php?info=login_required');
    exit;
}

if ($_SESSION['role'] !== 'client') {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? 'admin_panel.php' : 'employee_panel.php'));
    exit;
}

$userId = (int)$_SESSION['user_id'];
$successMsg = '';
$errorMsg = '';
$emailPreview = null;

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    $ajaxAction = $_GET['ajax'];

    if ($ajaxAction === 'employees') {
        $serviceId = (int)($_GET['service_id'] ?? 0);
        $stmt = $pdo->prepare('
            SELECT e.id AS employee_id, e.description, u.name, u.surname
            FROM employee_services es
            JOIN employees e ON es.employee_id = e.id
            JOIN users u ON e.user_id = u.id
            JOIN services s ON es.service_id = s.id
            WHERE es.service_id = :srv_id
              AND s.active = 1
              AND e.active = 1
              AND u.active = 1
            ORDER BY u.surname ASC
        ');
        $stmt->execute(['srv_id' => $serviceId]);
        $empList = $stmt->fetchAll();

        foreach ($empList as &$emp) {
            $emp['employee_id'] = (int)$emp['employee_id'];
            $emp['upcoming_dates'] = getEmployeeUpcomingDates($pdo, $emp['employee_id'], 8);
            $emp['calendar_rules'] = getEmployeeCalendarRules($pdo, $emp['employee_id']);
        }
        unset($emp);

        echo json_encode(['ok' => true, 'employees' => $empList]);
        exit;
    }

    if ($ajaxAction === 'slots') {
        $serviceId = (int)($_GET['service_id'] ?? 0);
        $employeeId = (int)($_GET['employee_id'] ?? 0);
        $date = trim($_GET['date'] ?? '');
        $excludeId = (int)($_GET['exclude_id'] ?? 0);

        if ($serviceId <= 0 || $employeeId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            echo json_encode(['ok' => false, 'message' => 'Nieprawidłowe parametry zapytania.']);
            exit;
        }

        $srvStmt = $pdo->prepare('
            SELECT s.id, s.name, s.duration, s.price
            FROM services s
            JOIN employee_services es ON es.service_id = s.id
            JOIN employees e ON es.employee_id = e.id
            JOIN users u ON e.user_id = u.id
            WHERE s.id = :srv_id
              AND e.id = :emp_id
              AND s.active = 1
              AND e.active = 1
              AND u.active = 1
        ');
        $srvStmt->execute(['srv_id' => $serviceId, 'emp_id' => $employeeId]);
        $srv = $srvStmt->fetch();

        if (!$srv) {
            echo json_encode(['ok' => false, 'message' => 'Wybrany pracownik nie wykonuje tej usługi.']);
            exit;
        }

        $result = calculateTimeSlots($pdo, $employeeId, $date, (int)$srv['duration'], $excludeId);
        echo json_encode([
            'ok'       => true,
            'date'     => $date,
            'duration' => (int)$srv['duration'],
            'shifts'   => $result['shifts'],
            'slots'    => $result['slots']
        ]);
        exit;
    }

    echo json_encode(['ok' => false, 'message' => 'Nieznana akcja.']);
    exit;
}

$userStmt = $pdo->prepare('SELECT name, surname, email, phone, role, created_at FROM users WHERE id = :id');
$userStmt->execute(['id' => $userId]);
$user = $userStmt->fetch();

// Liczba zrealizowanych wizyt klienta (do funkcji SQL fn_discount_price)
$completedCountStmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE user_id = :uid AND status = 'zrealizowana'");
$completedCountStmt->execute(['uid' => $userId]);
$completedVisitsCount = (int)$completedCountStmt->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_reservation') {
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $reservationDate = trim($_POST['reservation_date'] ?? '');
        $startTimeInput = trim($_POST['start_time'] ?? '');
        $comment = trim($_POST['comment'] ?? '');
        $sendEmail = isset($_POST['send_email_confirmation']);

        $dateObj = \DateTime::createFromFormat('Y-m-d', $reservationDate);
        $validDate = $dateObj && $dateObj->format('Y-m-d') === $reservationDate;
        $validTime = (bool)preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $startTimeInput);

        if ($serviceId <= 0 || $employeeId <= 0 || !$validDate || !$validTime) {
            $errorMsg = 'Wybierz poprawną usługę, fizjoterapeutę, datę oraz godzinę wizyty.';
        } elseif (mb_strlen($comment) > 500) {
            $errorMsg = 'Uwagi do rezerwacji mogą mieć maksymalnie 500 znaków.';
        } else {
            // Wykorzystanie funkcji bazodanowych fn_discount_price oraz fn_calculate_end_time
            $verifyStmt = $pdo->prepare('
                SELECT s.id AS service_id, s.name AS service_name, s.duration, s.price,
                       fn_discount_price(s.price, :completed_cnt) AS discounted_price,
                       fn_calculate_end_time(:start_t, s.duration) AS calculated_end_time,
                       e.id AS employee_id, u.name AS emp_name, u.surname AS emp_surname
                FROM services s
                JOIN employee_services es ON es.service_id = s.id
                JOIN employees e ON es.employee_id = e.id
                JOIN users u ON e.user_id = u.id
                WHERE s.id = :srv_id
                  AND e.id = :emp_id
                  AND s.active = 1
                  AND e.active = 1
                  AND u.active = 1
            ');
            $verifyStmt->execute([
                'completed_cnt' => $completedVisitsCount,
                'start_t'       => $startTimeInput . ':00',
                'srv_id'        => $serviceId,
                'emp_id'        => $employeeId
            ]);
            $verified = $verifyStmt->fetch();

            if (!$verified) {
                $errorMsg = 'Wybrana usługa jest nieaktywna lub przypisany fizjoterapeuta jej nie wykonuje.';
            } else {
                $duration = (int)$verified['duration'];
                $startMin = timeToMinutes($startTimeInput);
                $endMin = $startMin + $duration;

                if ($endMin > 24 * 60) {
                    $errorMsg = 'Czas zakończenia zabiegu wykracza poza dobę.';
                } else {
                    $startTimeSql = minutesToTime($startMin) . ':00';
                    $endTimeSql = $verified['calculated_end_time'];
                    $finalPrice = (float)$verified['discounted_price'];
                    $today = date('Y-m-d');
                    $nowTimeSql = date('H:i:s');

                    if ($reservationDate < $today || ($reservationDate === $today && $startTimeSql <= $nowTimeSql)) {
                        $errorMsg = 'Nie można utworzyć rezerwacji na termin w przeszłości.';
                    } else {
                        $shifts = getEmployeeShiftsForDate($pdo, $employeeId, $reservationDate);
                        if (empty($shifts)) {
                            $errorMsg = 'Wybrany fizjoterapeuta nie przyjmuje w dniu ' . $reservationDate . '.';
                        } else {
                            $fitsInWorkingHours = false;
                            foreach ($shifts as $shift) {
                                if ($startTimeSql >= $shift['start_time'] && $endTimeSql <= $shift['end_time']) {
                                    $fitsInWorkingHours = true;
                                    break;
                                }
                            }

                            if (!$fitsInWorkingHours) {
                                $errorMsg = 'Wybrany przedział czasowy (' . substr($startTimeSql, 0, 5) . ' – ' . substr($endTimeSql, 0, 5) . ') wykracza poza godziny pracy fizjoterapeuty.';
                            } else {
                                try {
                                    // TRANSAKCJA z blokadą SELECT ... FOR UPDATE (ochrona przed podwójną rezerwacją)
                                    $pdo->beginTransaction();

                                    $conflictStmt = $pdo->prepare("
                                        SELECT id, start_time, end_time
                                        FROM reservations
                                        WHERE employee_id = :emp_id
                                          AND reservation_date = :r_date
                                          AND status != 'anulowana'
                                          AND start_time < :new_end
                                          AND end_time > :new_start
                                        FOR UPDATE
                                    ");
                                    $conflictStmt->execute([
                                        'emp_id'    => $employeeId,
                                        'r_date'    => $reservationDate,
                                        'new_end'   => $endTimeSql,
                                        'new_start' => $startTimeSql
                                    ]);
                                    $conflict = $conflictStmt->fetch();

                                    if ($conflict) {
                                        $pdo->rollBack();
                                        $errorMsg = 'Wybrany termin (' . substr($startTimeSql, 0, 5) . ' – ' . substr($endTimeSql, 0, 5) . ') koliduje z inną rezerwacją (' . substr($conflict['start_time'], 0, 5) . ' – ' . substr($conflict['end_time'], 0, 5) . ').';
                                    } else {
                                        $clientConflictStmt = $pdo->prepare("
                                            SELECT id, start_time, end_time
                                            FROM reservations
                                            WHERE user_id = :u_id
                                              AND reservation_date = :r_date
                                              AND status != 'anulowana'
                                              AND start_time < :new_end
                                              AND end_time > :new_start
                                            FOR UPDATE
                                        ");
                                        $clientConflictStmt->execute([
                                            'u_id'      => $userId,
                                            'r_date'    => $reservationDate,
                                            'new_end'   => $endTimeSql,
                                            'new_start' => $startTimeSql
                                        ]);
                                        $clientConflict = $clientConflictStmt->fetch();

                                        if ($clientConflict) {
                                            $pdo->rollBack();
                                            $errorMsg = 'Masz już inną własną rezerwację w tym samym czasie (' . substr($clientConflict['start_time'], 0, 5) . ' – ' . substr($clientConflict['end_time'], 0, 5) . ').';
                                        } else {
                                            $insertStmt = $pdo->prepare("
                                                INSERT INTO reservations (user_id, employee_id, service_id, reservation_date, start_time, end_time, final_price, status, comment)
                                                VALUES (:u_id, :emp_id, :srv_id, :r_date, :start_t, :end_t, :f_price, 'oczekująca', :comment)
                                            ");
                                            $insertStmt->execute([
                                                'u_id'    => $userId,
                                                'emp_id'  => $employeeId,
                                                'srv_id'  => $serviceId,
                                                'r_date'  => $reservationDate,
                                                'start_t' => $startTimeSql,
                                                'end_t'   => $endTimeSql,
                                                'f_price' => $finalPrice,
                                                'comment' => $comment !== '' ? $comment : null
                                            ]);

                                            $newReservationId = (int)$pdo->lastInsertId();
                                            $pdo->commit();

                                            if ($sendEmail) {
                                                $mailBody = "Dzień dobry {$user['name']} {$user['surname']}!\n\n"
                                                    . "Potwierdzamy przyjęcie zamówienia wizyty #{$newReservationId} w serwisie FizjoMed:\n"
                                                    . "- Usługa: {$verified['service_name']}\n"
                                                    . "- Specjalista: {$verified['emp_name']} {$verified['emp_surname']}\n"
                                                    . "- Data wizyty: {$reservationDate}\n"
                                                    . "- Godzina: " . substr($startTimeSql, 0, 5) . " - " . substr($endTimeSql, 0, 5) . "\n"
                                                    . "- Koszt wizyty: " . number_format($finalPrice, 2, ',', ' ') . " zł\n"
                                                    . "- Status: oczekująca na potwierdzenie\n\n"
                                                    . "Do zobaczenia w gabinecie!";
                                                sendAppEmail(
                                                    $pdo,
                                                    $user['email'],
                                                    'Potwierdzenie zamówienia wizyty #' . $newReservationId . ' - FizjoMed',
                                                    $mailBody,
                                                    'reservation'
                                                );
                                                $emailPreview = consumeEmailPreview();
                                            }

                                            $successMsg = 'Zamówienie wizyty #' . $newReservationId . ' na zabieg „' . $verified['service_name'] . '” w dniu ' . $reservationDate . ' (' . substr($startTimeSql, 0, 5) . ' – ' . substr($endTimeSql, 0, 5) . ') zostało zapisane!'
                                                . ($sendEmail ? ' Wysłano również potwierdzenie na e-mail.' : '');
                                            $_GET['service_id'] = null;
                                            $_GET['employee_id'] = null;
                                            $_GET['date'] = null;
                                        }
                                    }
                                } catch (\PDOException $e) {
                                    if ($pdo->inTransaction()) {
                                        $pdo->rollBack();
                                    }
                                    $errorMsg = 'Wystąpił błąd podczas zapisywania rezerwacji.';
                                }
                            }
                        }
                    }
                }
            }
        }
    } elseif ($action === 'cancel_reservation') {
        $reservationId = (int)($_POST['reservation_id'] ?? 0);
        $checkStmt = $pdo->prepare('
            SELECT id, reservation_date, start_time, status
            FROM reservations
            WHERE id = :id AND user_id = :u_id
        ');
        $checkStmt->execute(['id' => $reservationId, 'u_id' => $userId]);
        $res = $checkStmt->fetch();

        $today = date('Y-m-d');
        $nowTime = date('H:i:s');

        if (!$res) {
            $errorMsg = 'Nie znaleziono rezerwacji lub nie masz uprawnień do jej anulowania.';
        } elseif (!in_array($res['status'], ['oczekująca', 'potwierdzona'], true)) {
            $errorMsg = 'Nie można anulować rezerwacji o statusie: ' . $res['status'] . '.';
        } elseif ($res['reservation_date'] < $today || ($res['reservation_date'] === $today && $res['start_time'] <= $nowTime)) {
            $errorMsg = 'Można anulować wyłącznie przyszłe rezerwacje.';
        } else {
            try {
                // Aktualizacja statusu uruchamia automatycznie WYZWALACZ trg_after_reservation_status_update
                $cancelStmt = $pdo->prepare("UPDATE reservations SET status = 'anulowana' WHERE id = :id AND user_id = :u_id");
                $cancelStmt->execute(['id' => $reservationId, 'u_id' => $userId]);
                $successMsg = 'Twoja rezerwacja #' . $reservationId . ' została anulowana.';
            } catch (\PDOException $e) {
                $errorMsg = 'Nie udało się anulować rezerwacji.';
            }
        }
    } elseif ($action === 'reschedule_reservation') {
        $reservationId = (int)($_POST['reservation_id'] ?? 0);
        $newDate = trim($_POST['new_date'] ?? '');
        $newTime = trim($_POST['new_time'] ?? '');

        $dateObj = \DateTime::createFromFormat('Y-m-d', $newDate);
        $validDate = $dateObj && $dateObj->format('Y-m-d') === $newDate;
        $validTime = (bool)preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $newTime);

        $checkStmt = $pdo->prepare('
            SELECT r.*, s.duration, s.name AS service_name
            FROM reservations r
            JOIN services s ON r.service_id = s.id
            WHERE r.id = :id AND r.user_id = :u_id
        ');
        $checkStmt->execute(['id' => $reservationId, 'u_id' => $userId]);
        $res = $checkStmt->fetch();

        $today = date('Y-m-d');
        $nowTimeSql = date('H:i:s');

        if (!$res) {
            $errorMsg = 'Nie znaleziono rezerwacji lub brak uprawnień.';
        } elseif (!$validDate || !$validTime) {
            $errorMsg = 'Podaj poprawną nową datę i godzinę wizyty.';
        } elseif (!in_array($res['status'], ['oczekująca', 'potwierdzona'], true)) {
            $errorMsg = 'Nie można przełożyć zakończonej lub anulowanej rezerwacji.';
        } elseif ($res['reservation_date'] < $today || ($res['reservation_date'] === $today && $res['start_time'] <= $nowTimeSql)) {
            $errorMsg = 'Można przełożyć wyłącznie przyszłą rezerwację.';
        } else {
            $duration = (int)$res['duration'];
            $startMin = timeToMinutes($newTime);
            $endMin = $startMin + $duration;
            $startTimeSql = minutesToTime($startMin) . ':00';
            $endTimeSql = minutesToTime($endMin) . ':00';

            if ($newDate < $today || ($newDate === $today && $startTimeSql <= $nowTimeSql)) {
                $errorMsg = 'Nowy termin wizyty nie może być w przeszłości.';
            } else {
                $shifts = getEmployeeShiftsForDate($pdo, (int)$res['employee_id'], $newDate);
                $fitsInShift = false;
                foreach ($shifts as $shift) {
                    if ($startTimeSql >= $shift['start_time'] && $endTimeSql <= $shift['end_time']) {
                        $fitsInShift = true;
                        break;
                    }
                }

                if (!$fitsInShift) {
                    $errorMsg = 'Nowy termin (' . substr($startTimeSql, 0, 5) . ' – ' . substr($endTimeSql, 0, 5) . ') nie mieści się w godzinach pracy fizjoterapeuty w dniu ' . $newDate . '.';
                } else {
                    try {
                        $pdo->beginTransaction();

                        $confStmt = $pdo->prepare("
                            SELECT id, start_time, end_time
                            FROM reservations
                            WHERE employee_id = :emp_id
                              AND reservation_date = :r_date
                              AND status != 'anulowana'
                              AND id != :res_id
                              AND start_time < :new_end
                              AND end_time > :new_start
                            FOR UPDATE
                        ");
                        $confStmt->execute([
                            'emp_id'    => (int)$res['employee_id'],
                            'r_date'    => $newDate,
                            'res_id'    => $reservationId,
                            'new_end'   => $endTimeSql,
                            'new_start' => $startTimeSql
                        ]);
                        $conflict = $confStmt->fetch();

                        if ($conflict) {
                            $pdo->rollBack();
                            $errorMsg = 'Nowy termin koliduje z inną wizytą (' . substr($conflict['start_time'], 0, 5) . ' – ' . substr($conflict['end_time'], 0, 5) . ').';
                        } else {
                            $upRes = $pdo->prepare("
                                UPDATE reservations
                                SET reservation_date = :r_date,
                                    start_time = :start_t,
                                    end_time = :end_t,
                                    status = 'oczekująca'
                                WHERE id = :id AND user_id = :u_id
                            ");
                            $upRes->execute([
                                'r_date'  => $newDate,
                                'start_t' => $startTimeSql,
                                'end_t'   => $endTimeSql,
                                'id'      => $reservationId,
                                'u_id'    => $userId
                            ]);

                            $pdo->commit();
                            $successMsg = 'Termin rezerwacji #' . $reservationId . ' został zmieniony na ' . $newDate . ' (' . substr($startTimeSql, 0, 5) . ' – ' . substr($endTimeSql, 0, 5) . ').';
                        }
                    } catch (\PDOException $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $errorMsg = 'Nie udało się przełożyć wizyty.';
                    }
                }
            }
        }
    } elseif (isset($_POST['update_profile'])) {
        $name = trim($_POST['name'] ?? '');
        $surname = trim($_POST['surname'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if (empty($name) || empty($surname)) {
            $errorMsg = 'Imię i nazwisko nie mogą być puste.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($surname) < 2) {
            $errorMsg = 'Imię i nazwisko muszą mieć co najmniej 2 znaki.';
        } elseif (!empty($phone) && !preg_match('/^[0-9+\s\-]{7,20}$/', $phone)) {
            $errorMsg = 'Podano nieprawidłowy format numeru telefonu.';
        } else {
            try {
                $updateStmt = $pdo->prepare('UPDATE users SET name = :name, surname = :surname, phone = :phone WHERE id = :id');
                $updateStmt->execute([
                    'name'    => $name,
                    'surname' => $surname,
                    'phone'   => $phone ?: null,
                    'id'      => $userId
                ]);

                $_SESSION['name'] = $name;
                $user['name'] = $name;
                $user['surname'] = $surname;
                $user['phone'] = $phone ?: null;
                $successMsg = 'Dane Twojego konta zostały zaktualizowane.';
            } catch (\PDOException $e) {
                $errorMsg = 'Błąd podczas aktualizacji profilu.';
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $currentPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $newPassRepeat = $_POST['new_password_repeat'] ?? '';

        if (empty($currentPass) || empty($newPass) || empty($newPassRepeat)) {
            $errorMsg = 'Wypełnij wszystkie pola zmiany hasła.';
        } elseif (strlen($newPass) < 8) {
            $errorMsg = 'Nowe hasło musi mieć co najmniej 8 znaków.';
        } elseif ($newPass !== $newPassRepeat) {
            $errorMsg = 'Nowe hasła nie są identyczne.';
        } else {
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id');
            $stmt->execute(['id' => $userId]);
            $currentHash = $stmt->fetchColumn();

            if (!$currentHash || !password_verify($currentPass, $currentHash)) {
                $errorMsg = 'Aktualne hasło jest niepoprawne.';
            } else {
                try {
                    $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                    $upPass = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                    $upPass->execute(['password' => $newHash, 'id' => $userId]);
                    $successMsg = 'Hasło zostało pomyślnie zmienione.';
                } catch (\PDOException $e) {
                    $errorMsg = 'Nie udało się zmienić hasła.';
                }
            }
        }
    }
}

// Pobranie aktywnych usług wraz z ceną wyliczoną funkcją bazodanową fn_discount_price
$srvStmt = $pdo->prepare('
    SELECT id, name, description, duration, price, category_name, specialists_count,
           fn_discount_price(price, :completed_cnt) AS discounted_price
    FROM v_services_offer
    WHERE active = 1 AND specialists_count > 0
    ORDER BY category_name ASC, name ASC
');
$srvStmt->execute(['completed_cnt' => $completedVisitsCount]);
$activeServices = $srvStmt->fetchAll();

$preselectedServiceId = (int)($_POST['service_id'] ?? $_GET['service_id'] ?? 0);
$preselectedEmployeeId = (int)($_POST['employee_id'] ?? $_GET['employee_id'] ?? 0);
$preselectedDate = trim($_POST['reservation_date'] ?? $_GET['date'] ?? '');
$preselectedTime = trim($_POST['start_time'] ?? '');

// Pobranie zamówień klienta z WIDOKU SQL v_reservations_details
$myReservationsStmt = $pdo->prepare('
    SELECT *
    FROM v_reservations_details
    WHERE user_id = :u_id
    ORDER BY reservation_date DESC, start_time DESC
');
$myReservationsStmt->execute(['u_id' => $userId]);
$allMyReservations = $myReservationsStmt->fetchAll();

$todayDate = date('Y-m-d');
$nowTimeStr = date('H:i:s');
$upcomingReservations = [];
$pastOrCancelledReservations = [];

foreach ($allMyReservations as $res) {
    $isFuture = ($res['reservation_date'] > $todayDate) || ($res['reservation_date'] === $todayDate && $res['start_time'] > $nowTimeStr);
    if ($isFuture && in_array($res['status'], ['oczekująca', 'potwierdzona'], true)) {
        $upcomingReservations[] = $res;
    } else {
        $pastOrCancelledReservations[] = $res;
    }
}

usort($upcomingReservations, function ($a, $b) {
    $cmp = strcmp($a['reservation_date'], $b['reservation_date']);
    return $cmp !== 0 ? $cmp : strcmp($a['start_time'], $b['start_time']);
});

function getStatusBadgeClass(string $status): string
{
    if ($status === 'potwierdzona') return 'status-potwierdzona';
    if ($status === 'zrealizowana') return 'status-zrealizowana';
    if ($status === 'anulowana') return 'status-anulowana';
    return 'status-oczekujaca';
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Klienta - Gabinet FizjoMed</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="app-header">
        <div class="header-container">
            <a href="index.php" class="header-brand">
                <span class="brand-icon">⚕</span>
                <span>Fizjo<strong>Med</strong></span>
            </a>
            <nav class="header-nav">
                <span class="user-greeting">Klient: <strong><?php echo htmlspecialchars($user['name'] . ' ' . $user['surname']); ?></strong></span>
                <a href="index.php#oferta" class="btn btn-outline btn-sm">Oferta usług</a>
                <a href="#rezerwacja" class="btn btn-primary btn-sm">Zamów usługę</a>
                <a href="#moje-wizyty" class="btn btn-outline btn-sm">Moje zamówienia (<?php echo count($upcomingReservations); ?>)</a>
                <a href="#historia" class="btn btn-outline btn-sm">Historia</a>
                <a href="#moje-konto" class="btn btn-outline btn-sm">Moje dane</a>
                <a href="logout.php" class="btn btn-danger btn-sm">Wyloguj się</a>
            </nav>
        </div>
    </header>

    <main class="panel-container">
        <div class="panel-welcome">
            <div class="badge-role badge-client">Strefa Klienta</div>
            <h1>Panel Klienta – Zamawianie Usług i Historia Wizyt</h1>
            <p>
                Witaj, <?php echo htmlspecialchars($user['name'] . ' ' . $user['surname']); ?>!
                Zrealizowane wizyty: <strong><?php echo $completedVisitsCount; ?></strong>.
                <?php if ($completedVisitsCount >= 3): ?>
                    🎉 Posiadasz aktywny <strong>rabat stałego klienta -10%</strong> na wszystkie zamawiane usługi!
                <?php else: ?>
                    Do odblokowania stałego rabatu <strong>-10%</strong> brakuje Ci jeszcze <strong><?php echo 3 - $completedVisitsCount; ?></strong> zrealizowanych wizyt.
                <?php endif; ?>
            </p>
        </div>

        <?php if (!empty($errorMsg)): ?>
            <div class="alert alert-danger">
                <?php echo htmlspecialchars($errorMsg); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($successMsg)): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($successMsg); ?>
            </div>
            <?php if ($emailPreview): ?>
                <div class="detail-block mb-3" style="font-size:0.85rem;">
                    <h4>📧 Wysłane potwierdzenie zamówienia na e-mail (<?php echo htmlspecialchars($emailPreview['to']); ?>)</h4>
                    <p><strong>Temat:</strong> <?php echo htmlspecialchars($emailPreview['subject']); ?></p>
                    <pre style="white-space:pre-wrap; font-family:inherit; margin-top:0.5rem; background:#fff; padding:0.65rem; border-radius:6px; border:1px solid #e2e8f0;"><?php echo htmlspecialchars($emailPreview['message']); ?></pre>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <section id="rezerwacja" class="card mb-3">
            <div class="card-header">
                <h2>Zamów Usługę / Umów Wizytę</h2>
                <span class="text-muted" style="font-size:0.85rem;">Kolejność: usługa &rarr; specjalista &rarr; kalendarz &rarr; godzina &rarr; potwierdzenie</span>
            </div>
            <div class="card-body">
                <div class="wizard-stepper">
                    <div class="wizard-step-indicator active" id="ind-step-1">1. Wybór usługi</div>
                    <div class="wizard-step-indicator" id="ind-step-2">2. Specjalista</div>
                    <div class="wizard-step-indicator" id="ind-step-3">3. Kalendarz</div>
                    <div class="wizard-step-indicator" id="ind-step-4">4. Godzina</div>
                    <div class="wizard-step-indicator" id="ind-step-5">5. Potwierdzenie</div>
                </div>

                <form method="POST" action="client_panel.php" id="reservation-form"
                      data-preselected-service="<?php echo (int)$preselectedServiceId; ?>"
                      data-preselected-employee="<?php echo (int)$preselectedEmployeeId; ?>"
                      data-preselected-date="<?php echo htmlspecialchars($preselectedDate); ?>"
                      data-preselected-time="<?php echo htmlspecialchars($preselectedTime); ?>">
                    <input type="hidden" name="action" value="create_reservation">
                    <input type="hidden" name="service_id" id="input-service-id" value="<?php echo (int)$preselectedServiceId; ?>">
                    <input type="hidden" name="employee_id" id="input-employee-id" value="<?php echo (int)$preselectedEmployeeId; ?>">
                    <input type="hidden" name="start_time" id="input-start-time" value="<?php echo htmlspecialchars($preselectedTime); ?>">

                    <div class="wizard-section" id="step-1-section">
                        <div class="wizard-section-title">
                            <span class="step-badge">1</span>
                            <span>Wybierz usługę z oferty</span>
                        </div>
                        <?php if (empty($activeServices)): ?>
                            <p class="text-muted">Brak aktywnych usług z przypisanym specjalistą.</p>
                        <?php else: ?>
                            <div class="choice-grid" id="services-choice-grid">
                                <?php foreach ($activeServices as $srv): ?>
                                    <?php
                                    $isSelectedSrv = ((int)$srv['id'] === $preselectedServiceId);
                                    $basePrice = (float)$srv['price'];
                                    $discPrice = (float)$srv['discounted_price'];
                                    $hasDiscount = ($discPrice < $basePrice);
                                    ?>
                                    <div class="choice-card service-choice <?php echo $isSelectedSrv ? 'selected' : ''; ?>"
                                         data-id="<?php echo (int)$srv['id']; ?>"
                                         data-name="<?php echo htmlspecialchars($srv['name']); ?>"
                                         data-duration="<?php echo (int)$srv['duration']; ?>"
                                         data-price="<?php echo number_format($discPrice, 2, ',', ' '); ?>">
                                        <div class="choice-title"><?php echo htmlspecialchars($srv['name']); ?></div>
                                        <div class="choice-sub"><?php echo htmlspecialchars($srv['category_name']); ?></div>
                                        <div class="choice-sub mt-2">
                                            ⏱ <strong><?php echo (int)$srv['duration']; ?> min</strong> &nbsp;|&nbsp;
                                            <?php if ($hasDiscount): ?>
                                                <span style="text-decoration:line-through; color:#94a3b8;"><?php echo number_format($basePrice, 2, ',', ' '); ?> zł</span>
                                                <strong style="color:#0d9488;"><?php echo number_format($discPrice, 2, ',', ' '); ?> zł (-10%)</strong>
                                            <?php else: ?>
                                                💳 <strong><?php echo number_format($discPrice, 2, ',', ' '); ?> zł</strong>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="wizard-section disabled-step" id="step-2-section">
                        <div class="wizard-section-title">
                            <span class="step-badge">2</span>
                            <span>Wybierz pracownika wykonującego zabieg</span>
                        </div>
                        <div id="employees-container">
                            <p class="text-muted">Najpierw wybierz usługę w kroku 1, aby zobaczyć dostępnych specjalistów.</p>
                        </div>
                    </div>

                    <div class="wizard-section disabled-step" id="step-3-section">
                        <div class="wizard-section-title">
                            <span class="step-badge">3</span>
                            <span>Wybierz datę wizyty z graficznego kalendarza</span>
                        </div>
                        <div id="date-selection-area" class="calendar-layout">
                            <div class="calendar-widget">
                                <div class="calendar-header">
                                    <button type="button" class="calendar-nav-btn" id="cal-prev-btn" disabled>&larr; Poprzedni</button>
                                    <div class="calendar-title" id="cal-month-title">Kalendarz dyżurów</div>
                                    <button type="button" class="calendar-nav-btn" id="cal-next-btn" disabled>Następny &rarr;</button>
                                </div>
                                <div class="calendar-weekdays">
                                    <div>Pon</div>
                                    <div>Wt</div>
                                    <div>Śr</div>
                                    <div>Czw</div>
                                    <div>Pt</div>
                                    <div>Sob</div>
                                    <div>Nd</div>
                                </div>
                                <div class="calendar-grid" id="calendar-days-grid">
                                    <div class="text-muted" style="grid-column: 1 / -1; text-align:center; padding: 1.5rem 0; font-size:0.88rem;">
                                        Wybierz fizjoterapeutę w kroku 2, aby wyświetlić kalendarz jego dyżurów.
                                    </div>
                                </div>
                            </div>

                            <div>
                                <div class="slot-legend mb-3">
                                    <span><i class="legend-dot" style="background:#0d9488;"></i>Dzień dyżuru (dostępny)</span>
                                    <span><i class="legend-dot" style="background:#0f766e;"></i>Wybrana data</span>
                                    <span><i class="legend-dot" style="background:#cbd5e1;"></i>Brak dyżuru / dzień wolny</span>
                                </div>

                                <div class="form-group">
                                    <label for="reservation_date">Wybrana data wizyty *</label>
                                    <input type="date" id="reservation_date" name="reservation_date" class="form-control"
                                           style="max-width:260px;"
                                           min="<?php echo date('Y-m-d'); ?>"
                                           value="<?php echo htmlspecialchars($preselectedDate); ?>" disabled required>
                                </div>

                                <div>
                                    <label>Szybki wybór najbliższych dostępnych dni:</label>
                                    <div id="upcoming-dates-chips" class="date-chips">
                                        <span class="text-muted" style="font-size:0.85rem;">Wybierz fizjoterapeutę w kroku 2.</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="wizard-section disabled-step" id="step-4-section">
                        <div class="wizard-section-title">
                            <span class="step-badge">4</span>
                            <span>Wybierz dostępną godzinę</span>
                        </div>
                        <div id="slots-info-bar" class="text-muted mb-2" style="font-size:0.88rem;">
                            Wybierz fizjoterapeutę oraz datę w kalendarzu, aby wyznaczyć dostępne godziny.
                        </div>
                        <div id="slots-container"></div>
                    </div>

                    <div class="wizard-section disabled-step" id="step-5-section">
                        <div class="wizard-section-title">
                            <span class="step-badge">5</span>
                            <span>Podsumowanie i potwierdzenie zamówienia</span>
                        </div>

                        <div class="summary-box">
                            <div class="summary-grid">
                                <div class="summary-item">
                                    <span>Wybrana usługa</span>
                                    <strong id="sum-service">—</strong>
                                </div>
                                <div class="summary-item">
                                    <span>Specjalista</span>
                                    <strong id="sum-employee">—</strong>
                                </div>
                                <div class="summary-item">
                                    <span>Data wizyty</span>
                                    <strong id="sum-date">—</strong>
                                </div>
                                <div class="summary-item">
                                    <span>Godzina</span>
                                    <strong id="sum-time">—</strong>
                                </div>
                                <div class="summary-item">
                                    <span>Czas trwania i cena</span>
                                    <strong id="sum-price">—</strong>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="comment">Uwagi do zamówienia / informacje dla specjalisty (opcjonalnie)</label>
                            <textarea id="comment" name="comment" class="form-control" rows="2" maxlength="500"
                                      placeholder="np. ból odcinka lędźwiowego, stan po urazie..."></textarea>
                        </div>

                        <div class="form-group">
                            <label style="font-weight:normal; display:flex; align-items:center; gap:0.5rem; cursor:pointer;">
                                <input type="checkbox" name="send_email_confirmation" value="1" checked>
                                <span>Wyślij potwierdzenie zamówienia na mój adres e-mail (<?php echo htmlspecialchars($user['email']); ?>)</span>
                            </label>
                        </div>

                        <button type="submit" id="confirm-reservation-btn" class="btn btn-primary" disabled>
                            Zamawiam i potwierdzam wizytę
                        </button>
                    </div>
                </form>
            </div>
        </section>

        <section id="moje-wizyty" class="card mt-4">
            <div class="card-header">
                <h2>Nadchodzące Zamówienia / Wizyty (<?php echo count($upcomingReservations); ?>)</h2>
                <span class="text-muted" style="font-size:0.85rem;">Możesz anulować lub przełożyć własną przyszłą wizytę</span>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Usługa</th>
                                <th>Specjalista</th>
                                <th>Data</th>
                                <th>Godzina</th>
                                <th>Koszt</th>
                                <th>Status</th>
                                <th>Akcje</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($upcomingReservations)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted">Nie masz obecnie żadnych zaplanowanych przyszłych wizyt.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($upcomingReservations as $res): ?>
                                    <tr>
                                        <td>#<?php echo (int)$res['id']; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($res['service_name']); ?></strong><br>
                                            <span class="text-muted" style="font-size:0.8rem;">
                                                <?php echo htmlspecialchars($res['category_name']); ?> (<?php echo (int)$res['service_duration']; ?> min)
                                            </span>
                                            <?php if (!empty($res['comment'])): ?>
                                                <div class="text-muted" style="font-size:0.8rem; margin-top:0.2rem;">
                                                    💬 <?php echo htmlspecialchars($res['comment']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($res['emp_name'] . ' ' . $res['emp_surname']); ?></td>
                                        <td><strong><?php echo htmlspecialchars($res['reservation_date']); ?></strong></td>
                                        <td><?php echo htmlspecialchars(substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5)); ?></td>
                                        <td><strong><?php echo number_format((float)$res['final_price'], 2, ',', ' '); ?> zł</strong></td>
                                        <td>
                                            <span class="status-badge <?php echo getStatusBadgeClass($res['status']); ?>">
                                                <?php echo htmlspecialchars($res['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button type="button" class="btn btn-outline btn-sm toggle-reschedule-btn"
                                                        data-target="reschedule-box-<?php echo (int)$res['id']; ?>">
                                                    Przełóż
                                                </button>
                                                <form method="POST" action="client_panel.php#moje-wizyty"
                                                      onsubmit="return confirm('Czy na pewno chcesz anulować tę wizytę?');">
                                                    <input type="hidden" name="action" value="cancel_reservation">
                                                    <input type="hidden" name="reservation_id" value="<?php echo (int)$res['id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Anuluj</button>
                                                </form>
                                            </div>

                                            <div id="reschedule-box-<?php echo (int)$res['id']; ?>" class="reschedule-box" style="display:none;">
                                                <form method="POST" action="client_panel.php#moje-wizyty">
                                                    <input type="hidden" name="action" value="reschedule_reservation">
                                                    <input type="hidden" name="reservation_id" value="<?php echo (int)$res['id']; ?>">
                                                    <div style="font-size:0.82rem; font-weight:600; margin-bottom:0.4rem;">
                                                        Zmień termin wizyty #<?php echo (int)$res['id']; ?>:
                                                    </div>
                                                    <div style="display:flex; gap:0.4rem; flex-wrap:wrap; align-items:center;">
                                                        <input type="date" name="new_date" class="form-control"
                                                               style="width:auto; padding:0.3rem 0.5rem; font-size:0.82rem;"
                                                               min="<?php echo date('Y-m-d'); ?>"
                                                               value="<?php echo htmlspecialchars($res['reservation_date']); ?>" required>
                                                        <input type="time" name="new_time" class="form-control"
                                                               style="width:auto; padding:0.3rem 0.5rem; font-size:0.82rem;"
                                                               step="900"
                                                               value="<?php echo htmlspecialchars(substr($res['start_time'], 0, 5)); ?>" required>
                                                        <button type="submit" class="btn btn-primary btn-sm">Zapisz termin</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section id="historia" class="card mt-4">
            <div class="card-header">
                <h2>Historia Zamówień (<?php echo count($pastOrCancelledReservations); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Usługa</th>
                                <th>Specjalista</th>
                                <th>Data</th>
                                <th>Godzina</th>
                                <th>Cena</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pastOrCancelledReservations)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted">Brak zakończonych lub anulowanych zamówień w historii.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($pastOrCancelledReservations as $res): ?>
                                    <tr>
                                        <td>#<?php echo (int)$res['id']; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($res['service_name']); ?></strong><br>
                                            <span class="text-muted" style="font-size:0.8rem;"><?php echo htmlspecialchars($res['category_name']); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($res['emp_name'] . ' ' . $res['emp_surname']); ?></td>
                                        <td><?php echo htmlspecialchars($res['reservation_date']); ?></td>
                                        <td><?php echo htmlspecialchars(substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5)); ?></td>
                                        <td><?php echo number_format((float)$res['final_price'], 2, ',', ' '); ?> zł</td>
                                        <td>
                                            <span class="status-badge <?php echo getStatusBadgeClass($res['status']); ?>">
                                                <?php echo htmlspecialchars($res['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section id="moje-konto" class="panel-grid mt-4">
            <div class="card">
                <div class="card-header">
                    <h2>Moje Dane – Edycja Profilu</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="client_panel.php#moje-konto">
                        <input type="hidden" name="update_profile" value="1">

                        <div class="form-group">
                            <label>Adres e-mail (login)</label>
                            <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="name">Imię *</label>
                                <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="surname">Nazwisko *</label>
                                <input type="text" id="surname" name="surname" class="form-control" value="<?php echo htmlspecialchars($user['surname']); ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="phone">Numer telefonu</label>
                            <input type="tel" id="phone" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="np. 500 600 700">
                        </div>

                        <button type="submit" class="btn btn-primary">Zapisz zmiany w profilu</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Bezpieczeństwo – Zmiana Hasła</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="client_panel.php#moje-konto">
                        <input type="hidden" name="change_password" value="1">

                        <div class="form-group">
                            <label for="current_password">Aktualne hasło *</label>
                            <input type="password" id="current_password" name="current_password" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="new_password">Nowe hasło * (min. 8 znaków)</label>
                            <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8">
                        </div>

                        <div class="form-group">
                            <label for="new_password_repeat">Powtórz nowe hasło *</label>
                            <input type="password" id="new_password_repeat" name="new_password_repeat" class="form-control" required minlength="8">
                        </div>

                        <button type="submit" class="btn btn-secondary">Zmień hasło</button>
                    </form>
                </div>
            </div>
        </section>
    </main>

    <?php require_once '../includes/footer.php'; ?>
    <script src="../js/script.js"></script>
</body>
</html>
