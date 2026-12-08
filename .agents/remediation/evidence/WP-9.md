# Bằng chứng Khắc phục `WP-9` — Xác thực, CSRF, Firebase Identity, Rate Limit & Admin DOM XSS

- **Trạng thái:** **`verified_local`** (`127.0.0.1:13307`, `127.0.0.1:18080`, PHP `8.3.14`)
- **Finding đã xác minh:** `RA-03`, `RA-03.1`, `RA-03.2`, `RA-03.3`, `RA-03.4`, `RA-03.5`, `RA-03.6`, `RA-05`, `RA-05.1`, `F-04.1`, `F-05.2`, `F-14.2`
- **Tài liệu đối chiếu kỹ thuật:** Context7 `/beste/firebase-php` (`^8.0` `verifyIdToken()` + `claims()->get('sub'|'email'|'email_verified'|'firebase')`), PHP `hash_equals()` / `password_verify()`, OWASP Unvalidated Redirects & DOM XSS prevention (`textContent`, safe attribute/URL escaping).

---

## 1. Hạng mục đã sửa & kiểm chứng

1. **`RA-03.1` — Chặn Open Redirect (`//evil.com`):**
   - Bổ sung `sanitizeLocalRedirect()` & `safeRedirect()` trong [app/Controllers/auth_helper.php](file:///d:/website/WebMuaBan/app/Controllers/auth_helper.php), áp dụng cho `login.php`, `login_admin.php`, `register.php`.
   - Chặn `//host`, URL scheme ngoài, backslash và ký tự CRLF; chuẩn hóa `Location` về đường dẫn cùng nguồn nội bộ.
2. **`RA-03.2` — Đăng xuất chỉ qua `POST + CSRF`:**
   - [app/Core/Router.php](file:///d:/website/WebMuaBan/app/Core/Router.php) và [app/View/user/logout.php](file:///d:/website/WebMuaBan/app/View/user/logout.php) từ chối `GET /logout` với HTTP `405 Method Not Allowed` và bắt buộc CSRF hợp lệ (`403` nếu thiếu/sai).
   - Cập nhật form `POST` kèm hidden `csrf_token` trong [HeaderFull.php](file:///d:/website/WebMuaBan/app/Components/header/HeaderFull.php), [HeaderSimple.php](file:///d:/website/WebMuaBan/app/Components/header/HeaderSimple.php) và [AdminHeader.php](file:///d:/website/WebMuaBan/app/View/admin/layouts/AdminHeader.php).
3. **`RA-03.3` & `F-04.1` — CSRF trên Auth / Payment Admin / Policy & Chính sách mật khẩu:**
   - Bổ sung `POLICY_PUBLIC_CSRF` và kiểm tra CSRF mutating POST trong [PolicyMiddleware.php](file:///d:/website/WebMuaBan/app/Core/PolicyMiddleware.php); gắn trên các route Auth/Firebase trong `Router.php`.
   - Bắt buộc `requirePostAndCsrf(...)` trên `login.php`, `login_admin.php`, `register.php`, `forgot_password.php`, `reset_password.php`, `FirebaseAuthController.php`, `payment/query.php`, `payment/refund.php`.
   - `login_admin.php` kiểm tra `role === 'admin'` từ CSDL và hủy phiên ngay nếu không phải admin; `register.php` & `Auth.php` thống nhất độ dài tối thiểu 8 ký tự.
4. **`RA-03.4` — Chuẩn hóa xác thực Firebase Identity (`FirebaseAuthService`):**
   - Tạo [app/Services/FirebaseAuthService.php](file:///d:/website/WebMuaBan/app/Services/FirebaseAuthService.php): yêu cầu `email_verified === true` (`403` nếu chưa xác minh), tra cứu `users.firebase_uid` trước, **từ chối tự động gộp** tài khoản mật khẩu trùng email bằng `409 Conflict` (chỉ liên kết khi người dùng thường đã đăng nhập chủ động), và **cấm `role = 'admin'`** đăng nhập/liên kết qua Firebase (`403`).
   - Lưu `firebase_uid` + index duy nhất `ux_users_firebase_uid` qua migration `003_release_blocker_remediation.sql`.
5. **`RA-03.5` — Fail-closed `rate_limits`, chống dò email & ẩn token reset:**
   - Sửa SQL `rate_limits` trong [UserController.php](file:///d:/website/WebMuaBan/app/Controllers/user/UserController.php) và [PasswordResetController.php](file:///d:/website/WebMuaBan/app/Controllers/user/PasswordResetController.php) (trước đó fail-open do dùng sai cột/biến `$result`), đồng thời bổ sung rate-limit đăng nhập sai theo từng `email` trong [Auth.php::login()](file:///d:/website/WebMuaBan/app/Models/user/Auth.php) (`5` lần/15 phút) để bảo vệ trực tiếp endpoint `/login` và `/login-admin`.
   - `/forgot-password` luôn trả thông điệp đồng nhất bất kể email tồn tại hay không; `/reset-password` phát header `Referrer-Policy: no-referrer` và gửi token trong hidden POST input.
6. **`RA-03.6` & `F-14.2` — Chặn rò rỉ exception & bảo vệ `updateUserStatus()`:**
   - `UserController::updateUserStatus()` bắt buộc xác thực quyền Admin CSDL; thay thế mọi chuỗi `$e->getMessage()` trả về client bằng thông điệp tiếng Việt an toàn kèm `error_log(...)` tại `FirebaseAuthController.php`, `AdminProductApiController.php`, `CouponController.php`, `DashboardController.php`, `NotificationController.php`, `NotificationTemplateController.php`, `ThemeController.php`, `DeleteMessageController.php`, `UpdateMessageController.php`, `CartCountAPI.php`, `ProfileUserController.php`.
7. **`RA-05.1` & `F-05.2` — Loại bỏ DOM/Stored XSS Admin & sửa lỗi JS inline SVG:**
   - Khử nội suy HTML/JS thô trong [admin_Product.js](file:///d:/website/WebMuaBan/public/assets/js/admin_Product.js) (`escapeHtmlAdminProduct` + gắn message qua `textContent` khi không phải HTML tĩnh), [admin_chat_system.js](file:///d:/website/WebMuaBan/public/assets/js/admin_chat_system.js) (`textContent` cho avatar/tên + `addEventListener` thay `onclick=`), [admin/products.php](file:///d:/website/WebMuaBan/app/View/admin/products.php), [admin/notifications.php](file:///d:/website/WebMuaBan/app/View/admin/notifications.php), [AdminThemeRenderer.php](file:///d:/website/WebMuaBan/app/Components/admin/AdminThemeRenderer.php), và [login.php](file:///d:/website/WebMuaBan/app/View/user/login.php).
   - Trong quá trình chạy trình duyệt thật, phát hiện và vá thêm **active DOM XSS** trong `renderTopProducts()` / `renderTopCustomers()` tại [DashboardView.php](file:///d:/website/WebMuaBan/app/View/admin/DashboardView.php) và lỗi `SyntaxError: Unexpected identifier 'http'` ở thuộc tính `onerror` chứa nháy đơn SVG trong [manage_products.php](file:///d:/website/WebMuaBan/app/View/admin/manage_products.php).

---

## 2. Kết quả kiểm thử (RED -> GREEN & Live Browser)

### Kiểm thử tự động (sau chỉnh sửa cuối)
- Lệnh chạy cô lập (`start-env.ps1 -ResetDb` + `tests/run_all.php` + `stop-env.ps1`): **`RUN_ALL_PASSED suites=8/8`** (`311/311` assertions pass, `0` failed):
  - `SecurityBoundariesTest`: `40/40 passed, 0 failed` (đã cập nhật kiểm tra IDOR boundary kèm CSRF thật trên `ProfileUserController`).
  - `AuthAndAdminXssSecurityTest`: `48/48 passed, 0 failed`.
  - `CsrfAndXssTest`: `22/22 passed, 0 failed`.
  - `ArchitectureBoundariesTest`: `56/56 passed, 0 failed`.
  - `PaymentAndInventoryTest`: `30/30 passed, 0 failed`.
  - `OrderPaymentInvariantsTest`: `58/58 passed, 0 failed`.
  - `FunctionalFlowsTest`: `33/33 passed, 0 failed`.
  - `ProductionQualityTest`: `24/24 passed, 0 failed`.
- `node --check` sạch trên `public/assets/js/admin_Product.js` và `public/assets/js/admin_chat_system.js`; `php -l` không lỗi cú pháp trên toàn bộ tệp PHP đã sửa.

### Kiểm thử trình duyệt trực tiếp (`browser` subagent `e1eaa75c-c723-43fa-8c3c-84d0b541a62d`)
- **`BROWSER_HOST_FACTS`:** `visited_origins: http://127.0.0.1:18080`, `blocked_origins: none`.
- Đã kiểm tra tài khoản admin cô lập trên `/login-admin`, `/admin/` (`DashboardView`), `/public/admin/index.php?page=products_pending`, `/app/View/admin/products.php`, `/public/admin/index.php?page=products` (`manage_products`), và `/app/View/admin/DanhSachBoxChatView.php` với dữ liệu seed XSS (`<img src=x onerror="window.__xss_prod=1">XSSProd`, `<svg onload="window.__xss_chat=1">XSSChatUser`, tin nhắn `<img src=x onerror="window.__xss_msg=1">`).
- Sau khi vá `DashboardView.php` và `manage_products.php`: `0` phần tử `<img src="x">` hay `<svg>` bị tiêm vào DOM ở `#topProductsTable`, `#admin-confirm-message`, `#modalProductBody`, `#chatheader`, `#messagesBox`; `0` request `/admin/x`; `0` console error / page error trên tất cả trang admin đã kiểm tra. (Ghi chú trung thực: `page.evaluate` trực tiếp biến `window.*` bị sandbox webview từ chối, nên xác minh dựa trên kiểm tra DOM nodes, thuộc tính HTML đã escape, và log network/console trên host `127.0.0.1:18080`.)
