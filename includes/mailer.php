<?php
/**
 * Obsługa powiadomień e-mail (potwierdzenie rejestracji, reset hasła, potwierdzenie zamówienia).
 * Zapisuje każdą wiadomość w tabeli email_logs oraz próbuje wysłać ją funkcją mail(),
 * dzięki czemu działa niezawodnie zarówno na serwerze produkcyjnym, jak i lokalnie w XAMPP.
 */
function sendAppEmail(PDO $pdo, string $recipientEmail, string $subject, string $message, string $type = 'info'): bool
{
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/plain; charset=UTF-8\r\n";
    $headers .= "From: Gabinet FizjoMed <powiadomienia@fizjomed.pl>\r\n";

    if (function_exists('mail')) {
        @mail($recipientEmail, '=?UTF-8?B?' . base64_encode($subject) . '?=', $message, $headers);
    }

    try {
        $stmt = $pdo->prepare('
            INSERT INTO email_logs (recipient_email, subject, message, email_type)
            VALUES (:email, :subject, :message, :type)
        ');
        $stmt->execute([
            'email'   => $recipientEmail,
            'subject' => $subject,
            'message' => $message,
            'type'    => $type
        ]);
    } catch (\PDOException $e) {
        // Ignoruj błąd zapisu logu, jeśli tabela jeszcze nie istnieje
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_email_preview'] = [
            'to'      => $recipientEmail,
            'subject' => $subject,
            'message' => $message,
            'type'    => $type
        ];
    }

    return true;
}

function consumeEmailPreview(): ?array
{
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['last_email_preview'])) {
        $preview = $_SESSION['last_email_preview'];
        unset($_SESSION['last_email_preview']);
        return $preview;
    }
    return null;
}
