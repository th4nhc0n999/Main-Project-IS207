# Bàn giao luồng AUTH và scheduler — 02/12/2026

Phạm vi: S4-05, S4-06, S4-10..15, S4-35. Căn cứ: [baseline](MedSi_Tai_lieu_thong_nhat_v0.1.md), [BR-AUTH](BR-AUTH.md), [tiêu chí E2E](SPR4-requirement.md).

## Triển khai

| Việc | Điểm tích hợp |
|---|---|
| S4-05 | `ProcessBookingExpiriesJob`, lệnh `medsi:process-expiries`, lịch mỗi phút với `withoutOverlapping`. T03/T07 qua `BookingStateMachine`; `RefundService` tạo một yêu cầu hoàn trong transaction. No-show chỉ ghi dấu đủ điều kiện một lần dưới khóa slot/booking. |
| S4-06 | `AuditLogger`, `AuditEvent`, guard append-only của `AuditLog`. AU-10..16 do state machine ghi; AU-06/07/09 do dịch vụ hồ sơ ghi; AU-17/18 do dịch vụ thanh toán/hoàn tiền; AU-19 trong quản lý slot; AU-01..05/20 trong xác thực/quản trị tài khoản. |
| S4-10 | Middleware trạng thái/vai trò/cơ sở; `BookingPolicy`, `PatientProfilePolicy`; truy vấn danh sách lọc theo chủ sở hữu, bác sĩ hoặc cơ sở. Staff phải có hospital_id và dùng QR hợp lệ khi tiếp nhận. |
| S4-11 | RateLimiter theo email chuẩn hóa; khóa 15 phút sau 5 lần sai trong cửa sổ 60 giây, xóa Sanctum token; thông báo sai chung; chỉ đúng mật khẩu mới nhận số phút khóa. Khóa dòng users khi xử lý đăng nhập. |
| S4-12 | Admin liên kết một hồ sơ bác sĩ chưa có tài khoản với user doctor/pending. Tài khoản pending chỉ được đổi mật khẩu hoặc đăng xuất. Mật khẩu mới khác mật khẩu tạm, có xác nhận, ít nhất 8 ký tự. |
| S4-35 | Hủy hộ chọn đúng T04/T08/T10/T13; checked_in/completed/no_show qua state machine, bắt buộc lý do, ghi actor và lý do trong audit. API cập nhật trạng thái cũ cũng đi qua cùng state machine. |
| S4-13..15 | BR-AUTH đã có AUTH_STM bốn trạng thái và AUTH_AUDIT 20 sự kiện; cập nhật CF-40/50/52/57, RBAC mục 7; CMN_MIN và khung Chương 2 đồng bộ. |

Không thêm cột, bảng hay thay tham số baseline. `actor_type` giữ đúng enum vật lý user/system/gateway; vai trò nghiệp vụ truy qua actor_id và actor_role trong sự kiện lịch.

## API chính

| Phương thức | Đường dẫn dưới `/api` | Điều kiện |
|---|---|---|
| POST | `/auth/login` | Email, password; đúng mật khẩu trong thời gian khóa trả 403 + remaining_minutes |
| POST | `/auth/first-login-change-password` | Bearer token pending; current_password, new_password, new_password_confirmation |
| POST | `/admin/doctors/account` | Admin active; doctor_id, name, email, password tạm |
| POST | `/admin/bookings/{id}/cancel` | Admin active; reason bắt buộc, reason_code tùy chọn |
| POST | `/admin/bookings/{id}/check-in`, `/complete`, `/no-show` | Admin active; reason bắt buộc; state machine kiểm tra trạng thái/ngày/mốc thời gian |
| POST | `/staff/bookings/{booking}/check-in` | Staff active đúng cơ sở; qr_token bắt buộc, phải khớp phiếu của booking |

Hủy dưới 24 giờ theo T08/T10: hoàn 50% phí khám sau giảm giá, không hoàn tiện ích. T13: hoàn đủ hai phí và không giảm booked_count. Duyệt thay bác sĩ và completed lịch bệnh viện chỉ khi cờ `payment.demo_gateway.enabled` hiện có bật.

## Vận hành và bảo vệ audit

Tại `backend`, cài dependency từ composer.lock, bật extension GD trong môi trường PHP chạy QR. Cấu hình APP_TIMEZONE theo baseline là Asia/Ho_Chi_Minh. Cần MEDSI_QR_SECRET hợp lệ; không đưa secret vào tài liệu/log.

- Phát triển: `php artisan schedule:work`.
- Máy chủ: cron/Windows Task Scheduler gọi `php artisan schedule:run` mỗi phút từ thư mục backend. Dùng cache chia sẻ, bền vững giữa các worker để RateLimiter và khóa scheduler hoạt động xuyên tiến trình.
- Chạy kiểm tra thủ công: `php artisan medsi:process-expiries`.
- Job không tự xác nhận no_show. Admin xác nhận sau khi kiểm tra bệnh nhân chưa đến.

Runtime DB phải có SELECT/INSERT trên audit_logs, không có UPDATE/DELETE và không có quyền DDL. Quyền MySQL được cộng dồn: chỉ REVOKE ở mức bảng không vô hiệu hóa GRANT UPDATE/DELETE ở mức database. Dùng tài khoản migration riêng và cấp quyền runtime theo từng bảng. Script [audit_append_only.sql](../backend/database/security/audit_append_only.sql) cung cấp trigger chặn UPDATE/DELETE để DBA triển khai bổ sung. Script chưa được áp dụng lên DB ứng dụng trong phiên này; guard Eloquent không thể chặn người có quyền SQL trực tiếp hoặc DROP/TRUNCATE.

CF-50: API hồ sơ giữ ba số đầu/ba số cuối CCCD và chỉ ba số cuối SĐT; mã quá ngắn được che toàn bộ. Logger che khóa nhạy cảm đệ quy, kể cả object/key camelCase, CCCD 12 chữ số/JWT trong reason và các trường văn bản; không truyền mật khẩu/token vào nội dung tự do. Mã token_id là ID bản ghi, không phải giá trị token. Audit có lỗi phải làm thất bại giao dịch nghiệp vụ.

## Nghiệm thu

Bộ kiểm thử chính: `backend/tests/Feature/AuthSchedulerAcceptanceTest.php`; chạy trên database MySQL riêng có tên kết thúc `_test`, đã migrate. Test bao giao dịch rồi rollback dữ liệu. Không chạy `migrate:fresh` trên DB ứng dụng.

```powershell
php -d extension=gd vendor/phpunit/phpunit/phpunit --filter='AuthSchedulerAcceptanceTest|HospitalBookingTicketTest'
php artisan test --compact --testsuite=Unit
```

Phủ: E03 (15 phút, grace 5 phút, chạy lặp); E06 (30 phút, một refund 220.000đ, rollback khi audit lỗi); E16 (5 sai, thu hồi token, thời gian khóa, mở khóa, cửa sổ mới). Hồi quy thêm pending sau khóa, đổi mật khẩu đầu tiên, tạo tài khoản bác sĩ, phân quyền chéo, check-in staff, lý do thủ công, hai mốc no-show, hủy hộ, che audit và chặn sửa audit.

Kết quả xác nhận ngày 02/12/2026:

| Kiểm tra | Kết quả |
|---|---|
| Unit | 82 passed, 119 assertions |
| AuthSchedulerAcceptanceTest | 15 ca chính đạt trong lượt tích hợp; ca đăng xuất bổ sung đạt trong lượt kiểm tra cuối |
| HospitalBookingTicketTest | 16 ca đạt trong lượt tích hợp; ca quyền lịch sử/xuất QR được sửa và chạy lại đạt |
| E15/E17 hồ sơ và consent | 2 ca đạt trong lượt kiểm tra cuối |
| Lượt kiểm tra cuối (quyền lịch sử/QR, logout, E15, E17) | 4 passed, 68 assertions |
| Pint và git diff --check | Đạt; Git chỉ cảnh báo chuẩn hóa LF/CRLF cho các tài liệu cũ |
| Scheduler và route | schedule:list xác nhận mỗi phút; route:list xác nhận API staff check-in |

Tổng cộng 35 ca tích hợp khác nhau đã đạt qua các lượt chạy; E03/E06/E16 đã được kiểm tra trên MySQL. Không chạy toàn bộ feature suite hoặc các bài cạnh tranh đa tiến trình trong phiên này. Các kiểm thử dùng database riêng medsi_test trên kết nối MySQL cấu hình của dự án; không thay database ứng dụng. Dữ liệu fixture của các ca kiểm thử được rollback.

Lệnh trực tiếp PHPUnit phía trên giữ extension GD trong tiến trình chạy test; artisan test khởi tạo tiến trình con và không kế thừa tùy chọn -d extension=gd. Thư viện JWT/QR đã được cài theo composer.lock, không cập nhật phiên bản dependency.

## Bằng chứng họp, phỏng vấn và tài liệu

[CMN_MIN](CMN_MIN.md) chứa bảy biên bản và hai nhật ký phỏng vấn UI-LOG-01/UI-LOG-02, được người giao việc xác nhận ngày 02/12/2026. Đây là bằng chứng đã có của nhóm, không phải các cuộc phỏng vấn mới được thực hiện bởi công cụ. [CH2_Framework](CH2_Framework.md) giữ khung 11 mục và nội dung phần Công phụ trách 2.1/2.2/2.4.
