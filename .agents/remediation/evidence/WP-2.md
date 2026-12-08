# Chứng cứ kiểm chứng WP-2 — CSRF, XSS, Theme Sanitization & Chat Encoding

## 1. Phạm vi Findings
- `F-04.1`, `F-05.1`, `F-05.2`, `F-05.3` (tổng 4 findings).

## 2. Kết quả RED trước khi sửa
Chạy `tests/CsrfAndXssTest.php` trước khi hoàn tất sửa chữa:
- **Kết quả baseline:** `2/20 passed, 18 failed` (thiếu `<meta name="csrf-token">`, mutating endpoints chấp nhận POST không CSRF token, `FrontendThemeRenderer` render thẳng CSS/HTML XSS, `user_review_system.js` & `notifications.js` nội suy raw HTML).

## 3. Thay đổi gốc đã hoàn thiện
- `app/Controllers/auth_helper.php`: Chuẩn hóa `generateCSRFToken()`, `validateCSRFToken()`, `csrfField()`, `extractCsrfTokenFromRequest()`, `requireCsrfToken()`, `requirePostAndCsrf()`, `csrfMetaTag()` (kèm auto-injector header `X-CSRF-Token` cho `fetch` / `XMLHttpRequest` / `<form method="post">` cùng origin).
- Chèn `csrfMetaTag()` vào `Header.php`, `AdminHeader.php`, `layouts/main.php`, `Home.php`, `Product_detail.php`, `login.php`; áp dụng `requirePostAndCsrf()` trên các endpoint thay đổi trạng thái.
- `app/Components/frontend/FrontendThemeRenderer.php`: Thêm `sanitizeCssColor()`, `sanitizeCssUrl()`, lọc `</style>`/`expression()`/`javascript:` trong custom CSS và thoát HTML toàn bộ thuộc tính banner.
- `public/assets/js/user_review_system.js`: Thêm `escapeReviewHtml()`, thoát `username`/`content` trước khi render, chỉ hiện verified badge khi `is_verified_purchase` hợp lệ, thêm guard IME (`e.isComposing || e.keyCode === 229`).
- `public/assets/js/notifications.js`: Thêm `escapeHtml()`, thoát `activity.message` & `item.message`, sửa lỗi cú pháp trích dẫn tại `renderActivityNotifications()`, xử lý HTTP `401` an toàn ở trạng thái chưa đăng nhập.
- `public/assets/js/user_chat_system.js` & `public/assets/js/admin_chat_system.js`: Dùng `URLSearchParams` bảo toàn ký tự đặc biệt (`&`, `=`, `%`, `<`).
- Nâng cấp `run-qa.ps1` bổ sung `-Mode Diff` map `git status` vào bộ test tương ứng và kiểm tra làm sạch token/secret trong thư mục `evidence/`.

## 4. Kết quả GREEN sau khi sửa
Chạy `start-env.ps1 -ResetDb`, `tests/SecurityBoundariesTest.php`, `tests/CsrfAndXssTest.php`, `run-qa.ps1 -Mode Smoke`, và `stop-env.ps1`:
- `SecurityBoundariesTest SUMMARY: 37/37 passed, 0 failed` (`exit=0`).
- `CsrfAndXssTest SUMMARY: 22/22 passed, 0 failed` (`exit=0`).
- `run-qa.ps1 -Mode Smoke`: `PHP_LINT_OK files=145`, `JS_CHECK_OK files=26`, `EVIDENCE_SANITIZED files=2`, `SMOKE_OK http=200 tables=27`, `QA_PASSED mode=Smoke`.
