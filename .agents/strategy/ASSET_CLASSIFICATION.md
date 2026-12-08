# Phân Loại Tài Sản Hiện Tại (`KEEP` / `REUSE` / `REFACTOR` / `REBUILD` / `REMOVE`)

Mọi phân loại dưới đây dựa trực tiếp trên kết quả đọc mã nguồn, đồ thị `codebase-memory-mcp` (1.703 nodes / 5.078 edges), `git grep` và kiểm thử thực nghiệm trên Apache `18080` + MySQL `13307`.

## 1. `KEEP` — Giữ nguyên (hoặc chỉ giữ nguyên trạng hiện tại trong working tree)

| Tài sản | Đường dẫn | Bằng chứng & Lý do giữ nguyên |
| --- | --- | --- |
| PaaS Env & DB/SSL Resolver | `config/config.php` (`resolveDbConfig`, `buildDbPdoOptions`, `getConfig`, `isHttpsRequest`) | Hỗ trợ tốt cả local `.env` lẫn `MYSQL_URL`/`DATABASE_URL` + TLS CA; `WP-1` đã gỡ fallback VNPay cứng |
| Upload Security & Path Helpers | `app/helpers.php` (`saveUploadedImage`, `resolveContainedPath`) + `.htaccess` trong `public/uploads/` & `public/assets/uploads/` | Đã kiểm chứng thực tế (`SecurityBoundariesTest` `37/37 PASS`): chặn `.php` RCE và re-encode GD |
| Auth DB Verification & Session Hardening | `app/Controllers/auth_helper.php` (`requireAdmin`, `requireAdminJson`, `requirePostAndCsrf`, `csrfMetaTag`), `FirebaseAuthController.php` | Đã vá `session_regenerate_id(true)`, kiểm tra DB `role='admin' AND status='active'`, xác thực Google OAuth với `kreait/firebase-php` v8.1.0 |
| Healthcheck & Composer Dependencies | `health.php` (4L), `composer.json` + `composer.lock` (`kreait/firebase-php:8.1.0`) | Nhẹ, chuẩn PaaS healthcheck |
| Hạ tầng QA & Test Suite cô lập | `.agents/skills/project-qa/`, `tests/TestHarness.php`, `tests/SecurityBoundariesTest.php`, `tests/CsrfAndXssTest.php` | Chạy hoàn chỉnh trên Apache 2.4 + MySQL 9.1 cô lập không chạm cổng `3306` |

## 2. `REUSE` — Tái sử dụng sau khi kiểm chứng / chỉnh nhẹ

| Tài sản | Đường dẫn | Cần xử lý trước khi tái sử dụng |
| --- | --- | --- |
| Core DB Singleton & Autoloader | `app/Core/Database.php` (292L, fan-in `158` `execute`), `app/Core/Autoloader.php` | Giữ nếu theo Phương án 1/2; bỏ `eval`-style hay static query cache dễ stale nếu nâng cấp |
| Domain Models đọc/CRUD thuần | `CartModel.php` (234L), `CategoryModel.php` (65L), `StatusModel.php` (23L), `OrderModel.php` (58L), `AdminLogModel.php`, `UserLogModel.php` | Tách truy vấn sạch, sửa `CartModel::findCartItem()` & `removeBoughtItems()`, bổ sung `LIMIT` phân trang cho log |
| Address Picker API v2 | `public/assets/js/checkout_address.js` (77L) | Giao tiếp tốt với `provinces.open-api.vn/api/v2` (2 cấp 2025); nên thêm fallback/cache phòng lỗi API ngoài |
| Frontend CSS Tokens & Theme Renderer | `app/Components/frontend/FrontendThemeRenderer.php`, `public/assets/css/*` | Đã vá XSS CSS/banner ở `WP-2`; cần tách CSS thừa (`admin-style.css`), bỏ `?v=time()` và sửa `nextSlide()` |
| Docker / Apache VHost Baseline | `.docker/apache/000-default.conf`, `.docker/entrypoint.sh`, `.docker/php/php.ini`, `docker-compose.yml` | Cần sửa `Dockerfile:1` từ `php:8.2-apache` -> `php:8.3-apache` và chặn `app/Models/` (`Require all denied`) |
| Schema 22 bảng `InnoDB` lõi | `users`, `products`, `product_images`, `categories`, `carts`, `cart_items`, `orders`, `order_items`, `review_products`, `box_chat`, `messages`, `notifications`, `admin_action_logs`, `user_logs`, `product_status_logs`, `remember_tokens`, `password_resets`, `rate_limits`, `admin_theme_*` | Đồng bộ thêm `002` migration (cột `orders`, `user_logs.details`, bảng `notification_reads`, FK thực tế) |

## 3. `REFACTOR` — Cần tái cấu trúc đáng kể

| Tài sản | Đường dẫn | Lý do phải tái cấu trúc |
| --- | --- | --- |
| Các Model "lai" Controller HTTP | `SellModel.php`, `ProductUserModel.php`, `CancelOrder.php`, `ReOrder.php`, `AdminModelAPI.php`, `AdminDashboardAPI.php`, `GetProductDetailAPI.php` | Đặt dưới `app/Models/` nhưng xử lý `$_POST/$_GET` & xuất JSON trực tiếp (`F-13.1`); cần chuyển logic điều phối sang Controller |
| Mega Views & Mega Controllers | `ThemeCustomizationView.php` (1,607L), `DashboardView.php` (1,195L), `manage_products.php` (1,058L), `Product_detail.php` (1,000L), `ThemeController.php` (931L), `Auth.php` (654L) | Quá dài cho bảo trì và vượt ngưỡng ngữ cảnh tốt nhất của AI; cần tách Controller mỏng + View partial |
| Nhóm Catalog, Search & Reviews | `ProductModel.php` (520L), `ExtraController.php` (237L), `FrontendProductController.php` (167L), `user_review_system.js` (408L) | Trùng tên hàm với `AdminController.php`, SQLi `LIMIT $limit`, sai cột `p.condition`, XSS `innerHTML`, badge `"Đã mua"` giả |
| Chat & Helpers trùng lặp | `ChatWidget.php`, `{user,admin}_chat_system.js`, `app/helpers.php`, `Header.php` | Dừng polling khi ẩn tab, sửa `Header.php:60` query `cart` -> `carts`, xóa định nghĩa trùng `formatPrice`/`getConditionText` |
| Quên mật khẩu & Mailer | `app/Models/EmailService.php` (227L) | `sendWithPHPMailer()` đang là `TODO`, chỉ fallback PHP `mail()` |

## 4. `REBUILD` — Phải xây dựng lại từ gốc thiết kế

| Thành phần | Phạm vi hiện tại | Nguyên nhân gốc không thể vá lặt vặt |
| --- | --- | --- |
| Front Controller, Router & Auth Guard | `public/index.php`, `public/admin/index.php`, 30+ file gọi thẳng `app/Controllers/*` & `app/View/*` | 3 cơ chế routing xung đột; không có middleware pipeline tập trung nên mọi file mới dễ lọt lỗ hổng Auth/CSRF |
| Pipeline Thanh toán, Tồn kho & Coupon | `create_payment.php` (370L), `return.php` (216L), `ipn.php` (206L), `CouponModel.php`, bảng `coupons` (**MyISAM**) | `ipn.php:20` fatal missing file; `cart_items.added_price` thay vì giá DB; không có `SELECT ... FOR UPDATE`; 2 nơi tự cập nhật kho/trạng thái tách rời |
| Luồng Hủy đơn & Đặt lại | `OrderController.php`, `CancelOrder.php`, `ReOrder.php`, `order_history.js`, `order_details.js`, `order_details.php` | Lệch route `/modules/order/*`, lệch ENUM `canceled`/`cancelled`, tính giả lập ship/thuế |
| Hệ thống Thông báo & Hàng đợi | `NotificationModel.php` (thủ tục), `NotificationQueueModel.php`, `app/Cron/*`, `notifications.js`, bảng `notification_*` (**MyISAM**) | Mix `InnoDB`/`MyISAM`, broadcast `NULL` không lưu trạng thái đọc từng user, trả error array truthy, XSS JS |

## 5. `REMOVE` — Tài sản chết / không còn giá trị (Đã xác minh `0` caller hoặc lỗi thiết kế)

| Tài sản | Bằng chứng xác nhận (`git grep` / `codebase-memory-mcp`) |
| --- | --- |
| `app/Controllers/payment/CheckoutController.php` (280L) | `HITS=1` (chỉ chính tên class bên trong nó); mọi method đều `private`, không có nơi khởi tạo |
| `app/Core/{Container,LayoutManager,ViewRenderer}.php`, `app/View/layouts/main.php`, `app/View/components/{header,footer}.php` | `0` lần gọi `renderLayout` toàn repo; `Container::get('userModel')` & `get('notificationModel')` crash vì class không tồn tại |
| `app/Core/GlobalChatLoader.php`, `app/Controllers/admin/TrangChuAdminController.php` | `HITS=0` toàn bộ repo `app/`, `public/`, `config/`, `scripts/` |
| `app/Components/mobile-responsive/MobileCSSLoader.php` (189L) | `HITS=4` (toàn bộ 4 dòng nằm bên trong chính file này; `0` caller ngoài) |
| `app/Models/user/UserModel.php` (1L), `app/Models/extra/ExtraModel.php` (0B) | File rỗng / stub rỗng |
| `public/assets/js/auth.js` (71L) | Chứa placeholder `// ... [phần code hiện tại] ...`, gọi endpoint không tồn tại `/app/Controllers/Auth/sync_clerk_session.php`; không được file PHP nào include |
| `public/assets/js/jquery-1.11.3.min.js` | jQuery cổ (2015); chỉ trỏ nhầm trong `query.php` & `refund.php` (thậm chí sai đường dẫn tương đối `../../../assets/...`) |
| `config/openapi.json` (32KB) | Bản sao OpenAPI của `provinces.open-api.vn`, `0` tham chiếu runtime |
| `app/View/product/products_index.php` (38L) | `HITS=1` (chỉ comment đầu chính file), không có trong router |
| Bảng SQL `system_notifications`, `notification_settings` | `HITS=0` câu SQL truy vấn trong toàn bộ PHP controllers/models |
| Đã xử lý xóa/untrack ở `WP-1` (giữ ở working tree) | `public/check_schema.php`, `app/Controllers/admin/TestNotification.php`, `logs/payment_debug.log` (1.340 dòng bị track trong Git) |
