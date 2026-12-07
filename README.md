# MedSi — Nền tảng đặt lịch khám trực tuyến

Đồ án IS207 — Phát triển ứng dụng Web, nhóm Ctrl + AI. MedSi hỗ trợ tìm kiếm bác sĩ/bệnh viện, quản lý hồ sơ, đặt khám, thanh toán thử nghiệm, phiếu QR và quản trị vận hành.

## Tài liệu và phiên bản

- [Project Hub IS207 (Notion)](https://app.notion.com/p/PROJECT-HUB-IS207-3dbcb66ecb6080d6850becd24f6ac7bf) · [Main Project](https://app.notion.com/p/MAIN-PROJECT-3ddcb66ecb608097a6b6de239d57bf62)
- [Tài liệu Sprint 3 (Drive)](https://drive.google.com/drive/folders/1irQuRvy12_fDtlqq3K5O3UNg3CLoJDgK)
- [Baseline nghiệp vụ](docs/MedSi_Tai_lieu_thong_nhat_v0.1.md) · [Schema v1.1](docs/medsi_schema_v1.sql) · [E01–E18 và phân công Sprint 4](docs/SPR4-requirement.md)
- [Hồ sơ bàn giao](docs/submission/README.md) · [Quản lý dự án và đóng góp](docs/submission/05-quan-ly-du-an.md)

Hiện trạng đối chiếu ngày 03/12/2026: mã nguồn commit `617f1d5` (`feature/payment`); `origin/main` tại thời điểm kiểm tra là `33de38f`. Chưa phải xác nhận phiên bản nộp cuối cùng. Có mã nguồn không đồng nghĩa đã vượt qua kiểm thử tích hợp/deploy.

## Công nghệ và phạm vi

- Frontend: React 19, Vite 8, React Router, Tailwind CSS, Axios.
- Backend: Laravel 12, PHP 8.2+, Sanctum, REST API; MySQL 8.0.16+ (InnoDB).
- Vai trò: khách (không có tài khoản), bệnh nhân, bác sĩ, staff thuộc cơ sở và admin.
- 14 bảng nghiệp vụ: `users`, `patient_profiles`, `patient_consents`, `specialties`, `hospitals`, `doctors`, `exam_types`, `slots`, `bookings`, `payments`, `payment_transactions`, `refunds`, `tickets`, `audit_logs`; Sanctum có bảng kỹ thuật riêng.
- Quy tắc baseline: giữ chỗ 15 phút, phí tiện ích 20.000 VND, hạn tự hủy 24 giờ, thời gian phê duyệt lịch bác sĩ 30 phút; múi giờ Asia/Ho_Chi_Minh.

Backend có API xác thực, hồ sơ, danh mục, đặt khám, thanh toán, phiếu khám, check-in, quản trị và bốn báo cáo. Giao diện đặt khám/thanh toán đã có kết nối API; giao diện báo cáo quản trị và E2E trên bản triển khai cần nghiệm thu. Thanh toán dùng demo/sandbox, không dùng tiền thật.

## Cài đặt và chạy local

Yêu cầu PHP 8.2+ (pdo_mysql, mbstring, gd và các extension theo Composer), Composer 2, MySQL 8.0.16+, Node.js 22.13+ (hoặc 20.19+ tương thích Vite 8), npm.

### 1. Backend và dữ liệu mẫu

Tạo database MySQL mới, rỗng dành riêng cho demo local, ví dụ `medsi_demo`. Không chạy migration/seed trên DB thật hay schema cũ; chưa có quy trình tự động nâng cấp dữ liệu legacy.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Trên Windows có thể dùng `Copy-Item .env.example .env`. Không ghi đè .env đã thiết lập. Cấu hình:

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://localhost:5173
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=medsi_demo
DB_USERNAME=<tài khoản MySQL local>
DB_PASSWORD=<mật khẩu MySQL local>
PAYMENT_DEMO_GATEWAY_ENABLED=true
```

```bash
php artisan config:clear
php artisan migrate --seed
php artisan serve
```

DatabaseSeeder gọi sáu seeder: chuyên khoa, bệnh viện, người dùng, bác sĩ, loại khám và slot. Có 14 chuyên khoa, 6 bệnh viện, 18 bác sĩ theo seeder; slot có ngày tương đối tại thời điểm seed, không bảo đảm mọi cơ sở có lịch còn chỗ. Kiểm tra ca tương lai và tạo hồ sơ bệnh nhân giả có consent khi cần. Không seed lại DB đang phục vụ người dùng vì một số seeder cập nhật bản ghi.

Mở terminal backend thứ hai và chạy `php artisan schedule:work` để xử lý hết hạn. Kiểm tra `http://127.0.0.1:8000/api/health` (mong đợi `{"status":"ok"}`).

### 2. Frontend

Từ thư mục gốc, mở terminal khác:

```bash
cd frontend
npm ci
cp .env.example .env
npm run dev
```

Đặt `VITE_API_BASE_URL=http://127.0.0.1:8000/api` trong frontend/.env. Mở URL Vite hiển thị (thường là http://localhost:5173). Không commit .env, access token hoặc khóa MoMo.

### 3. Tài khoản demo local

Các email được tạo bởi [UserSeeder](backend/database/seeders/UserSeeder.php). Mật khẩu khởi tạo dành cho dữ liệu mẫu nằm trong chính seeder, chỉ dùng trên database demo local; không coi chúng là thông tin đăng nhập của bản triển khai.

| Vai trò | Email mẫu | Phạm vi |
|---|---|---|
| Bệnh nhân | patient1@medsi.vn, patient2@medsi.vn, patient3@medsi.vn | Hồ sơ, đặt và xem lịch |
| Bệnh nhân (Demo E15/E17) | demo.profile@medsi.vn | 5 hồ sơ, 4 lịch khám đủ case E15/E17 (mật khẩu trong `DemoProfileTestSeeder`; trên môi trường deploy chạy `php artisan db:seed --class=DemoProfileTestSeeder --force` khi cần) |
| Bác sĩ | doctor1@medsi.vn, doctor2@medsi.vn, doctor3@medsi.vn | Ca khám được phân công |
| Staff | staff.choray@medsi.vn, staff.bachmai@medsi.vn | Check-in tại cơ sở phụ trách |
| Admin | admin@medsi.vn | Quản trị danh mục, ca khám |

Demo bệnh nhân: đăng nhập, tạo/chọn hồ sơ có consent, chọn bác sĩ hoặc bệnh viện có slot còn chỗ, xác nhận, thanh toán sandbox; xem phiếu QR, check-in bằng staff đúng cơ sở. Lịch bác sĩ cần phê duyệt trước check-in. Không sử dụng thông tin bệnh nhân thật.

## Triển khai và nghiệm thu

| Hạng mục | Đường dẫn / trạng thái |
|---|---|
| GitHub | [Mini-Project-IS207](https://github.com/th4nhc0n999/Mini-Project-IS207) |
| Frontend (Vercel) | Cần Dev Lead xác nhận URL chính thức |
| Backend (Render) | Cần Dev Lead xác nhận URL chính thức, kiểm tra /api/health |
| Project Hub | [Notion](https://app.notion.com/p/PROJECT-HUB-IS207-3dbcb66ecb6080d6850becd24f6ac7bf); cần xác nhận quyền xem cho giảng viên |
| Slide | Chờ link bản cuối |

Frontend dùng frontend/vercel.json để rewrite SPA; cấu hình VITE_API_BASE_URL tới API HTTPS. Backend có backend/Dockerfile và backend/docker-entrypoint.sh cho Render, bao gồm scheduler. Cấu hình APP_KEY, APP_URL, FRONTEND_URL, DB và sandbox gateway bằng biến môi trường của dịch vụ. Tài khoản demo triển khai phải được tạo riêng và xác nhận bởi nhóm; không seed mật khẩu mặc định lên môi trường công khai.

## Kiểm thử

Tạo DB riêng `medsi_test` và thiết lập MySQL credentials trong môi trường test; PHPUnit mặc định MySQL. Các test dùng RefreshDatabase có thể thay đổi dữ liệu test.

```bash
cd backend
php artisan test
```

Concurrency E13 yêu cầu MySQL/InnoDB và DB tên kết thúc bằng _test:

```bash
RUN_MYSQL_CONCURRENCY_TESTS=1 DB_DATABASE=medsi_test php artisan test --filter=BookingConcurrencyTest
```

PowerShell:

```powershell
$env:RUN_MYSQL_CONCURRENCY_TESTS='1'
$env:DB_DATABASE='medsi_test'
php artisan test --filter=BookingConcurrencyTest
Remove-Item Env:RUN_MYSQL_CONCURRENCY_TESTS
Remove-Item Env:DB_DATABASE
```

```bash
cd frontend
npm run lint
npm run build
```

Không chạy migrate:fresh trên DB dùng chung hoặc chứa dữ liệu cần giữ. Hồ sơ nộp cần đính kèm log/ảnh E2E, kết quả MySQL, commit đã deploy và ảnh báo cáo admin lấy dữ liệu API; xem [checklist bàn giao](docs/submission/README.md).
