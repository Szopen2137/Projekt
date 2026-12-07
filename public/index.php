<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/schedule_helper.php';

$isLoggedIn = isset($_SESSION['user_id']);
$userRole = $_SESSION['role'] ?? null;
$userName = $_SESSION['name'] ?? null;

$panelUrl = 'login.php';
if ($isLoggedIn) {
    if ($userRole === 'admin') {
        $panelUrl = 'admin_panel.php';
    } elseif ($userRole === 'employee') {
        $panelUrl = 'employee_panel.php';
    } else {
        $panelUrl = 'client_panel.php';
    }
}

$selectedCategory = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$availabilityFilter = trim($_GET['availability'] ?? 'all');
$selectedDate = trim($_GET['date'] ?? '');
$searchQuery = trim($_GET['q'] ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate) || $selectedDate < date('Y-m-d')) {
    $selectedDate = '';
}
if ($selectedDate !== '' && $availabilityFilter === 'all') {
    $availabilityFilter = 'date';
}

$categories = $pdo->query('SELECT id, name, description FROM service_categories ORDER BY name ASC')->fetchAll();

// Pobranie oferty z WIDOKU SQL v_services_offer
$sql = 'SELECT * FROM v_services_offer WHERE active = 1';
$params = [];

if ($selectedCategory > 0) {
    $sql .= ' AND category_id = :cat_id';
    $params['cat_id'] = $selectedCategory;
}

if ($availabilityFilter === 'available' || $availabilityFilter === 'date') {
    $sql .= ' AND specialists_count > 0';
}

if ($searchQuery !== '') {
    $sql .= ' AND (name LIKE :q1 OR description LIKE :q2 OR category_name LIKE :q3)';
    $like = '%' . $searchQuery . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
}

$sql .= ' ORDER BY category_name ASC, name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rawServices = $stmt->fetchAll();

$services = [];
$serviceSlotsCountOnDate = [];

foreach ($rawServices as $srv) {
    $srvId = (int)$srv['id'];
    if ($selectedDate !== '') {
        $freeSlots = countServiceAvailableSlotsOnDate($pdo, $srvId, (int)$srv['duration'], $selectedDate);
        $serviceSlotsCountOnDate[$srvId] = $freeSlots;
        if ($availabilityFilter === 'date' && $freeSlots <= 0) {
            continue;
        }
    }
    $services[] = $srv;
}

// Przygotowanie mini-kalendarza (najbliższe 14 dni do szybkiego wyboru daty oferty)
$calendarQuickDays = [];
$todayTs = strtotime(date('Y-m-d'));
$shortDays = [1 => 'Pon', 2 => 'Wt', 3 => 'Śr', 4 => 'Czw', 5 => 'Pt', 6 => 'Sob', 7 => 'Nd'];
for ($i = 0; $i < 14; $i++) {
    $ts = strtotime("+$i days", $todayTs);
    $dStr = date('Y-m-d', $ts);
    $iso = (int)date('N', $ts);
    $calendarQuickDays[] = [
        'date'    => $dStr,
        'weekday' => $shortDays[$iso] ?? '',
        'day_num' => date('d.m', $ts),
        'sunday'  => ($iso === 7)
    ];
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gabinet Fizjoterapii - FizjoMed</title>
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
                <a href="#oferta" class="btn btn-outline btn-sm">Oferta i Kalendarz</a>
                <?php if ($isLoggedIn): ?>
                    <span class="user-greeting">Witaj, <strong><?php echo htmlspecialchars($userName); ?></strong>!</span>
                    <a href="<?php echo htmlspecialchars($panelUrl); ?>" class="btn btn-primary btn-sm">
                        <?php echo ($userRole === 'client') ? 'Panel Klienta' : 'Panel Zaplecza'; ?>
                    </a>
                    <a href="logout.php" class="btn btn-danger btn-sm">Wyloguj</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline btn-sm">Logowanie</a>
                    <a href="register.php" class="btn btn-primary btn-sm">Rejestracja</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="panel-container">
        <div class="hero-banner">
            <h1>Profesjonalna Rehabilitacja i Fizjoterapia</h1>
            <p>Filtruj zabiegi według kategorii i dostępności, wybierz dogodny dzień z kalendarza i zarezerwuj wizytę online. Stali klienci (od 3 wizyt) otrzymują automatycznie <strong>10% rabatu</strong>!</p>
            <div class="hero-buttons">
                <?php if ($isLoggedIn && $userRole === 'client'): ?>
                    <a href="client_panel.php#rezerwacja" class="btn btn-primary">Umów nową wizytę &rarr;</a>
                    <a href="client_panel.php#moje-wizyty" class="btn btn-outline">Moje zamówienia i historia</a>
                <?php elseif ($isLoggedIn): ?>
                    <a href="<?php echo htmlspecialchars($panelUrl); ?>" class="btn btn-primary">Przejdź do zaplecza &rarr;</a>
                <?php else: ?>
                    <a href="register.php" class="btn btn-primary">Załóż konto klienta</a>
                    <a href="login.php" class="btn btn-outline">Zaloguj się, aby zamówić</a>
                <?php endif; ?>
            </div>
        </div>

        <section id="oferta" class="mt-4">
            <div class="panel-welcome">
                <h2>Katalog Usług – Filtrowanie i Wybór z Kalendarza</h2>
                <p>Filtruj usługi wg kategorii, statusu dostępności lub wybierz dzień z kalendarza, aby sprawdzić wolne terminy.</p>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <div class="category-pills">
                        <a href="index.php?availability=<?php echo urlencode($availabilityFilter); ?>&date=<?php echo urlencode($selectedDate); ?>#oferta"
                           class="category-pill <?php echo ($selectedCategory === 0) ? 'active' : ''; ?>">
                            Wszystkie kategorie
                        </a>
                        <?php foreach ($categories as $cat): ?>
                            <a href="index.php?category_id=<?php echo (int)$cat['id']; ?>&availability=<?php echo urlencode($availabilityFilter); ?>&date=<?php echo urlencode($selectedDate); ?>#oferta"
                               class="category-pill <?php echo ($selectedCategory === (int)$cat['id']) ? 'active' : ''; ?>">
                                <?php echo htmlspecialchars($cat['name']); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <form method="GET" action="index.php#oferta" id="offer-filter-form">
                        <?php if ($selectedCategory > 0): ?>
                            <input type="hidden" name="category_id" value="<?php echo (int)$selectedCategory; ?>">
                        <?php endif; ?>

                        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:0.75rem; align-items:end;">
                            <div>
                                <label for="q">Szukaj usługi:</label>
                                <input type="text" id="q" name="q" class="form-control"
                                       placeholder="Nazwa lub opis zabiegu..."
                                       value="<?php echo htmlspecialchars($searchQuery); ?>">
                            </div>

                            <div>
                                <label for="availability">Dostępność usługi:</label>
                                <select id="availability" name="availability" class="form-control">
                                    <option value="all" <?php echo ($availabilityFilter === 'all') ? 'selected' : ''; ?>>Wszystkie w ofercie</option>
                                    <option value="available" <?php echo ($availabilityFilter === 'available') ? 'selected' : ''; ?>>Tylko dostępne (ze specjalistą)</option>
                                    <option value="date" <?php echo ($availabilityFilter === 'date') ? 'selected' : ''; ?>>Wolne terminy w wybranym dniu</option>
                                </select>
                            </div>

                            <div>
                                <label for="offer-date">Wybierz dzień z kalendarza:</label>
                                <input type="date" id="offer-date" name="date" class="form-control"
                                       min="<?php echo date('Y-m-d'); ?>"
                                       value="<?php echo htmlspecialchars($selectedDate); ?>">
                            </div>

                            <div style="display:flex; gap:0.5rem;">
                                <button type="submit" class="btn btn-primary" style="flex:1;">Filtruj usługi</button>
                                <?php if ($selectedCategory > 0 || $searchQuery !== '' || $availabilityFilter !== 'all' || $selectedDate !== ''): ?>
                                    <a href="index.php#oferta" class="btn btn-outline">Resetuj</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>

                    <div style="margin-top:1rem; padding-top:0.85rem; border-top:1px solid var(--border-color);">
                        <div style="font-size:0.83rem; font-weight:600; color:var(--text-muted); margin-bottom:0.5rem;">
                            📅 Szybki wybór dnia z kalendarza (kliknij dzień, aby pokazać dostępne w tym dniu usługi):
                        </div>
                        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(68px, 1fr)); gap:0.4rem;">
                            <?php foreach ($calendarQuickDays as $cd): ?>
                                <?php
                                $isSelectedDay = ($selectedDate === $cd['date']);
                                $dayUrl = 'index.php?availability=date&date=' . urlencode($cd['date'])
                                    . ($selectedCategory > 0 ? '&category_id=' . (int)$selectedCategory : '')
                                    . ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '')
                                    . '#oferta';
                                ?>
                                <a href="<?php echo htmlspecialchars($dayUrl); ?>"
                                   class="cal-day <?php echo $cd['sunday'] ? 'cal-day-off' : 'cal-day-available'; ?> <?php echo $isSelectedDay ? 'cal-day-selected' : ''; ?>"
                                   style="text-decoration:none; min-height:48px;">
                                    <span style="font-size:0.7rem; font-weight:600;"><?php echo htmlspecialchars($cd['weekday']); ?></span>
                                    <span class="cal-day-num"><?php echo htmlspecialchars($cd['day_num']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($selectedDate !== ''): ?>
                <div class="alert alert-info mb-3">
                    Wyświetlamy dostępność usług na wybrany dzień z kalendarza: <strong><?php echo htmlspecialchars($selectedDate); ?></strong>.
                </div>
            <?php endif; ?>

            <?php if (empty($services)): ?>
                <div class="card">
                    <div class="card-body text-center">
                        <p class="text-muted">Brak usług spełniających wybrane kryteria filtrowania (kategoria / dostępność / wybrana data).</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="offer-grid">
                    <?php foreach ($services as $srv): ?>
                        <?php
                        $srvId = (int)$srv['id'];
                        $isAvailable = ((int)$srv['specialists_count'] > 0);
                        $slotsOnSelectedDate = $serviceSlotsCountOnDate[$srvId] ?? null;
                        $bookingParams = 'service_id=' . $srvId . ($selectedDate !== '' ? '&date=' . urlencode($selectedDate) : '');
                        ?>
                        <div class="offer-card">
                            <div>
                                <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.4rem;">
                                    <span class="offer-category"><?php echo htmlspecialchars($srv['category_name']); ?></span>
                                    <?php if ($selectedDate !== '' && $slotsOnSelectedDate !== null): ?>
                                        <span class="status-badge <?php echo ($slotsOnSelectedDate > 0) ? 'status-active' : 'status-oczekujaca'; ?>">
                                            <?php echo ($slotsOnSelectedDate > 0) ? "Wolne terminy: $slotsOnSelectedDate" : 'Brak wolnych godzin'; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="status-badge <?php echo $isAvailable ? 'status-active' : 'status-oczekujaca'; ?>">
                                            <?php echo $isAvailable ? 'Dostępna' : 'Chwilowo niedostępna'; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <h3 class="offer-title"><?php echo htmlspecialchars($srv['name']); ?></h3>
                                <p class="offer-desc">
                                    <?php echo !empty($srv['description']) ? htmlspecialchars($srv['description']) : 'Profesjonalny zabieg fizjoterapeutyczny wykonywany w gabinecie.'; ?>
                                </p>
                            </div>

                            <div>
                                <div class="offer-meta">
                                    <span>⏱ Czas trwania: <strong><?php echo (int)$srv['duration']; ?> min</strong></span>
                                    <span class="offer-price"><?php echo number_format((float)$srv['price'], 2, ',', ' '); ?> zł</span>
                                </div>

                                <div class="offer-specialists">
                                    <?php if ($isAvailable): ?>
                                        👨‍⚕️ <strong>Specjaliści:</strong> <?php echo htmlspecialchars($srv['specialists_list']); ?>
                                    <?php else: ?>
                                        ⚠️ Chwilowo brak przypisanego fizjoterapeuty
                                    <?php endif; ?>
                                </div>

                                <?php if ($isLoggedIn && $userRole === 'client'): ?>
                                    <?php if ($isAvailable && ($slotsOnSelectedDate === null || $slotsOnSelectedDate > 0)): ?>
                                        <a href="client_panel.php?<?php echo htmlspecialchars($bookingParams); ?>#rezerwacja" class="btn btn-primary btn-block">
                                            <?php echo ($selectedDate !== '') ? 'Zarezerwuj na ' . htmlspecialchars($selectedDate) . ' &rarr;' : 'Wybierz z kalendarza i zamów &rarr;'; ?>
                                        </a>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-secondary btn-block" disabled>Brak wolnych terminów</button>
                                    <?php endif; ?>
                                <?php elseif (!$isLoggedIn): ?>
                                    <a href="login.php?info=login_required" class="btn btn-outline btn-block">
                                        🔒 Zaloguj / zarejestruj się, aby zamówić
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo htmlspecialchars($panelUrl); ?>" class="btn btn-outline btn-block">
                                        Przejdź do swojego panelu
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once '../includes/footer.php'; ?>
</body>
</html>
