# System Rezerwacji Usług – Gabinet Fizjoterapii FizjoMed

🌐 **Wersja online (live):** [https://fizjo.dziadu.dev/](https://fizjo.dziadu.dev/)

## Autorzy projektu
- **Alan Ossoliński** – [@rudyk0607](https://github.com/rudyk0607)
- **Szymon Trojanek** – [@Szopen2137](https://github.com/Szopen2137)

---

## Opis systemu
Kompletna aplikacja webowa wspomagająca obsługę gabinetu fizjoterapii i rezerwację wizyt online. Zrealizowana w technologiach **PHP 8+ (PDO)**, **MySQL 8+ / MariaDB**, **HTML5**, **CSS3** oraz **JavaScript (AJAX / Fetch API)**.

System obsługuje trzy role użytkowników:
- **Klient (Pacjent)** – przegląda ofertę, rezerwuje wizyty, zarządza profilem oraz przekłada lub anuluje nadchodzące wizyty.
- **Pracownik (Fizjoterapeuta)** – obsługuje własne wizyty, zmienia ich statusy i zarządza grafikiem dyżurów.
- **Administrator** – zarządza klientami, kategoriami, usługami, personelem, dostępnością placówki i rezerwacjami.

## Zastosowane technologie i bezpieczeństwo
- **Backend:** PHP 8+ z PDO i przygotowanymi zapytaniami.
- **Baza danych:** MySQL / MariaDB, relacyjny schemat z kodowaniem `utf8mb4`.
- **Frontend:** HTML5, CSS3 i JavaScript ES6+ z Fetch API / AJAX.
- Hasła są haszowane przez `password_hash()` i weryfikowane przez `password_verify()`; identyfikator sesji jest regenerowany przy logowaniu.
- Dane wyjściowe są filtrowane przez `htmlspecialchars()`, a operacje sprawdzają role i uprawnienia do zasobów.

---

## Najważniejsze funkcjonalności

### Strefa publiczna i klienta
- **Filtrowanie oferty (`public/index.php`):** Filtrowanie usług według kategorii, dostępności i dnia wybranego z kalendarza; oferta obsługuje również wyszukiwanie tekstowe.
- **Wymóg rejestracji:** Gość niezalogowany nie może złożyć rezerwacji.
- **Rejestracja i wiadomości e-mail:** Rejestracja z potwierdzeniem e-mail, opcjonalne potwierdzenie rezerwacji oraz reset hasła przez jednorazowy token (`forgot_password.php`, `reset_password.php`).
- **5-etapowy kreator rezerwacji (`client_panel.php`):** Wybór usługi, specjalisty, dnia, godziny i potwierdzenie bez przeładowywania strony.
- **Dostępność i kolizje:** Sloty uwzględniają godziny dyżurów i czas trwania usługi. System blokuje terminy w przeszłości i nakładające się rezerwacje; przed zapisem ponownie weryfikuje dostępność w transakcji z `SELECT ... FOR UPDATE`.
- **Konto klienta:** Edycja danych i hasła, historia wizyt, przekładanie i anulowanie przyszłych rezerwacji oraz automatyczny **rabat stałego klienta -10%** od trzech zrealizowanych wizyt.

### Zaplecze zależne od uprawnień
- **Dynamiczny interfejs (`includes/admin_header.php`, `public/admin_calendar.php`):** Menu i zakres danych zależą od roli użytkownika.
- **Panel pracownika (`employee_panel.php`):** Podgląd dzisiejszych, przyszłych i archiwalnych wizyt, szczegóły pacjenta, zmiana statusów i zarządzanie własnym grafikiem.
- **Panel administratora (`admin_*.php`):** Zarządzanie klientami, kategoriami, usługami, kalendarzem placówki, rezerwacjami (w tym eksportem CSV) i pracownikami oraz przypisaniami usług w relacji N:M.

### Baza danych (`database/database.sql`)
- **Widoki:** `v_services_offer`, `v_reservations_details`, `v_dashboard_stats`.
- **Wyzwalacze:** `trg_before_reservation_insert`, `trg_after_reservation_insert`, `trg_after_reservation_status_update`, `trg_after_user_role_employee`.
- **Funkcje:** `fn_calculate_end_time`, `fn_discount_price`.
- **Transakcje:** `PDO::beginTransaction()` i `SELECT ... FOR UPDATE` chronią przed kolizją rezerwacji w tym samym czasie.

---

## Dokumentacja
- Dokumentacja techniczna i użytkowa: [`DOKUMENTACJA.md`](DOKUMENTACJA.md)
- Opis widoków, wyzwalaczy i funkcji: [`opis_widoki_wyzwalacze_funkcje.txt`](opis_widoki_wyzwalacze_funkcje.txt)
- Schemat ERD: [`database/diagram.md`](database/diagram.md)

## Testowe konta logowania

| Rola | E-mail | Hasło |
| :--- | :--- | :--- |
| **Administrator** | `admin@gabinet.pl` | `password` |
| **Pracownik (Fizjoterapeuta)** | `anna@gabinet.pl` | `password` |
| **Pracownik 2 (Fizjoterapeuta)** | `marek@gabinet.pl` | `password` |
| **Klient (ze zniżką stałego klienta -10%)** | `pacjent@test.pl` | `password` |
| **Klient (nowe konto)** | `kasia@test.pl` | `password` |

---

## Szybki start (XAMPP)
1. Sklonuj repozytorium do `C:\xampp\htdocs\Projekt-aplikacje` lub innego katalogu `htdocs`.
2. Uruchom **Apache** i **MySQL** w XAMPP.
3. W phpMyAdmin utwórz bazę `fizjoterapia` (kodowanie `utf8mb4_unicode_ci`) i zaimportuj `database/database.sql`.
4. Skopiuj `includes/config.example.php` jako `includes/config.php` i sprawdź parametry połączenia, w tym nazwę bazy (`fizjoterapia`).
5. Otwórz `http://localhost/Projekt-aplikacje/public/index.php`.

