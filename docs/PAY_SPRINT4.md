# PAY — policy, calculation, trạng thái và ngoại lệ Sprint 4

S4-65, đối chiếu 03/12/2026. Nguồn gốc: PAY_TABLES_UPDATE SRPINT4.xlsx (PAY_POLICY, PAY_CALC, PAY_OQ, PAY_EX, PAY_E2E) và TASK S4-65_Excel_PAY_Sprint4.docx của Khôi. Bản cập nhật đã có nhiều sửa đổi CF trong nguồn; đây là bản thống nhất với code hiện tại, không coi mô tả là test đã đạt.

## STM-PAY-01

```mermaid
stateDiagram-v2
  [*] --> pending
  pending --> paid: Thu thành công
  pending --> failed: Chưa thu, giao dịch lỗi
  pending --> cancelled: T04
  pending --> expired: T03
  failed --> paid: Thử lại hoặc thu muộn
  cancelled --> paid: Thu muộn T16
  expired --> paid: Thu muộn T16
  failed --> expired: T03
  paid --> paid: Thu thêm hoặc hoàn một phần
  paid --> refunded: Hoàn đủ tiền đã nhận
  refunded --> paid: Nhận thêm tiền
```

Trạng thái booking đã đóng không hồi sinh khi payment nhận tiền muộn. Callback lặp cùng transaction_code trả kết quả cũ. Refund có 6 trạng thái: requested → approved/rejected; approved → processing; processing → succeeded/failed; failed → approved. Chỉ succeeded cập nhật tổng đã hoàn.

## PAY_CALC

Server tính total_amount = exam_fee + 20.000đ, discount_amount = 0 trong Sprint 4. Fee lấy doctors.consultation_fee hoặc exam_types.price. Hoàn phần trăm dùng integer half-up đến 1đ; tiền DECIMAL(12,0).

| Phí khám | Tiện ích | Tổng | Hủy ≥24h | Hủy <24h qua Admin | T06/T07 |
|---|---|---|---|---|---|
| 150.000 | 20.000 | 170.000 | 150.000 | 75.000 | 170.000 |
| 200.000 | 20.000 | 220.000 | 200.000 | 100.000 | 220.000 |
| 200.001 | 20.000 | 220.001 | 200.001 | 100.001 | 220.001 |
| 500.000 | 20.000 | 520.000 | 500.000 | 250.000 | 520.000 |

## PAY_POLICY: đủ 14 trường hợp

Bảng 14 dòng chính thức giữ tại [baseline mục 5](MedSi_Tai_lieu_thong_nhat_v0.1.md#5-chính-sách-hoàn-tiền-14-dòng). Hai dòng bắt buộc bổ sung là T06 (bác sĩ từ chối) và T07 (hết 30 phút duyệt), đều hoàn 100% hai phí, hệ thống tạo requested và Admin duyệt. Các trigger T06/T07/T08/T10/T13/T16 được RefundService xử lý trong transaction của state machine. T11 hoàn 0; khiếu nại là quyết định ngoại lệ riêng có lý do, mã hoàn ổn định và kiểm soát ngân sách hoàn. Không xóa giao dịch thu.

## Ngoại lệ và câu hỏi đã đối chiếu

| Mã | Hành vi |
|---|---|
| EX-PAY-12 | Giao dịch đang pending/chưa rõ: truy vấn cổng thanh toán; không tạo khoản thu mới hoặc gia hạn hold tùy ý |
| EX-PAY-13 | Callback cùng transaction_code: idempotent; mã khác thu lần hai: giữ giao dịch gốc và tạo requested cho khoản dư |
| OQ-PAY-02 (CF-27) | Phí cố định 20.000đ, voucher 0, server tính tiền và làm tròn half-up |
| OQ-PAY-03 (CF-38) | Hold online 15 phút; grace tối đa 5 phút cho pending; không khởi động lại đồng hồ |
| OQ-PAY-13 (CF-41/42) | Mọi lịch qua thanh toán; store_pay chỉ bệnh viện, Admin xác nhận trước start−30 phút |

## Điểm tích hợp

PaymentService/PaymentGatewayService/RefundService là nguồn xử lý chung. AdminDemoService và RefundAdminService gọi lại các dịch vụ này. Cờ payment.demo_gateway.enabled bật thì QR/thẻ là cổng nội bộ giả lập; cờ tắt giữ MoMo Sandbox cho momo/atm/credit_card khi có cấu hình hợp lệ. Mã MOMO không được xác nhận bằng API simulate. Nguồn thu demo_admin và counter được ghi AU-17; hoàn tiền ghi AU-18. Các màn tương ứng: /payment, /admin/bookings, /admin/operations.

[Hai phỏng vấn chưa có kết quả trong nguồn](SPRINT4_INTERVIEWS.md).

## Quyết định và sửa lỗi sau rà soát ngày 05/12/2026

Theo DANH_SACH_LOI_PAYMENT_CAN_SUA.md được người giao việc yêu cầu thực hiện, **ngừng tạo thanh toán tại cơ sở và thu tại quầy**. Nội dung store_pay ở bản Sprint phía trên là lịch sử; giữ enum/cột/khả năng đọc các bản ghi cũ, gỡ hai API và các nút tạo/thu mới. Các phương thức mới chỉ còn momo, qr_pay, atm, credit_card.

Kết quả failed không phủ nhận một khoản thu được xác minh đến sau. failed → success được ghi nhận dưới khóa giao dịch, không hồi sinh booking đã expired; tạo một refund theo mã transaction ổn định. success không bị ghi đè bởi failed hoặc receipt MoMo khác; mâu thuẫn/thiếu receipt hợp lệ được ghi đối soát. Cờ demo chỉ quyết định nguồn khi tạo mới; nguồn đã lưu quyết định cách mở lại/tra cứu.

Scheduler mỗi phút có bước truy vấn MoMo đang chờ sau hạn giữ chỗ, giới hạn batch/số lần/thời gian. API hoàn mô phỏng cùng dùng SimulationAccess; duyệt hoàn lặp không đổi ghi chú. [Bàn giao 12 lỗi và bằng chứng](PAYMENT_FIX_HANDOFF.md).
