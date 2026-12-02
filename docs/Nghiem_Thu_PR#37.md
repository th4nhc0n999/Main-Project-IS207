# Nghiệm thu hồ sơ bệnh nhân MedSi

- **Hạng mục** — Công việc số 3, hồ sơ bệnh nhân Sprint 4 (S4-20 đến S4-25), kịch bản E15 và E17.
- **Bản kiểm thử** — Nhánh `main`, commit nền `33de38f` cùng các thay đổi trong cây làm việc local.
- **Tài liệu đối chiếu** — [PR #37](https://github.com/th4nhc0n999/Main-Project-IS207/pull/37), [yêu cầu Sprint 4](../../Main-Project-IS207/docs/SPR4-requirement.md) và [danh mục sự kiện audit](../../Main-Project-IS207/docs/BR-AUTH.md).

## Công việc đã thực hiện

Đã đối chiếu PR #37 với `main` và xác nhận API hồ sơ bệnh nhân cùng hai ca kiểm thử E15/E17 đã có trên `main`. Phần triển khai tập trung vào trải nghiệm đồng thuận khi tạo hồ sơ và bằng chứng audit khi xóa hồ sơ.

| Tệp thay đổi | Nội dung |
| --- | --- |
| [`ProfileModal.jsx`](../../Main-Project-IS207/frontend/src/components/ProfileModal.jsx) | Bỏ tích sẵn ô đồng thuận khi tạo hồ sơ, gửi giá trị người dùng chọn qua API hồ sơ và hiển thị lỗi khi API từ chối lưu. Form tính tuổi theo ngày sinh để vẫn yêu cầu người giám hộ cho đến ngày sinh nhật 16 tuổi. |
| [`PatientProfileController.php`](../../Main-Project-IS207/backend/app/Http/Controllers/Api/PatientProfileController.php) | Chuyển người dùng thực hiện yêu cầu xóa vào dịch vụ để audit ghi đúng tác nhân. |
| [`PatientProfileService.php`](../../Main-Project-IS207/backend/app/Services/PatientProfileService.php) | Khóa bản ghi trong lúc xử lý. Ghi `AU-08` trong cùng giao dịch xóa với `action_type=archive` khi xóa mềm và `action_type=delete` khi xóa cứng. Nội dung thay đổi ghi `profile_id` và `action_type`. |
| [`E17_ProfileDeletionPolicyTest.php`](../../Main-Project-IS207/backend/tests/Feature/E2E/E17_ProfileDeletionPolicyTest.php) | Bổ sung kiểm tra số lượng audit, tác nhân, mã hồ sơ, loại thao tác và yêu cầu xóa lặp lại. |

## Kết quả nghiệm thu

| Kịch bản | Kết quả thực tế |
| --- | --- |
| E15 — Thiếu thông tin giám hộ | Trình duyệt chặn lưu. Trường giám hộ vẫn xuất hiện khi hồ sơ còn một ngày nữa mới đủ 16 tuổi. |
| E15 — Chưa đồng thuận | Ô đồng thuận mặc định bỏ trống. Trình duyệt chặn lưu khi người dùng chưa tích. |
| E15 — API từ chối dữ liệu | Số điện thoại giám hộ sai định dạng trả về HTTP `422`. Form giữ nguyên và hiển thị lỗi. |
| E15 — Dữ liệu hợp lệ | API trả HTTP `201`, hồ sơ xuất hiện trong bước chọn người khám và test xác nhận có đúng một bản ghi đồng thuận. API che CCCD, BHYT và số điện thoại khi đọc hồ sơ. |
| E17 — Có lịch chờ | API trả `EX-PRF-06`, giữ hồ sơ và không ghi `AU-08`. |
| E17 — Có lịch sử khám | Hồ sơ được xóa mềm và có thể khôi phục. Audit ghi `AU-08` với `action_type=archive`. |
| E17 — Chưa từng đặt lịch | Hồ sơ được xóa cứng và bản đồng thuận được giữ lại. Audit ghi `AU-08` với `action_type=delete`. |
| E17 — Gửi lại yêu cầu xóa | API trả HTTP `404` cho hồ sơ đã xóa. Hai lần xóa thành công tạo đúng hai bản ghi `AU-08`. |

Kiểm thử tự động đạt **4 test và 57 assertions**, gồm E15, E17 và các test `AuditLogger` trên PHP 8.3.33, PHPUnit 11.5.56 và MySQL 8.4.3. Frontend build thành công. Luồng E15 được kiểm tra trên Chrome với Laravel và MySQL chạy cục bộ, dùng tài khoản và dữ liệu giả.

Lệnh kiểm thử chạy từ thư mục `backend` với cơ sở dữ liệu `medsi_test` riêng.

```powershell
php vendor/bin/phpunit --do-not-cache-result --filter 'E15_ChildProfileAndConsentTest|E17_ProfileDeletionPolicyTest|AuditLoggerTest'
```
