# MedSi · Thiết kế và nghiệm thu giao diện Sprint 4

**Phụ trách:** Quốc Huy · **Nguồn thiết kế:** 07/11/2026 · **Đối chiếu repo:** 03/12/2026

[8 wireframe giao diện](UI_WIREFRAMES.html) · [Kịch bản hai buổi phỏng vấn](SPRINT4_INTERVIEWS.md) · [Quyết định nghiệp vụ gốc](MedSi_Tai_lieu_thong_nhat_v0.1.md)

## Quy tắc giao diện đã thống nhất

| Mã | Hành vi và cách kiểm tra | Đối chiếu |
|---|---|---|
| BR-UI-04 | Sau khi máy chủ giữ slot thành công, mở thanh toán với mã lịch. Thời hạn giữ chỗ ban đầu là 15 phút. | CF-38, DL-05 |
| BR-UI-05 | Đồng hồ đếm từ hạn máy chủ trả về. Tải lại trang giữ nguyên mã lịch và hạn gốc. | CF-38 |
| BR-UI-06 | Khi đồng hồ về 0, đóng thao tác thanh toán mới và cho tra cứu trạng thái. Nếu giao dịch chưa rõ kết quả, backend xử lý khoảng chờ đối soát 5 phút. | CF-38, DL-05 |
| BR-UI-07 | Khi còn từ 24 giờ đến giờ bắt đầu, bệnh nhân được tự hủy, hoàn 100% phí khám. Dưới 24 giờ cần Admin, hoàn 50% phí khám. Cả hai trường hợp giữ lại phí tiện ích. | CF-40, DL-07 |
| BR-UI-09 / UI_NEAR | Chỉ xin vị trí sau khi bấm Gần tôi. Bán kính 2, 5, 10 hoặc 20 km, mặc định 5. Nếu từ chối, chọn tỉnh/thành và giữ bộ lọc chuyên khoa. Loại trường Quận/Huyện. | CF-55, E18 |
| BR-UI-15 | Số điện thoại và BHYT của người khám là tùy chọn; Tỉnh/Quận/Phường và Dân tộc là bắt buộc cho mọi hồ sơ; CCCD kèm Nơi cấp & Ngày hết hạn bắt buộc từ đủ 14 tuổi trở lên (hoặc khi có nhập số CCCD). Hồ sơ người dưới 18 tuổi cần thông tin riêng của người giám hộ và đồng ý xử lý dữ liệu. | CF-49 |
| UI_OQ_01 / OQ-UI-01 | Chốt giữ chỗ 15 phút cho QR. Hạn và trạng thái do máy chủ quyết định. | CF-38 |
| UI_OQ_03 / OQ-UI-03 | Lịch bác sĩ đã thanh toán chờ duyệt tối đa 30 phút; quá hạn chuyển hết hạn và xử lý hoàn tiền. Lịch bệnh viện được xác nhận sau thanh toán. | CF-39, DL-03 |
| UI_OQ_12 / OQ-UI-12 | Chốt mốc hủy 24 giờ theo giờ bắt đầu slot. Ví dụ phí khám 200.000 ₫ và phí tiện ích 20.000 ₫ thì số hoàn tương ứng là 200.000 ₫ hoặc 100.000 ₫. | CF-40 |

**UC-UI-07.** Người bệnh chọn slot còn chỗ, chọn hồ sơ có đồng ý hoặc tạo hồ sơ, kiểm tra tổng tiền rồi mở QR. Tải lại trong 15 phút phải thấy cùng lịch. Sau thanh toán, lịch bệnh viện có phiếu ngay, lịch bác sĩ phải qua bước duyệt. Người bệnh tra cứu phiếu và trạng thái hoàn tại lịch sử. Nếu hủy, áp dụng mốc 24 giờ trong BR-UI-07.

## Benchmark có nguồn · CF-56

Ảnh chụp bằng Edge ngày 07/11/2026, khung nhìn 1440 × 1100. Quan sát giới hạn ở các trang công khai. Các quyết định áp dụng cho MedSi được ghi riêng ở cột cuối.

| Nền tảng | Chi tiết quan sát được | Quyết định cho MedSi |
|---|---|---|
| [BookingCare](https://bookingcare.vn/) · [Ảnh chụp](images/sprint4-benchmark/bookingcare-2026-11-07.png) | Ô tìm theo bác sĩ, bệnh viện, phòng khám và dịch vụ ở đầu trang. Dịch vụ được nhóm thành các lựa chọn có tên. | Đưa tìm kiếm lên đầu trang chủ, cho chọn trực tiếp khám theo bác sĩ hoặc tại bệnh viện. |
| [Medpro](https://medpro.vn/) · [Ảnh chụp](images/sprint4-benchmark/medpro-2026-11-07.png) | Trang cung cấp mục cơ sở y tế, hướng dẫn hủy phiếu và hoàn phí. Lần chụp có hộp giới thiệu khám ngoài giờ che nội dung trung tâm. | Đặt liên kết theo dõi hoàn tiền ngay trên từng lịch. Giữ vùng tìm kiếm sử dụng được khi mở trang. |
| [YouMed](https://youmed.vn/dat-kham) · [Ảnh chụp](images/sprint4-benchmark/youmed-2026-11-07.png) | Trang tách bác sĩ và bệnh viện. Thẻ bác sĩ hiển thị học vị hoặc chức danh cùng chuyên khoa và cơ sở. | Hiển thị chức danh, chuyên khoa và nơi công tác theo danh mục thật. Chỉ hiển thị số năm kinh nghiệm khi có dữ liệu. |

## Kịch bản nghiệm thu

- **E01:** chọn bác sĩ, slot và hồ sơ. Thanh toán QR trên cổng thử nghiệm backend. Bác sĩ duyệt, bệnh nhân mở phiếu, nhân viên đúng cơ sở tiếp nhận, bác sĩ hoàn tất khám.
- **E02:** chọn bệnh viện, chuyên khoa, loại khám, slot và hồ sơ. Tải lại sau giữ chỗ. Thanh toán, kiểm tra tổng 220.000 ₫ với fixture phí khám 200.000 ₫. Kiểm tra số thứ tự CK03 và phiếu.
- **E18:** từ chối quyền vị trí, chọn tỉnh/thành và chuyên khoa, sau đó bấm Gần tôi và cấp quyền. Đối chiếu thứ tự km, bán kính 5 km và các lựa chọn còn lại.

## Kết quả lịch sử trong tài liệu nguồn ngày 07/11/2026

| Kịch bản | Môi trường và dữ liệu | Kết quả quan sát |
|---|---|---|
| E01 | Edge, Laravel, MySQL 8.4 tạm. Lịch 10, bác sĩ 2. | Tạo hồ sơ có đồng ý; tải lại trang thanh toán; khởi tạo QR; xác nhận trên cổng thử nghiệm; bác sĩ duyệt; tài khoản bệnh nhân mở phiếu; nhân viên tiếp nhận; bác sĩ hoàn tất. DB ghi lịch và phiếu completed, paid 220.000 ₫, booked_count = 1, không có refund. |
| E02 | Cùng môi trường. Lịch 11, bệnh viện 16, CK03. | Chọn chuyên khoa, loại khám, slot và hồ sơ. Tải lại vẫn giữ lịch 11. Sau thanh toán QR thử nghiệm, DB ghi confirmed, doctor_id NULL, phiếu issued CK03-001, paid 220.000 ₫, booked_count = 1. |
| E18 | Vị trí thử 10,78° B / 106,68° Đ; thành phố QA City; chuyên khoa QA Specialty. | Từ chối quyền rồi lọc thủ công được hai kết quả. Cấp quyền lại thấy mặc định 5 km; đổi được 2, 10, 20 và 5 km. Bác sĩ tại điểm gốc đứng đầu, hiển thị 0,0 km. |
| Kiểm thử hồi quy | Laravel HospitalBookingTicketTest, cơ sở dữ liệu kiểm thử riêng | 14 phép thử đạt, 124 assertions. |

Nhật ký booking của lịch 10 ghi T01, T02, T05, T09, T12; lịch 11 ghi T01, T02H. Tài liệu nguồn khi đó ghi mã T và chưa xác nhận đủ AU; đây là giới hạn của đợt lịch sử, không phải kết luận cho code ngày 03/12. Cổng QR ở đây là cổng thử nghiệm của Laravel, không phát sinh giao dịch ngân hàng.

Đã kiểm tra ba ảnh benchmark. Hai buổi phỏng vấn chưa diễn ra trong đợt này; người phụ trách xác nhận chưa có ghi chú để tổng hợp. A11 còn thiếu bằng chứng từ người tham gia.

## Chạy lại ngày 03/12/2026

Edge headless trên Laravel/MySQL dùng một lần, API thật, dữ liệu giả: E01 lịch 1 completed sau các bước trả QR, bác sĩ duyệt, staff đúng cơ sở check-in, bác sĩ hoàn tất; E02 lịch 2 confirmed, không doctor_id, paid 220.000đ và phiếu CK03-001. Reload thanh toán giữ nguyên booking/hạn. Tạo bác sĩ pending bằng UI Admin, reload trang bắt đổi mật khẩu rồi kích hoạt thành công. E18 từ chối vị trí lọc Hồ Chí Minh/Tim mạch được, cấp lại vị trí thử (10.7575,106.6591) trả 4 kết quả API, mặc định 5 km và 4 lựa chọn bán kính. Iframe OpenStreetMap được tích hợp nhưng máy chủ ngoài không tải được bản đồ trong ảnh lần này; kết quả Haversine vẫn hiển thị và dùng được.

Đã scan color-contrast trên sáu trang có dữ liệu API; sửa badge đếm loại kết quả từ 4.34:1 sang nền đậm để đạt ngưỡng 4.5:1. Đây là scan tại các trạng thái đã xem, không phải chứng nhận accessibility toàn bộ ứng dụng. [Kết quả kiểm tra và giới hạn](SPRINT4_REVIEW.md), [ảnh UI hiện tại](images/sprint4-ui/), [browser assertions](verification/sprint4/ui-results.json), [contrast](verification/sprint4/contrast.json).
