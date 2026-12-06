-- ============================================================================
-- Skrypt tworzący bazę danych i wprowadzający dane początkowe
-- Projekt: System Rezerwacji Usług - Gabinet Fizjoterapii (FizjoMed)
-- Technologie: MySQL 8+ / MariaDB (zgodny z XAMPP oraz phpMyAdmin na hostingu)
-- Zawiera: Tabele (3NF), Widoki (VIEW), Wyzwalacze (TRIGGER), Funkcje (FUNCTION)
-- ============================================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Usuwanie istniejących widoków, wyzwalaczy, funkcji i tabel (bezpieczny re-import)
DROP VIEW IF EXISTS v_reservations_details;
DROP VIEW IF EXISTS v_services_offer;
DROP VIEW IF EXISTS v_dashboard_stats;

DROP TRIGGER IF EXISTS trg_before_reservation_insert;
DROP TRIGGER IF EXISTS trg_after_reservation_insert;
DROP TRIGGER IF EXISTS trg_after_reservation_status_update;
DROP TRIGGER IF EXISTS trg_after_user_role_employee;

DROP FUNCTION IF EXISTS fn_calculate_end_time;
DROP FUNCTION IF EXISTS fn_discount_price;

DROP TABLE IF EXISTS reservation_logs;
DROP TABLE IF EXISTS email_logs;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS reservations;
DROP TABLE IF EXISTS employee_availability;
DROP TABLE IF EXISTS employee_services;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS service_categories;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- 1. STRUKTURA TABEL
-- ============================================================================

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    surname VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    role VARCHAR(50) NOT NULL DEFAULT 'client',
    active BOOLEAN NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(100) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used BOOLEAN NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE email_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient_email VARCHAR(100) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    email_type VARCHAR(50) NOT NULL DEFAULT 'info',
    sent_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE service_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    duration INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    active BOOLEAN NOT NULL DEFAULT 1,
    FOREIGN KEY (category_id) REFERENCES service_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    description TEXT,
    active BOOLEAN NOT NULL DEFAULT 1,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE employee_services (
    employee_id INT NOT NULL,
    service_id INT NOT NULL,
    PRIMARY KEY (employee_id, service_id),
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE employee_availability (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    day_of_week DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    employee_id INT NOT NULL,
    service_id INT NOT NULL,
    reservation_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    final_price DECIMAL(10,2) DEFAULT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'oczekująca',
    comment TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (employee_id) REFERENCES employees(id),
    FOREIGN KEY (service_id) REFERENCES services(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

CREATE TABLE reservation_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    old_status VARCHAR(50) DEFAULT NULL,
    new_status VARCHAR(50) NOT NULL,
    note VARCHAR(255) DEFAULT NULL,
    changed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

-- ============================================================================
-- 2. DODATKOWE FUNKCJE BAZODANOWE (FUNCTIONS)
-- ============================================================================

DELIMITER $$

-- Funkcja 1: Wylicza godzinę zakończenia zabiegu na podstawie godziny startu i czasu trwania (min)
CREATE FUNCTION fn_calculate_end_time(p_start TIME, p_duration INT)
RETURNS TIME
DETERMINISTIC
NO SQL
BEGIN
    RETURN ADDTIME(p_start, SEC_TO_TIME(p_duration * 60));
END$$

-- Funkcja 2: Oblicza cenę zabiegu z uwzględnieniem rabatu stałego klienta (10% od 3 zrealizowanych wizyt)
CREATE FUNCTION fn_discount_price(p_price DECIMAL(10,2), p_completed_visits INT)
RETURNS DECIMAL(10,2)
DETERMINISTIC
NO SQL
BEGIN
    IF p_completed_visits >= 3 THEN
        RETURN ROUND(p_price * 0.90, 2);
    END IF;
    RETURN p_price;
END$$

-- ============================================================================
-- 3. WYZWALACZE (TRIGGERS)
-- ============================================================================

-- Wyzwalacz 1: Walidacja przedziałów godzinowych i domyślny status przed dodaniem zamówienia
CREATE TRIGGER trg_before_reservation_insert
BEFORE INSERT ON reservations
FOR EACH ROW
BEGIN
    IF NEW.status IS NULL OR NEW.status = '' THEN
        SET NEW.status = 'oczekująca';
    END IF;

    IF NEW.end_time <= NEW.start_time THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Blad wyzwalacza: Godzina zakonczenia musi byc pozniejsza niz godzina rozpoczecia.';
    END IF;
END$$

-- Wyzwalacz 2: Automatyczny wpis do dziennika (reservation_logs) po utworzeniu nowej rezerwacji
CREATE TRIGGER trg_after_reservation_insert
AFTER INSERT ON reservations
FOR EACH ROW
BEGIN
    INSERT INTO reservation_logs (reservation_id, old_status, new_status, note)
    VALUES (NEW.id, NULL, NEW.status, 'Utworzenie nowej rezerwacji w systemie');
END$$

-- Wyzwalacz 3: Automatyczne logowanie każdej zmiany statusu zamówienia/wizyty w reservation_logs
CREATE TRIGGER trg_after_reservation_status_update
AFTER UPDATE ON reservations
FOR EACH ROW
BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO reservation_logs (reservation_id, old_status, new_status, note)
        VALUES (NEW.id, OLD.status, NEW.status, CONCAT('Zmiana statusu z ', OLD.status, ' na ', NEW.status));
    END IF;
END$$

-- Wyzwalacz 4: Automatyczne utworzenie rekordu pracownika po nadaniu użytkownikowi roli 'employee'
CREATE TRIGGER trg_after_user_role_employee
AFTER UPDATE ON users
FOR EACH ROW
BEGIN
    IF NEW.role = 'employee' AND OLD.role <> 'employee' THEN
        IF NOT EXISTS (SELECT 1 FROM employees WHERE user_id = NEW.id) THEN
            INSERT INTO employees (user_id, description, active)
            VALUES (NEW.id, 'Specjalista fizjoterapii', 1);
        END IF;
    END IF;
END$$

DELIMITER ;

-- ============================================================================
-- 4. WIDOKI BAZODANOWE (VIEWS)
-- ============================================================================

-- Widok 1: Katalog oferty zabiegów wraz z kategorią i liczbą przypisanych aktywnych specjalistów
CREATE VIEW v_services_offer AS
SELECT
    s.id,
    s.category_id,
    s.name,
    s.description,
    s.duration,
    s.price,
    s.active,
    c.name AS category_name,
    COUNT(DISTINCT CASE WHEN e.active = 1 AND u.active = 1 THEN e.id END) AS specialists_count,
    GROUP_CONCAT(DISTINCT CASE WHEN e.active = 1 AND u.active = 1 THEN CONCAT(u.name, ' ', u.surname) END ORDER BY u.surname SEPARATOR ', ') AS specialists_list
FROM services s
JOIN service_categories c ON s.category_id = c.id
LEFT JOIN employee_services es ON es.service_id = s.id
LEFT JOIN employees e ON es.employee_id = e.id
LEFT JOIN users u ON e.user_id = u.id
GROUP BY s.id, s.category_id, s.name, s.description, s.duration, s.price, s.active, c.name;

-- Widok 2: Szczegółowe zestawienie wszystkich zamówień/wizyt (klient + pracownik + usługa + kategoria)
CREATE VIEW v_reservations_details AS
SELECT
    r.id,
    r.user_id,
    r.employee_id,
    r.service_id,
    r.reservation_date,
    r.start_time,
    r.end_time,
    COALESCE(r.final_price, s.price) AS final_price,
    s.price AS base_price,
    r.status,
    r.comment,
    r.created_at,
    u_client.name AS client_name,
    u_client.surname AS client_surname,
    u_client.email AS client_email,
    u_client.phone AS client_phone,
    u_emp.name AS emp_name,
    u_emp.surname AS emp_surname,
    s.name AS service_name,
    s.description AS service_desc,
    s.duration AS service_duration,
    c.name AS category_name
FROM reservations r
JOIN users u_client ON r.user_id = u_client.id
JOIN employees e ON r.employee_id = e.id
JOIN users u_emp ON e.user_id = u_emp.id
JOIN services s ON r.service_id = s.id
JOIN service_categories c ON s.category_id = c.id;

-- Widok 3: Statystyki podsumowujące dla panelu zaplecza (Dashboard Administratora)
CREATE VIEW v_dashboard_stats AS
SELECT
    (SELECT COUNT(*) FROM users WHERE role = 'client') AS clients_count,
    (SELECT COUNT(*) FROM employees WHERE active = 1) AS employees_count,
    (SELECT COUNT(*) FROM services WHERE active = 1) AS services_count,
    (SELECT COUNT(*) FROM reservations) AS reservations_count,
    (SELECT COUNT(*) FROM reservations WHERE reservation_date = CURDATE() AND status <> 'anulowana') AS today_reservations_count,
    (SELECT COALESCE(SUM(COALESCE(r.final_price, s.price)), 0.00)
     FROM reservations r
     JOIN services s ON r.service_id = s.id
     WHERE r.status IN ('zrealizowana', 'potwierdzona')) AS total_revenue;

-- ============================================================================
-- 5. DANE POCZĄTKOWE (SEED DATA)
-- Hasło do wszystkich kont testowych: password
-- ============================================================================

INSERT INTO users (name, surname, email, password, phone, role, active) VALUES
('Jan', 'Kowalski', 'admin@gabinet.pl', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '500 100 200', 'admin', 1),
('Anna', 'Nowak', 'anna@gabinet.pl', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '501 200 300', 'employee', 1),
('Marek', 'Wiśniewski', 'marek@gabinet.pl', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '502 300 400', 'employee', 1),
('Piotr', 'Zieliński', 'pacjent@test.pl', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '600 700 800', 'client', 1),
('Katarzyna', 'Lewandowska', 'kasia@test.pl', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '605 800 900', 'client', 1);

INSERT INTO service_categories (name, description) VALUES
('Masaże lecznicze', 'Zabiegi manualne poprawiające ukrwienie, zmniejszające napięcie i rozluźniające mięśnie.'),
('Terapia manualna', 'Indywidualna praca z pacjentem ukierunkowana na przywrócenie ruchomości stawów i redukcję bólu.'),
('Fizykoterapia', 'Zabiegi wykorzystujące bodźce fizykalne: prądy, ultradźwięki, pole magnetyczne i laser.'),
('Rehabilitacja ruchowa', 'Ćwiczenia korekcyjne, pourazowe oraz trening medyczny pod okiem fizjoterapeuty.');

INSERT INTO services (category_id, name, description, duration, price, active) VALUES
(1, 'Masaż leczniczy kręgosłupa', 'Klasyczny masaż leczniczy wybranego odcinka lub całego kręgosłupa.', 30, 90.00, 1),
(1, 'Masaż tkanek głębokich', 'Intensywny zabieg rozluźniający powięzi i przewlekle napięte pasma mięśniowe.', 45, 130.00, 1),
(2, 'Terapia manualna z diagnostyką', 'Kompleksowa terapia manualna poprzedzona badaniem funkcjonalnym pacjenta.', 60, 160.00, 1),
(3, 'Elektroterapia (Prądy TENS)', 'Zabieg przeciwbólowy z wykorzystaniem prądów impulsowych małej częstotliwości.', 15, 40.00, 1),
(3, 'Ultradźwięki lecznicze', 'Terapia falą ultradźwiękową przyspieszająca regenerację tkanek miękkich.', 15, 45.00, 1),
(4, 'Indywidualny trening rehabilitacyjny', 'Ćwiczenia po urazach ortopedycznych i operacjach stawu kolanowego lub barku.', 45, 140.00, 1),
(3, 'Krioterapia miejscowa', 'Zabieg zimnolecznictwa (chwilowo oczekuje na przypisanie specjalisty).', 15, 50.00, 1);

INSERT INTO employees (user_id, description, active) VALUES
(2, 'Magister fizjoterapii – specjalistka terapii manualnej i rehabilitacji bólów kręgosłupa.', 1),
(3, 'Fizjoterapeuta sportowy – specjalista rehabilitacji pourazowej, masaży i fizykoterapii.', 1);

INSERT INTO employee_services (employee_id, service_id) VALUES
(1, 1), (1, 2), (1, 3), (1, 4),
(2, 1), (2, 4), (2, 5), (2, 6);

-- Grafik dyżurów (poniedziałek–sobota w grudniu 2026; system rozpoznaje zarówno konkretne daty, jak i wzorzec dni tygodnia)
INSERT INTO employee_availability (employee_id, day_of_week, start_time, end_time) VALUES
(1, '2026-12-07', '08:00', '16:00'),
(1, '2026-12-08', '08:00', '16:00'),
(1, '2026-12-09', '10:00', '18:00'),
(1, '2026-12-10', '08:00', '16:00'),
(1, '2026-12-11', '08:00', '15:00'),
(2, '2026-12-07', '09:00', '17:00'),
(2, '2026-12-08', '11:00', '19:00'),
(2, '2026-12-09', '08:00', '16:00'),
(2, '2026-12-10', '10:00', '18:00'),
(2, '2026-12-11', '09:00', '17:00'),
(2, '2026-12-12', '09:00', '14:00');

-- Przykładowe zamówienia/wizyty (3 zrealizowane wizyty Piotra aktywują 10% rabat stałego klienta!)
INSERT INTO reservations (user_id, employee_id, service_id, reservation_date, start_time, end_time, final_price, status, comment) VALUES
(4, 1, 3, '2026-11-18', '10:00', '11:00', 160.00, 'zrealizowana', 'Pierwsza konsultacja - odcinek lędźwiowy'),
(4, 1, 1, '2026-11-25', '11:00', '11:30', 90.00, 'zrealizowana', 'Kontynuacja terapii'),
(4, 2, 6, '2026-12-02', '12:00', '12:45', 140.00, 'zrealizowana', 'Instruktaż ćwiczeń stabilizacyjnych'),
(4, 1, 2, '2026-12-08', '10:00', '10:45', 117.00, 'potwierdzona', 'Wizyta ze zniżką stałego klienta 10%'),
(5, 2, 6, '2026-12-07', '13:00', '13:45', 140.00, 'oczekująca', 'Rehabilitacja po skręceniu stawu skokowego'),
(5, 1, 4, '2026-12-09', '14:00', '14:15', 40.00, 'potwierdzona', NULL);

INSERT INTO email_logs (recipient_email, subject, message, email_type) VALUES
('pacjent@test.pl', 'Witamy w serwisie FizjoMed - potwierdzenie rejestracji', 'Dzień dobry Piotr Zieliński! Twoje konto pacjenta w serwisie FizjoMed zostało aktywowane.', 'registration'),
('pacjent@test.pl', 'Potwierdzenie rezerwacji wizyty - Masaż tkanek głębokich', 'Potwierdzamy zapisanie rezerwacji na dzień 2026-12-08 w godz. 10:00 - 10:45. Koszt po rabacie: 117,00 zł.', 'reservation');
