# CMN final — ERD, glossary và Rule Register

Đối chiếu 03/12/2026, S4-08. Schema vật lý vẫn là v1.1; đây là bản mô tả cuối v1.2, không phải đề xuất thêm bảng/cột. Nguồn: baseline trong repo, schema SQL và bộ tài liệu Sprint 3 do người giao việc cung cấp.

## ERD v1.2

```mermaid
erDiagram
  users ||--o{ patient_profiles : "so huu"
  users ||--o{ bookings : "dat"
  users |o--o| doctors : "tai khoan bac si"
  users |o--o{ audit_logs : "thuc hien"
  users ||--o{ patient_consents : "xac nhan"
  patient_profiles ||--o{ bookings : "kham cho"
  patient_profiles ||--o{ patient_consents : "ap dung, khong FK"
  specialties ||--o{ doctors : "thuoc"
  specialties |o--o{ exam_types : "thuoc"
  specialties ||--o{ slots : "theo khoa"
  hospitals ||--o{ exam_types : "co"
  hospitals |o--o{ doctors : "lam tai"
  doctors ||--o{ slots : "chu slot"
  hospitals ||--o{ slots : "chu slot"
  slots ||--o{ bookings : "duoc dat"
  doctors |o--o{ bookings : "kham boi"
  hospitals |o--o{ bookings : "kham tai"
  exam_types |o--o{ bookings : "loai kham"
  bookings ||--o| payments : "thanh toan"
  payments ||--o{ payment_transactions : "gom"
  payments ||--o{ refunds : "hoan"
  bookings ||--o{ refunds : "lien quan"
  bookings ||--o| tickets : "phat hanh"

  users {
    bigint id PK
    string email UK
    string role "patient doctor staff admin"
    string status "pending active locked disabled"
    int failed_login_count
    datetime locked_until
  }
  patient_profiles {
    bigint id PK
    bigint user_id FK
    string identity_card_number "unique theo user"
    boolean is_default
    datetime deleted_at "luu tru"
  }
  patient_consents {
    bigint id PK
    bigint user_id FK
    bigint patient_profile_id "khong rang FK cung"
    string policy_version
    datetime revoked_at
  }
  specialties {
    bigint id PK
    string code UK
    string slug UK
    string default_instructions
  }
  hospitals {
    bigint id PK
    string city
    decimal latitude
    decimal longitude
    datetime deleted_at
  }
  doctors {
    bigint id PK
    bigint user_id FK "unique"
    bigint specialty_id FK
    bigint hospital_id FK "co the trong"
    decimal consultation_fee
    decimal latitude
    decimal longitude
    datetime deleted_at
  }
  exam_types {
    bigint id PK
    bigint hospital_id FK
    bigint specialty_id FK "co the trong"
    decimal price
  }
  slots {
    bigint id PK
    string owner_type "doctor hoac hospital"
    bigint owner_id "khong FK cung"
    bigint specialty_id FK
    date work_date
    time start_time
    time end_time
    int capacity
    int booked_count
    string status
  }
  bookings {
    bigint id PK
    string code UK
    bigint user_id FK
    bigint patient_profile_id FK
    string booking_type
    bigint doctor_id FK
    bigint hospital_id FK
    bigint exam_type_id FK
    bigint slot_id FK
    json patient_snapshot
    string status "9 trang thai"
    datetime hold_expires_at
    datetime approval_expires_at
    bigint decided_by FK
    bigint cancelled_by FK
    string cancel_reason_code
    string request_key "unique theo user"
    int version
  }
  payments {
    bigint id PK
    bigint booking_id FK, UK
    string method "5 gia tri"
    decimal exam_fee
    decimal discount_amount
    decimal service_fee
    decimal total_amount
    decimal received_amount
    decimal refunded_amount
    string status "6 trang thai"
  }
  payment_transactions {
    bigint id PK
    bigint payment_id FK
    string transaction_code UK
    decimal amount
    string source "gateway demo_admin counter"
  }
  refunds {
    bigint id PK
    bigint payment_id FK
    bigint booking_id FK
    decimal amount
    decimal exam_fee_refunded
    decimal service_fee_refunded
    string policy_case
    string status "6 trang thai"
    string refund_ref UK
  }
  tickets {
    bigint id PK
    bigint booking_id FK, UK
    string ticket_code UK
    string qr_token "512"
    string queue_scope
    int queue_seq
    string queue_number
    string status "5 trang thai"
  }
  audit_logs {
    bigint id PK
    bigint actor_id FK "co the trong"
    string actor_type
    string action
    string entity_type
    bigint entity_id
    json changes
  }
```

## Glossary

| Thuật ngữ | Ý nghĩa |
|---|---|
| Booking | Một lần giữ chỗ/đặt khám cho một patient_profile tại một slot |
| Slot | Giờ bác sĩ hoặc ca bệnh viện; chủ slot được xác định bởi owner_type và owner_id, kèm chuyên khoa |
| Hold | Hạn thanh toán trực tuyến 15 phút; chờ thêm tối đa 5 phút cho giao dịch pending, không đặt lại đồng hồ |
| Approval | Lịch bác sĩ đã trả tiền chờ bác sĩ duyệt trong 30 phút; lịch bệnh viện không qua bước này |
| store_pay | Chỉ lịch bệnh viện, Admin xác nhận trước giờ bắt đầu trừ 30 phút |
| Ticket | Phiếu phát hành sau confirmed, có số thứ tự theo chủ slot/chuyên khoa/ngày và JWT ký HS256 |
| No-show eligible | Dấu nghiệp vụ chờ Admin xác nhận, không phải trạng thái booking mới |
| Refund requested | Yêu cầu hoàn theo policy; tiền chỉ tăng refunded_amount khi succeeded |
| Archive | Lưu trữ bằng deleted_at, không tạo trạng thái hồ sơ riêng |
| Idempotency | Lặp request_key/callback/job không cấp thêm chỗ, trừ slot hoặc hoàn tiền lần hai |

## Rule Register sau đối chiếu

Các đề xuất Sprint 3 không thay quyết định baseline. Bảng dưới giữ nguyên 26 quyết định DL, bao phủ các CF đã chốt; không tự đánh dấu các cuộc phỏng vấn còn thiếu là hoàn thành.

| Mã | Chủ đề | Quyết định áp dụng | CF |
|---|---|---|---|
| DL-01 | Phụ trách, sprint | Hoài Bảo = bác sĩ; Tuấn Anh = bệnh viện và phiếu. Sprint 0 là khảo sát, Sprint 4 là hoàn chỉnh luồng chính | CF-58 |
| DL-02 | Vai trò | `patient`, `doctor`, `staff`, `admin`. `staff` bắt buộc gắn `hospital_id` và chỉ thao tác trong cơ sở được phân công; không có tài khoản riêng cho thiết bị check-in | CF-10, 25, 46 |
| DL-03 | Duyệt lịch | Lịch bệnh viện tự `confirmed` sau thanh toán. Lịch bác sĩ: bác sĩ duyệt trong 30 phút, hết hạn thì `expired` và hoàn tiền. Admin chỉ ghi đè khi bật chế độ demo. Bỏ “tự duyệt sau 2 giờ” | CF-34, 39 |
| DL-04 | Hạn đặt | Bác sĩ: từ 2 giờ đến 30 ngày. Bệnh viện: từ 1 ngày đến 30 ngày | CF-37 |
| DL-05 | Giữ chỗ | 15 phút cho mọi lịch, cộng 5 phút chờ khi giao dịch chưa rõ. `store_pay` có hạn riêng đến giờ khám trừ 30 phút | CF-18, 30, 38, 42 |
| DL-06 | Giới hạn lịch | Không giao giờ trên cùng hồ sơ; không cùng chuyên khoa cùng ngày; tối đa 3 lịch còn hiệu lực mỗi hồ sơ | CF-43 |
| DL-07 | Huỷ, đổi | Tự huỷ trực tuyến khi còn từ 24 giờ trước giờ bắt đầu slot (hoàn 100% phí khám). Dưới 24 giờ phải qua Admin, hoàn 50%. Bác sĩ nghỉ đột xuất huỷ được (hoàn 100% cả hai phí). Đổi lịch là huỷ rồi đặt mới | CF-21, 31, 32, 40 |
| DL-08 | Không đến khám | Mốc: lịch bác sĩ sau giờ bắt đầu slot 15 phút; lịch bệnh viện sau giờ kết thúc slot 120 phút. Hệ thống đánh dấu đủ điều kiện, Admin xác nhận; phiếu thành `expired` | CF-01, 02, 35, 44 |
| DL-09 | Tiếp nhận, hoàn thành | Nhân viên cơ sở (`staff`) tại cơ sở được phân công hoặc Admin quét QR. `completed`: bác sĩ (lịch của mình) hoặc Admin. Lịch bệnh viện thực tế dừng ở `checked_in`; bản demo cho Admin ghi `completed`. Không có trạng thái “đang khám” | CF-24, 45 |
| DL-10 | Thanh toán | Mọi lịch đều qua thanh toán. Năm giá trị `method`; bắt buộc làm QR; `store_pay` chỉ cho lịch bệnh viện, mô phỏng bằng Admin xác nhận | CF-23, 41, 42 |
| DL-11 | Phí | Phí tiện ích cố định 20.000đ trong config (đổi code từ 10.000đ). Voucher để sau (`discount_amount` = 0, trừ vào phí khám, tối đa bằng phí khám). Làm tròn nửa lên đến 1đ. Tiền VND số nguyên `DECIMAL(12,0)`, server tính | CF-27 |
| DL-12 | Hoàn tiền | Chính sách 14 dòng (mục 5). Hệ thống tự tạo yêu cầu `requested` khi T06, T07, T08, T10, T13, T16; Admin duyệt; 6 trạng thái; không xoá giao dịch | CF-17, 20, 28, 29 |
| DL-13 | Giao dịch | Bảng `payment_transactions`, `transaction_code` unique, callback idempotent. Câu chữ là “truy vấn cổng thanh toán” | CF-19, 26 |
| DL-14 | Hồ sơ | Một cơ chế xoá mềm `deleted_at`. Xoá cứng chỉ khi chưa từng có lịch; còn lịch chờ thì chặn; đã từng có lịch thì lưu trữ. Bỏ OTP. SĐT và BHYT tuỳ chọn. Địa chỉ 3 cấp (Tỉnh/Quận/Phường) và Dân tộc bắt buộc; giám hộ khi dưới 18 tuổi; CCCD kèm nơi cấp & ngày hết hạn bắt buộc từ đủ 14 tuổi (hoặc khi có nhập CCCD). Lịch lưu `patient_snapshot` đã che | CF-04 đến 08, 11, 48 đến 51 |
| DL-15 | Tài khoản | Khoá 15 phút sau 5 lần sai trong 1 phút. Quên mật khẩu và OTP để sau | CF-52 |
| DL-16 | Khu vực | Cột `city` theo danh mục tỉnh/thành hiện hành; không có cấp quận/huyện (chờ kiểm chứng nguồn) | CF-09, 55 |
| DL-17 | Số thứ tự | Khoá đếm gồm chủ slot, chuyên khoa, ngày. Cấp lúc phát hành phiếu. Cột `queue_scope` và `queue_seq` unique | CF-14, 15 |
| DL-18 | Slot | Chủ slot đa hình (`owner_type`, `owner_id`) kèm `specialty_id`. Lịch bệnh viện dùng slot cấp ca, sức chứa theo chuyên khoa. `booked_count` cập nhật dưới `lockForUpdate` | CF-16, 59 |
| DL-19 | Phạm vi | Ngoài phạm vi: bệnh án, đánh giá, voucher, hoa hồng, SMS, email, hoàn tiền thật | CF-22, 54 |
| DL-20 | Trạng thái lịch | Chuẩn 9 trạng thái ở mục 3; mọi tài liệu dùng đúng tên | CF-47 |
| DL-21 | Mã chuẩn | `SEC-nn` thành `BR-AUTH-nn`; `AUTH-OQ-nn` thành `OQ-AUTH-nn`; `UI_OQ_nn` thành `OQ-UI-nn`; `OQ-nn` của ADM thành `OQ-ADM-nn`; `UC-AUTH-nn`, `UC-ADM-nn`; `SE001` cho ngoại lệ lịch; `EX-PAY-13` | CF-13, 26, 57 |
| DL-22 | So sánh đối thủ | Chỉ giữ nhận định có ảnh chụp có ngày hoặc liên kết; bỏ điểm tự chấm | CF-56 |
| DL-23 | RBAC | Sửa theo mục 7 | CF-20 đến 24, 32 |
| DL-24 | Múi giờ | `app.timezone` = Asia/Ho_Chi_Minh; `work_date` và giờ slot là giờ địa phương | mới |
| DL-25 | Báo cáo admin | Bốn báo cáo; doanh thu ròng = tổng thu thành công trừ tổng hoàn thành công | CF-53 |
| DL-26 | QR | `qr_token` là JWT HMAC-SHA256, cột dài 512 ký tự (255 có thể không đủ) | mới |

## Kiểm tra schema

Lệnh chỉ đọc: `php artisan medsi:schema-check`. Kiểm tra 14 bảng, tên cột, unique keys, InnoDB, quy tắc xóa FK, DECIMAL(12,0) cho tiền và qr_token 512 ký tự. Ngoại lệ có chủ đích: exam_types.hospital_id CASCADE. Booking-type được bảo vệ trong state machine và request theo quyết định fallback MySQL. Kết quả thực chạy xem [báo cáo rà soát](SPRINT4_REVIEW.md).

## Mở rộng sau Sprint ngày 05/12/2026

Theo lựa chọn 2 của người giao việc cho Fix_Dat_lich.md, schema vật lý chuyển sang [v1.2](medsi_schema_v1.2.sql), thêm 7 cột liên hệ/địa chỉ tùy chọn trong patient_profiles. Các quyết định Sprint ở trên giữ lịch sử; phần mở rộng được ghi trong [PRF_DD](PRF_DD.md) và [bàn giao](FIX_DAT_LICH_HANDOFF.md). CLI schema-check mặc định đối chiếu bản vật lý mới; dùng --schema=../docs/medsi_schema_v1.sql khi cần xem chênh lệch với bản cũ.
