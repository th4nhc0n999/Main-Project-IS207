# PRF_DD và BR-PRF — bản đối chiếu Sprint 4

S4-25; 03/12/2026. Nguồn gốc: mục PRF_DD/PRF_LEGAL/BR-PRF trong “Medsi_Tài liệu tổng hợp (chưa thống nhất).docx” và bảng 2.17 của “Báo cáo chương 2.docx” tại thư mục Sprint 3 đã cung cấp. Không có thư mục/tệp PRF_TABLES riêng trong gói này. Quyết định hiệu lực cho code lấy theo baseline trong repo.

## Từ điển dữ liệu và quyền xem

| Nhóm trường | Kiểu và giới hạn | Phân loại, mục đích |
|---|---|---|
| id, user_id | BIGINT UNSIGNED | Nội bộ; quyền sở hữu theo users.id |
| full_name | VARCHAR(150), bắt buộc | Thông tin cá nhân; chỉ chủ hồ sơ, bác sĩ có ca và Admin được xem theo policy; không coi là dữ liệu công khai |
| dob, gender, relationship | DATE; ENUM male/female/other; VARCHAR(50) | Ngày sinh, giới tính, quan hệ phục vụ đăng ký, không công khai |
| phone | VARCHAR(20), tùy chọn | Số điện thoại liên hệ của người bệnh; che khi trả API |
| identity_card_number | VARCHAR(20), NULLABLE; bắt buộc từ đủ 14 tuổi | Định danh cá nhân (CCCD/Định danh); tùy chọn dưới 14 tuổi; CCCD unique theo user; không district_id |
| identity_card_issue_place, identity_card_expiry_date | VARCHAR(200), DATE; bắt buộc từ đủ 14 tuổi hoặc khi có nhập CCCD | Thông tin bổ sung của CCCD (chỉ trả ở mode=edit, ẩn trên snapshot/danh sách thường) |
| health_insurance_code | VARCHAR(20), tùy chọn | Thông tin cá nhân gắn việc khám; che khi trả API |
| guardian_name/phone/relationship | VARCHAR(150)/VARCHAR(20)/VARCHAR(50) | Bắt buộc theo ngưỡng config dưới 18 tuổi; không suy diễn người nhập là đại diện hợp pháp |
| is_default, deleted_at | BOOLEAN, TIMESTAMP nullable | Một hồ sơ mặc định trong số hồ sơ đang dùng; deleted_at là cơ chế lưu trữ duy nhất |
| patient_consents | user_id, patient_profile_id, policy_version, is_agreed, agreed_at, ip_address, user_agent, revoked_at | Bằng chứng đồng ý/rút đồng ý, giữ lại khi xóa hồ sơ theo baseline |

## Quy tắc sửa

| Mã | Quy tắc hiện hành | CF |
|---|---|---|
| BR-PRF-03 | Không dùng OTP. Chính chủ ở màn sửa được xem thông tin đầy đủ; các màn khác qua Resource che CCCD/BHYT/SĐT. Không đưa dữ liệu nhạy cảm vào audit. | CF-50, 51 |
| BR-PRF-04/05 | Có lịch sử thì lưu trữ bằng deleted_at; chưa từng có lịch mới xóa cứng, vẫn giữ consent và audit. | CF-06 |
| BR-PRF-06/07/08 | Tối đa 10 hồ sơ đang dùng, một mặc định. Khóa dòng users khi tạo/chuyển mặc định/khôi phục để tránh hai request vượt giới hạn. | CF-04..08 |
| BR-PRF-09 | CCCD kèm Nơi cấp, Ngày hết hạn, Địa chỉ hành chính 3 cấp (Tỉnh/Quận/Phường) và Dân tộc là nhóm thông tin trên CCCD: ẩn khi chưa nhập CCCD trên form, bắt buộc đối với bệnh nhân từ đủ 14 tuổi trở lên (hoặc khi có nhập số CCCD ở người dưới 14 tuổi), và để trống/tùy chọn khi dưới 14 tuổi chưa có CCCD; số CCCD không trùng trong cùng tài khoản (nếu trùng hồ sơ đã xóa mềm theo `uq_profile_user_cccd`, trả `422` hướng dẫn khôi phục qua `GET /api/patient-profiles?trashed=1` và `POST /api/patient-profiles/{id}/restore`); chủ hồ sơ khác không có quyền đọc/sửa. | CF-11, 50 |
| BR-PRF-10 | Chặn xóa nếu còn pending_payment, pending_approval hoặc confirmed; trả EX-PRF-06 (hồ sơ đã checked_in được xóa mềm để bảo toàn lịch sử/snapshot). | CF-47 |
| BR-PRF-11 | SĐT tùy chọn; guardian_phone là trường khác và bắt buộc khi áp dụng quy tắc giám hộ. | CF-49 |

## CF-07/CF-08: căn cứ và giới hạn kết luận

- **Ngưỡng giám hộ 18 tuổi (`guardian_age_threshold = 18`):** căn cứ [Luật 15/2023/QH15](https://xaydungchinhsach.chinhphu.vn/toan-van-luat-15-2023-qh15-kham-benh-chua-benh-119231127164453959.htm) (khoản 3 Điều 15 quy định thực hiện quyền của người bệnh chưa thành niên thông qua người đại diện hoặc người có trách nhiệm của cơ sở) kết hợp Bộ luật Dân sự 2015 (người chưa thành niên là người chưa đủ 18 tuổi).
- **Ngưỡng CCCD 14 tuổi (`identity_card_age_threshold = 14`):** căn cứ Luật Căn cước 26/2023/QH15 (khoản 2 Điều 19 quy định công dân Việt Nam từ đủ 14 tuổi trở lên phải thực hiện thủ tục cấp thẻ căn cước; dưới 14 tuổi cấp theo nhu cầu nên hệ thống cho phép để trống CCCD).
- **Lưu trữ:** khoản 2 Điều 69 Luật 15/2023/QH15 yêu cầu lưu giữ, giữ bí mật hồ sơ bệnh án theo pháp luật lưu trữ. MedSi không quản lý bệnh án trong Sprint 4 nên không áp thời hạn bệnh án sang hồ sơ đăng ký; vẫn cần chủ sản phẩm rà soát chính sách lưu trữ khi vận hành dữ liệu thật.

[Phỏng vấn và phần còn thiếu](SPRINT4_INTERVIEWS.md). Kiểm chứng code: E15, E17, ProfileContactFieldsTest và DataMaskerPrivacyTest.

## Mở rộng được yêu cầu ngày 05/12/2026 — lựa chọn 2

Người giao việc yêu cầu lưu đầy đủ các ô đang có trên form. Bổ sung 7 cột nullable (`province/district/ward VARCHAR(150)`, `address VARCHAR(500)`, `ethnicity VARCHAR(100)`, `occupation VARCHAR(150)`, `email VARCHAR(254)`) và tiếp theo bổ sung thêm 2 cột nullable (`identity_card_issue_place VARCHAR(200)`, `identity_card_expiry_date DATE`). Về quy tắc nghiệp vụ hiện hành: Nơi cấp, Ngày hết hạn, Tỉnh/Thành, Quận/Huyện, Phường/Xã và Dân tộc gắn liền với thông tin CCCD (ẩn cho tới khi nhập CCCD trên form và bắt buộc từ đủ 14 tuổi trở lên hoặc khi chủ động nhập CCCD ở trẻ dưới 14 tuổi); người giám hộ bắt buộc dưới 18 tuổi; SĐT, BHYT, địa chỉ cụ thể, nghề nghiệp, email vẫn tùy chọn. Không thêm district_id. [Schema vật lý v1.2](medsi_schema_v1.2.sql) kèm các migration giữ dữ liệu cũ.

API kiểm tra tỉnh → huyện → xã bằng snapshot [Province Open API v1](https://provinces.open-api.vn/), danh mục ba cấp trước 07/2025, được ghi rõ trên form; không coi là danh mục hiện hành. Đổi tỉnh/huyện phải xóa lựa chọn cấp dưới. Không gửi dữ liệu hồ sơ tới nhà cung cấp danh mục; backend dùng JSON trong resources/data.

Các trường mới chỉ trả đủ khi chủ hồ sơ dùng mode=edit; không tự thêm vào snapshot đặt lịch hoặc nested model serialization. Audit cập nhật chỉ ghi tên trường liên hệ thay đổi, không ghi nguyên địa chỉ/email/dân tộc/nghề nghiệp. Đồng thuận, role và kiểm tra chủ sở hữu giữ nguyên. [Bàn giao và bằng chứng](FIX_DAT_LICH_HANDOFF.md).
