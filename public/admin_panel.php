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
$recentEmails = [];

$emailTypeLabels = [
    'registration'   => 'Rejestracja',
    'reservation'    => 'Rezerwacja',
    'password_reset' => 'Reset hasła',
    'status_change'  => 'Zmiana statusu',
    'cancellation'   => 'Anulowanie',
    'info'           => 'Powiadomienie'
];

$roleLabels = [
    'admin'    => 'Administrator',
    'employee' => 'Pracownik',
    'client'   => 'Klient'
];

try {
    $row = $pdo->query('SELECT * FROM v_dashboard_stats LIMIT 1')->fetch();
    if ($row) {
        $stats = $row;
    }

    $usersStmt = $pdo->query('SELECT id, name, surname, email, phone, role, active, created_at FROM users ORDER BY id DESC LIMIT 8');
    $usersList = $usersStmt->fetchAll();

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
            <h1>Panel Zarządzania Zapleczem</h1>
            <p>Podsumowanie najważniejszych statystyk gabinetu, ostatnie powiadomienia oraz szybki dostęp do zarządzania klientami, kategoriami, usługami, kalendarzem, zamówieniami i pracownikami.</p>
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

        <div class="card mt-4">
            <div class="card-header">
                <h2>Ostatnie Powiadomienia E-mail</h2>
            </div>
            <div class="card-body">
                <div class="table-container table-container-no-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Odbiorca</th>
                                <th>Temat wiadomości</th>
                                <th>Rodzaj</th>
                                <th>Data wysłania</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentEmails)): ?>
                                <tr><td colspan="4" class="text-center text-muted">Brak wysłanych wiadomości e-mail.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentEmails as $em): ?>
                                    <?php
                                    $rawType = (string)($em['email_type'] ?? '');
                                    $plType = $emailTypeLabels[$rawType] ?? 'Powiadomienie';
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($em['recipient_email']); ?></td>
                                        <td><?php echo htmlspecialchars($em['subject']); ?></td>
                                        <td><span class="status-badge status-active"><?php echo htmlspecialchars($plType); ?></span></td>
                                        <td style="white-space:nowrap; font-size:0.85rem;"><?php echo htmlspecialchars($em['sent_at']); ?></td>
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
                                                <?php echo htmlspecialchars($roleLabels[$u['role']] ?? $u['role']); ?>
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

    <?php require_once '../includes/footer.php'; ?>
</body>
</html>
