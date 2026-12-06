# Kiểm chứng sửa thanh toán — 05/12/2026

Các XML là kết quả PHPUnit thực trên MySQL medsi_test, guard tên DB _test, transaction và dữ liệu giả. integration.xml: 68 test/653 assertions/0 skipped. unit.xml: 82/119. final-refund.xml: 3/20. regression.xml là lượt 14 test ban đầu trước khi bổ sung thêm 3 ca vào bộ tích hợp. Không cộng các lượt có test trùng thành tổng mới.

Các case MoMo dùng Http::fake và preventStrayRequests; không gửi giao dịch hoặc truy vấn tới cổng ngoài, không dùng thông tin đối tác thật. Các kiểm tra chính bao gồm IPN sai chữ ký, receipt đổi/mất, failed → success đến muộn, lặp receipt/refund, cờ demo đổi hai chiều, create QR lỗi/timeout, query nền bị giới hạn.

Chạy backend từ thư mục backend, PHP với GD, DB test độc lập đã migrate:

~~~powershell
php -d extension=gd vendor/phpunit/phpunit/phpunit --filter=PaymentBugRegressionTest
~~~

Clock unit phía frontend: node --test frontend/tests/cancellation-time.test.js. ESLint/build/Pint đều qua; build còn cảnh báo chunk JS khoảng 609 kB.

Browser: Edge headless với backend local :8001 và Vite :5175, simulator bật và một MySQL rỗng riêng đã migrate/seed. browser-smoke.cjs là nguồn để chạy lại từ root với playwright-core (có thể cài tách trong TEMP rồi đặt PLAYWRIGHT_CORE_PATH). Fixture cần DB riêng mới để ID khởi đầu; chỉ có dữ liệu giả.

Các thao tác tạo hồ sơ bệnh viện, trả tiền simulator và retry dùng API thật. PAY-BUG-12 chỉ can thiệp server_time của response history và clock browser để kiểm tra trước/sau mốc trong hai giây, không giả kết quả hạch toán. Luồng chạy được chia thành lượt nghiệp vụ và lượt clock khi sửa cách chờ timer trong test; browser.json ghi rõ các case của lượt đầu và lượt sau.

Ảnh đã xem ở ../../images/payment-fixes. Bản Vercel chưa được deploy/kiểm tra lại. Không có migration mới cho payment; migration profile của đợt trước vẫn độc lập.
