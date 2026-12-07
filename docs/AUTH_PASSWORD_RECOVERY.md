# Khôi phục mật khẩu MedSi — 07/12/2026

Theo yêu cầu bổ sung của người giao việc, tính năng quên mật khẩu được triển khai ngoài phạm vi “để sau” của baseline cũ. Dùng Password Broker Laravel 12 và bảng kỹ thuật `password_reset_tokens`; không thay bảng nghiệp vụ `users`.

## Luồng sử dụng

1. Tại trang đăng nhập chọn **Quên mật khẩu?**, nhập email.
2. `POST /api/auth/forgot-password` luôn trả cùng thông báo cho email tồn tại, không tồn tại hoặc tài khoản disabled. Lỗi gửi mail cũng không tiết lộ tình trạng tài khoản. Giới hạn 5 request/phút/IP; broker giới hạn gửi lại cho cùng tài khoản trong 60 giây.
3. Email chứa liên kết tới `FRONTEND_URL/reset-password#token=...&email=...`. Token nằm trong fragment để không gửi tới web server qua URL/Referer; frontend gửi token qua body khi đặt lại mật khẩu. Liên kết giữ được khi reload form và được xóa khỏi URL sau khi thành công.
4. Nhập mật khẩu mới 8–128 ký tự và xác nhận; `POST /api/auth/reset-password` kiểm tra email/token/thời hạn. Giới hạn 10 request/phút/IP. Token chỉ có hiệu lực 60 phút, dùng một lần; gửi lại sau thời gian chờ thay thế token cũ.
5. Dưới khóa dòng user và transaction, cập nhật hash mật khẩu, xóa toàn bộ Sanctum token và ghi audit AU-05 không chứa mật khẩu/reset token. Thành công không tự cấp phiên mới; frontend xóa phiên cũ và hướng dẫn đăng nhập lại. Nếu audit thất bại, toàn bộ cập nhật/thu hồi/tiêu thụ token rollback.

Tài khoản disabled không nhận email và không được reset. Pending vẫn pending và phải đổi mật khẩu đầu tiên sau khi đăng nhập. Locked vẫn giữ khóa và số lần sai; reset không cho bỏ qua khóa 15 phút. Các tài khoản active, gồm bệnh nhân, bác sĩ, staff và admin, dùng cùng cơ chế xác minh hộp thư.

## Triển khai

Trong thư mục backend trên server, chạy:

```bash
php artisan migrate --force
php artisan config:clear
```

Khai báo đúng URL frontend và tài khoản SMTP do đơn vị vận hành cấp trong biến môi trường của server (không commit bí mật):

```dotenv
FRONTEND_URL=https://ten-mien-frontend-cua-ban
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.nha-cung-cap-cua-ban
MAIL_PORT=465
MAIL_USERNAME=ten-dang-nhap-smtp
MAIL_PASSWORD=mat-khau-ung-dung-hoac-smtp
MAIL_FROM_ADDRESS=no-reply@ten-mien-cua-ban
MAIL_FROM_NAME=MedSi
```

Dùng scheme/cổng do nhà cung cấp SMTP chỉ định; cấu hình trên minh họa SMTPS 465. Nếu nhà cung cấp dùng STARTTLS 587, dùng scheme `smtp` và cổng `587`. Hiện gửi đồng bộ, không cần queue worker. Không gửi mail thật khi chạy bộ test: Notification được fake.

`MAIL_MAILER=log` ở local chỉ ghi email vào log để phát triển; liên kết chứa bí mật dùng một lần, không chia sẻ log đó. Production từ chối cấu hình log/array/failover bằng HTTP 503 để tránh ghi liên kết thay vì gửi email. Khi SMTP thực tế lỗi, hệ thống ghi cảnh báo chung không chứa recipient, token hay payload lỗi SMTP; cần quản trị viên theo dõi và người dùng yêu cầu gửi lại.

Chưa thay biến môi trường/DB production hoặc gửi mail ra ngoài trong phiên phát triển này. Thử gửi nhận email thực tế trên server sau khi vận hành cấu hình SMTP và deploy là bước xác nhận còn lại.

## Kiểm tra

`backend/tests/Feature/PasswordRecoveryTest.php` chạy trên MySQL riêng có tên kết thúc `_test`, migration mới được áp vào DB test trước transaction, dữ liệu kiểm thử rollback. Phủ thông báo chung, không lộ token trong DB/audit, liên kết đúng domain, reset thành công, thu hồi phiên, token một lần/sai/email khác/hết hạn/thay thế, disabled/pending/locked, rollback khi audit lỗi, validation và rate limit.

Kết quả ngày 07/12/2026: PasswordRecoveryTest (9 ca) và AuthRateLimitAndLockoutTest (4 ca) đạt **13/13, 96 assertions**. Đã kiểm tra cả reset cho admin/staff giữ nguyên role/phạm vi cơ sở và chặn mailer log ở production. Hai API dùng named RateLimiter riêng để không dùng chung hạn mức. Frontend ESLint và production build đạt; vẫn có cảnh báo bundle >500 kB. Pint và kiểm tra cú pháp PHP đạt. Log PHPUnit của phiên nằm tại `%TEMP%/medsi-password-recovery-tests.xml`. Chưa chạy nghiệm thu trình duyệt hoặc gửi/nhận SMTP thật trong lần này.

Tham chiếu kỹ thuật: tài liệu chính thức Laravel 12 về Password Broker tại https://laravel.com/php/docs/12.x/passwords; hiện thực đối chiếu với package trong `backend/vendor`.
