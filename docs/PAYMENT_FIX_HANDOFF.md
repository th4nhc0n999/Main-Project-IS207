# Bàn giao sửa 12 lỗi thanh toán — 05/12/2026

Nguồn yêu cầu: DANH_SACH_LOI_PAYMENT_CAN_SUA.md trong Downloads, đối chiếu main 038b292. Các thay đổi được áp trên working tree hiện tại, giữ nguyên phần sửa đặt lịch/hồ sơ trước đó. Chưa commit/push/deploy hoặc kiểm tra lại bản Vercel.

## Đối soát từng lỗi

| Mã | Sửa đổi và tiêu chí được kiểm tra |
|---|---|
| PAY-BUG-01 | Gỡ nút thanh toán tại cơ sở/thu tại quầy và hai route chọn/xác nhận store_pay. Service cũ từ chối 410 nếu bị gọi trực tiếp. Giữ dữ liệu/enum và đọc lịch sử cũ; không xóa các bản ghi tiền. Bốn lựa chọn mới chỉ còn MoMo, VietQR, ATM và thẻ quốc tế. |
| PAY-BUG-02 | Form hồ sơ chung đã được sửa từ đợt đặt lịch: điện thoại người lớn tùy chọn, số đã nhập được kiểm tra; giám hộ trẻ em riêng. Kiểm tra lại bằng API và tạo hồ sơ người lớn trong luồng bệnh viện trên browser. |
| PAY-BUG-03 | Receipt đã xác minh có thể chuyển transaction failed sang success một lần dưới khóa slot → booking → payment → transaction. Booking expired giữ nguyên, tiền thu ghi đủ và refund stable theo transaction. MoMo chỉ xác nhận thu khi identity/amount/signature hoặc kết quả query HTTPS và transId hợp lệ. Kết quả thiếu receipt, receipt thay đổi hoặc failed đến sau success được ghi raw_payload/audit đối soát, không cộng/trừ tiền tùy ý. |
| PAY-BUG-04 | Hai API hoàn mô phỏng cùng dùng SimulationAccess: local/testing hoặc cờ demo được bật. production với cờ tắt trả 403, trạng thái và tổng hoàn giữ nguyên. Retry succeeded không cộng tiền hoàn lần hai. |
| PAY-BUG-05 | Mã tạo QR thất bại xác định (gồm 98) chuyển attempt sang failed, giữ hạn gốc và cho đổi phương thức. Timeout, phản hồi không xác định/không khớp giữ mã pending để query, không tạo khoản thu mới. Giao diện báo lỗi khi tạo thất bại. |
| PAY-BUG-06 | Ghi reason trong cùng transaction chuyển refund và audit. Gửi lại cùng trạng thái trả bản cũ, không đổi ghi chú đầu tiên, không tăng audit như một quyết định mới. |
| PAY-BUG-07 | URL local lấy từ FRONTEND_URL và Origin khớp danh sách cho phép, không cố định 5173. Giữ booking_id và from=momo; không lấy Origin tùy ý làm URL quay về. Kiểm tra cổng 35173 và Origin không tin cậy. |
| PAY-BUG-08 | Refund không tồn tại trả 404; chuyển sai trạng thái 422; lỗi ngoài dự kiến 500 dùng thông báo chung. |
| PAY-BUG-09 | Alias /payments giữ nguyên search và hash khi chuyển /payment. Browser kiểm tra booking_id, from, tham số bổ sung và fragment. |
| PAY-BUG-10 | Mở pending theo provider/prefix đã lưu thay vì cờ hiện tại. MOMO giữ checkout và query, không cho simulate. SIM cũ có API hủy attempt chỉ làm failed/không thu tiền, chủ sở hữu vẫn dùng được khi tắt mô phỏng; đổi phương thức trong hạn gốc. Cờ hiện tại áp cho tạo mới. |
| PAY-BUG-11 | ProcessBookingExpiriesJob gọi đối soát MoMo trước xử lý hết hạn. Query có lease lưu trước HTTP, không giữ khóa DB qua mạng; vẫn tra được pending khi booking đã expired. Thu sau grace ghi một lần và tạo refund; lỗi query không bị diễn giải thành thanh toán thất bại. |
| PAY-BUG-12 | Hộp thoại dùng server_time và thời gian đơn điệu, cập nhật mỗi 250 ms; giữ cả giây của slot. Kiểm tra lại ngay lúc submit. Khi API trả CANCELLATION_WINDOW_CLOSED, cập nhật hướng dẫn Admin và bỏ nút tự hủy ngay. |

## Đối soát MoMo và kiểm soát tiền

Tham chiếu [bảng result code MoMo chính thức](https://developers.momo.vn/v3/vi/docs/payment/api/result-handling/resultcode/): 98 là lỗi tạo QR; các mã đang xử lý/không rõ không đồng nghĩa đã thất bại. autoCapture một bước vẫn xử lý 0/9000 cùng điều kiện receipt hợp lệ. Response tạo checkout thành công không được xem là đã thu tiền. Không thay các giao dịch Sandbox thành mô phỏng chỉ vì đổi cờ.

Cấu hình vận hành mới trong payment.momo.reconcile: tối đa 10 truy vấn/lượt, 8 lần/transaction, cách ít nhất 60 giây, cửa sổ 24 giờ sau hold, timeout tự động 4 giây/request. Hết lượt mà chưa rõ kết quả có PAYMENT_RECONCILIATION_REQUIRED và marker needs_review. Lease/attempt/next_after nằm trong raw_payload hiện có; không thêm schema hoặc token/khóa vào log. IPN hợp lệ vẫn được tiếp nhận sau khi ngừng query tự động.

Thanh toán và hoàn tiền chạy qua dịch vụ dùng chung/BookingStateMachine. Không đổi chính sách số tiền hoàn, mốc 24 giờ hoặc tự duyệt refund. Dữ liệu store_pay trước đây vẫn đọc được nhưng không có thao tác nhận khoản thu mới.

## Kiểm chứng

- Kiểm thử hồi quy ban đầu: 14 test/107 assertions, sau đó bổ sung trường hợp IPN có chữ ký, dữ liệu quầy cũ và hồ sơ người lớn. Kết quả tích hợp cuối tại [integration.xml](verification/payment-fixes/integration.xml): **68/68 test, 653 assertions, 0 skipped**. [Unit](verification/payment-fixes/unit.xml): **82/82 test, 119 assertions**. [Kiểm tra cuối API hoàn](verification/payment-fixes/final-refund.xml): 3/3 test, 20 assertions. Không cộng các lượt chạy trùng thành tổng mới.
- Kiểm tra tiền dùng MySQL medsi_test có transaction và clock kiểm soát; Http::fake/Http::preventStrayRequests cho MoMo. Không gọi cổng thật hoặc dùng khóa đối tác thật để xác nhận tiền.
- [Clock unit test](../frontend/tests/cancellation-time.test.js): trước mốc, đúng mốc, sau mốc và giữ giây/timezone, 2/2 đạt.
- Browser dùng Edge, API thật và MySQL riêng cho booking/profile/simulator; trường hợp đồng hồ hủy chỉ điều khiển server_time trả về và thời gian browser. Không coi trường hợp clock điều khiển là giao dịch thực ngoài hệ thống. [Kết quả](verification/payment-fixes/browser.json), [ảnh](images/payment-fixes/).
- ESLint/build đã qua; JavaScript khoảng 609 kB còn cảnh báo chunk >500 kB. Pint và các kiểm tra cuối ghi tại thư mục verification/payment-fixes.

## Bàn giao vận hành

Không có migration mới riêng cho 12 lỗi thanh toán. Migration hồ sơ v1.2 của đợt trước vẫn cần được triển khai nếu database chưa có. Scheduler mỗi phút đã có trong entrypoint; phải duy trì scheduler để query khi người dùng đóng trang. Theo dõi PAYMENT_RESULT_CONFLICT và PAYMENT_RECONCILIATION_REQUIRED để xử lý thủ công các kết quả chưa rõ sau giới hạn tự động.

Không thay .env, thông tin đối tác hoặc cấu hình Vercel. Chưa áp thay đổi lên DB production. Các nhận xét Vercel trong tệp yêu cầu là bằng chứng lịch sử, không phải kết quả kiểm tra production của lần sửa này.
