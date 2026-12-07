<?php
require_once '../includes/admin_auth.php';
require_once '../includes/config.php';

$successMsg = '';
$errorMsg = '';

$editUser = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $eStmt = $pdo->prepare('SELECT id, name, surname, email, phone, role, active FROM users WHERE id = :id');
    $eStmt->execute(['id' => $editId]);
    $editUser = $eStmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $targetUserId = (int)($_POST['user_id'] ?? 0);

    if ($action === 'add_user') {
        $name = trim($_POST['name'] ?? '');
        $surname = trim($_POST['surname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? 'client';
        $password = $_POST['password'] ?? '';

        if (empty($name) || empty($surname) || empty($email) || strlen($password) < 8) {
            $errorMsg = 'Wypełnij imię, nazwisko, poprawny e-mail oraz hasło (min. 8 znaków).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMsg = 'Podano niepoprawny adres e-mail.';
        } elseif (!in_array($role, ['client', 'employee', 'admin'], true)) {
            $errorMsg = 'Nieprawidłowa rola konta.';
        } else {
            try {
                $pdo->beginTransaction();
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $pdo->prepare('
                    INSERT INTO users (name, surname, email, phone, password, role, active)
                    VALUES (:name, :surname, :email, :phone, :pass, :role, 1)
                ');
                $ins->execute([
                    'name'    => $name,
                    'surname' => $surname,
                    'email'   => $email,
                    'phone'   => $phone ?: null,
                    'pass'    => $hash,
                    'role'    => $role
                ]);
                $newUid = (int)$pdo->lastInsertId();

                if ($role === 'employee') {
                    $pdo->prepare('INSERT INTO employees (user_id, description, active) VALUES (:uid, :d, 1)')
                        ->execute(['uid' => $newUid, 'd' => 'Specjalista fizjoterapii']);
                }
                $pdo->commit();
                $successMsg = 'Utworzono nowe konto użytkownika (' . $email . ').';
            } catch (\PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errorMsg = 'Nie udało się dodać konta (sprawdź, czy e-mail nie jest już zajęty).';
            }
        }
    } elseif ($action === 'edit_user') {
        $name = trim($_POST['name'] ?? '');
        $surname = trim($_POST['surname'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if ($targetUserId <= 0 || empty($name) || empty($surname)) {
            $errorMsg = 'Imię i nazwisko użytkownika są wymagane.';
        } else {
            try {
                $up = $pdo->prepare('UPDATE users SET name = :name, surname = :surname, phone = :phone WHERE id = :id');
                $up->execute([
                    'name'    => $name,
                    'surname' => $surname,
                    'phone'   => $phone ?: null,
                    'id'      => $targetUserId
                ]);
                $successMsg = 'Dane klienta/użytkownika #' . $targetUserId . ' zostały zapisane.';
                $editUser = null;
            } catch (\PDOException $e) {
                $errorMsg = 'Nie udało się zapisać zmian danych użytkownika.';
            }
        }
    } elseif ($targetUserId === (int)$_SESSION['user_id']) {
        $errorMsg = 'Nie możesz zablokować ani zmienić roli własnego konta administratora.';
    } elseif ($action === 'toggle_active') {
        try {
            $stmt = $pdo->prepare('UPDATE users SET active = NOT active WHERE id = :id');
            $stmt->execute(['id' => $targetUserId]);
            $successMsg = 'Status aktywności konta użytkownika został zmieniony.';
        } catch (\PDOException $e) {
            $errorMsg = 'Wystąpił błąd podczas zmiany statusu konta.';
        }
    } elseif ($action === 'change_role') {
        $newRole = $_POST['role'] ?? 'client';
        $roleNamesPl = [
            'client'   => 'Klient',
            'employee' => 'Pracownik',
            'admin'    => 'Administrator'
        ];
        if (in_array($newRole, ['client', 'employee', 'admin'], true)) {
            try {
                $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                $stmt->execute(['role' => $newRole, 'id' => $targetUserId]);
                $successMsg = 'Rola użytkownika #' . $targetUserId . ' została zmieniona na: ' . ($roleNamesPl[$newRole] ?? $newRole) . '.';
            } catch (\PDOException $e) {
                $errorMsg = 'Nie udało się zmienić roli użytkownika.';
            }
        }
    }
}

$search = trim($_GET['search'] ?? '');
$roleFilter = trim($_GET['role'] ?? '');

$sql = 'SELECT id, name, surname, email, phone, role, active, created_at FROM users WHERE 1=1';
$params = [];

if ($roleFilter !== '' && in_array($roleFilter, ['client', 'employee', 'admin'], true)) {
    $sql .= ' AND role = :role';
    $params['role'] = $roleFilter;
}
if ($search !== '') {
    $sql .= ' AND (name LIKE :q1 OR surname LIKE :q2 OR email LIKE :q3)';
    $like = '%' . $search . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
}
$sql .= ' ORDER BY id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Klienci i Użytkownicy - Panel Administratora</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <?php require_once '../includes/admin_header.php'; ?>

    <main class="panel-container">
        <div class="panel-welcome">
            <div class="badge-role badge-admin">Moduł Zarządzania</div>
            <h1>Zarządzanie Klientami i Pracownikami</h1>
            <p>Edytuj dane klientów, dodawaj nowe konta, zmieniaj uprawnienia (role) oraz blokuj lub odblokowuj dostęp.</p>
        </div>

        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($errorMsg); ?></div>
        <?php endif; ?>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($successMsg); ?></div>
        <?php endif; ?>

        <div class="panel-grid mb-3">
            <div class="card">
                <div class="card-header">
                    <h2><?php echo $editUser ? 'Edytuj dane użytkownika #' . (int)$editUser['id'] : 'Dodaj nowego klienta / pracownika'; ?></h2>
                </div>
                <div class="card-body">
                    <?php if ($editUser): ?>
                        <form method="POST" action="admin_users.php">
                            <input type="hidden" name="action" value="edit_user">
                            <input type="hidden" name="user_id" value="<?php echo (int)$editUser['id']; ?>">

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Imię *</label>
                                    <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($editUser['name']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Nazwisko *</label>
                                    <input type="text" name="surname" class="form-control" value="<?php echo htmlspecialchars($editUser['surname']); ?>" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>E-mail (login)</label>
                                    <input type="email" class="form-control" value="<?php echo htmlspecialchars($editUser['email']); ?>" disabled>
                                </div>
                                <div class="form-group">
                                    <label>Telefon</label>
                                    <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($editUser['phone'] ?? ''); ?>">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm">Zapisz zmiany</button>
                            <a href="admin_users.php" class="btn btn-outline btn-sm">Anuluj</a>
                        </form>
                    <?php else: ?>
                        <form method="POST" action="admin_users.php">
                            <input type="hidden" name="action" value="add_user">

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Imię *</label>
                                    <input type="text" name="name" class="form-control" required placeholder="np. Tomasz">
                                </div>
                                <div class="form-group">
                                    <label>Nazwisko *</label>
                                    <input type="text" name="surname" class="form-control" required placeholder="np. Kamiński">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Adres e-mail *</label>
                                    <input type="email" name="email" class="form-control" required placeholder="np. tomasz@test.pl">
                                </div>
                                <div class="form-group">
                                    <label>Telefon</label>
                                    <input type="tel" name="phone" class="form-control" placeholder="np. 600 100 200">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Rola w systemie *</label>
                                    <select name="role" class="form-control">
                                        <option value="client">Klient</option>
                                        <option value="employee">Pracownik</option>
                                        <option value="admin">Administrator</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Hasło początkowe * (min. 8 znaków)</label>
                                    <input type="password" name="password" class="form-control" required minlength="8" placeholder="Min. 8 znaków">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm">Utwórz konto</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Wyszukiwanie i filtrowanie kont</h2>
                </div>
                <div class="card-body">
                    <form method="GET" action="admin_users.php">
                        <div class="form-group">
                            <label for="search">Szukaj (imię, nazwisko lub e-mail):</label>
                            <input type="text" id="search" name="search" class="form-control"
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   placeholder="Wpisz frazę...">
                        </div>

                        <div class="form-group">
                            <label for="role">Filtruj wg roli:</label>
                            <select id="role" name="role" class="form-control">
                                <option value="">-- Wszyscy użytkownicy --</option>
                                <option value="client" <?php echo ($roleFilter === 'client') ? 'selected' : ''; ?>>Klienci</option>
                                <option value="employee" <?php echo ($roleFilter === 'employee') ? 'selected' : ''; ?>>Pracownicy</option>
                                <option value="admin" <?php echo ($roleFilter === 'admin') ? 'selected' : ''; ?>>Administratorzy</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm">Filtruj listę</button>
                        <?php if ($search !== '' || $roleFilter !== ''): ?>
                            <a href="admin_users.php" class="btn btn-outline btn-sm">Wyczyść</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header">
                <h2>Lista kont w bazie (<?php echo count($users); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Imię i Nazwisko</th>
                                <th>E-mail i Telefon</th>
                                <th>Uprawnienia (Rola)</th>
                                <th>Status</th>
                                <th>Akcje zarządzania</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="6" class="text-center">Nie znaleziono użytkowników spełniających kryteria.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <td>#<?php echo (int)$u['id']; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($u['name'] . ' ' . $u['surname']); ?></strong><br>
                                            <span class="text-muted" style="font-size:0.78rem;">Od: <?php echo htmlspecialchars($u['created_at']); ?></span>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($u['email']); ?><br>
                                            <span class="text-muted" style="font-size:0.82rem;">Tel: <?php echo htmlspecialchars($u['phone'] ?? '—'); ?></span>
                                        </td>
                                        <td>
                                            <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                                <form method="POST" action="admin_users.php" style="display:flex; gap:0.35rem; align-items:center;">
                                                    <input type="hidden" name="action" value="change_role">
                                                    <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                                    <select name="role" class="form-control" style="width:auto; padding:0.25rem 0.45rem; font-size:0.82rem;">
                                                        <option value="client" <?php echo ($u['role'] === 'client') ? 'selected' : ''; ?>>Klient</option>
                                                        <option value="employee" <?php echo ($u['role'] === 'employee') ? 'selected' : ''; ?>>Pracownik</option>
                                                        <option value="admin" <?php echo ($u['role'] === 'admin') ? 'selected' : ''; ?>>Administrator</option>
                                                    </select>
                                                    <button type="submit" class="btn btn-outline btn-sm">Zmień</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="role-pill role-admin">Administrator (Ty)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo ((int)$u['active'] === 1) ? 'status-active' : 'status-blocked'; ?>">
                                                <?php echo ((int)$u['active'] === 1) ? 'Aktywne' : 'Zablokowane'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="admin_users.php?edit=<?php echo (int)$u['id']; ?>" class="btn btn-outline btn-sm">Edytuj dane</a>
                                                <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                                    <form method="POST" action="admin_users.php" style="display:inline;">
                                                        <input type="hidden" name="action" value="toggle_active">
                                                        <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                                        <button type="submit" class="btn <?php echo ((int)$u['active'] === 1) ? 'btn-danger' : 'btn-primary'; ?> btn-sm">
                                                            <?php echo ((int)$u['active'] === 1) ? 'Zablokuj' : 'Odblokuj'; ?>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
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
