# Sprint 4 verification — 03/12/2026

Các XML là output PHPUnit thật, không phải test plan. full-tests.xml chạy trước hai regression cuối; gap-tests và các lượt cuối ghi riêng, không cộng test chạy lặp thành tổng. Đường dẫn Windows trong JUnit phản ánh workspace lúc chạy. Không có export dữ liệu bệnh nhân hoặc thông tin kết nối DB.

Chạy từ backend với PHP 8.2+, extension GD/PDO MySQL và DB test độc lập, tên kết thúc _test. Cấu hình thông tin kết nối bằng biến môi trường riêng; không dùng DB ứng dụng. Các suite opt-in concurrency/review cần bật:

~~~powershell
$env:RUN_BKD_MYSQL_TESTS='1'
$env:RUN_MYSQL_CONCURRENCY_TESTS='1'
$env:RUN_BKD_REVIEW_TESTS='1'
php -d extension=gd vendor/phpunit/phpunit/phpunit
php artisan medsi:schema-check
php vendor/bin/pint --dirty
~~~

Từ root: npm --prefix frontend run lint; npm --prefix frontend run build. Hai lệnh đã thành công; build cảnh báo chunk JS 622 kB trước gzip. Không sửa dependency manifests hoặc lockfiles.

Browser sử dụng Edge headless, Laravel local và Vite local nối một MySQL DB được tạo riêng trong phiên, dữ liệu seed giả. Có thanh toán simulator nội bộ được bật chủ động cho acceptance. E01/E02 thao tác trên UI; API đọc lại kiểm chứng trạng thái. E18 có quyền vị trí thật của browser với tọa độ fixture; không mock API. ui-results.json ghi activation, booking IDs và kết quả. Ảnh nằm ở ../../images/sprint4-ui.

contrast.json dùng axe-core color-contrast trên sáu route sau khi API trả dữ liệu; 0 violations/incomplete. Không mở rộng kết luận thành WCAG certification. OpenStreetMap iframe không tải thành công trong ảnh E18; danh sách API vẫn hoạt động.

Schema checker chỉ so các hạng mục được ghi trong command; không chứng minh toàn bộ DDL tương đương. Production audit DB grants chưa được thay đổi.
