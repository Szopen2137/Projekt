<?php
// 1. Konfiguracja bazy danych MySQL
$host = 'localhost';
$db   = 'fizjoterapia'; // Nazwa bazy danych
$user = 'root';         // Użytkownik bazy danych
$pass = '';             // Hasło do bazy danych
$charset = 'utf8mb4';

// 2. Konfiguracja wysyłki e-mail na domenie
// Jeśli zostawisz $smtpHost puste, na domenie zostanie użyta funkcja mail() hostingu z adresem no-reply@twoja-domena.
// Aby wysyłać przez SMTP (zalecane na VPS/Dockerze i dla 100% dostarczalności), uzupełnij poniższe dane skrzynki:
$mailFrom = '';         // np. 'powiadomienia@twojadomena.pl' (jeśli puste, dobierze automatycznie z domeny)
$smtpHost = '';         // np. 'mail.twojadomena.pl' lub 'smtp.gmail.com'
$smtpPort = 587;        // 587 (STARTTLS) lub 465 (SSL)
$smtpUser = '';         // pełny adres e-mail skrzynki (login SMTP)
$smtpPass = '';         // hasło do skrzynki e-mail (lub Hasło do aplikacji Gmail)

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die('Wystąpił błąd podczas łączenia z bazą danych.');
}
