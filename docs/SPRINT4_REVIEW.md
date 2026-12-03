# Đối soát và bổ sung toàn Sprint 4

Ngày 03/12/2026; phạm vi 8 thành viên, 51 task trong Sprint_4_requirement.pdf và MedSi_Sprint4_Backlog.xlsx. Đọc thêm baseline, BR-AUTH và bộ nguồn tại `C:\Users\84941\Downloads\Sprint 3-20261203T020911Z-1-001\Sprint 3`. Các tệp nguồn không bị sửa.

## Kết luận

Các phần triển khai thiếu đã được bổ sung và các lỗi tìm thấy đã sửa; bảng dưới phân biệt bằng chứng code với điều kiện nghiệm thu ngoài hệ thống. **Chưa thể đóng toàn Sprint:** S4-25/45/65/74 thiếu tổng cộng 8 biên bản phỏng vấn thực tế; S4-07 cần review/merge của nhóm. Không ghi test tự động thành phỏng vấn hoặc tự tạo lịch sử họp/review. [Kiểm kê và kịch bản phỏng vấn](SPRINT4_INTERVIEWS.md).

## Những thiếu sót đã xử lý trong phiên

- Bổ sung trả tại quầy, UI bắt đổi mật khẩu lần đầu và Admin operations cho hoàn tiền, ghi vắng/khiếu nại, tài khoản bác sĩ, bốn báo cáo.
- Gom demo/hoàn tiền/khiếu nại về dịch vụ chung; khóa giao dịch, mã hoàn ổn định và idempotency để tránh thu/hoàn trùng; không gia hạn lịch demo đã hết hạn.
- Chặn sửa slot đang giữ; kiểm tra slot và danh mục đang được sử dụng; tuần tự hóa giới hạn/default/restore hồ sơ, ngăn lộ PII từ nested model.
- Đủ claims QR và mã phiếu không có ký tự dễ nhầm; sửa simulator thẻ; trang chủ dùng dữ liệu API và bỏ thông tin chứng nhận/giấy phép không có nguồn.
- Chuyển 6 nhóm test Admin đang ép SQLite sang MySQL test có transaction; thêm regression và checker schema.
- Hợp nhất tài liệu PRF/BKD/BKH/PAY/ADM/UI, ERD/glossary/rules, benchmark có nguồn, wireframe và ma trận bằng chứng.

## 51 đầu việc

“Có triển khai” nghĩa là có code/tài liệu và bằng chứng ghi ở cột cuối; không đồng nghĩa đã được nhóm phê duyệt phát hành.

| Task | Người | Công việc | Đối soát hiện tại | Bằng chứng/điểm sửa |
|---|---|---|---|---|
| S4-01 | An | Migration nền theo medsi_schema_v1.sql (14 bảng), đổi các khoá ngoại sang RESTRICT | Có triển khai | 14 migrations; fresh seed trên DB dùng một lần; medsi:schema-check 14 bảng/0 khác biệt trong phạm vi checker. FK exam_types.hospital_id giữ CASCADE đúng SQL gốc, không tự đổi trái baseline. |
| S4-02 | An | Enum và hằng dùng chung (BookingStatus 9, PaymentStatus 6, RefundStatus 6, TicketStatus 5, Role, SlotStatus), config/medsi.php (tham số mục 14), app.timezone = Asia/Ho_Chi_Minh | Có triển khai | Đủ Booking/Payment/Refund/Ticket/UserStatus, Role và SlotStatus enum; config/medsi.php và timezone. Model đã cast trạng thái miền; truy vấn SQL và mapping nhãn vẫn dùng giá trị chuỗi tương ứng. |
| S4-03 | Hiệu | Model, quan hệ Eloquent, SoftDeletes (patient_profiles, doctors, hospitals, exam_types), Factory cho 14 bảng | Có triển khai | 14 models/factories; SoftDeletes các danh mục và hồ sơ; seed và các integration test truy cập quan hệ thật. |
| S4-04 | An | BookingStateMachine: bảng chuyển T01 đến T16 (gồm T02H), kiểm tra quyền và điều kiện, cập nhật booked_count với lockForUpdate trong transaction, ghi audit_logs | Có triển khai | BookingStateMachine T01–T16/T02H; unit test và ba bộ kiểm thử cạnh tranh MySQL. |
| S4-05 | Công | Job lịch chạy mỗi phút: hết hạn giữ chỗ (15 phút, cộng 5 phút chờ nếu giao dịch chưa rõ), hết hạn duyệt (30 phút), đánh dấu đủ điều kiện ghi vắng | Có triển khai | ProcessBookingExpiriesJob; AuthSchedulerAcceptanceTest E03/E06, biên grace và chạy lặp. |
| S4-06 | Công | AuditLogger cho AU-01 đến AU-20 (mức bắt buộc), chỉ thêm, che dữ liệu nhạy cảm | Có triển khai | AuditLogger/AuditEvent; unit test lọc dữ liệu, rollback khi audit lỗi và chống sửa/xóa. SQL phân quyền append-only đã có, chưa áp lên production. |
| S4-07 | An | Review PR, gộp vào develop hằng ngày, gộp thử vào main ngày 6, chạy 18 kịch bản E01 đến E18 ngày 7 | Còn review/merge nhóm | Đã chạy 18 tiêu chí theo bảng dưới; không có bằng chứng review PR mỗi ngày hoặc merge ngày 6/7 trong phiên này. Bản sửa hiện để review, chưa commit/push/merge. |
| S4-08 | An | Cập nhật ERD final, Glossary, Rule Register sau sprint; chạy schema_check trên DB thật | Có triển khai | CMN_FINAL.md: ERD v1.2 mô tả, glossary, Rule Register; thêm CLI schema-check chỉ đọc. |
| S4-10 | Công | Role patient, doctor, admin trong middleware và Policy theo RBAC đã sửa; bác sĩ chỉ thấy lịch của mình; bệnh nhân chỉ thấy dữ liệu của mình | Có triển khai | EnsureUserRole/EnsureUserActive/BookingPolicy và hospital scope cho staff; test truy cập chéo. |
| S4-11 | Công | Giới hạn đăng nhập 5 lần trong 1 phút, khoá 15 phút (status=locked, locked_until), thu hồi token, thông báo lỗi chung | Có triển khai | Laravel RateLimiter, locked_until, thu hồi Sanctum token; unit và E16 MySQL. |
| S4-12 | Công | Admin tạo tài khoản bác sĩ (pending), đăng nhập lần đầu bắt đổi mật khẩu thành active, gắn doctors.user_id | Có triển khai | API tạo pending doctor + UI Admin; /change-password khôi phục được sau reload; browser kích hoạt thành công. |
| S4-13 | Công | Đổi SEC-xx thành BR-AUTH-nn; gửi AUTH_STM đúng và AUTH_AUDIT; sửa RBAC dòng 4, 20 đến 23, 26 đến 28, 30 đến 34 theo baseline | Có triển khai | BR-AUTH.md, AUTH_STM.md, AUTH_AUDIT.md và RBAC đã có trong main; giữ mã SEC cũ chỉ ở bảng đối chiếu lịch sử CF. |
| S4-14 | Công | Biên bản họp mỗi buổi; 2 buổi phỏng vấn người dùng có nhật ký 1 trang | Có triển khai | CMN_MIN.md đã được người giao việc xác nhận; không tự thêm cuộc họp/phỏng vấn mới. |
| S4-15 | Công | Khung Chương 2 theo hướng dẫn (11 mục); điền 2.1, 2.2, 2.4 | Có triển khai | CH2_Framework.md đủ 11 mục, ba mục 2.1/2.2/2.4; sửa React 19 và whitelist pending; liên kết tài liệu toàn nhóm. |
| S4-20 | Hiệu | CRUD hồ sơ: tối đa 10 hồ sơ, bắt buộc họ tên, ngày sinh, giới tính, quan hệ; SĐT tuỳ chọn; không trùng CCCD trong tài khoản; một hồ sơ mặc định | Có triển khai | PatientProfileService CRUD/giới hạn/default/unique; thêm khóa user khi create/update/restore để tuần tự hóa. |
| S4-21 | Hiệu | Đồng ý dữ liệu bắt buộc trước khi lưu hồ sơ; ghi patient_consents (phiên bản, IP, thiết bị); rút đồng ý | Có triển khai | patient_consents và rút đồng ý; E15 cùng kiểm tra owner/phiên bản/IP/thiết bị. |
| S4-22 | Hiệu | Che CCCD, BHYT, SĐT trong API Resource (trừ màn sửa của chủ hồ sơ); giám hộ bắt buộc khi dưới ngưỡng tuổi (config, mặc định 16) | Có triển khai | Resource che PII, snapshot đã che và hidden trên nested model; guardian theo config, E15/privacy tests. |
| S4-23 | Hiệu | Xoá hồ sơ ba trường hợp: chặn khi còn lịch chờ; lưu trữ khi đã từng có lịch; xoá cứng khi chưa từng có lịch; khôi phục | Có triển khai | E17 kiểm tra ba trường hợp; restore kiểm tra hạn 10 và default trong transaction. |
| S4-24 | Hiệu | Hàm makePatientSnapshot(profile) trả JSON đã che để Hoài Bảo và Tuấn Anh gọi khi tạo lịch | Có triển khai | PatientSnapshotService + PreparedPatientSnapshotTest; doctor/hospital gọi cùng snapshot builder. |
| S4-25 | Hiệu | Dẫn điều khoản gốc cho CF-07, CF-08; sửa PRF_DD (bỏ district_id, deleted_at, mức nhạy cảm), BR-PRF-03, 10, SĐT; 2 buổi phỏng vấn | Còn phỏng vấn thực tế | PRF_DD.md cập nhật trường/quy tắc và dẫn điều 15/69 Luật 15/2023/QH15. Chưa có hai phỏng vấn; CF-07/08 cần nhóm xác nhận diễn giải, không suy diễn ngưỡng 16/retention từ điều luật. |
| S4-30 | Hoàng Huy | Seeder theo mục 9: 14 chuyên khoa, 6 bệnh viện thuộc 2 khu vực, 18 bác sĩ giả, slot 7 ngày, 1 admin, 3 bác sĩ, 3 bệnh nhân | Có triển khai | Seed đủ fixture theo mục 9; AdminSeedersTest và fresh DB cho browser; chỉ dữ liệu giả. |
| S4-31 | Hoàng Huy | CRUD danh mục: chuyên khoa, bệnh viện, bác sĩ, loại khám (xoá mềm, toạ độ, phí) | Có triển khai | API + Admin catalog; bổ sung chặn xóa khi checked_in và lịch bác sĩ của bệnh viện; AdminMasterCatalogTest. |
| S4-32 | Hoài Bảo | Quản lý slot: tạo, khoá, chặn sửa khi có lịch đang giữ | Có triển khai | SlotRequest/SlotService; chặn sửa slot đã giữ, kiểm tra owner/khoa/30 phút/capacity, xóa dưới khóa dòng. |
| S4-33 | Hoàng Huy | Chế độ demo: giả lập thanh toán thành công (nguồn demo_admin) và duyệt thay bác sĩ, ghi AU-17 | Có triển khai | AdminDemoService dùng lại gateway/STM và fee server, source demo_admin/AU-17; không khôi phục hold/approval đã hết. |
| S4-34 | Hoàng Huy | Màn hoàn tiền: danh sách yêu cầu, duyệt hoặc từ chối, chuyển processing sang succeeded (mô phỏng) | Có triển khai | AdminOperationsPage, RefundAdminService gọi RefundService; retry không cộng tiền hai lần, AU-18. |
| S4-35 | Công | Huỷ hộ lịch dưới 24 giờ; ghi CHECKED_IN, COMPLETED, NO_SHOW thủ công | Có triển khai | AdminBookingsPage lý do bắt buộc; no-show/khiếu nại trong AdminOperationsPage; E08/E12 và manual override tests. |
| S4-36 | Hoàng Huy | Bảng điều khiển 4 báo cáo: lịch theo 9 trạng thái, doanh thu ròng, tỷ lệ huỷ theo lý do, bác sĩ và chuyên khoa được đặt nhiều | Có triển khai | Bốn report API/UI, date filters, tiền VND integer; AdminReportsTest so dữ liệu thật. |
| S4-37 | Hoàng Huy | ADM_RPT đủ công thức; ADM_WF 4 màn; ADM_CAT khu vực; 5 OQ; 10 tiêu chí so sánh có nguồn; sửa BR-ADM-05; UC-ADM-nn | Có triển khai | ADM_SPRINT4.md đủ RPT/WF/CAT, 5 OQ và UC; SPRINT4_BENCHMARK.md có 12 tiêu chí/nguồn. |
| S4-40 | Hoài Bảo | API slot bác sĩ: danh sách theo ngày kèm chỗ còn; bác sĩ tạo slot của mình | Có triển khai | DoctorSelf endpoints, slot capacity và cửa sổ ngày; DoctorSelfEndpointsTest/DoctorBookingApiTest. |
| S4-41 | Hoài Bảo | Tạo lịch bác sĩ: kiểm tra 2 giờ đến 30 ngày, không giao giờ, không cùng chuyên khoa cùng ngày, tối đa 3 lịch mỗi hồ sơ; lockForUpdate; tạo booking pending_payment và payments (phí từ consultation_fee); hold 15 phút; request_key; snapshot | Có triển khai | DoctorBookingService/BookingService guard, request_key, lock, fee/snapshot; E01 UI và E13 MySQL. |
| S4-42 | Hoài Bảo | Trang bác sĩ: lịch của mình, danh sách chờ duyệt có đếm ngược 30 phút, chấp nhận, từ chối kèm lý do | Có triển khai | DoctorAppointments countdown/accept/reject; endpoint ownership; E01 UI và E05. |
| S4-43 | Hoài Bảo | Bác sĩ huỷ khi nghỉ đột xuất (bắt buộc lý do), khoá slot, tạo yêu cầu hoàn 100% | Có triển khai | Doctor cancellation có reason, block slot, full refund; E09. |
| S4-44 | Hoài Bảo | Bệnh nhân tự huỷ khi còn từ 24 giờ: chuyển cancelled, ghi cancelled_at và cancel_reason_code, tạo yêu cầu hoàn | Có triển khai | Patient cancellation theo 24h; E07/E14 và hospital cancellation tests. |
| S4-45 | Hoài Bảo | Sửa BR-BKD-02, 06, 17, 25 và OQ theo baseline; BKD_SCHED đổi SE001; chốt 15 OQ; 2 buổi phỏng vấn | Còn phỏng vấn thực tế | BKD_SPRINT4.md sửa BR/SE001 và đối chiếu 15 OQ theo baseline; chưa có hai biên bản phỏng vấn thật. |
| S4-50 | Tuấn Anh | Slot cấp ca cho bệnh viện (specialty_id, sức chứa theo ca) và API ca còn chỗ theo chuyên khoa | Có triển khai | HospitalBookingService và slot theo khoa độc lập; HospitalBookingTicketTest. |
| S4-51 | Tuấn Anh | Luồng đặt lịch bệnh viện: viện, khoa, loại khám, ca, hồ sơ; kiểm tra; hold 15 phút; sau thanh toán tự confirmed (T02H) | Có triển khai | HospitalBookingPage → Payment → T02H → Ticket; E02 UI trả 220.000đ không pending_approval. |
| S4-52 | Tuấn Anh | Phát hành phiếu khi confirmed: ticket_code, qr_token JWT HMAC-SHA256, STT (queue_scope, queue_seq, queue_number), instructions theo chuyên khoa | Có triển khai | TicketService/JWT HS256, queue lock/unique; thêm alphabet không nhầm và tid/fid/spid/date; race ticket test. |
| S4-53 | Tuấn Anh | Check-in: endpoint quét QR (Kiosk hoặc Admin), kiểm tra chữ ký, ngày, trạng thái; EX-TKT-01, 02; chuyển CHECKED_IN | Có triển khai | CheckInPage/endpoint staff đúng hospital hoặc Admin; chữ ký/ngày/status và idempotency. Kiosk bị loại theo baseline đã duyệt. |
| S4-54 | Tuấn Anh | Lịch sử đặt khám: 3 tab (sắp khám, đã khám, đã huỷ hoặc vắng), tìm theo ticket_code, xem QR, tải PNG hoặc PDF; lọc theo user_id | Có triển khai | BookingHistoryPage/TicketPage, owner filter, tìm mã, PNG/print; hospital ticket history/export tests. |
| S4-55 | Tuấn Anh | BKH_DD theo bookings và slots, tiền VND số nguyên, bỏ shift_session; sửa BR-BKH-01, 05, 06, 12; EX-BKH tham chiếu EX-TKT; mẫu phiếu có ảnh; nguồn cho so sánh; 2 buổi phỏng vấn | Có triển khai | BKH_DD.md sửa schema/rules/exceptions; ảnh phiếu thực chạy và benchmark. Đã tìm thấy hai nhật ký trong Resources.docx gốc. |
| S4-60 | Khôi | PaymentService: tính tiền phía server (phí khám trừ voucher 0 cộng phí tiện ích 20.000đ), tạo payments, làm tròn nửa lên, kiểm tra total_amount | Có triển khai | PaymentService integer VND, half-up, fee server/discount 0; PAY_CALC và E01/E02. |
| S4-61 | Khôi | Cổng giả lập (QR, thẻ): tạo giao dịch, callback idempotent theo transaction_code, ghi payment_transactions, gọi T02 hoặc T02H; thanh toán lỗi giữ nguyên hold | Có triển khai | QR/thẻ simulator khi cờ demo bật; MoMo sandbox giữ nhánh riêng khi cờ tắt. Test card không gọi HTTP, E04/callback idempotent. |
| S4-62 | Khôi | store_pay (trả tại quầy) cho lịch bệnh viện: hạn riêng đến giờ khám trừ 30 phút, Admin xác nhận | Có triển khai | StorePayService + API/UI; chỉ hospital, hạn start−30, Admin confirm, mã giao dịch ổn định, test retry và cutoff/expiry. |
| S4-63 | Khôi | RefundService theo PAY_POLICY 14 dòng: tự tạo REQUESTED khi T06, T07, T08, T10, T13, T16; tách hoàn phí khám và tiện ích; cập nhật refunded_amount; 6 trạng thái | Có triển khai | RefundService canonical 14 policy; Admin/no-show complaint dùng lại; E05–E09 và ngân sách hoàn. |
| S4-64 | Khôi | Tiền đến muộn và khoản thu thứ hai: ghi giao dịch, tạo yêu cầu hoàn toàn phần | Có triển khai | E10/E11 giữ lịch đóng, ghi thu muộn/thu lần hai và hoàn riêng; không xóa giao dịch. |
| S4-65 | Khôi | STM-PAY-01; PAY_POLICY thêm 2 dòng (T06, T07) và đổi người kích hoạt; sửa EX-PAY-12, 13; bỏ cụm hỏi lại bệnh viện; OQ-PAY-13; 2 buổi phỏng vấn | Còn phỏng vấn thực tế | PAY_SPRINT4.md STM/POLICY/EX/OQ đã đối chiếu file PAY cập nhật; thiếu hai phỏng vấn thực tế. |
| S4-70 | Quốc Huy | Áp hệ thống thiết kế vào trang chủ, danh sách có lọc, thẻ bác sĩ và bệnh viện; giảm vẻ mẫu AI theo benchmark | Có triển khai | Home/API thật, 6 trang kiểm tra contrast; bỏ chứng nhận/giấy phép/số liệu giả ở footer. Xem contrast.json và giới hạn iframe. |
| S4-71 | Quốc Huy | Luồng đặt lịch 3 bước: chọn slot, chọn hoặc tạo hồ sơ (kèm đồng ý), thanh toán có đếm ngược 15 phút; tải lại trang vẫn giữ lịch | Có triển khai | Browser backend thật E01/E02, chọn hồ sơ có consent, payment reload giữ booking/hạn gốc. |
| S4-72 | Quốc Huy | Gần tôi: xin quyền khi người dùng bấm, Haversine ở server, bán kính 2/5/10/20 km (mặc định 5), bản đồ OpenStreetMap, dự phòng chọn tỉnh/thành | Có triển khai | SearchResultsPage/Haversine server/radius 2/5/10/20, OSM iframe, fallback; E18 browser lọc Tim mạch trả 4 kết quả gần vị trí giả. Bản đồ ngoài có thể không tải trong môi trường kiểm tra. |
| S4-73 | Quốc Huy | Màn lịch sử, phiếu khám, trang bác sĩ, màn theo dõi hoàn tiền của người dùng | Có triển khai | History/Ticket/DoctorAppointments/refund tracking dùng API; UI và integration tests. |
| S4-74 | Quốc Huy | Wireframe bổ sung (phiếu khám, trang bác sĩ) đủ 8; benchmark có ảnh chụp có ngày; sửa BR-UI-04 đến 07, 09, 15, UI_OQ; so sánh có nguồn, bỏ điểm tự chấm; 2 buổi phỏng vấn | Còn phỏng vấn thực tế | UI_SPRINT4.md, 8 UI_WIREFRAMES.html và ba ảnh benchmark nguồn có ngày; đã render xem. Thiếu hai phỏng vấn thật. |

## E01–E18

| Mã | Kết quả chạy | Bằng chứng |
|---|---|---|
| E01 | Đạt trong môi trường thử | Browser đặt bác sĩ → trả QR → bác sĩ duyệt → staff check-in → bác sĩ completed; HospitalBookingTicketTest |
| E02 | Đạt trong môi trường thử | Browser hospital CK03 → paid 220.000đ → confirmed/phiếu; HospitalBookingTicketTest |
| E03 | Đạt trong môi trường thử | AuthSchedulerAcceptanceTest: 15 phút/grace 5 phút có điều kiện, nhả một lần |
| E04 | Đạt trong môi trường thử | E04_PaymentFailureAndRetryTest |
| E05 | Đạt trong môi trường thử | E05_DoctorRejectionRefundTest |
| E06 | Đạt trong môi trường thử | E06_ApprovalExpiryRefundTest + AuthSchedulerAcceptanceTest |
| E07 | Đạt trong môi trường thử | E07_EarlyCancellationRefundTest |
| E08 | Đạt trong môi trường thử | E08_LateCancellationRefundTest + Admin override/reason |
| E09 | Đạt trong môi trường thử | E09_DoctorEmergencyCancellationRefundTest |
| E10 | Đạt trong môi trường thử | E10_LatePaymentAfterExpiryTest |
| E11 | Đạt trong môi trường thử | E11_DuplicatePaymentCollectionTest |
| E12 | Đạt trong môi trường thử | AuthSchedulerAcceptanceTest + AdminNoShowConsoleTest; complaint retry regression |
| E13 | Đạt trong môi trường thử | BookingConcurrencyTest, DoctorBookingConcurrencyTest, HospitalTicketConcurrencyTest — MySQL processes |
| E14 | Đạt trong môi trường thử | DoctorBookingApiTest cancel/rebook, hai booking độc lập |
| E15 | Đạt trong môi trường thử | E15_ChildProfileAndConsentTest |
| E16 | Đạt trong môi trường thử | AuthSchedulerAcceptanceTest + AuthRateLimitAndLockoutTest |
| E17 | Đạt trong môi trường thử | E17_ProfileDeletionPolicyTest |
| E18 | Đạt trong môi trường thử | Browser từ chối/cấp vị trí; lọc tỉnh/thành/khoa; radius mặc định 5, bốn lựa chọn; 4 kết quả API gần vị trí giả |

## Kiểm tra và giới hạn

- [Full JUnit](verification/sprint4/full-tests.xml): **189 test, 1.265 assertions, 0 lỗi, 0 skipped**, bật RUN_BKD_MYSQL_TESTS, RUN_MYSQL_CONCURRENCY_TESTS, RUN_BKD_REVIEW_TESTS. Chạy trước hai regression cuối; không cộng các lượt chạy trùng thành tổng test mới.
- [Regression bổ sung](verification/sprint4/gap-tests.xml): **7 test/45 assertions** (store_pay, cutoff, demo, reserved slot, thẻ, complaint; có một test unit khớp filter).
- [Unit sau cùng](verification/sprint4/unit-final.xml): **82 test/119 assertions**. [Report/catalog sau sửa](verification/sprint4/final-targeted.xml): **5 test/40 assertions**. [Slot/catalog kiểm tra cuối](verification/sprint4/slots-final.xml): **5 test/28 assertions**. [Hospital/ticket sau cùng](verification/sprint4/hospital-final.xml): **17 test/171 assertions**.
- Frontend ESLint và production build thành công; bundler cảnh báo chunk JavaScript >500 kB. Pint qua kiểm tra. PHP test cần extension GD để xuất ảnh QR.
- [Browser thật](verification/sprint4/ui-results.json): Edge headless, backend Laravel, MySQL riêng dùng một lần; không chặn/mô phỏng API. Payment gateway là simulator được thiết kế cho Sprint. Activation và E01/E02/E18 thành công, không pageerror. Các fixture là dữ liệu giả.
- [Ảnh chạy UI](images/sprint4-ui/) và [wireframe](UI_WIREFRAMES.html) là hai loại bằng chứng riêng. [Benchmark](SPRINT4_BENCHMARK.md) là ảnh/tài liệu do nhóm cung cấp, có ngày lịch sử, không phải truy cập mới ngày 03/12.
- [Schema checker](verification/sprint4/schema-check.txt): 14 bảng/0 khác biệt về bảng/cột/unique, InnoDB, quy tắc xóa FK được kiểm tra, kiểu tiền và qr_token. Checker không chứng minh mọi biểu thức CHECK/type/FK đều tương đương; migration, SQL baseline và service tests bổ sung phần này. Nếu image backend không có thư mục docs, cấp `--schema=/path/to/medsi_schema_v1.sql`.
- [Contrast](verification/sprint4/contrast.json): kiểm tra color-contrast sáu trang chính sau tải dữ liệu bằng axe: 0 violations, 0 incomplete. Nội dung bản đồ ngoài vẫn cần đánh giá riêng. Không coi đây là chứng nhận WCAG toàn hệ thống.
- Các bộ test MySQL có guard tên DB `_test`; không migrate:fresh DB ứng dụng. Dữ liệu browser nằm ở DB dùng một lần tách riêng; đã xóa DB riêng đó sau kiểm tra và dừng hai server do phiên tạo.
- Scheduler mỗi phút đã có trong docker-entrypoint. Cần giữ khóa/cache dùng chung khi chạy nhiều instance. SQL quyền append-only cho audit đã có trong repo, chưa tự áp lên DB production.

## Xung đột yêu cầu cần giữ rõ

PDF/backlog còn nhắc Kiosk; baseline đã duyệt dùng staff có hospital_id hoặc Admin. SQL gốc có FK exam_types.hospital_id CASCADE nên giữ đúng schema, không đổi toàn bộ sang RESTRICT chỉ theo câu tóm tắt task. AU-11 là hủy lịch, AU-16 là no-show; E01 không phát sinh hủy, E08 không phát sinh no-show. Dùng AU-12 quyết định bác sĩ, AU-14 check-in, AU-15 completed, AU-17 thu tiền/demo, AU-18 hoàn tiền đúng catalog.

Không đánh dấu CF-07/08 đã được pháp chế phê duyệt: tài liệu đã dẫn điều khoản gốc và nêu rõ giới hạn diễn giải. Ngưỡng giám hộ 16 hiện là tham số baseline.

## Bàn giao

Các thay đổi hiện nằm trong working tree, chưa commit/push/deploy. Nội dung PR dự thảo ở [SPRINT4_COMPLETION_PR.md](SPRINT4_COMPLETION_PR.md). Sau khi có 8 nhật ký thật, cập nhật ma trận phỏng vấn và đóng bốn task tài liệu; nhóm review code, xác nhận kết quả và thực hiện quy trình merge đã thống nhất.
