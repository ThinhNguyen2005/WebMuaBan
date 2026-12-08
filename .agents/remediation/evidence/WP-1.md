# Chứng cứ kiểm chứng WP-1 — Phân quyền, Upload RCE, Secret/PII & Hardening Session

## 1. Phạm vi Findings
- `F-01.1`..`F-01.8`, `F-02.1`..`F-02.3`, `F-03.1`..`F-03.3`, `F-07.1`..`F-07.4`, `F-14.2` (tổng 18 findings).

## 2. Kết quả RED trước khi sửa
Chạy `tests/SecurityBoundariesTest.php` trực tiếp trên Apache `127.0.0.1:18080` + MySQL `127.0.0.1:13307`:
- **Kết quả:** `SecurityBoundariesTest SUMMARY: 3/33 passed, 30 failed` (`TEST_EXIT=1`).
- Các khai thác tái hiện thực tế thành công trước khi vá:
  - Anonymous & customer ghi đè profile user khác (`F-01.1`: `Pwned Anon` / `Pwned IDOR`).
  - Customer khóa tài khoản victim qua `QuanLyTaiKhoanController` (`F-01.3`: `status=inactive`).
  - Upload PHP giả mạo `image/jpeg` thành công vào `public/assets/uploads/avatars/avatar_*.php` (`F-02.1`) và Apache thực thi trực tiếp `.php` trong cả `public/uploads/` và `public/assets/uploads/` (`F-02.2`: `APACHE_RCE_FAIL`).
  - Cron chạy thành công với `secret_key=anything_wrong` (`F-01.7`), `NotificationAPI` rò rỉ dữ liệu không đăng nhập (`F-01.8`), `PHPSESSID` không đổi sau đăng nhập (`F-07.1`), admin bị hạ quyền trong DB vẫn còn hiệu lực phiên (`F-07.3`), `muabandocu.sql` chứa email cá nhân, `config/config.php` gắn cứng secret VNPay, `logs/payment_debug.log` còn tracked trong Git.

## 3. Tóm tắt thay đổi gốc đã áp dụng
- `app/Controllers/auth_helper.php`: `requireAdmin()` và `requireAdminJson()` truy vấn trực tiếp bảng `users` (`role = 'admin' AND status = 'active'`); thêm `requireLoginJson()`, guard `is_string($token)` cho `validateCSRFToken()`.
- `app/Models/user/Auth.php` & `app/Controllers/user/FirebaseAuthController.php`: gọi `session_regenerate_id(true)` khi khởi tạo phiên, lưu SHA-256 hash cho `password_resets.token`, bỏ `'token'` khỏi kết quả trả về và `error_log`, `checkRememberMeToken()` SELECT thêm `u.role, u.phone, u.address`, cookie remember-me cấu hình `httponly`, `samesite=Lax`, `secure=isHttpsRequest()`.
- `app/helpers.php`: thêm `saveUploadedImage()` (kiểm tra `finfo`, `getimagesize()`, decode/re-encode GD, tên file ngẫu nhiên `bin2hex(random_bytes(16))`) và `resolveContainedPath()`.
- `ProfileUserController.php`, `ThemeController.php`, `QuanLyTaiKhoanController.php`, `GetMessagesController.php`, `SendMessageController.php`, `UpdateMessageController.php`, `DeleteMessageController.php`, `SellModel.php`, `query.php`, `refund.php`, `create_payment.php`, `return.php`, `ipn.php`, `NotificationController.php`, `NotificationTemplateController.php`, `CouponController.php`, `DashboardController.php`, `NotificationAPI.php`, `SearchAPI.php`, `ApiRouter.php`, `app/Cron/*.php`: áp dụng kiểm tra quyền/ownership/containment, tắt `display_errors = 1` ở controller, thoát HTML và chặn khi thiếu `VNPAY_HASH_SECRET`.
- `public/uploads/.htaccess`, `public/assets/uploads/.htaccess`, `.docker/apache/000-default.conf`, `.htaccess` QA: vô hiệu hóa thực thi PHP/script trong thư mục upload.
- Xóa `public/check_schema.php` & `app/Controllers/admin/TestNotification.php`; `git rm --cached logs/payment_debug.log`; làm sạch PII trong `data/muabandocu.sql`; gỡ fallback bí mật VNPay khỏi `config/config.php`.

## 4. Kết quả GREEN sau khi sửa
Chạy `start-env.ps1 -ResetDb`, `tests/SecurityBoundariesTest.php`, `run-qa.ps1 -Mode Smoke`, và `stop-env.ps1`:
- `SecurityBoundariesTest SUMMARY`: toàn bộ assertions đều đạt (bao gồm test dương tính re-encode PNG hợp lệ + test từ chối `.php` + Apache 403 chặn RCE + demoted admin 403).
- `run-qa.ps1 -Mode Smoke`: `PHP_LINT_OK`, `JS_CHECK_OK`, `SMOKE_OK http=200 tables=27`, `QA_PASSED mode=Smoke`.
