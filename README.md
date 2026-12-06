# System Rezerwacji Usług – Gabinet Fizjoterapii FizjoMed

Kompletna aplikacja webowa zrealizowana w technologiach **PHP 8+ (PDO)**, **MySQL 8+ / MariaDB**, **HTML5**, **CSS3** oraz **JavaScript (AJAX / Fetch API)**. Projekt umożliwia filtrowanie usług wg kategorii, dostępności i kalendarza, rejestrację i reset hasła klienta, zamawianie wizyt z opcjonalnym potwierdzeniem e-mail oraz zarządzanie placówką przez interfejs zaplecza zależny od uprawnień (Pracownik / Administrator).

---

## Najważniejsze funkcjonalności

### Strefa Publiczna i Klienta
- **Filtrowanie oferty (`public/index.php`):** Filtrowanie usług wg **kategorii**, **dostępności** oraz bezpośredni **wybór dnia z kalendarza** z przeliczeniem wolnych godzin w wybranym dniu.
- **Wymóg rejestracji przed zamówieniem:** Gość niezalogowany nie może zamówić usługi bez założenia konta i zalogowania.
- **Rejestracja, powiadomienia e-mail i reset hasła:** Rejestracja z wysyłką potwierdzenia e-mail (`register.php`), odzyskiwanie zapomnianego hasła przez token jednorazowy (`forgot_password.php`, `reset_password.php`) oraz opcjonalne potwierdzenie zamówienia mailem.
- **5-etapowy kreator rezerwacji z graficznym kalendarzem (`client_panel.php`):** Dynamiczny wybór `usługa -> specjalista -> kalendarz -> godzina -> potwierdzenie` bez przeładowywania strony.
- **Konto klienta i historia zamówień:** Edycja własnych danych osobowych, zmiana hasła, historia zrealizowanych/anulowanych zamówień, przekładanie i anulowanie przyszłych wizyt oraz automatyczny **rabat stałego klienta -10%** (od 3 zrealizowanych wizyt).

### Zaplecze zależne od uprawnień (Pracownik vs Administrator)
- **Dynamiczny interfejs zaplecza (`includes/admin_header.php`, `public/admin_calendar.php`):** Menu i zakres danych dostosowują się do roli zalogowanego użytkownika.
- **Panel Pracownika (`employee_panel.php`):** Podgląd własnych dzisiejszych, przyszłych i archiwalnych wizyt, zmiana statusów, wgląd w dane pacjenta oraz zarządzanie własnym kalendarzem dyżurów.
- **Panel Administratora (`admin_*.php`):** Pełne zarządzanie **klientami**, **kategoriami**, **usługami**, **kalendarzem placówki**, **zamówieniami** (z eksportem do CSV) oraz **pracownikami** (relacja N:M).

### Rozwiązania w bazie danych (`database/database.sql`)
- **Widoki (`VIEW`):** `v_services_offer`, `v_reservations_details`, `v_dashboard_stats`.
- **Wyzwalacze (`TRIGGER`):** `trg_before_reservation_insert`, `trg_after_reservation_insert`, `trg_after_reservation_status_update`, `trg_after_user_role_employee`.
- **Funkcje (`FUNCTION`):** `fn_calculate_end_time`, `fn_discount_price`.
- **Transakcje SQL:** `PDO::beginTransaction()` + `SELECT ... FOR UPDATE` chroniące przed kolizją rezerwacji w tym samym czasie.

---

## Dokumentacja i opis mechanizmów bazy
- Pełna dokumentacja techniczna i użytkowa: [`DOKUMENTACJA.md`](DOKUMENTACJA.md)
- Opis widoków, wyzwalaczy i funkcji usprawniających sklep: [`opis_widoki_wyzwalacze_funkcje.txt`](opis_widoki_wyzwalacze_funkcje.txt)
- Schemat ERD bazy danych: [`database/diagram.md`](database/diagram.md)

---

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
1. Sklonuj repozytorium do `C:\xampp\htdocs\Projekt-aplikacje`.
2. Uruchom **Apache** i **MySQL** w XAMPP.
3. W `phpMyAdmin` utwórz bazę `fizjoterapia` i zaimportuj plik `database/database.sql`.
4. Skopiuj `includes/config.example.php` jako `includes/config.php` i sprawdź nazwę bazy (`fizjoterapia`).
5. Otwórz `http://localhost/Projekt-aplikacje/`.
