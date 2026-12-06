<?php
/**
 * Obsługa wysyłki prawdziwych wiadomości e-mail na domenie (SMTP TLS/SSL lub natywne mail() z domeną serwera)
 * oraz tryb podglądu pomocniczego podczas pracy lokalnej na localhost (XAMPP).
 */

function isLocalhostEnvironment(): bool
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    $host = preg_replace('/:\d+$/', '', $host);
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function resolveSenderEmail(): string
{
    global $mailFrom, $smtpUser;

    if (!empty($mailFrom) && filter_var($mailFrom, FILTER_VALIDATE_EMAIL)) {
        return $mailFrom;
    }
    if (!empty($smtpUser) && filter_var($smtpUser, FILTER_VALIDATE_EMAIL)) {
        return $smtpUser;
    }

    $domain = strtolower($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
    $domain = preg_replace('/:\d+$/', '', $domain);
    $domain = preg_replace('/^www\./', '', $domain);

    if ($domain !== '' && strpos($domain, '.') !== false && !filter_var($domain, FILTER_VALIDATE_IP)) {
        return 'no-reply@' . $domain;
    }

    return 'no-reply@fizjomed.pl';
}

function smtpReadResponse($socket): string
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function smtpCommand($socket, string $command, array $expectedCodes): bool
{
    fwrite($socket, $command . "\r\n");
    $resp = smtpReadResponse($socket);
    $code = (int)substr($resp, 0, 3);
    return in_array($code, $expectedCodes, true);
}

function sendViaSmtp(
    string $host,
    int $port,
    string $username,
    string $password,
    string $fromEmail,
    string $toEmail,
    string $encodedSubject,
    string $headers,
    string $body
): bool {
    $transport = ($port === 465) ? 'ssl://' . $host : 'tcp://' . $host;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false
        ]
    ]);

    $socket = @stream_socket_client($transport . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        return false;
    }

    stream_set_timeout($socket, 10);
    $greeting = smtpReadResponse($socket);
    if ((int)substr($greeting, 0, 3) !== 220) {
        fclose($socket);
        return false;
    }

    $heloDomain = preg_replace('/^.*@/', '', $fromEmail) ?: 'localhost';
    if (!smtpCommand($socket, 'EHLO ' . $heloDomain, [250])) {
        fclose($socket);
        return false;
    }

    if ($port === 587) {
        if (!smtpCommand($socket, 'STARTTLS', [220])) {
            fclose($socket);
            return false;
        }
        if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($socket);
            return false;
        }
        if (!smtpCommand($socket, 'EHLO ' . $heloDomain, [250])) {
            fclose($socket);
            return false;
        }
    }

    if ($username !== '') {
        if (!smtpCommand($socket, 'AUTH LOGIN', [334])) {
            fclose($socket);
            return false;
        }
        if (!smtpCommand($socket, base64_encode($username), [334])) {
            fclose($socket);
            return false;
        }
        if (!smtpCommand($socket, base64_encode($password), [235])) {
            fclose($socket);
            return false;
        }
    }

    if (!smtpCommand($socket, 'MAIL FROM:<' . $fromEmail . '>', [250])) {
        fclose($socket);
        return false;
    }
    if (!smtpCommand($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251])) {
        fclose($socket);
        return false;
    }
    if (!smtpCommand($socket, 'DATA', [354])) {
        fclose($socket);
        return false;
    }

    $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
    $normalizedBody = str_replace("\n.", "\n..", $normalizedBody);
    $normalizedBody = str_replace("\n", "\r\n", $normalizedBody);

    $fullData = 'To: <' . $toEmail . ">\r\n"
        . 'Subject: ' . $encodedSubject . "\r\n"
        . $headers . "\r\n"
        . $normalizedBody . "\r\n.";

    $ok = smtpCommand($socket, $fullData, [250]);
    @smtpCommand($socket, 'QUIT', [221]);
    fclose($socket);

    return $ok;
}

function sendAppEmail(PDO $pdo, string $recipientEmail, string $subject, string $message, string $type = 'info'): bool
{
    global $smtpHost, $smtpPort, $smtpUser, $smtpPass;

    $fromEmail = resolveSenderEmail();
    $fromName = '=?UTF-8?B?' . base64_encode('Gabinet FizjoMed') . '?=';
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $domainPart = preg_replace('/^.*@/', '', $fromEmail) ?: 'localhost';

    $headers = "Date: " . date('r') . "\r\n";
    $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
    $headers .= "Reply-To: {$fromEmail}\r\n";
    $headers .= "Message-ID: <" . bin2hex(random_bytes(12)) . "@{$domainPart}>\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $headers .= "Content-Transfer-Encoding: 8bit\r\n";

    $sentRealMail = false;

    // 1. Wysyłka przez skonfigurowane SMTP (np. skrzynka na domenie lub Gmail SMTP)
    if (!empty($smtpHost)) {
        $sentRealMail = sendViaSmtp(
            (string)$smtpHost,
            (int)($smtpPort ?: 587),
            (string)($smtpUser ?? ''),
            (string)($smtpPass ?? ''),
            $fromEmail,
            $recipientEmail,
            $encodedSubject,
            $headers,
            $message
        );
    }

    // 2. Jeśli SMTP nie jest ustawione (np. klasyczny hosting współdzielony z domeną), użyj mail() z kopertą -f
    if (!$sentRealMail && empty($smtpHost) && !isLocalhostEnvironment() && function_exists('mail')) {
        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $message);
        $sentRealMail = @mail($recipientEmail, $encodedSubject, $normalizedBody, $headers, '-f ' . $fromEmail);
        if (!$sentRealMail) {
            // Fallback dla serwerów blokujących parametr -f
            $sentRealMail = @mail($recipientEmail, $encodedSubject, $normalizedBody, $headers);
        }
    }

    // 3. Zapis w dzienniku email_logs w bazie danych (dla administratora)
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
    }

    // 4. Podgląd pomocniczy na ekranie TYLKO lokalnie na localhost (gdy nie skonfigurowano SMTP).
    // Na prawdziwej domenie podgląd jest wyłączony – wiadomość trafia wyłącznie na skrzynkę e-mail odbiorcy!
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (isLocalhostEnvironment() && empty($smtpHost)) {
            $_SESSION['last_email_preview'] = [
                'to'      => $recipientEmail,
                'subject' => $subject,
                'message' => $message,
                'type'    => $type
            ];
        } else {
            unset($_SESSION['last_email_preview']);
        }
    }

    return $sentRealMail;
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
