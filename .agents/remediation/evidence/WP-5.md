# Bằng chứng xác minh WP-5 (Pha 4 — ranh giới MVC, dọn dẹp mã chết, Docker PHP 8.3 & CI)

## Phạm vi xử lý
- **F-13.1 (Chuyển 7 HTTP endpoint khỏi `app/Models/` sang `app/Controllers/` & `Router.php`):**
  - Thêm `handleCreateProduct()` vào `app/Controllers/sell/SellController.php`, `handleProductUserApi()` vào `app/Controllers/product/ProductUserController.php`, `AdminProductApiController::{handleModerate, handleDetail}` tại `app/Controllers/admin/AdminProductApiController.php`, và `action=metrics` vào `app/Controllers/admin/DashboardController.php`.
  - Đăng ký route chuẩn `/api/sell/create`, `/api/my-products`, `/api/admin/products/moderate`, `/api/admin/products/detail`, `/api/admin/dashboard-metrics` trong `app/Core/Router.php`, xóa 7 alias `/app/Models/*`, và chặn `^app/Models(/|$)` với HTTP `403` tại cả `public/.htaccess` lẫn `Router::dispatch()`.
  - Cập nhật toàn bộ caller HTML/JS (`app/View/product/sell.php`, `public/assets/js/sell.js`, `public/assets/js/my_products.js`, `public/assets/js/admin_product_modal.js`, `public/assets/js/admin_products_manage.js`, `public/assets/js/admin_Product.js`, `app/View/admin/manage_products.php`, `app/View/admin/products.php`) để gọi route controller kèm `POST + CSRF` cho thao tác ghi/xóa/duyệt; xóa 7 tệp HTTP cũ trong `app/Models/` và gỡ mapping hỏng trong `app/Core/Autoloader.php`, `app/Core/Container.php`.
- **F-19.1 (Hợp nhất formatting helpers):**
  - Hợp nhất `formatPrice`, `getConditionText`, `getStatusText`, `getStatusBadge` về nguồn chuẩn duy nhất trong `app/helpers.php` và ủy quyền từ `app/Core/ViewHelper.php`; xóa bản trùng lặp tại `ExtraController.php`, `FrontendProductController.php`, `products.php`, `shop.php`.
- **F-14.1 (Loại bỏ debug/AI artifact & tệp chết):**
  - Xóa ghi `debug_log.txt` trong `app/View/checkout/index.php`, xóa `#clerk-auth-container` trong `app/View/Home.php`, gỡ thẻ script `jquery-1.11.3.min.js` không dùng trong `app/Controllers/payment/query.php` và `refund.php`.
  - Đối chiếu `codebase-memory-mcp` (`check_index_coverage`) + `git grep` và xóa các tệp 0 caller (`CheckoutController.php`, `MobileCSSLoader.php`, `TrangChuAdminController.php`, `ExtraModel.php`, `auth.js`, `openapi.json`, `products_index.php`, `jquery-1.11.3.min.js`).
- **F-17.1 & F-17.2 (Docker PHP 8.3, Test Runner & CI):**
  - Cập nhật `Dockerfile` từ `php:8.2-apache` lên `php:8.3-apache`.
  - Tạo `tests/run_all.php` và `.github/workflows/ci.yml` chạy PHP 8.3, MySQL 8.4, lint PHP/JS, import schema + migration `002_production_remediation.sql`, và toàn bộ suite kiểm thử tích hợp.

## Kết quả xác minh thực tế (`task-1430`)
- Lệnh cách ly: `start-env.ps1 -ResetDb` (MySQL `127.0.0.1:13307`, Apache `127.0.0.1:18080`, PHP `8.3.14`) -> `run-qa.ps1 -Mode Full` -> `stop-env.ps1`.
- Bộ test tự động (`tests/run_all.php`):
  - `SecurityBoundariesTest`: `37/37 passed, 0 failed`
  - `CsrfAndXssTest`: `22/22 passed, 0 failed`
  - `ArchitectureBoundariesTest`: `56/56 passed, 0 failed` (bao gồm `GET`/`POST` 7 đường dẫn `/app/Models/*` trả `403`, Auth/Admin/CSRF & luồng CRUD/duyệt qua `/api/sell/create`, `/api/my-products`, `/api/admin/products/*`, `/api/admin/dashboard-metrics`)
  - `PaymentAndInventoryTest`: `30/30 passed, 0 failed`
  - `FunctionalFlowsTest`: `33/33 passed, 0 failed`
  - Tổng hợp: `RUN_ALL_PASSED suites=5/5` (`178/178` assertions đạt).
- Kết quả QA tổng thể: `QA_PASSED mode=Full`, `ENV_STOPPED clean=True`.
