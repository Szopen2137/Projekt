<?php
require_once '../includes/admin_auth.php';
require_once '../includes/config.php';

$successMsg = '';
$errorMsg = '';

$allowedStatuses = ['oczekująca', 'potwierdzona', 'zrealizowana', 'anulowana'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reservationId = (int)($_POST['reservation_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? '');

    if ($reservationId > 0 && in_array($newStatus, $allowedStatuses, true)) {
        try {
            // Zmiana statusu uruchamia WYZWALACZ trg_after_reservation_status_update
            $stmt = $pdo->prepare('UPDATE reservations SET status = :status WHERE id = :id');
            $stmt->execute(['status' => $newStatus, 'id' => $reservationId]);
            $successMsg = "Status zamówienia #$reservationId został zmieniony na: $newStatus (zapisano wpis w dzienniku wyzwalaczy).";
        } catch (\PDOException $e) {
            $errorMsg = 'Nie udało się zmienić statusu zamówienia.';
        }
    } else {
        $errorMsg = 'Nieprawidłowy status lub identyfikator zamówienia.';
    }
}

$filterDate = trim($_GET['date'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterEmployee = (int)($_GET['employee_id'] ?? 0);

// Pobranie listy zamówień z WIDOKU SQL v_reservations_details
$sql = 'SELECT * FROM v_reservations_details WHERE 1=1';
$params = [];

if ($filterDate !== '') {
    $sql .= ' AND reservation_date = :r_date';
    $params['r_date'] = $filterDate;
}
if ($filterStatus !== '' && in_array($filterStatus, $allowedStatuses, true)) {
    $sql .= ' AND status = :r_status';
    $params['r_status'] = $filterStatus;
}
if ($filterEmployee > 0) {
    $sql .= ' AND employee_id = :r_emp';
    $params['r_emp'] = $filterEmployee;
}

$sql .= ' ORDER BY reservation_date DESC, start_time DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

// Funkcja dodatkowa: Eksport przefiltrowanych zamówień do pliku CSV
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zamowienia_fizjomed_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8 dla Excela
    fputcsv($out, ['ID', 'Data', 'Godzina od', 'Godzina do', 'Klient', 'Telefon', 'Pracownik', 'Usluga', 'Cena (PLN)', 'Status'], ';');
    foreach ($reservations as $r) {
        fputcsv($out, [
            $r['id'],
            $r['reservation_date'],
            substr($r['start_time'], 0, 5),
            substr($r['end_time'], 0, 5),
            $r['client_name'] . ' ' . $r['client_surname'],
            $r['client_phone'] ?? '',
            $r['emp_name'] . ' ' . $r['emp_surname'],
            $r['service_name'],
            number_format((float)$r['final_price'], 2, ',', ''),
            $r['status']
        ], ';');
    }
    fclose($out);
    exit;
}

$employeesList = $pdo->query('
    SELECT e.id, u.name, u.surname
    FROM employees e
    JOIN users u ON e.user_id = u.id
    ORDER BY u.surname ASC
')->fetchAll();

$exportQuery = http_build_query([
    'date'        => $filterDate,
    'status'      => $filterStatus,
    'employee_id' => $filterEmployee,
    'export'      => 'csv'
]);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zamówienia i Rezerwacje - Panel Administratora</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <?php require_once '../includes/admin_header.php'; ?>

    <main class="panel-container">
        <div class="panel-welcome">
            <div class="badge-role badge-admin">Moduł Zarządzania</div>
            <h1>Zarządzanie Zamówieniami (Wizytami)</h1>
            <p>Przeglądaj dane z widoku <code>v_reservations_details</code>, filtruj zamówienia, zmieniaj ich statusy oraz eksportuj zestawienia do pliku CSV.</p>
        </div>

        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
        <?php endif; ?>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h2>Filtrowanie zamówień</h2>
                <a href="admin_reservations.php?<?php echo htmlspecialchars($exportQuery); ?>" class="btn btn-secondary btn-sm">
                    📥 Eksportuj widoczną listę do CSV
                </a>
            </div>
            <div class="card-body">
                <form method="GET" action="admin_reservations.php" style="display:flex; gap:1rem; flex-wrap:wrap; align-items:flex-end;">
                    <div style="flex:1; min-width:180px;">
                        <label for="date">Data wizyty:</label>
                        <input type="date" id="date" name="date" class="form-control" value="<?php echo htmlspecialchars($filterDate); ?>">
                    </div>

                    <div style="flex:1; min-width:180px;">
                        <label for="status">Status zamówienia:</label>
                        <select id="status" name="status" class="form-control">
                            <option value="">-- Wszystkie statusy --</option>
                            <?php foreach ($allowedStatuses as $st): ?>
                                <option value="<?php echo htmlspecialchars($st); ?>" <?php echo ($filterStatus === $st) ? 'selected' : ''; ?>>
                                    <?php echo ucfirst(htmlspecialchars($st)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="flex:1; min-width:200px;">
                        <label for="employee_id">Specjalista:</label>
                        <select id="employee_id" name="employee_id" class="form-control">
                            <option value="0">-- Wszyscy pracownicy --</option>
                            <?php foreach ($employeesList as $emp): ?>
                                <option value="<?php echo (int)$emp['id']; ?>" <?php echo ($filterEmployee === (int)$emp['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($emp['name'] . ' ' . $emp['surname']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary">Filtruj</button>
                        <a href="admin_reservations.php" class="btn btn-outline">Resetuj</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header">
                <h2>Lista zamówień (<?php echo count($reservations); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Data i Godzina</th>
                                <th>Klient</th>
                                <th>Specjalista</th>
                                <th>Usługa i Koszt</th>
                                <th>Status</th>
                                <th>Zmiana statusu</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($reservations)): ?>
                                <tr>
                                    <td colspan="7" class="text-center">Brak zamówień spełniających podane kryteria.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($reservations as $res): ?>
                                    <tr>
                                        <td>#<?php echo (int)$res['id']; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($res['reservation_date']); ?></strong><br>
                                            <span class="text-muted"><?php echo htmlspecialchars(substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5)); ?></span>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($res['client_name'] . ' ' . $res['client_surname']); ?></strong><br>
                                            <span class="text-muted" style="font-size:0.82rem;">Tel: <?php echo htmlspecialchars($res['client_phone'] ?? '—'); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($res['emp_name'] . ' ' . $res['emp_surname']); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($res['service_name']); ?><br>
                                            <span class="text-muted" style="font-size:0.82rem;"><?php echo number_format((float)$res['final_price'], 2, ',', ' '); ?> zł</span>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo ($res['status'] === 'anulowana') ? 'status-blocked' : 'status-active'; ?>">
                                                <?php echo htmlspecialchars($res['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="admin_reservations.php" style="display:flex; gap:0.4rem; align-items:center;">
                                                <input type="hidden" name="reservation_id" value="<?php echo (int)$res['id']; ?>">
                                                <select name="status" class="form-control" style="padding:0.3rem 0.5rem; font-size:0.85rem; width:auto;">
                                                    <?php foreach ($allowedStatuses as $st): ?>
                                                        <option value="<?php echo htmlspecialchars($st); ?>" <?php echo ($res['status'] === $st) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($st); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="btn btn-primary btn-sm">Zapisz</button>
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
</body>
</html>
