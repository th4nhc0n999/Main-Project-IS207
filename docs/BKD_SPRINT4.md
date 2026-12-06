# BKD — đối chiếu quy tắc, lịch và 15 OQ

S4-45, 03/12/2026. Nguồn: BKD_SCHED_BKD_BR_BKD_CMP_BKD_OQ.xlsx, BKD_DOC.docx và BKD_Resources.docx của Hoài Bảo; baseline trong repo quyết định khi nguồn Sprint 3 khác.

| Mã | Quy tắc thay thế |
|---|---|
| BR-BKD-02 | Từ 2 giờ đến 30 ngày, không lấy mốc 24 giờ của bệnh viện |
| BR-BKD-05 / OQ-BKD-06 | Giới hạn theo patient_profile_id: 3 lịch còn hiệu lực, không giao giờ, không cùng chuyên khoa cùng ngày |
| BR-BKD-06 | Giữ 15 phút; chỉ giao dịch pending có thêm 5 phút đối soát, không gia hạn khi thử lại |
| BR-BKD-17 | Hủy từ 24 giờ; dưới 24 giờ qua Admin; bác sĩ nghỉ đột xuất phải có lý do, khóa slot và hoàn đủ hai phí |
| BR-BKD-25 / OQ-BKD-07/09 | Không có đang khám; staff/Admin check-in, bác sĩ/Admin completed; no_show cần Admin xác nhận đúng mốc |
| BKD_SCHED | owner_type/owner_id/specialty_id, slot bác sĩ 30 phút và 1 chỗ; mã hết chỗ SE001 thay EX001 |
| BKD_ACT | Slot → hold → thanh toán → pending_approval → bác sĩ duyệt → cấp phiếu; hết hạn T03/T07; từ chối T06 |

## 15 câu hỏi: quyết định nghiệp vụ áp dụng

Các đề xuất Open trong workbook cũ được đối chiếu dưới đây. Các quyết định đã có trong baseline được áp dụng; những nội dung ngoài Sprint không tự bổ sung schema. Đây không phải bằng chứng đã phỏng vấn hoặc thử đối thủ.

| ID | Câu hỏi nguồn | Quyết định áp dụng |
|---|---|---|
| OQ-BKD-01 | Phạm vi dịch vụ và thời hạn đặt lịch là gì? | Khám trực tiếp, đặt trước từ 2 giờ đến 30 ngày (DL-04). |
| OQ-BKD-02 | Giữ chỗ bao lâu; thanh toán đến muộn xử lý thế nào? | Hold 15 phút; grace 5 phút cho pending; T16 xử lý thu muộn (DL-05/13). |
| OQ-BKD-03 | Ai duyệt lịch; trả tiền trước hay sau; quá hạn duyệt xử lý thế nào? | Thanh toán trước; bác sĩ duyệt trong 30 phút; Admin chỉ duyệt thay trong demo (DL-03). |
| OQ-BKD-04 | Slot dài bao lâu, sức chứa bao nhiêu; bác sĩ chạy nhiều cơ sở có cần thời gian di chuyển? | Slot bác sĩ 30 phút, capacity 1, đúng chuyên khoa; lịch nhiều cơ sở ngoài schema Sprint 4. |
| OQ-BKD-05 | Hạn huỷ, đổi lịch và chính sách hoàn tiền theo nguyên nhân là gì? | Hủy ≥24h hoàn phí khám 100%; <24h qua Admin hoàn 50%; đổi là hủy rồi đặt mới (DL-07). |
| OQ-BKD-06 | Mỗi hồ sơ được giữ tối đa bao nhiêu lịch tương lai? | Tối đa 3 lịch còn hiệu lực mỗi hồ sơ; không giao giờ, không cùng chuyên khoa cùng ngày (DL-06). |
| OQ-BKD-07 | Ai xác nhận tiếp nhận, hoàn thành; nhắc lịch vào lúc nào? | Staff đúng cơ sở/Admin check-in; bác sĩ phụ trách/Admin completed; SMS/email ngoài phạm vi (DL-09/19). |
| OQ-BKD-08 | Ai trả phí nền tảng; phí nào hoàn khi huỷ? | Bệnh nhân trả tiện ích cố định 20.000đ; hoàn theo 14 dòng policy (DL-11/12). |
| OQ-BKD-09 | Trễ bao lâu thì ghi NO_SHOW; ai được ghi và có thu phí không? | Bác sĩ start+15, bệnh viện end+120; hệ thống chỉ đánh dấu, Admin xác nhận (DL-08). |
| OQ-BKD-10 | Sau CHECKED_IN, ai được huỷ khi cơ sở không thể phục vụ? | T13 chỉ Admin, bắt buộc lý do; hoàn đủ hai phí, không giảm booked_count. |
| OQ-BKD-11 | Ngoại lệ ngày trùng nhau và mở lại ngày nghỉ được ưu tiên ra sao? | Sprint 4 dùng slots.status; không thêm bảng ngoại lệ/ngày nghỉ hoặc tự suy ra ưu tiên. |
| OQ-BKD-12 | Ca không chia hết độ dài slot hoặc đi qua nửa đêm xử lý thế nào? | Không qua nửa đêm: start_time < end_time; slot bác sĩ đủ 30 phút, phần dư không phát hành. |
| OQ-BKD-13 | Sửa lịch đã có người đặt: ai xử lý, bao lâu và cần bệnh nhân đồng ý không? | Chặn sửa slot đang giữ/đã tiếp nhận; cơ sở dừng phục vụ dùng T10/T13 và refund, không đổi trực tiếp lịch. |
| OQ-BKD-14 | Khóa chống lặp lưu bao lâu và khi nhiều thiết bị cùng đặt thì xử lý thế nào? | request_key unique theo user, không tái dùng cho payload khác; giữ khóa cùng bản ghi, callback theo transaction_code. |
| OQ-BKD-15 | Ai kiểm chứng các thông tin đối thủ chưa công khai và phỏng vấn người dùng thật? | Chỉ dùng nhận xét có nguồn/ngày, không suy đoán chức năng đối thủ; phỏng vấn có biên bản riêng mới được nghiệm thu. |

Bằng chứng code: DoctorSlotService, DoctorBookingService, BookingStateMachine và các test BKD/MySQL, E05/E07/E09/E13/E14. [Phỏng vấn còn thiếu bằng chứng](SPRINT4_INTERVIEWS.md).

## Bổ sung cho lịch bác sĩ tại phòng khám riêng

- Trên màn Lịch khám, bác sĩ có thể tiếp nhận lịch của mình qua T09 nếu cả lịch và hồ sơ bác sĩ đều không gắn bệnh viện, lịch đã xác nhận, có phiếu đã phát hành và đúng ngày hẹn. Sau khi tiếp nhận, bác sĩ thực hiện T12 để hoàn tất khám. Quyền tiếp nhận bằng QR của nhân viên cơ sở và Admin vẫn theo luồng hiện có.
- Lịch sử đặt khám và màn theo dõi hoàn tiền hiển thị lý do hủy hoặc từ chối đã lưu khi có. API dùng cùng quy tắc che thông tin nhạy cảm như tài nguyên BKD.
