# Bàn giao sửa luồng đặt lịch — 05/12/2026

## Bổ sung lịch bệnh viện cuốn chiếu — 05/12/2026

Theo xác nhận của người giao việc, “24/7” là luôn có lịch để đặt trực tuyến, với **ca sáng/chiều mỗi ngày**, không phải khám suốt ngày đêm.

- `HospitalSlotAvailabilityService` bổ sung các ca còn thiếu cho mọi bệnh viện chưa xóa, theo chuyên khoa của dịch vụ khám chưa xóa. Dịch vụ khám tổng quát không gắn chuyên khoa hỗ trợ các chuyên khoa trong danh mục.
- Mặc định: sáng 07:30–11:30 (50 chỗ), chiều 13:00–16:30 (40 chỗ), cả thứ Bảy/Chủ nhật. Cấu hình ở `medsi.hospital_schedule`; có thể tắt bằng `MEDSI_HOSPITAL_ROLLING_SCHEDULE=false`.
- Duy trì 7 ngày có thể đặt kế tiếp theo giờ Việt Nam, vẫn tuân thủ đặt trước tối thiểu 24 giờ và giới hạn đặt trước 30 ngày. Nếu giờ bắt đầu ca ngày mai đã cách hiện tại dưới 24 giờ thì ca đó không được hiển thị; sau cutoff của cả hai ca, cửa sổ bắt đầu từ ngày tiếp theo.
- Scheduler chạy `medsi:ensure-hospital-slots` mỗi phút. API lấy lựa chọn/ca khám cũng bổ sung lịch ngay khi truy cập, giúp phục hồi sau deploy hoặc scheduler gián đoạn. Container hiện có vòng chạy `schedule:run` mỗi phút.
- Chạy lặp không tạo trùng, không đặt lại số người đã đặt, sức chứa hoặc trạng thái. Ca thủ công trùng khoảng giờ, ca đầy và ca bị khóa được giữ nguyên, không tạo ca khác chồng lên để vượt khóa. Đóng ca bằng trạng thái `blocked`; xóa ca sẽ khiến cơ chế bổ sung tạo lại ca mặc định còn thiếu.
- Thêm ca tự động có audit AU-19 do system, ghi số lượng và khoảng ngày; chạy lại không có thay đổi thì không ghi audit thêm.

Không có migration mới cho phần này. Sau khi deploy code có thể chạy ngay trong thư mục `backend` trên server:

```bash
php artisan medsi:ensure-hospital-slots
```

Không cần chạy lại toàn bộ seeder hoặc import lại database.

Kiểm tra phần bổ sung: 22 bài kiểm thử lịch bệnh viện/phiếu khám và lịch cuốn chiếu đạt 218 assertions; bài kiểm tra bổ sung tại mốc đúng 24 giờ và sau cutoff 1 giây đạt 12 assertions. Pint đạt cho service, command, controller, cấu hình, scheduler và bộ test mới. `schedule:list` nhận diện tác vụ bổ sung lịch mỗi phút. Kiểm thử dùng MySQL `medsi_test` có kiểm tra tên database và rollback, không cập nhật database triển khai.

Nguồn yêu cầu: Fix_Dat_lich.md trong Downloads. Người giao việc chọn **lựa chọn 2: bổ sung lưu toàn bộ trường trên form vào database/API** (sau đó bổ sung migration cột `identity_card_issue_place`, `identity_card_expiry_date` và quy tắc đồng bộ: Địa chỉ 3 cấp + Dân tộc bắt buộc; CCCD kèm Nơi cấp & Ngày hết hạn bắt buộc từ đủ 14 tuổi hoặc khi có nhập CCCD; giám hộ bắt buộc dưới 18 tuổi; SĐT/BHYT/địa chỉ cụ thể/nghề nghiệp/email giữ tùy chọn). Không gỡ đặt khám bệnh viện/trả tại cơ sở và không đổi quyền tiếp nhận tại phòng khám tư.

## Đối soát tám việc

| Việc | Thay đổi và nghiệm thu |
|---|---|
| Ca khám mẫu | SlotSeeder tạo ca 30 phút/capacity 1 cho tất cả bác sĩ trong 7 ngày tới. Chạy lại không ghi đè count/status/capacity của ca đã có. CLI medsi:prepare-booking-demo thêm ca còn chỗ cách ít nhất 120 phút, cùng một booking đã thanh toán giả lập, được bác sĩ duyệt và có phiếu. DemoProfileTestSeeder tạo sẵn 1 acc all-in-one (`demo.profile@medsi.vn`) gồm 5 hồ sơ, 4 lịch khám (gồm E17-1/E17-2/E17-3, trẻ nhỏ `< 14` tuổi và hồ sơ `checked_in`, còn chỗ tạo mới E15). |
| Lưu trường hồ sơ | Migration thêm `province`, `district`, `ward`, `address`, `ethnicity`, `occupation`, `email` và migration tiếp theo thêm `identity_card_issue_place`, `identity_card_expiry_date`. Model/validation/service/resource/API và bốn màn dùng chung ProfileModal. Tạo/sửa → reload → mode=edit đọc lại đủ giá trị; xóa trường tùy chọn bằng null. |
| Giám hộ & CCCD | DOB dưới `guardian_age_threshold` (18) tự hiện fieldset giám hộ, các ô bắt buộc và lỗi cạnh ô; DOB từ đủ `identity_card_age_threshold` (14) bắt buộc nhập CCCD/Định danh; hai ô Nơi cấp & Ngày hết hạn chỉ hiện trên UI khi có nhập số CCCD và bắt buộc kèm theo; Tỉnh/Quận/Phường + Dân tộc bắt buộc cho mọi hồ sơ. Bỏ trống chặn gửi; hồ sơ hợp lệ tạo ngay trong bước xác nhận rồi giữ chỗ được. |
| Địa chỉ phụ thuộc | Bỏ các mảng giả dùng chung. Danh mục offline tỉnh → huyện → xã có kiểm tra ở API, gồm Đồng Nai/Biên Hòa/Long Khánh. Đổi tỉnh xóa huyện+xã; đổi huyện xóa xã. |
| Lịch bác sĩ trùng | Bỏ ExistingAppointments. Lịch chỉ nằm trong tab Lịch khám; thêm Hoàn tất khám cho hàng checked_in, dùng endpoint cũ và refresh sau thành công. |
| Không có ca | Nội dung trung tính: “Hiện chưa có ca khám có thể đặt.”, không còn ghi 7 ngày trái khoảng API 30 ngày. |
| Chờ duyệt | Sửa pending thành pending_approval trong MyBookingsPage. Vì route thực tế dùng BookingHistoryPage, bổ sung bộ lọc ở trang đang dùng và API counts trước lọc status/phân trang. Một chờ trả tiền + một chờ duyệt cho bộ đếm 1/1; chọn Chờ duyệt chỉ thấy pending_approval. |
| Quyền/ngữ cảnh hồ sơ | Đợi auth xong, chỉ patient/admin active có UI hồ sơ; account tab không tải hồ sơ. ProfileCreator/ProfileModal và hospital flow cùng guard. Staff/doctor không phát GET patient-profiles từ các trang đã kiểm tra. Backend Policy/middleware giữ nguyên. |

## Phạm vi địa chỉ và dữ liệu riêng tư

Form ba cấp dùng snapshot [Province Open API v1](https://provinces.open-api.vn/), 63 tỉnh/thành của danh mục **trước sắp xếp 07/2025**, đã ghi rõ trên giao diện. Nguồn phân biệt v1 cũ và v2 sau sắp xếp. Đây không phải danh mục hành chính hiện hành. JSON có source/date, nằm tại backend/resources/data/vn-addresses-legacy.json; ứng dụng không phụ thuộc mạng bên thứ ba khi người dùng nhập hồ sơ. Endpoint `profile-options` trả danh mục phù hợp cùng hai ngưỡng `guardian_age_threshold` (18) và `identity_card_age_threshold` (14). Không gửi dữ liệu cá nhân tới dịch vụ nguồn.

Địa chỉ cụ thể, nghề nghiệp, email, SĐT và BHYT vẫn tùy chọn; riêng Tỉnh/Quận/Phường, Dân tộc là bắt buộc cho mọi hồ sơ, còn CCCD kèm Nơi cấp & Ngày hết hạn bắt buộc từ đủ 14 tuổi hoặc khi có nhập số CCCD. Huyện/xã không thuộc cấp trên trả lỗi 422. Các trường liên hệ và thông tin chi tiết CCCD chỉ trả đủ cho chính chủ với `mode=edit`; không đưa vào snapshot lịch khám hoặc serialization nested model. Audit cập nhật chỉ ghi tên trường đã thay đổi.

## Schema và triển khai

[Schema vật lý v1.2](medsi_schema_v1.2.sql) kế thừa 14 bảng v1.1, riêng `patient_profiles` từ 16 thành 23 cột (migration `2026_12_05_000001`) và mở rộng thêm 2 cột nullable `identity_card_issue_place`, `identity_card_expiry_date` thành 25 cột (migration `2026_12_07_000001`) mà không xóa hay backfill dữ liệu cũ. File SQL v1.1 giữ nguyên để tra lịch sử. `medsi:schema-check` mặc định v1.2, kết quả 14 bảng/0 khác biệt trong phạm vi checker.

Đã chạy migration trên medsi_test và một DB browser dùng riêng, seed và kiểm tra trên đó. **Chưa áp migration hoặc seed vào DB cấu hình production. Chưa commit/push/deploy.** Docker entrypoint hiện không tự chạy migrate; cần đưa bước migration vào quy trình release trước khi bật code/API mới:

~~~powershell
cd backend
php artisan migrate
php artisan medsi:schema-check
~~~

Không import lại toàn bộ SQL hoặc chạy migrate:fresh trên DB đang có dữ liệu. SQL là bản tham chiếu; migration là đường nâng cấp.

## Chuẩn bị buổi demo local

Trỏ môi trường local vào DB demo riêng đã migrate/seed. Lệnh sau không đổi tài khoản, mật khẩu hoặc lịch đang có:

~~~powershell
cd backend
$env:APP_ENV='local'
$env:PAYMENT_DEMO_GATEWAY_ENABLED='true'
php artisan db:seed --class=SlotSeeder
php artisan medsi:prepare-booking-demo --doctor=doctor1@medsi.vn --patient=patient1@medsi.vn
~~~

DB demo cần có hai tài khoản mẫu active và QR secret hợp lệ. CLI chỉ chạy ở local/testing khi bật simulator, dùng bệnh nhân giả và không gọi cổng thu tiền bên ngoài. Chạy lại cùng bác sĩ/ngày/tài khoản không nhân đôi booking/phiếu/thanh toán. Nếu chạy sát cuối ngày, CLI có thể tạo lịch hôm sau để giữ đúng hạn đặt 120 phút, có cảnh báo; chỉ check-in đúng ngày của phiếu. Không nới điều kiện nghiệp vụ để ép demo. Với phòng khám tư dùng Admin tiếp nhận, rồi bác sĩ hoàn tất.

## Kết quả kiểm tra

- [Backend mở rộng](verification/booking-fixes/backend.xml): 7 test/178 assertions, gồm create/update/reload/clear contacts, validation hierarchy, quyền xem, demo/seed idempotency, E15/E17 và seed chuẩn.
- [History/ticket](verification/booking-fixes/history-ticket.xml): 18 test/178 assertions, gồm bộ đếm tách payment/approval và kiểm tra phiếu/quyền/check-in.
- [Kiểm tra lại cuối](verification/booking-fixes/final.xml): 5 test/74 assertions. [Unit](verification/booking-fixes/unit.xml): 82 test/119 assertions. [Demo kiểm tra cuối](verification/booking-fixes/demo-final.xml): 3 test/24 assertions, gồm biên gần nửa đêm. Các lượt có test trùng, không cộng thành tổng mới.
- [Browser assertions](verification/booking-fixes/browser.json): Edge headless, API thật, MySQL riêng và dữ liệu giả; tạo hồ sơ trẻ em trong bước đặt → pending_payment; đọc/sửa/reload đủ contact; đổi cấp địa chỉ; bộ lọc chỉ một pending_approval; staff check-in; bác sĩ thấy một hàng và completed thành công; staff/doctor không tải/tạo hồ sơ; 0 pageerror.
- [Schema check](verification/booking-fixes/schema-check.txt): 14 bảng, patient_profiles 23 cột, 0 khác biệt trong phạm vi kiểm tra.
- Frontend ESLint và production build thành công; bundle JS khoảng 608 kB còn cảnh báo kích thước. Pint qua. [Ảnh giao diện](images/booking-fixes/) đã xem lại.

Bản đồ hành chính hiện hành hai cấp và gỡ luồng bệnh viện là thay đổi phạm vi khác; chưa thực hiện khi chưa có yêu cầu chốt tương ứng.
