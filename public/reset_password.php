<?php
session_start();
require_once '../includes/config.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$validReset = null;

if ($token === '') {
    $error = 'Brak tokenu resetowania hasła.';
} else {
    $stmt = $pdo->prepare('
        SELECT pr.id AS reset_id, pr.user_id, pr.expires_at, pr.used, u.email, u.name
        FROM password_resets pr
        JOIN users u ON pr.user_id = u.id
        WHERE pr.token = :token
        LIMIT 1
    ');
    $stmt->execute(['token' => $token]);
    $row = $stmt->fetch();

    if (!$row) {
        $error = 'Podany link resetowania hasła jest nieprawidłowy.';
    } elseif ((int)$row['used'] === 1) {
        $error = 'Ten link resetowania hasła został już wykorzystany.';
    } elseif (strtotime($row['expires_at']) < time()) {
        $error = 'Link resetowania hasła wygasł. Wygeneruj nowy link.';
    } else {
        $validReset = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validReset) {
    $password = $_POST['password'] ?? '';
    $passwordRepeat = $_POST['password_repeat'] ?? '';

    if (strlen($password) < 8) {
        $error = 'Nowe hasło musi mieć co najmniej 8 znaków.';
    } elseif ($password !== $passwordRepeat) {
        $error = 'Podane hasła nie są identyczne.';
    } else {
        try {
            $pdo->beginTransaction();

            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upUser = $pdo->prepare('UPDATE users SET password = :pass WHERE id = :uid');
            $upUser->execute([
                'pass' => $newHash,
                'uid'  => (int)$validReset['user_id']
            ]);

            $upToken = $pdo->prepare('UPDATE password_resets SET used = 1 WHERE id = :rid');
            $upToken->execute(['rid' => (int)$validReset['reset_id']]);

            $pdo->commit();

            header('Location: login.php?info=password_reset_ok');
            exit;
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Nie udało się zapisać nowego hasła. Spróbuj ponownie.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ustaw nowe hasło - FizjoMed</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="card auth-card">
            <div class="auth-header">
                <span class="auth-icon">🔒</span>
                <h2>Nowe Hasło</h2>
                <p><?php echo $validReset ? 'Konto: ' . htmlspecialchars($validReset['email']) : 'Weryfikacja linku'; ?></p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if ($validReset): ?>
                <form method="POST" action="reset_password.php">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                    <div class="form-group">
                        <label for="password">Nowe hasło * (min. 8 znaków)</label>
                        <input type="password" id="password" name="password" class="form-control" required minlength="8" autofocus placeholder="Wpisz nowe hasło">
                    </div>

                    <div class="form-group">
                        <label for="password_repeat">Powtórz nowe hasło *</label>
                        <input type="password" id="password_repeat" name="password_repeat" class="form-control" required minlength="8" placeholder="Powtórz nowe hasło">
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Zapisz nowe hasło</button>
                </form>
            <?php else: ?>
                <a href="forgot_password.php" class="btn btn-primary btn-block">Wygeneruj nowy link resetujący</a>
            <?php endif; ?>

            <div class="auth-footer">
                <p><a href="login.php">&larr; Powrót do logowania</a></p>
            </div>
        </div>
    </div>

    <?php require_once '../includes/footer.php'; ?>
</body>
</html>
