# ADM_RPT, ADM_WF, ADM_CAT và BR-ADM — Sprint 4

S4-37; 03/12/2026. Đối chiếu ADM_BR/ADM_CAT/ADM_CMP/ADM_OQ/RPT_ADM.xlsx và ADM_DOC.docx trong thư mục H.Huy.

## ADM_RPT

| Báo cáo | Mục đích | Bộ lọc và công thức |
|---|---|---|
| Lịch theo 9 trạng thái | Theo dõi tải vận hành | created_at từ/đến; COUNT theo status; tỷ lệ = count/tổng ×100; tổng 0 thì tỷ lệ 0 |
| Doanh thu ròng | Đối soát thu và hoàn | Thu: SUM(received_amount) của paid/refunded theo paid_at; hoàn: SUM(amount) của refund succeeded theo processed_at; ròng = thu−hoàn. Khoản đang requested/approved/processing không tính đã hoàn |
| Tỷ lệ hủy theo lý do | Nhận diện nguyên nhân vận hành | created_at từ/đến; cancelled/tổng ×100; nhóm cancel_reason_code và tỷ lệ trong số lịch hủy |
| Bác sĩ và chuyên khoa được đặt nhiều | Phân bổ nhu cầu | created_at từ/đến, limit; COUNT bookings theo doctor_id hoặc slots.specialty_id; sắp giảm dần |

Tiền VND số nguyên. Hai mốc ngày của báo cáo doanh thu là paid_at và processed_at, không phải dòng tiền theo ngày của từng khoản thu phụ; cần truy vấn payment_transactions nếu yêu cầu đối soát theo từng receipt.

## ADM_WF: bốn màn

1. Danh mục /admin/catalog: lọc → thêm/sửa → kiểm tra ràng buộc → lưu; xóa mềm bị chặn khi có lịch chưa xong, gồm checked_in.
2. Lịch và demo /admin/bookings: xem lịch → nhập lý do → gọi state machine. Demo thu tiền/duyệt thay phải bật cờ; không kéo dài hold/approval đã hết. Xác nhận store_pay chỉ trước hạn start−30.
3. Hoàn tiền /admin/operations: danh sách → duyệt/từ chối → processing → succeeded mô phỏng; ghi AU-18 và không hoàn trùng. Tab ghi vắng/khiếu nại dùng mốc đã thống nhất và quyết định có lý do.
4. Báo cáo /admin/operations: chọn loại → khoảng ngày → tải API thật → xem thống kê và số tiền.

## ADM_CAT và mã quy tắc

Danh mục tỉnh/thành theo [Quyết định 19/2025/QĐ-TTg, Phụ lục I](https://chinhphu.vn/?classid=1&docid=214409&pageid=27160&typegroupid=5), ban hành 30/06/2025, áp dụng từ 01/07/2025. Hai khu vực trong fixture là Hà Nội và Hồ Chí Minh. city là danh mục tỉnh/thành; không bổ sung cấp quận/huyện. Địa chỉ tự do có thể giữ phần địa chỉ cũ của cơ sở, không biến thành bộ lọc hành chính mới.

- BR-ADM-05: đúng 9 trạng thái booking; mọi chuyển lịch qua BookingStateMachine, không cập nhật status trực tiếp.
- BR-ADM-10: hold 15 phút, grace 5 phút có điều kiện; bỏ 30 phút giữ chỗ.
- UC-ADM-01 danh mục; UC-ADM-02 xử lý lịch; UC-ADM-03 demo; UC-ADM-04 hoàn tiền; UC-ADM-05 báo cáo; UC-ADM-06 ghi vắng/khiếu nại. Không dùng mã UC thiếu tiền tố miền.

## Năm OQ đã đối chiếu

| Mã | Quyết định Sprint 4 |
|---|---|
| OQ-ADM-01 | Không tự duyệt sau 2 giờ; bác sĩ duyệt 30 phút, Admin chỉ ghi đè trong demo (CF-39) |
| OQ-ADM-02 | Admin duyệt hoàn, hệ thống tự tạo requested; không xóa giao dịch thu/hoàn |
| OQ-ADM-03 | Bệnh án, đánh giá, SMS/email, hoa hồng ngoài phạm vi (CF-54) |
| OQ-ADM-04 | Báo cáo đúng bốn loại, doanh thu ròng theo công thức trên (CF-53) |
| OQ-ADM-05 | Staff phải có hospital_id; chỉ tiếp nhận đúng cơ sở, không thu tiền/hủy lịch |

[12 tiêu chí so sánh có nguồn](SPRINT4_BENCHMARK.md), [bằng chứng kiểm thử](SPRINT4_REVIEW.md).
