# Bằng chứng xác minh WP-6 (Pha 5 — Hiệu năng, A11y, Modern Web Guidance & SEO)

## Phạm vi xử lý
- **F-15.1 (`assetUrl` thay `?v=time()`):** Bổ sung `assetUrl()` dùng `filemtime()` trong `app/helpers.php` và cập nhật thẻ `<link>`/`<script>` tại `Home.php`, `products.php`, `Product_detail.php`, `ProfileUserView.php`, `admin/products.php`, `admin/manage_products.php`.
- **F-15.2 (Dọn dẹp CSS/JS thừa):** Gỡ `admin-style.css` khỏi `Home.php` & `products.php`; gỡ nạp trùng Font Awesome `6.0.0` tại `order_details.php` & `order_history.php`.
- **F-15.3 (Polling nhận thức visibility & chống chồng request):** Bổ sung kiểm tra `document.hidden || document.visibilityState !== 'visible'`, in-flight lock và listener `visibilitychange` vào `cart-count-realtime.js`, `user_chat_system.js`, `admin_chat_system.js`.
- **F-16.1 (Viewport & Accessibility):** Xóa `user-scalable=no` / `maximum-scale=1.0` khỏi `AdminHeader.php` và `order_details.php`; bổ sung `aria-label` tiếng Việt cho các nút biểu tượng trong `HeaderFull.php`, `HeaderSimple.php`, `ChatWidget.php`, `Home.php`, `cart/index.php`, `Product_detail.php`.
- **F-16.2 (`modern-web-guidance` legacy-scan):**
  - Baseline: `npx.cmd -y modern-web-guidance@latest legacy-scan public app --json` ghi nhận **22 findings** trên 75 tệp (`customize-scrollbar-color-and-thickness`: 14, `js/replace-children-innerhtml`: 4, `dynamic-sibling-animations`: 2, `dark-mode`: 1, `dialog`: 1).
  - Khắc phục: thêm `scrollbar-width`/`scrollbar-color` kèm `@supports not (scrollbar-color: auto)`, `replaceChildren()`, `color-scheme: light dark`, `<dialog closedby="any">` trong `admin_Product.js`, và `calc(sibling-index() * ...)` kèm `@supports not (...)`.
  - Sau sửa: chạy lại `legacy-scan public app --json` cho kết quả **0 findings** trên 76 tệp (`22 -> 0`).
- **F-18.1 (SEO, Structured Data & `slugifyVietnamese`):** Bổ sung `slugifyVietnamese()` vào `app/helpers.php`, tạo `public/robots.txt` & `public/sitemap.php` (`/sitemap.xml`), gỡ `noindex, nofollow` ở `Product_detail.php` cho sản phẩm active, bổ sung `<link rel="canonical">`, OpenGraph tags và JSON-LD `Schema.org/Product`.

## Kết quả xác minh thực tế (`task-1555`)
- `PHP_LINT_OK files=147`, `JS_CHECK_OK files=24`, `SMOKE_OK http=200 tables=28`.
- `tests/run_all.php`: `RUN_ALL_PASSED suites=6/6` (bao gồm `ProductionQualityTest`: `24/24 passed, 0 failed`; tổng `202/202` assertions).
- `QA_PASSED mode=Full`, `ENV_STOPPED clean=True`.
