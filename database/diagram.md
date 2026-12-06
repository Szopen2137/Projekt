## Schemat Bazy Danych (ERD)

```mermaid
erDiagram
    users ||--o{ employees : "posiada profil pracownika"
    users ||--o{ reservations : "zamawia wizytę"
    users ||--o{ password_resets : "generuje token resetu hasła"
    service_categories ||--o{ services : "grupuje usługi"
    employees ||--o{ employee_availability : "określa kalendarz dyżurów"
    employees ||--o{ employee_services : "wykonuje usługi (N:M)"
    services ||--o{ employee_services : "przypisana do pracownika"
    employees ||--o{ reservations : "realizuje wizytę"
    services ||--o{ reservations : "obejmuje usługę"
    reservations ||--o{ reservation_logs : "loguje zmiany statusów (TRIGGER)"

    users {
        int id PK
        varchar name
        varchar surname
        varchar email
        varchar password
        varchar phone
        varchar role "client / employee / admin"
        boolean active
        datetime created_at
    }

    password_resets {
        int id PK
        int user_id FK
        varchar token
        datetime expires_at
        boolean used
        datetime created_at
    }

    email_logs {
        int id PK
        varchar recipient_email
        varchar subject
        text message
        varchar email_type "registration / reset / reservation"
        datetime sent_at
    }

    service_categories {
        int id PK
        varchar name
        text description
    }

    services {
        int id PK
        int category_id FK
        varchar name
        text description
        int duration
        decimal price
        boolean active
    }

    employees {
        int id PK
        int user_id FK
        text description
        boolean active
    }

    employee_services {
        int employee_id FK
        int service_id FK
    }

    employee_availability {
        int id PK
        int employee_id FK
        date day_of_week
        time start_time
        time end_time
    }

    reservations {
        int id PK
        int user_id FK
        int employee_id FK
        int service_id FK
        date reservation_date
        time start_time
        time end_time
        decimal final_price
        varchar status
        text comment
        datetime created_at
    }

    reservation_logs {
        int id PK
        int reservation_id FK
        varchar old_status
        varchar new_status
        varchar note
        datetime changed_at
    }
```
