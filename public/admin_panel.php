<?php
require_once '../includes/admin_auth.php';
require_once '../includes/config.php';

$stats = [
    'clients_count'            => 0,
    'employees_count'          => 0,
    'services_count'           => 0,
    'reservations_count'       => 0,
    'today_reservations_count' => 0,
    'total_revenue'            => 0.00
];
$usersList = [];
$recentLogs = [];
$recentEmails = [];

try {
    // Pobranie statystyk z WIDOKU SQL v_dashboard_stats
    $row = $pdo->query('SELECT * FROM v_dashboard_stats LIMIT 1')->fetch();
    if ($row) {
        $stats = $row;
    }

    $usersStmt = $pdo->query('SELECT id, name, surname, email, phone, role, active, created_at FROM users ORDER BY id DESC LIMIT 8');
    $usersList = $usersStmt->fetchAll();

    // Ostatnie wpisy z tabeli reservation_logs (generowane automatycznie przez WYZWALACZE SQL)
    $logsStmt = $pdo->query('
        SELECT rl.*, r.reservation_date, u.name, u.surname
        FROM reservation_logs rl
        JOIN reservations r ON rl.reservation_id = r.id
        JOIN users u ON r.user_id = u.id
        ORDER BY rl.id DESC
        LIMIT 6
    ');
    $recentLogs = $logsStmt->fetchAll();

    $emailsStmt = $pdo->query('SELECT * FROM email_logs ORDER BY id DESC LIMIT 5');
    $recentEmails = $emailsStmt->fetchAll();
} catch (\PDOException $e) {
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Administratora - FizjoMed</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <?php require_once '../includes/admin_header.php'; ?>

    <main class="panel-container">
        <div class="panel-welcome">
            <div class="badge-role badge-admin">Uprawnienia: Administrator</div>
            <h1>Panel Zarządzania Zapleczem (Dashboard)</h1>
            <p>Podsumowanie danych z widoku SQL <code>v_dashboard_stats</code>, dziennik wyzwalaczy oraz szybki dostęp do zarządzania klientami, kategoriami, usługami, kalendarzem, zamówieniami i pracownikami.</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo (int)$stats['clients_count']; ?></div>
                <div class="stat-title">Zarejestrowani Klienci</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo (int)$stats['employees_count']; ?></div>
                <div class="stat-title">Aktywni Pracownicy</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo (int)$stats['services_count']; ?></div>
                <div class="stat-title">Aktywne Usługi</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo (int)$stats['reservations_count']; ?></div>
                <div class="stat-title">Wszystkie Zamówienia</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo (int)$stats['today_reservations_count']; ?></div>
                <div class="stat-title">Wizyty na dzisiaj</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo number_format((float)$stats['total_revenue'], 2, ',', ' '); ?> zł</div>
                <div class="stat-title">Przychód (potw. / zrealizowane)</div>
            </div>
        </div>

        <div class="panel-grid mt-4">
            <div class="card">
                <div class="card-header">
                    <h2>Dziennik Wyzwalaczy SQL (<code>reservation_logs</code>)</h2>
                </div>
                <div class="card-body">
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Wizyta</th>
                                    <th>Klient</th>
                                    <th>Zmiana statusu</th>
                                    <th>Czas zdarzenia</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentLogs)): ?>
                                    <tr><td colspan="4" class="text-center text-muted">Brak wpisów w dzienniku wyzwalaczy.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($recentLogs as $lg): ?>
                                        <tr>
                                            <td>#<?php echo (int)$lg['reservation_id']; ?></td>
                                            <td><?php echo htmlspecialchars($lg['name'] . ' ' . $lg['surname']); ?></td>
                                            <td>
                                                <?php if ($lg['old_status']): ?>
                                                    <span class="text-muted"><?php echo htmlspecialchars($lg['old_status']); ?> &rarr;</span>
                                                <?php endif; ?>
                                                <strong><?php echo htmlspecialchars($lg['new_status']); ?></strong>
                                            </td>
                                            <td style="font-size:0.8rem;"><?php echo htmlspecialchars($lg['changed_at']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Ostatnie Powiadomienia E-mail (<code>email_logs</code>)</h2>
                </div>
                <div class="card-body">
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Odbiorca</th>
                                    <th>Temat wiadomości</th>
                                    <th>Typ</th>
                                    <th>Wysłano</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentEmails)): ?>
                                    <tr><td colspan="4" class="text-center text-muted">Brak wysłanych wiadomości e-mail.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($recentEmails as $em): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($em['recipient_email']); ?></td>
                                            <td><?php echo htmlspecialchars($em['subject']); ?></td>
                                            <td><span class="status-badge status-active"><?php echo htmlspecialchars($em['email_type']); ?></span></td>
                                            <td style="font-size:0.8rem;"><?php echo htmlspecialchars($em['sent_at']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header">
                <h2>Ostatnio zarejestrowani użytkownicy</h2>
                <a href="admin_users.php" class="btn btn-outline btn-sm">Zarządzaj klientami i kontami &rarr;</a>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Imię i Nazwisko</th>
                                <th>Adres e-mail</th>
                                <th>Telefon</th>
                                <th>Rola</th>
                                <th>Status</th>
                                <th>Data rejestracji</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($usersList)): ?>
                                <tr>
                                    <td colspan="7" class="text-center">Brak rekordów.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($usersList as $u): ?>
                                    <tr>
                                        <td>#<?php echo (int)$u['id']; ?></td>
                                        <td><strong><?php echo htmlspecialchars($u['name'] . ' ' . $u['surname']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($u['email']); ?></td>
                                        <td><?php echo htmlspecialchars($u['phone'] ?? '—'); ?></td>
                                        <td>
                                            <span class="role-pill role-<?php echo htmlspecialchars($u['role']); ?>">
                                                <?php echo htmlspecialchars($u['role']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo ((int)$u['active'] === 1) ? 'status-active' : 'status-blocked'; ?>">
                                                <?php echo ((int)$u['active'] === 1) ? 'Aktywne' : 'Zablokowane'; ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($u['created_at']); ?></td>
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
