# MedSi — Nền tảng đặt lịch khám trực tuyến

Đồ án IS207 — Phát triển ứng dụng Web, lớp IS207.R11, nhóm CtrlAI. Giảng viên hướng dẫn: ThS. Tạ Việt Phương. MedSi hỗ trợ tìm kiếm bác sĩ/bệnh viện, quản lý hồ sơ, đặt khám, thanh toán thử nghiệm, phiếu QR và quản trị vận hành.

**Truy cập nhanh:** Website https://main-project-is-207.vercel.app · API https://medsi-backend.onrender.com/api (kiểm tra `GET /api/health`) · Repository https://github.com/th4nhc0n999/Main-Project-IS207

## Thành viên

| Họ và tên | MSSV | Phụ trách chính |
|---|---|---|
| Nguyễn Phước An (Trưởng nhóm) | 24520064 | CSDL, state machine, kiểm thử |
| Vũ Trọng Tuấn Anh | 24520138 | Đặt lịch bệnh viện, phiếu khám, check-in |
| Mai Đào Hoài Bảo | 24520162 | Đặt lịch bác sĩ |
| Nguyễn Thành Công | 24520233 | Xác thực, phân quyền, triển khai |
| Lê Thành Hiệu | 24520496 | Hồ sơ bệnh nhân |
| Nguyễn Quốc Huy | 24520684 | Giao diện, tìm kiếm Gần tôi |
| Trần Hoàng Huy | 24520700 | Quản trị, báo cáo |
| Phạm Đăng Khôi | 24520866 | Thanh toán, hoàn tiền |

## Tài liệu và phiên bản

- [Project Hub IS207 (Notion)](https://app.notion.com/p/PROJECT-HUB-IS207-3dbcb66ecb6080d6850becd24f6ac7bf) · [Main Project](https://app.notion.com/p/MAIN-PROJECT-3ddcb66ecb608097a6b6de239d57bf62)
- [Tài liệu Sprint 3 (Drive)](https://drive.google.com/drive/folders/1irQuRvy12_fDtlqq3K5O3UNg3CLoJDgK)
- [Baseline nghiệp vụ](docs/MedSi_Tai_lieu_thong_nhat_v0.1.md) · [Schema v1.2](docs/medsi_schema_v1.2.sql) · [E01–E18 và phân công Sprint 4](docs/SPR4-requirement.md)
- [ERD](docs/ERD.md)

Phiên bản nộp: nhánh `main`, commit `c8ce82b` (07/12/2026), đang chạy trên bản triển khai Vercel/Render/Aiven.

## Công nghệ và phạm vi

- Frontend: React 19, Vite 8, React Router, Tailwind CSS, Axios.
- Backend: Laravel 12, PHP 8.2+, Sanctum, REST API; MySQL 8.0.16+ (InnoDB).
- Vai trò: khách (không có tài khoản), bệnh nhân, bác sĩ, staff thuộc cơ sở và admin.
- 14 bảng nghiệp vụ: `users`, `patient_profiles`, `patient_consents`, `specialties`, `hospitals`, `doctors`, `exam_types`, `slots`, `bookings`, `payments`, `payment_transactions`, `refunds`, `tickets`, `audit_logs`; Sanctum có bảng kỹ thuật riêng.
- Quy tắc baseline: giữ chỗ 15 phút, phí tiện ích 20.000 VND, hạn tự hủy 24 giờ, thời gian phê duyệt lịch bác sĩ 30 phút; múi giờ Asia/Ho_Chi_Minh.

Backend có API xác thực, hồ sơ, danh mục, đặt khám, thanh toán, phiếu khám, check-in, quản trị và bốn báo cáo; frontend đã kết nối API thật cho toàn bộ các luồng. Thanh toán dùng MoMo Sandbox / VietQR demo, không dùng tiền thật.

## Cấu trúc project

```text
Main-Project-IS207/
├── backend/                 # Laravel 12 REST API
│   ├── app/Http/            # Controllers, Middleware, Requests, Resources
│   ├── app/Services/        # BookingStateMachine, thanh toán, hoàn tiền, phiếu/QR, Admin
│   ├── app/Models/          # Eloquent models (14 bảng nghiệp vụ)
│   ├── app/Policies/        # Phân quyền theo đối tượng
│   ├── config/medsi.php     # Tham số nghiệp vụ (giữ chỗ, hoàn tiền, phí...)
│   ├── database/migrations/ # Tạo cấu trúc CSDL
│   ├── database/seeders/    # Dữ liệu mẫu
│   ├── routes/api.php       # Khai báo API
│   ├── tests/               # PHPUnit Feature/Unit + E2E E01–E18
│   ├── Dockerfile, docker-entrypoint.sh  # Đóng gói triển khai Render
├── frontend/                # React 19 + Vite SPA
│   ├── src/pages/           # Màn hình theo vai trò
│   ├── src/components/      # Thành phần giao diện dùng chung
│   ├── src/api/             # Axios client gọi backend
│   └── vercel.json          # Rewrite SPA trên Vercel
└── docs/                    # Tài liệu phân tích, thiết kế nghiệp vụ, ERD
```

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

Các email được tạo bởi [UserSeeder](backend/database/seeders/UserSeeder.php); mật khẩu khởi tạo của dữ liệu mẫu nằm trong chính seeder. Bản triển khai dùng cùng bộ tài khoản demo này (toàn bộ là dữ liệu giả).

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
| GitHub | [th4nhc0n999/Main-Project-IS207](https://github.com/th4nhc0n999/Main-Project-IS207) |
| Frontend (Vercel) | https://main-project-is-207.vercel.app |
| Backend (Render, Docker) | https://medsi-backend.onrender.com/api — kiểm tra `GET /api/health` → `{"status":"ok"}` |
| CSDL (Aiven) | MySQL 8.4, kết nối SSL qua `backend/ca.pem` |
| Project Hub | [Notion](https://app.notion.com/p/PROJECT-HUB-IS207-3dbcb66ecb6080d6850becd24f6ac7bf) |

Quy trình triển khai: (1) tạo MySQL trên Aiven và lấy thông tin kết nối; (2) Render build image từ `backend/Dockerfile` (php:8.2-apache), nạp biến môi trường `APP_KEY`, `DB_*`, `MYSQL_ATTR_SSL_CA`, `FRONTEND_URL`; `docker-entrypoint.sh` chạy `migrate --force`, seed demo, vòng lặp `schedule:run` mỗi 60 giây rồi khởi động Apache; (3) frontend đổi `VITE_API_BASE_URL` sang URL Render và deploy lên Vercel. Render gói miễn phí sẽ ngủ khi không có truy cập: mở URL backend trước khi demo khoảng 1 phút.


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
