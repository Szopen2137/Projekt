<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/mailer.php';

$error = '';
$success = '';
$resetLinkDemo = '';
$emailPreview = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Podaj poprawny adres e-mail przypisany do konta.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT id, name, surname, email, active FROM users WHERE email = :email LIMIT 1');
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if (!$user) {
                $error = 'Nie znaleziono konta z podanym adresem e-mail.';
            } elseif ((int)$user['active'] !== 1) {
                $error = 'To konto jest zablokowane. Skontaktuj się z administratorem.';
            } else {
                $token = bin2hex(random_bytes(24));
                $expiresAt = date('Y-m-d H:i:s', time() + 3600); // ważny 1 godzinę

                // Unieważnienie poprzednich nieużytych tokenów tego użytkownika
                $pdo->prepare('UPDATE password_resets SET used = 1 WHERE user_id = :uid AND used = 0')
                    ->execute(['uid' => (int)$user['id']]);

                $ins = $pdo->prepare('
                    INSERT INTO password_resets (user_id, token, expires_at, used)
                    VALUES (:uid, :token, :exp, 0)
                ');
                $ins->execute([
                    'uid'   => (int)$user['id'],
                    'token' => $token,
                    'exp'   => $expiresAt
                ]);

                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $baseDir = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
                $resetUrl = $scheme . '://' . $host . $baseDir . '/reset_password.php?token=' . urlencode($token);
                $resetLinkDemo = 'reset_password.php?token=' . urlencode($token);

                $mailBody = "Dzień dobry {$user['name']} {$user['surname']},\n\n"
                    . "Otrzymaliśmy prośbę o zresetowanie hasła do Twojego konta w serwisie FizjoMed.\n"
                    . "Aby ustawić nowe hasło, kliknij poniższy link (ważny przez 60 minut):\n"
                    . "$resetUrl\n\n"
                    . "Jeśli to nie Ty prosiłeś o zmianę hasła, zignoruj tę wiadomość.";

                sendAppEmail($pdo, $user['email'], 'Reset hasła w serwisie FizjoMed', $mailBody, 'password_reset');
                $emailPreview = consumeEmailPreview();

                $success = 'Instrukcja z linkiem do zresetowania hasła została wysłana na adres ' . $user['email'] . '.';
                $email = '';
            }
        } catch (\PDOException $e) {
            $error = 'Wystąpił błąd podczas generowania linku resetującego hasło.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Przypomnienie hasła - FizjoMed</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="card auth-card">
            <div class="auth-header">
                <span class="auth-icon">🔑</span>
                <h2>Resetowanie Hasła</h2>
                <p>Podaj swój adres e-mail, aby ustawić nowe hasło</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success">
                    <?php echo htmlspecialchars($success); ?>
                </div>

                <?php if ($emailPreview): ?>
                    <div class="detail-block mb-3" style="font-size:0.85rem;">
                        <h4>📧 Podgląd wysłanej wiadomości e-mail</h4>
                        <p><strong>Do:</strong> <?php echo htmlspecialchars($emailPreview['to']); ?></p>
                        <p><strong>Temat:</strong> <?php echo htmlspecialchars($emailPreview['subject']); ?></p>
                        <pre style="white-space:pre-wrap; font-family:inherit; margin:0.5rem 0; background:#fff; padding:0.65rem; border-radius:6px; border:1px solid #e2e8f0;"><?php echo htmlspecialchars($emailPreview['message']); ?></pre>
                        <?php if ($resetLinkDemo !== ''): ?>
                            <a href="<?php echo htmlspecialchars($resetLinkDemo); ?>" class="btn btn-primary btn-sm btn-block">
                                Otwórz link resetowania hasła &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (empty($success)): ?>
                <form method="POST" action="forgot_password.php">
                    <div class="form-group">
                        <label for="email">Adres e-mail konta *</label>
                        <input type="email" id="email" name="email" class="form-control"
                               value="<?php echo htmlspecialchars($email); ?>"
                               placeholder="np. pacjent@test.pl" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Wyślij link do resetu hasła</button>
                </form>
            <?php endif; ?>

            <div class="auth-footer">
                <p>Pamiętasz hasło? <a href="login.php">Wróć do logowania</a></p>
                <p class="mt-2"><a href="index.php" class="back-link">&larr; Strona główna</a></p>
            </div>
        </div>
    </div>

    <?php require_once '../includes/footer.php'; ?>
</body>
</html>
