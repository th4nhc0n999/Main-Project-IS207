# Kiểm chứng sửa đặt lịch 05/12/2026

Các XML là PHPUnit output thật trên medsi_test. browser.json và ảnh trong ../../images/booking-fixes được kiểm tra bằng Edge headless, API Laravel thật, MySQL dùng riêng. Không mock API. Toàn bộ profile/booking/giám hộ là dữ liệu thử.

Backend: migrate DB test độc lập có tên kết thúc _test, sau đó chạy từ backend:

~~~powershell
php -d extension=gd vendor/phpunit/phpunit/phpunit --filter='ProfileContactFieldsTest|BookingDemoPreparationTest|BookingHistoryCountsTest|HospitalBookingTicketTest|AdminSeedersTest|E15_ChildProfileAndConsentTest|E17_ProfileDeletionPolicyTest'
~~~

Browser source: browser-smoke.cjs. Cần playwright-core (có thể cài vào thư mục TEMP, đặt PLAYWRIGHT_CORE_PATH trỏ module), Edge, backend ở 127.0.0.1:8001 và frontend 127.0.0.1:5175. Backend dùng APP_ENV=local, simulator bật, QR secret chỉ dành test và một DB rỗng riêng đã migrate/seed/prepare-booking-demo; fixture đầu tiên có booking ID=1. Chạy script từ root repo; không chạy trên DB ứng dụng. Các lượt tạo form và kiểm tra sau đó đã được chạy theo từng đoạn khi sửa locator/chờ UI; bản script gom lại là nguồn để chạy lại trên fixture mới.

Các lượt test có phần trùng; không cộng các XML để quảng bá thành tổng test mới. Lint/build/Pint đã qua. Build còn cảnh báo chunk >500 kB. Migration chưa áp lên production. Xem ../../FIX_DAT_LICH_HANDOFF.md để triển khai và chuẩn bị demo.
