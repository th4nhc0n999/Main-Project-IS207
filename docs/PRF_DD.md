# PRF_DD và BR-PRF — bản đối chiếu Sprint 4

S4-25; 03/12/2026. Nguồn gốc: mục PRF_DD/PRF_LEGAL/BR-PRF trong “Medsi_Tài liệu tổng hợp (chưa thống nhất).docx” và bảng 2.17 của “Báo cáo chương 2.docx” tại thư mục Sprint 3 đã cung cấp. Không có thư mục/tệp PRF_TABLES riêng trong gói này. Quyết định hiệu lực cho code lấy theo baseline trong repo.

## Từ điển dữ liệu và quyền xem

| Nhóm trường | Kiểu và giới hạn | Phân loại, mục đích |
|---|---|---|
| id, user_id | BIGINT UNSIGNED | Nội bộ; quyền sở hữu theo users.id |
| full_name | VARCHAR(150), bắt buộc | Thông tin cá nhân; chỉ chủ hồ sơ, bác sĩ có ca và Admin được xem theo policy; không coi là dữ liệu công khai |
| dob, gender, relationship | DATE; ENUM male/female/other; VARCHAR(50) | Ngày sinh, giới tính, quan hệ phục vụ đăng ký, không công khai |
| phone, identity_card_number | VARCHAR(20), tùy chọn | Định danh cá nhân; CCCD unique theo user; không district_id |
| health_insurance_code | VARCHAR(20), tùy chọn | Thông tin cá nhân gắn việc khám; che khi trả API |
| guardian_name/phone/relationship | VARCHAR(150)/VARCHAR(20)/VARCHAR(50) | Bắt buộc theo ngưỡng config dưới 16; không suy diễn người nhập là đại diện hợp pháp |
| is_default, deleted_at | BOOLEAN, TIMESTAMP nullable | Một hồ sơ mặc định trong số hồ sơ đang dùng; deleted_at là cơ chế lưu trữ duy nhất |
| patient_consents | user_id, patient_profile_id, policy_version, is_agreed, agreed_at, ip_address, user_agent, revoked_at | Bằng chứng đồng ý/rút đồng ý, giữ lại khi xóa hồ sơ theo baseline |

## Quy tắc sửa

| Mã | Quy tắc hiện hành | CF |
|---|---|---|
| BR-PRF-03 | Không dùng OTP. Chính chủ ở màn sửa được xem thông tin đầy đủ; các màn khác qua Resource che CCCD/BHYT/SĐT. Không đưa dữ liệu nhạy cảm vào audit. | CF-50, 51 |
| BR-PRF-04/05 | Có lịch sử thì lưu trữ bằng deleted_at; chưa từng có lịch mới xóa cứng, vẫn giữ consent và audit. | CF-06 |
| BR-PRF-06/07/08 | Tối đa 10 hồ sơ đang dùng, một mặc định. Khóa dòng users khi tạo/chuyển mặc định/khôi phục để tránh hai request vượt giới hạn. | CF-04..08 |
| BR-PRF-09 | CCCD tùy chọn, không trùng trong cùng tài khoản; chủ hồ sơ khác không có quyền đọc/sửa. | CF-11, 50 |
| BR-PRF-10 | Chặn xóa nếu còn pending_payment, pending_approval, confirmed hoặc checked_in; trả EX-PRF-06. | CF-47 |
| BR-PRF-11 | SĐT tùy chọn; guardian_phone là trường khác và bắt buộc khi áp dụng quy tắc giám hộ. | CF-49 |

## CF-07/CF-08: căn cứ và giới hạn kết luận

[Luật 15/2023/QH15](https://xaydungchinhsach.chinhphu.vn/toan-van-luat-15-2023-qh15-kham-benh-chua-benh-119231127164453959.htm), ban hành 09/01/2023, hiệu lực 01/01/2024: khoản 3 Điều 15 quy định việc thực hiện quyền của người bệnh chưa thành niên thông qua người đại diện hoặc người có trách nhiệm của cơ sở; khoản 2 Điều 69 yêu cầu lưu giữ, giữ bí mật hồ sơ bệnh án theo pháp luật lưu trữ. Các điều này không tự xác lập mốc 16 tuổi hay số năm giữ hồ sơ đặt lịch MedSi. Ngưỡng 16 vẫn là tham số baseline chờ kiểm chứng; không tự đổi thành kết luận pháp lý. MedSi không quản lý bệnh án trong Sprint 4 nên không áp thời hạn bệnh án sang hồ sơ đăng ký. Cần chủ sản phẩm xác nhận phạm vi pháp lý và chính sách lưu trữ trước dùng dữ liệu thật.

[Phỏng vấn và phần còn thiếu](SPRINT4_INTERVIEWS.md). Kiểm chứng code: E15, E17 và DataMaskerPrivacyTest.

## Mở rộng được yêu cầu ngày 05/12/2026 — lựa chọn 2

Người giao việc yêu cầu lưu đầy đủ các ô đang có trên form. Bổ sung 7 cột nullable: province/district/ward VARCHAR(150), address VARCHAR(500), ethnicity VARCHAR(100), occupation VARCHAR(150), email VARCHAR(254). Các trường đều tùy chọn; địa chỉ không có dấu bắt buộc. Không thêm district_id hoặc thay đổi CCCD thành bắt buộc. Thay đổi này mở rộng bản đối chiếu 03/12 phía trên bằng [schema vật lý v1.2](medsi_schema_v1.2.sql), migration riêng giữ dữ liệu cũ.

API kiểm tra tỉnh → huyện → xã bằng snapshot [Province Open API v1](https://provinces.open-api.vn/), danh mục ba cấp trước 07/2025, được ghi rõ trên form; không coi là danh mục hiện hành. Đổi tỉnh/huyện phải xóa lựa chọn cấp dưới. Không gửi dữ liệu hồ sơ tới nhà cung cấp danh mục; backend dùng JSON trong resources/data.

Các trường mới chỉ trả đủ khi chủ hồ sơ dùng mode=edit; không tự thêm vào snapshot đặt lịch hoặc nested model serialization. Audit cập nhật chỉ ghi tên trường liên hệ thay đổi, không ghi nguyên địa chỉ/email/dân tộc/nghề nghiệp. Đồng thuận, role và kiểm tra chủ sở hữu giữ nguyên. [Bàn giao và bằng chứng](FIX_DAT_LICH_HANDOFF.md).
