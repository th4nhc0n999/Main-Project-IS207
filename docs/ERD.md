# ERD – MedSi

Nguồn: `backend/database/migrations/`. Mở bằng VS Code (Markdown Preview Mermaid) hoặc dán vào https://mermaid.live.

```mermaid
erDiagram
    hospitals {
        bigint id PK
        string name
        string address
        string city
        decimal latitude
        decimal longitude
        string hotline
        datetime deleted_at
    }
    specialties {
        bigint id PK
        string code UK
        string name
        string slug UK
        text default_instructions
    }
    users {
        bigint id PK
        string name
        string email UK
        string password
        enum role "patient|doctor|staff|admin"
        enum status "pending|active|locked|disabled"
        bigint hospital_id FK "staff only"
        int failed_login_count
        datetime locked_until
    }
    patient_profiles {
        bigint id PK
        bigint user_id FK
        string full_name
        date dob
        enum gender
        string relationship
        string identity_card_number
        string health_insurance_code
        string guardian_name
        bool is_default
        datetime deleted_at
    }
    patient_consents {
        bigint id PK
        bigint user_id FK
        bigint patient_profile_id
        string policy_version
        bool is_agreed
        datetime agreed_at
        string ip_address
        datetime revoked_at
    }
    doctors {
        bigint id PK
        bigint user_id FK,UK
        bigint specialty_id FK
        bigint hospital_id FK
        string name
        string title
        string city
        decimal consultation_fee
        datetime deleted_at
    }
    exam_types {
        bigint id PK
        bigint hospital_id FK
        bigint specialty_id FK
        string name
        decimal price
        datetime deleted_at
    }
    slots {
        bigint id PK
        enum owner_type "doctor|hospital"
        bigint owner_id "polymorphic"
        bigint specialty_id FK
        date work_date
        time start_time
        time end_time
        int capacity
        int booked_count
        enum status "available|full|blocked"
    }
    bookings {
        bigint id PK
        string code UK
        bigint user_id FK
        bigint patient_profile_id FK
        enum booking_type "doctor|hospital"
        bigint doctor_id FK
        bigint hospital_id FK
        bigint exam_type_id FK
        bigint slot_id FK
        json patient_snapshot
        enum status
        datetime hold_expires_at
        datetime approval_expires_at
        bigint decided_by FK
        bigint cancelled_by FK
        string request_key
        int version
    }
    payments {
        bigint id PK
        bigint booking_id FK,UK
        enum method
        decimal exam_fee
        decimal discount_amount
        decimal service_fee
        decimal total_amount
        decimal received_amount
        decimal refunded_amount
        enum status
        datetime paid_at
    }
    payment_transactions {
        bigint id PK
        bigint payment_id FK
        string transaction_code UK
        decimal amount
        enum status
        enum source "gateway|demo_admin|counter"
        json raw_payload
    }
    refunds {
        bigint id PK
        bigint payment_id FK
        bigint booking_id FK
        decimal amount
        decimal exam_fee_refunded
        decimal service_fee_refunded
        string policy_case
        enum status
        string refund_ref UK
        bigint requested_by FK
        bigint approved_by FK
    }
    tickets {
        bigint id PK
        bigint booking_id FK,UK
        string ticket_code UK
        string qr_token
        string queue_scope
        int queue_seq
        string queue_number
        string room_number
        enum status
        datetime check_in_at
    }
    audit_logs {
        bigint id PK
        bigint actor_id FK
        enum actor_type "user|system|gateway"
        string action
        string entity_type
        bigint entity_id
        json changes
        datetime occurred_at
    }

    hospitals ||--o{ users : "staff thuộc"
    hospitals ||--o{ doctors : "có"
    hospitals ||--o{ exam_types : "cung cấp"
    specialties ||--o{ doctors : "chuyên khoa"
    specialties ||--o{ exam_types : "thuộc"
    specialties ||--o{ slots : "của"
    users ||--o{ patient_profiles : "sở hữu"
    users ||--o{ patient_consents : "đồng ý"
    patient_profiles ||--o{ patient_consents : "áp dụng"
    users |o--o| doctors : "tài khoản bác sĩ"
    users ||--o{ bookings : "đặt"
    patient_profiles ||--o{ bookings : "cho"
    doctors |o--o{ bookings : "khám bởi"
    hospitals |o--o{ bookings : "khám tại"
    exam_types |o--o{ bookings : "loại khám"
    slots ||--o{ bookings : "chiếm chỗ"
    bookings ||--o| payments : "thanh toán"
    bookings ||--o| tickets : "phát hành"
    bookings ||--o{ refunds : "hoàn tiền"
    payments ||--o{ payment_transactions : "giao dịch"
    payments ||--o{ refunds : "hoàn từ"
    users |o--o{ audit_logs : "thực hiện"
```

Ghi chú:
- `slots.owner_id` là quan hệ đa hình (trỏ `doctors.id` hoặc `hospitals.id` tùy `owner_type`), không có FK thật nên không vẽ đường nối.
- `bookings.decided_by`, `cancelled_by`, `refunds.requested_by`, `approved_by` đều trỏ về `users` (không vẽ để sơ đồ gọn).
- `patient_consents.patient_profile_id` không có FK ở mức DB, chỉ có index.
- Bảng hạ tầng Laravel (`personal_access_tokens`, `sessions`, `cache`, `jobs`) không đưa vào ERD.
