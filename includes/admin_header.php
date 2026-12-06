<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$backendRole = $_SESSION['role'] ?? '';
$isAdminRole = ($backendRole === 'admin');
?>
<header class="app-header">
    <div class="header-container">
        <a href="<?php echo $isAdminRole ? 'admin_panel.php' : 'employee_panel.php'; ?>" class="header-brand">
            <span class="brand-icon">⚕</span>
            <span>Fizjo<strong>Med</strong> – Zaplecze (<?php echo $isAdminRole ? 'Admin' : 'Pracownik'; ?>)</span>
        </a>
        <nav class="header-nav">
            <?php if ($isAdminRole): ?>
                <a href="admin_panel.php" class="btn <?php echo ($currentPage === 'admin_panel.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Dashboard</a>
                <a href="admin_users.php" class="btn <?php echo ($currentPage === 'admin_users.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Klienci i Konta</a>
                <a href="admin_categories.php" class="btn <?php echo ($currentPage === 'admin_categories.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Kategorie</a>
                <a href="admin_services.php" class="btn <?php echo ($currentPage === 'admin_services.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Usługi</a>
                <a href="admin_employees.php" class="btn <?php echo ($currentPage === 'admin_employees.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Pracownicy</a>
                <a href="admin_calendar.php" class="btn <?php echo ($currentPage === 'admin_calendar.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Kalendarz</a>
                <a href="admin_reservations.php" class="btn <?php echo ($currentPage === 'admin_reservations.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Zamówienia</a>
            <?php else: ?>
                <a href="employee_panel.php" class="btn <?php echo ($currentPage === 'employee_panel.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Moje Wizyty</a>
                <a href="admin_calendar.php" class="btn <?php echo ($currentPage === 'admin_calendar.php') ? 'btn-primary' : 'btn-outline'; ?> btn-sm">Mój Kalendarz</a>
                <a href="employee_panel.php#grafik" class="btn btn-outline btn-sm">Grafik i Profil</a>
            <?php endif; ?>
            <a href="index.php" class="btn btn-secondary btn-sm">Sklep / Oferta</a>
            <a href="logout.php" class="btn btn-danger btn-sm">Wyloguj (<?php echo htmlspecialchars($_SESSION['name'] ?? ''); ?>)</a>
        </nav>
    </div>
</header>
