# Dokumentacja Aplikacji Webowej – Gabinet Fizjoterapii FizjoMed

Kompletna aplikacja internetowa umożliwiająca przeglądanie i filtrowanie usług fizjoterapeutycznych wg kategorii, dostępności oraz wybranego dnia z kalendarza, rejestrację i odzyskiwanie hasła klienta, rezerwowanie wizyt online z powiadomieniami e-mail oraz zarządzanie placówką poprzez zaplecze z interfejsem zależnym od uprawnień (Pracownik / Administrator).

## Autorzy
- **Alan Ossoliński** – [@rudyk0607](https://github.com/rudyk0607)
- **Szymon Trojanek** – [@Szopen2137](https://github.com/Szopen2137)

---

## Spis treści
1. [Cel i opis ogólny systemu](#1-cel-i-opis-ogólny-systemu)
2. [Architektura aplikacji i zastosowane technologie](#2-architektura-aplikacji-i-zastosowane-technologie)
3. [Struktura katalogów i plików](#3-struktura-katalogów-i-plików)
4. [Role użytkowników i zakres uprawnień](#4-role-użytkowników-i-zakres-uprawnień)
5. [Baza danych – schemat ERD, widoki, wyzwalacze, funkcje i transakcje](#5-baza-danych--schemat-erd-widoki-wyzwalacze-funkcje-i-transakcje)
6. [Instrukcja obsługi aplikacji (Przewodnik użytkownika)](#6-instrukcja-obsługi-aplikacji-przewodnik-użytkownika)
7. [Instrukcja instalacji lokalnej (XAMPP) i publikacji na serwerze](#7-instrukcja-instalacji-lokalnej-xampp-i-publikacji-na-serwerze)
8. [Testowe dane logowania](#8-testowe-dane-logowania)

---

## 1. Cel i opis ogólny systemu
System **FizjoMed** to serwis rezerwacji usług fizjoterapeutycznych rozwiązujący problem telefonicznego umawiania wizyt i ręcznego pilnowania grafików specjalistów. Aplikacja weryfikuje godziny pracy pracowników, czas trwania poszczególnych zabiegów oraz eliminuje nakładanie się rezerwacji w tym samym przedziale czasowym.

Najważniejsze założenia biznesowe:
- Gość niezalogowany może przeglądać i filtrować ofertę, ale **nie może zamówić usługi bez rejestracji i zalogowania**.
- Zarejestrowany klient może zresetować zapomniane hasło, otrzymywać potwierdzenia na adres e-mail, zarządzać swoimi danymi i historią zamówień oraz korzystać z automatycznego **rabatu stałego klienta (-10% od 3 zrealizowanych wizyt)**.
- Zaplecze systemu automatycznie dopasowuje nawigację i widoczne dane do roli zalogowanego użytkownika (**Pracownik** vs **Administrator**).

---

## 2. Architektura aplikacji i zastosowane technologie

Projekt został wykonany zgodnie z **trójwarstwową architekturą aplikacji webowej**:

1. **Warstwa prezentacji (Frontend):**
   - **HTML5 i CSS3** – semantyczna struktura dokumentów, responsywny układ oparty o CSS Grid i Flexbox (`css/style.css`).
   - **JavaScript (ES6+, Fetch API / AJAX)** – dynamiczny 5-krokowy kreator rezerwacji oraz interaktywny graficzny kalendarz miesięczny (`js/script.js`) pobierający wolne terminy bez przeładowywania strony.
2. **Warstwa logiki aplikacyjnej (Backend):**
   - **PHP 8+** – obsługa sesji i autoryzacji opartej o role (RBAC), walidacja danych wejściowych i logika przedziałów czasowych.
   - **Biblioteka PDO (*Prepared Statements*)** – pełna ochrona zapytań SQL przed atakami *SQL Injection*.
   - **Bezpieczeństwo aplikacyjne:** hashowanie haseł algorytmem `bcrypt` (`password_hash`, `password_verify`), regeneracja ID sesji po zalogowaniu (`session_regenerate_id` przeciw *Session Fixation*), filtrowanie wyjścia przez `htmlspecialchars()` (ochrona przed *XSS*) oraz wydzielenie poświadczeń bazy do `includes/config.php` wykluczonego w `.gitignore`.
3. **Warstwa danych (Baza danych):**
   - **MySQL 8+ / MariaDB** – relacyjna baza danych w trzeciej postaci normalnej (3NF) wykorzystująca klucze obce (`InnoDB`), widoki (`VIEW`), wyzwalacze (`TRIGGER`), funkcje składowane (`FUNCTION`) oraz transakcje z blokadą wierszy (`SELECT ... FOR UPDATE`).

---

## 3. Struktura katalogów i plików

```text
Projekt-aplikacje/
├── css/
│   └── style.css                        # Główny arkusz stylów (responsywny interfejs i kalendarz)
├── database/
│   ├── database.sql                     # Skrypt tworzący tabele, widoki, wyzwalacze, funkcje i dane testowe
│   └── diagram.md                       # Diagram relacji encji (ERD) w formacie Mermaid
├── includes/
│   ├── admin_auth.php                   # Zabezpieczenie dostępu do modułów administratora
│   ├── admin_header.php                 # Wspólny nagłówek zaplecza zależny od uprawnień (Admin / Pracownik)
│   ├── config.example.php               # Szablon pliku konfiguracyjnego połączenia PDO
│   ├── config.php                       # Konfiguracja połączenia z bazą danych (ignorowana przez Git)
│   ├── mailer.php                       # Moduł wysyłki i logowania powiadomień e-mail
│   └── schedule_helper.php              # Funkcje wyznaczania dyżurów i wolnych slotów czasowych
├── js/
│   └── script.js                        # Obsługa graficznego kalendarza i kreatora AJAX
├── public/
│   ├── index.php                        # Katalog usług z filtrowaniem wg kategorii, dostępności i kalendarza
│   ├── login.php                        # Logowanie użytkowników i przekierowanie wg roli
│   ├── register.php                     # Rejestracja klienta z potwierdzeniem e-mail
│   ├── forgot_password.php              # Generowanie tokenu i wysyłka linku do resetu hasła
│   ├── reset_password.php               # Ustawienie nowego hasła na podstawie tokenu
│   ├── logout.php                       # Zakończenie sesji użytkownika
│   ├── client_panel.php                 # Panel klienta (kreator wizyt, rabat -10%, historia, edycja konta)
│   ├── employee_panel.php               # Zaplecze pracownika (obsługa własnych wizyt, grafik i profil)
│   ├── admin_panel.php                  # Dashboard administratora (statystyki z widoku, logi wyzwalaczy i maili)
│   ├── admin_users.php                  # Zarządzanie klientami, pracownikami i uprawnieniami kont
│   ├── admin_categories.php             # Zarządzanie kategoriami usług (CRUD)
│   ├── admin_services.php               # Zarządzanie usługami i cennikiem (CRUD)
│   ├── admin_employees.php              # Zarządzanie pracownikami i przypisaniem usług (relacja N:M)
│   ├── admin_calendar.php               # Miesięczny kalendarz zaplecza (widok zależny od roli Admin/Pracownik)
│   └── admin_reservations.php           # Zarządzanie wszystkimi zamówieniami + eksport do CSV
├── index.php                            # Przekierowanie do public/index.php
├── opis_widoki_wyzwalacze_funkcje.txt   # Szczegółowy opis widoków, wyzwalaczy i funkcji usprawniających
└── README.md                            # Dokumentacja techniczna i użytkowa aplikacji
```

---

## 4. Role użytkowników i zakres uprawnień

| Rola w systemie | Dostępne moduły i uprawnienia |
| :--- | :--- |
| **Gość (niezalogowany)** | Przeglądanie katalogu usług (`index.php`), filtrowanie wg kategorii, dostępności oraz dnia z kalendarza, wyszukiwarka tekstowa, rejestracja konta, logowanie, reset zapomnianego hasła. **Brak możliwości zamówienia usługi bez rejestracji.** |
| **Klient (`client`)** | Dostęp do `client_panel.php`: zamawianie usług w 5-krokowym kreatorze z kalendarzem, opcjonalne potwierdzenie zamówienia mailem, rabat lojalnościowy `-10%`, przegląd nadchodzących wizyt i historii zamówień, przekładanie i anulowanie własnych przyszłych rezerwacji, edycja danych osobowych i zmiana hasła. |
| **Pracownik (`employee`)** | Interfejs zaplecza dostosowany do pracownika (`employee_panel.php`, `admin_calendar.php`): podgląd wyłącznie własnych wizyt (dzisiejsze, przyszłe, historia), szczegóły pacjenta, zmiana statusu wizyty (`oczekująca`, `potwierdzona`, `zrealizowana`, `anulowana`), zarządzanie własnym kalendarzem dostępności i profilem. |
| **Administrator (`admin`)** | Pełny interfejs zaplecza (`admin_*.php`): Dashboard ze statystykami i przychodem, zarządzanie klientami i pracownikami (dodawanie kont, edycja danych, zmiana ról, blokowanie), CRUD kategorii i usług, przypisywanie zabiegów pracownikom (N:M), zarządzanie pełnym kalendarzem placówki oraz wszystkimi zamówieniami wraz z eksportem do pliku CSV. |

---

## 5. Baza danych – schemat ERD, widoki, wyzwalacze, funkcje i transakcje

### Diagram relacji tabel (ERD)

```mermaid
erDiagram
    users ||--o{ employees : "profil pracownika"
    users ||--o{ reservations : "zamawia wizytę"
    users ||--o{ password_resets : "token resetu hasła"
    service_categories ||--o{ services : "grupuje usługi"
    employees ||--o{ employee_availability : "kalendarz dyżurów"
    employees ||--o{ employee_services : "wykonuje usługi (N:M)"
    services ||--o{ employee_services : "przypisana do specjalisty"
    employees ||--o{ reservations : "realizuje zabieg"
    services ||--o{ reservations : "obejmuje usługę"
    reservations ||--o{ reservation_logs : "historia statusów (TRIGGER)"
```

### Opis tabel (10 tabel w `database/database.sql`)
1. `users` – dane uwierzytelniające i osobowe klientów, pracowników oraz administratorów.
2. `password_resets` – jednorazowe tokeny kryptograficzne do resetowania zapomnianego hasła z datą wygaśnięcia.
3. `email_logs` – rejestr wysłanych powiadomień e-mail (rejestracja, reset hasła, potwierdzenie zamówienia).
4. `service_categories` – słownik kategorii zabiegów.
5. `services` – usługi wraz z opisem, czasem trwania (w minutach), ceną bazową i flagą aktywności.
6. `employees` – dane zawodowe fizjoterapeutów powiązane kluczem obcym z `users`.
7. `employee_services` – tabela asocjacyjna realizująca relację wiele-do-wielu (N:M) między pracownikami a usługami.
8. `employee_availability` – wpisy grafiku przyjęć w kalendarzu.
9. `reservations` – zamówienia / rezerwacje wizyt z przedziałem godzinowym i ceną końcową (`final_price`).
10. `reservation_logs` – tabela audytowa przechowująca historię zmian statusów zamówień.

### Widoki bazodanowe (`VIEW`)
- **`v_services_offer`** – łączy usługi z kategoriami oraz zlicza i wypisuje (`GROUP_CONCAT`) aktywnych specjalistów przypisanych do zabiegu. Wykorzystywany w `public/index.php` oraz `public/client_panel.php`.
- **`v_reservations_details`** – łączy w jeden przejrzysty widok dane rezerwacji, klienta, pracownika, usługi i kategorii. Wykorzystywany w `client_panel.php`, `employee_panel.php`, `admin_reservations.php` oraz `admin_calendar.php`.
- **`v_dashboard_stats`** – agreguje na żywo statystyki placówki (liczba klientów, aktywnych pracowników, usług, wizyt na dziś oraz łączny przychód) wyświetlane w `public/admin_panel.php`.

### Wyzwalacze (`TRIGGER`)
- **`trg_before_reservation_insert`** (`BEFORE INSERT ON reservations`) – waliduje poprawność przedziału czasowego (`end_time > start_time`) na poziomie bazy danych oraz uzupełnia domyślny status `'oczekująca'`.
- **`trg_after_reservation_insert`** (`AFTER INSERT ON reservations`) – automatycznie dopisuje wpis początkowy do dziennika `reservation_logs` po złożeniu nowego zamówienia.
- **`trg_after_reservation_status_update`** (`AFTER UPDATE ON reservations`) – automatycznie rejestruje każdą zmianę statusu zamówienia (`stary status -> nowy status`) w tabeli `reservation_logs` (podgląd na żywo w `admin_panel.php`).
- **`trg_after_user_role_employee`** (`AFTER UPDATE ON users`) – automatycznie tworzy rekord w tabeli `employees`, gdy administrator nada użytkownikowi rolę `'employee'` w `admin_users.php`.

### Funkcje bazodanowe (`FUNCTION`) i Transakcje
- **`fn_calculate_end_time(p_start, p_duration)`** – wylicza dokładną godzinę zakończenia wizyty na podstawie godziny rozpoczęcia i czasu trwania usługi (`client_panel.php`).
- **`fn_discount_price(p_price, p_completed_visits)`** – funkcja programu lojalnościowego naliczająca automatycznie **10% zniżki** od ceny usługi dla klientów mających co najmniej 3 zrealizowane wizyty (`client_panel.php`).
- **Transakcje SQL (`PDO::beginTransaction` / `commit` / `rollBack`)** – stosowane m.in. podczas składania i przekładania zamówienia wraz z blokadą `SELECT ... FOR UPDATE` (ochrona przed podwójną rezerwacją tego samego terminu – *Race Condition*), podczas resetu hasła oraz przy wielotabelowej edycji pracowników.

*(Pełne zestawienie w formie tekstowej znajduje się również w pliku [`opis_widoki_wyzwalacze_funkcje.txt`](opis_widoki_wyzwalacze_funkcje.txt)).*

---

## 6. Instrukcja obsługi aplikacji (Przewodnik użytkownika)

### A. Dla Klienta
1. **Przeglądanie i filtrowanie oferty:** Na stronie głównej (`index.php`) wybierz kategorię, filtr dostępności lub kliknij dzień w pasku kalendarza, aby zobaczyć usługi z wolnymi godzinami w tym dniu.
2. **Rejestracja i reset hasła:** Załóż konto w zakładce **Rejestracja** (otrzymasz potwierdzenie mailowe). W razie utraty hasła kliknij **Nie pamiętasz hasła?** na ekranie logowania i użyj wygenerowanego linku resetującego.
3. **Zamówienie wizyty:** W **Panelu Klienta** wybierz kolejno: *1. Usługę -> 2. Specjalistę -> 3. Dzień w graficznym kalendarzu -> 4. Wolną godzinę -> 5. Potwierdzenie* (opcjonalnie z wysyłką potwierdzenia na e-mail).
4. **Zarządzanie kontem i historią:** W sekcjach poniżej możesz przełożyć lub anulować nadchodzącą wizytę, sprawdzić historię zamówień oraz edytować swoje dane i hasło.

### B. Dla Pracownika
1. Po zalogowaniu trafiasz do **Zaplecza Pracownika** (`employee_panel.php`).
2. Przeglądasz dzisiejsze i przyszłe wizyty przypisane do Ciebie, sprawdzasz dane kontaktowe pacjenta i zmieniasz status wizyty (np. na `potwierdzona` lub `zrealizowana`).
3. W zakładce **Mój Kalendarz** (`admin_calendar.php`) lub sekcji **Grafik** dodajesz i usuwasz własne godziny przyjęć.

### C. Dla Administratora
1. Po zalogowaniu widzisz pełne **Zaplecze Administratora** (`admin_panel.php`) ze statystykami z widoku SQL, przychodem, dziennikiem wyzwalaczy i rejestrem e-maili.
2. W górnym menu zarządzasz kolejno: **Klientami i Kontami**, **Kategoriami**, **Usługami**, **Pracownikami** (wraz z przypisaniem zabiegów N:M), **Kalendarzem całej placówki** oraz **Zamówieniami** (z możliwością pobrania raportu **CSV**).

---

## 7. Instrukcja instalacji lokalnej (XAMPP) i publikacji na serwerze

### Uruchomienie lokalne (XAMPP)
1. Sklonuj lub skopiuj projekt do folderu `C:\xampp\htdocs\Projekt-aplikacje`.
2. Uruchom moduły **Apache** oraz **MySQL** w panelu sterowania XAMPP.
3. Otwórz narzędzie phpMyAdmin (`http://localhost/phpmyadmin`), utwórz bazę danych `fizjoterapia` (`utf8mb4_polish_ci`) i w zakładce **Import** wczytaj plik `database/database.sql`.
4. Skopiuj plik `includes/config.example.php` jako `includes/config.php` i sprawdź ustawienia połączenia (`$host = 'localhost'`, `$db = 'fizjoterapia'`, `$user = 'root'`, `$pass = ''`).
5. Uruchom aplikację w przeglądarce pod adresem: `http://localhost/Projekt-aplikacje/`.

### Publikacja na serwerze hostingowym (FTP + phpMyAdmin + wysyłka e-mail na domenie)
1. W panelu hostingu utwórz bazę danych MySQL oraz użytkownika bazy danych.
2. Zaloguj się do narzędzia **phpMyAdmin** na serwerze i zaimportuj skrypt `database/database.sql`.
3. W pliku `includes/config.php` wpisz docelowe parametry połączenia z bazą na serwerze (`$host`, `$db`, `$user`, `$pass`).
4. **Wysyłka e-mail na domenie (`includes/mailer.php`):**
   - **Automatycznie na hostingu współdzielonym:** Po opublikowaniu na domenie aplikacja automatycznie wyłącza lokalny podgląd roboczy i wysyła prawdziwe e-maile z adresu `no-reply@twoja-domena` (z poprawnymi nagłówkami SPF/koperty `-f`).
   - **Przez skrzynkę SMTP (zalecane dla 100% dostarczalności / VPS):** W pliku `includes/config.php` możesz opcjonalnie wpisać dane skrzynki pocztowej z domeny lub Gmaila (`$smtpHost`, `$smtpPort` `587`/`465`, `$smtpUser`, `$smtpPass`) – wbudowany klient TLS/SSL wyśle wiadomości bezpośrednio przez serwer pocztowy.
5. Prześlij pliki projektu przez klienta FTP (np. FileZilla) do katalogu domeny (`public_html`).

---

## 8. Testowe dane logowania

Wszystkie konta demonstracyjne w bazie startowej posiadają wspólne hasło: **`password`**

| Rola w systemie | Adres e-mail (Login) | Hasło | Uwagi |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@gabinet.pl` | `password` | Pełne zarządzanie całym zapleczem |
| **Pracownik 1 (Fizjoterapeuta)** | `anna@gabinet.pl` | `password` | Terapia manualna, masaże, elektroterapia |
| **Pracownik 2 (Fizjoterapeuta)** | `marek@gabinet.pl` | `password` | Rehabilitacja ruchowa, fizykoterapia, masaże |
| **Klient 1 (Stały klient)** | `pacjent@test.pl` | `password` | Posiada 3 zrealizowane wizyty – aktywny rabat **-10%** |
| **Klient 2 (Nowy klient)** | `kasia@test.pl` | `password` | Konto ze standardowym cennikiem |
