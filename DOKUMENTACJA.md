# Dokumentacja Techniczna i Użytkowa Aplikacji Webowej
**Nazwa systemu:** System Rezerwacji Usług – Gabinet Fizjoterapii **FizjoMed**

---

## 1. Cel i opis ogólny systemu
Aplikacja webowa **FizjoMed** to internetowy serwis usługowy umożliwiający klientom przeglądanie katalogu usług fizjoterapeutycznych, filtrowanie ich według kategorii, dostępności oraz wybranego dnia w kalendarzu, a po rejestracji i zalogowaniu – zamawianie wizyt na konkretny termin. System posiada rozbudowane zaplecze administracyjno-pracownicze, którego interfejs oraz zakres uprawnień zależą od roli zalogowanego użytkownika (`client`, `employee`, `admin`).

---

## 2. Wykorzystane technologie i architektura
Projekt zrealizowano zgodnie z trójwarstwową architekturą aplikacji webowej:
1. **Warstwa prezentacji (Frontend):** HTML5, CSS3 (responsywny układ Grid/Flexbox), JavaScript (ES6+, Fetch API / AJAX, interaktywny kalendarz).
2. **Warstwa logiki biznesowej (Backend):** PHP 8+ z wykorzystaniem obiektowego interfejsu **PDO** (*Prepared Statements*), sesji użytkowników, ról RBAC, funkcji skrótu `bcrypt` (`password_hash` / `password_verify`) oraz transakcji bazodanowych.
3. **Warstwa danych (Baza danych):** MySQL 8+ / MariaDB (relacyjny schemat w 3NF, widoki `VIEW`, wyzwalacze `TRIGGER`, funkcje składowane `FUNCTION`, klucze obce `FOREIGN KEY`).

### Struktura katalogów projektu
- `/database/` – skrypt tworzący strukturę bazy i dane (`database.sql`) oraz diagram ERD (`diagram.md`).
- `/includes/` – konfiguracja połączenia PDO (`config.php`, `config.example.php`), autoryzacja zaplecza (`admin_auth.php`), dynamiczny nagłówek zaplecza zależny od roli (`admin_header.php`), obsługa powiadomień e-mail (`mailer.php`) oraz logika kalendarza i slotów (`schedule_helper.php`).
- `/public/` – kontrolery i widoki stron dostępnych dla użytkowników:
  - Część publiczna i autoryzacja: `index.php`, `login.php`, `register.php`, `logout.php`, `forgot_password.php`, `reset_password.php`.
  - Panel klienta: `client_panel.php`.
  - Zaplecze pracownika i administratora: `employee_panel.php`, `admin_panel.php`, `admin_users.php`, `admin_categories.php`, `admin_services.php`, `admin_employees.php`, `admin_calendar.php`, `admin_reservations.php`.
- `/css/` – arkusz stylów aplikacji (`style.css`).
- `/js/` – logika interaktywnego kreatora rezerwacji i kalendarza (`script.js`).

---

## 3. Role użytkowników i uprawnienia

| Rola | Uprawnienia i dostępne funkcje |
| :--- | :--- |
| **Gość (niezalogowany)** | Przeglądanie usług, filtrowanie wg kategorii, dostępności i kalendarza, rejestracja konta, logowanie, reset hasła. **Brak możliwości zamówienia wizyty bez rejestracji.** |
| **Klient (`client`)** | Zamawianie wizyt przez 5-krokowy kreator z kalendarzem, opcjonalne potwierdzenie zamówienia e-mailem, automatyczny rabat lojalnościowy (-10% od 3 wizyt), podgląd historii zamówień, przełożenie lub anulowanie przyszłej wizyty, edycja swoich danych i zmiana hasła. |
| **Pracownik (`employee`)** | Dostęp do zaplecza w widoku pracownika: przegląd dzisiejszych, przyszłych i archiwalnych własnych wizyt, zmiana ich statusów, wgląd w dane kontaktowe obsługiwanych pacjentów, zarządzanie własnym kalendarzem dyżurów (`admin_calendar.php` / `employee_panel.php`). |
| **Administrator (`admin`)** | Pełny dostęp do zaplecza: statystyki i przychody na Dashboardzie, zarządzanie klientami i pracownikami (dodawanie, edycja, zmiana ról, blokowanie kont), zarządzanie kategoriami, usługami i cennikiem, pełny kalendarz placówki, zarządzanie wszystkimi zamówieniami oraz eksport do CSV. |

---

## 4. Baza danych – tabele, widoki, wyzwalacze, funkcje i transakcje

### Tabele (10 tabel)
- `users` – konta klientów, pracowników i administratorów.
- `password_resets` – jednorazowe tokeny do resetowania zapomnianego hasła.
- `email_logs` – rejestr wysłanych wiadomości e-mail (potwierdzenia rejestracji, resetu hasła i zamówień).
- `service_categories` – kategorie usług.
- `services` – katalog usług wraz z czasem trwania i ceną bazową.
- `employees` – profile specjalistów powiązane z tabelą `users`.
- `employee_services` – tabela łącząca (N:M) pracowników z wykonywanymi usługami.
- `employee_availability` – grafik godzin przyjęć w kalendarzu.
- `reservations` – zamówienia / rezerwacje wizyt wraz z ceną końcową `final_price`.
- `reservation_logs` – dziennik zmian statusów zamówień zasilany przez wyzwalacze.

### Zastosowane mechanizmy zaawansowane MySQL
Szczegółowy opis znajduje się również w pliku `opis_widoki_wyzwalacze_funkcje.txt`:
- **Widoki (`VIEW`):** `v_services_offer`, `v_reservations_details`, `v_dashboard_stats`.
- **Wyzwalacze (`TRIGGER`):** `trg_before_reservation_insert`, `trg_after_reservation_insert`, `trg_after_reservation_status_update`, `trg_after_user_role_employee`.
- **Funkcje (`FUNCTION`):** `fn_calculate_end_time`, `fn_discount_price`.
- **Transakcje (`BEGIN` / `SELECT ... FOR UPDATE` / `COMMIT` / `ROLLBACK`):** przy zapisie i zmianie terminu zamówienia, przy resecie hasła oraz przy zapisie powiązanych danych pracowników.

---

## 5. Instrukcja uruchomienia lokalnego (XAMPP) oraz wdrożenia na serwer (FTP + phpMyAdmin)

### A. Uruchomienie lokalne (XAMPP)
1. Umieść folder projektu w katalogu `C:\xampp\htdocs\Projekt-aplikacje`.
2. Włącz moduły **Apache** oraz **MySQL** w panelu XAMPP Control Panel.
3. Otwórz `http://localhost/phpmyadmin`, utwórz bazę danych `fizjoterapia` (kodowanie `utf8mb4_polish_ci`) i w zakładce **Import** zaimportuj plik `database/database.sql`.
4. Upewnij się, że plik `includes/config.php` posiada dane dostępowe lokalnej bazy (`$host = 'localhost'`, `$db = 'fizjoterapia'`, `$user = 'root'`, `$pass = ''`).
5. Otwórz w przeglądarce adres: `http://localhost/Projekt-aplikacje/`.

### B. Publikacja na serwerze hostingowym (FTP + phpMyAdmin)
1. W panelu hostingu utwórz nową bazę danych MySQL oraz użytkownika bazy.
2. Zaloguj się do narzędzia **phpMyAdmin** na serwerze i zaimportuj plik `database/database.sql`.
3. Skopiuj plik `includes/config.example.php` jako `includes/config.php` i uzupełnij w nim dane dostępowe bazy na hostingu (`$host`, `$db`, `$user`, `$pass`).
4. Prześlij wszystkie pliki projektu przez klienta FTP (np. FileZilla) do katalogu `public_html` na serwerze.

---

## 6. Testowe dane logowania

| Rola w systemie | Login (E-mail) | Hasło |
| :--- | :--- | :--- |
| **Administrator** | `admin@gabinet.pl` | `password` |
| **Pracownik 1 (Fizjoterapeuta)** | `anna@gabinet.pl` | `password` |
| **Pracownik 2 (Fizjoterapeuta)** | `marek@gabinet.pl` | `password` |
| **Klient ze stałym rabatem -10%** | `pacjent@test.pl` | `password` |
| **Nowy Klient** | `kasia@test.pl` | `password` |
