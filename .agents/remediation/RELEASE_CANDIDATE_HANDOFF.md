# Release Candidate Freeze & Final Handoff (`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`)

- **Dự án:** `WebMuaBanDoCu`
- **Trạng thái:** **`RELEASE CANDIDATE FREEZE`** (dừng toàn bộ refactor & phát triển tính năng)
- **Checkpoint hiện tại:** **`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`**
- **Phán quyết hiện tại:** **Staging: `GO`** | **Public Production: `NO-GO`** (bị chặn duy nhất bởi **`F-20.1` / `EXT-01`** và kiểm thử tích hợp thật bên ngoài)
- **Ledger (`findings.jsonl`):** `83` bản ghi (`20` parent `F-01`..`F-20`) -> `41` `verified`, `41` `verified_staging`, `1` `blocked_external` (`F-20.1`).

---

## 1. Snapshot Git & Bảo toàn Kết quả `WP-1` đến `WP-13`

- **Nhánh:** `main...origin/main` (commit gốc `c0f06de`)
- **Trạng thái index & working tree:**
  - `1` file staged có chủ đích: `D  logs/payment_debug.log` (gỡ theo dõi log runtime khỏi Git index từ `WP-1`; bản cục bộ trên đĩa được bỏ qua bởi `.gitignore`).
  - Toàn bộ thay đổi kiến trúc, bảo mật, transactional checkout/VNPay, migration `002` + `003`, UI/SEO, Docker/Staging Compose, CI Ubuntu `24.04`, và `10` bộ kiểm thử (`433/433` assertions) từ `WP-1`..`WP-13` và `RC-staging-validation` được giữ nguyên vẹn.
  - Đã xóa tệp rác `public/assets/uploads/avatars/avatar_5_1796628094.php` và làm sạch chữ ký VNPay lịch sử dạng text thô khỏi `tests/SecurityBoundariesTest.php` + `.agents/skills/project-qa/scripts/run-qa.ps1` (chuyển sang so khớp SHA-256).

---

## 2. Kiểm toán Pre-Commit (Secret, PII, Database Dump, Log, Artifacts, `.gitignore`)

| Hạng mục | Kết quả kiểm chứng | Kết luận |
| --- | --- | --- |
| **Database dump (`data/muabandocu.sql`)** | Quét toàn bộ email trong dump chỉ còn `admin@example.test`, `buyer@example.test`, `seller@example.test` (`0` `@gmail.com`/PII thật); `0` token phiên/reset/OAuth thật. | **An toàn để commit** |
| **Hardcoded secrets (`HEAD` / working tree)** | `0` private key PEM (`PRIVATE KEY`), `0` `PHPSESSID`, `0` chuỗi VNPay `TMN_CODE`/`HASH_SECRET` thô trong code, test, script hoặc tài liệu `.agents/`. Chỉ có `AIza...` ở `login.php:482` và `register.php:509` (Firebase Web `apiKey` công khai phía trình duyệt). | **An toàn ở `HEAD`** *(lịch sử commit cũ vẫn cần thu hồi theo `EXT-01`)* |
| **Log & Runtime artifacts** | `logs/payment_debug.log` đã gỡ khỏi index và bị `.gitignore` bỏ qua (`/logs/*.log`, `*.log`); `.agents/remediation/.runtime/` bị `.gitignore` bỏ qua. | **An toàn** |
| **Upload directories & `.htaccess`** | `.gitignore` bỏ qua `/public/uploads/*` và `/public/assets/uploads/*`, nhưng giữ tracking cho `!/public/uploads/.gitkeep`, `!/public/uploads/.htaccess`, `!/public/assets/uploads/.htaccess` để chặn RCE khi deploy. | **An toàn** |
| **`.dockerignore`** | Loại bỏ `.git`, `.agents`, `tests`, `logs`, `.env*`, `config/firebase_admin_sdk.json`, `public/uploads/*`, `public/assets/uploads/*` khỏi Docker build context (kiểm chứng `agents_absent=1`, `tests_absent=1`, `git_absent=1` trên container Staging). | **An toàn** |

---

## 3. Kế hoạch Commit theo 7 Nhóm Hợp lý (Chủ dự án tự rà soát & thực thi)

> [!IMPORTANT]
> **Không tự động commit/push trong quá trình freeze.** Trước khi chạy các lệnh dưới đây, nếu chưa sẵn sàng công khai lịch sử trước khi xoay vòng secret (`EXT-01`), hãy hoàn tất Bước A–E trong [EXT-01-OWNER-RUNBOOK.md](EXT-01-OWNER-RUNBOOK.md) trước khi `git push`.

### Nhóm 1 — Core Front Controller, Router, PolicyMiddleware & Cleanup
`git commit -m "refactor(core): enforce public DocumentRoot, Router, and PolicyMiddleware boundaries"`

```powershell
# Đưa index về trạng thái rỗng an toàn nếu cần tách commit tuần tự (không đụng working tree)
git reset
git rm --cached logs/payment_debug.log

git add -- .env.example .gitignore config/bootstrap.php config/config.php config/openapi.json `
  app/Core/Autoloader.php app/Core/Container.php app/Core/PolicyMiddleware.php app/Core/Router.php app/Core/ViewHelper.php `
  app/helpers.php health.php public/.htaccess public/health.php public/index.php public/admin/index.php public/check_schema.php `
  app/Components/mobile-responsive/MobileCSSLoader.php `
  app/Controllers/admin/TestNotification.php app/Controllers/admin/TrangChuAdminController.php app/Controllers/payment/CheckoutController.php `
  app/Models/admin/AdminDashboardAPI.php app/Models/admin/AdminModelAPI.php app/Models/admin/GetProductDetailAPI.php `
  app/Models/extra/ExtraModel.php app/Models/order/CancelOrder.php app/Models/order/ReOrder.php `
  app/Models/product/ProductUserModel.php app/Models/sell/SellModel.php `
  app/View/product/products_index.php public/assets/js/auth.js public/assets/js/jquery-1.11.3.min.js
git commit -m "refactor(core): enforce public DocumentRoot, Router, and PolicyMiddleware boundaries"
```

### Nhóm 2 — Bảo mật Auth, Firebase Linking, CSRF, XSS & Upload RCE Guard
`git commit -m "fix(security): harden auth, Firebase linking, CSRF, XSS, and upload RCE guards"`

```powershell
git add -- app/Controllers/auth_helper.php app/Controllers/user/FirebaseAuthController.php app/Controllers/user/PasswordResetController.php `
  app/Controllers/user/ProfileUserController.php app/Controllers/user/UserController.php app/Services/FirebaseAuthService.php `
  app/Models/user/Auth.php app/Models/user/UserModel.php `
  app/Controllers/admin/AdminProductApiController.php app/Controllers/admin/AdminController.php app/Controllers/admin/DashboardController.php `
  app/Controllers/admin/NotificationController.php app/Controllers/admin/NotificationTemplateController.php `
  app/Controllers/admin/QuanLyTaiKhoanController.php app/Controllers/admin/ThemeController.php `
  app/Controllers/message/DeleteMessageController.php app/Controllers/message/GetMessagesController.php `
  app/Controllers/message/SendMessageController.php app/Controllers/message/UpdateMessageController.php `
  app/Controllers/review/LoadReviewsController.php app/Controllers/review/SendReviewController.php `
  app/View/user/ChatView.php app/View/user/ProfileUserView.php app/View/user/forgot_password.php app/View/user/login.php `
  app/View/user/login_admin.php app/View/user/logout.php app/View/user/register.php app/View/user/reset_password.php `
  app/View/admin/DashboardView.php app/View/admin/PaymentsView.php app/View/admin/layouts/AdminHeader.php `
  app/View/admin/manage_products.php app/View/admin/notifications.php app/View/admin/products.php `
  public/uploads/.htaccess public/assets/uploads/.htaccess `
  public/assets/js/admin_Product.js public/assets/js/admin_chat_system.js public/assets/js/admin_product_modal.js `
  public/assets/js/admin_products_manage.js public/assets/js/user_chat_system.js public/assets/js/user_review_system.js
git commit -m "fix(security): harden auth, Firebase linking, CSRF, XSS, and upload RCE guards"
```

### Nhóm 3 — Giao dịch Đơn hàng, Tồn kho, VNPay IPN, Cron & Migrations (`002`, `003`)
`git commit -m "fix(commerce): add transactional checkout, VNPay reservations, and InnoDB migrations"`

```powershell
git add -- data/muabandocu.sql data/migrations/002_production_remediation.sql data/migrations/003_release_blocker_remediation.sql `
  app/Services/CheckoutOrderService.php app/Services/NotificationService.php app/Services/OrderLifecycleService.php app/Services/PaymentConfirmationService.php `
  app/Controllers/Api/ApiRouter.php app/Controllers/NotificationController.php app/Controllers/admin/CouponController.php `
  app/Controllers/cart/CartController.php app/Controllers/cart/CartCountAPI.php app/Controllers/extra/ExtraController.php `
  app/Controllers/extra/NotificationAPI.php app/Controllers/extra/SearchAPI.php app/Controllers/order/OrderController.php `
  app/Controllers/payment/create_payment.php app/Controllers/payment/ipn.php app/Controllers/payment/query.php `
  app/Controllers/payment/refund.php app/Controllers/payment/return.php `
  app/Controllers/product/FrontendProductController.php app/Controllers/product/ProductController.php app/Controllers/product/ProductUserController.php `
  app/Controllers/sell/SellController.php app/Cron/check_abandoned_carts_cron.php app/Cron/expire_orders_cron.php app/Cron/send_notifications_cron.php `
  app/Models/admin/NotificationModel.php app/Models/admin/ThemeModel.php app/Models/cart/CartModel.php app/Models/extra/Search.php app/Models/product/ProductModel.php
git commit -m "fix(commerce): add transactional checkout, VNPay reservations, and InnoDB migrations"
```

### Nhóm 4 — Storefront UI/UX, Accessibility, Mobile Layout, SEO & Dependencies
`git commit -m "fix(ui-seo): improve storefront accessibility, contrast, mobile layout, SEO, and dependencies"`

```powershell
git add -- composer.json composer.lock public/robots.php public/sitemap.php `
  app/Components/ChatWidget.php app/Components/admin/AdminThemeRenderer.php app/Components/footer/Footer.php `
  app/Components/frontend/FrontendThemeRenderer.php app/Components/header/Header.php app/Components/header/HeaderFull.php app/Components/header/HeaderSimple.php `
  app/View/Home.php app/View/layouts/main.php app/View/cart/index.php app/View/checkout/index.php `
  app/View/extra/notifications.php app/View/extra/search.php app/View/order/order_details.php app/View/order/order_history.php `
  app/View/product/Product.php app/View/product/Product_detail.php app/View/product/category.php app/View/product/products.php app/View/product/sell.php app/View/product/shop.php `
  public/assets/css/auth.css public/assets/css/chat_widget_modern.css public/assets/css/checkout.css public/assets/css/footer.css `
  public/assets/css/header-simple.css public/assets/css/home-improvements.css public/assets/css/index.css public/assets/css/mobile-product-pages.css `
  public/assets/css/mobile-responsive-enhanced.css public/assets/css/notifications.css public/assets/css/product_detail.css `
  public/assets/css/profile-promax.css public/assets/css/profile_user.css public/assets/css/recent-orders-enhanced.css `
  public/assets/js/cart-count-realtime.js public/assets/js/checkout.js public/assets/js/checkout_address.js public/assets/js/main.js `
  public/assets/js/my_products.js public/assets/js/notifications.js public/assets/js/order_details.js public/assets/js/order_history.js public/assets/js/sell.js
git commit -m "fix(ui-seo): improve storefront accessibility, contrast, mobile layout, SEO, and dependencies"
```

### Nhóm 5 — Docker PHP 8.3 Runtime, Isolated Staging Compose & GitHub Actions CI
`git commit -m "ci(deploy): align PHP 8.3 Docker runtime, isolated staging compose, and Ubuntu CI"`

```powershell
git add -- Dockerfile .docker/apache/000-default.conf .docker/entrypoint.sh .dockerignore docker-compose.yml docker-compose.staging.yml .github/workflows/ci.yml
git commit -m "ci(deploy): align PHP 8.3 Docker runtime, isolated staging compose, and Ubuntu CI"
```

### Nhóm 6 — Bộ Kiểm thử Tự động (`tests/`, 10 Suites)
`git commit -m "test(qa): add 10-suite integration, security, invariant, and deployment verification harness"`

```powershell
git add -- tests/
git commit -m "test(qa): add 10-suite integration, security, invariant, and deployment verification harness"
```

### Nhóm 7 — Tài liệu Vận hành, Kiến trúc, Kỹ năng QA & Ledger
*(Nếu muốn giữ `.agents/` nội bộ không đưa lên remote công khai, chỉ commit `README.md` và bỏ qua `.agents/` hoặc chuyển `.agents/` vào `.gitignore`.)*

```powershell
git add -- README.md .agents/
git commit -m "docs(release): update README, operational handoff runbooks, skills, and release ledger"
```

---

## 4. Tách riêng 5 Điều kiện Phát hành Chưa Hoàn thành

| # | Điều kiện | Trạng thái hiện tại | Thao tác bắt buộc trước Public Go-Live |
| --- | --- | --- | --- |
| **1** | **`EXT-01` (`F-20.1`)** | `blocked_external` | Chủ dự án thu hồi/xoay vòng toàn bộ secret thật từng lộ trong lịch sử Git (Firebase Service Account private key, VNPay `TMN_CODE`/`HASH_SECRET`, SMTP App Password, MySQL production password, `CRON_SECRET_KEY`), giới hạn HTTP referrer + API cho Firebase Web `apiKey` (`AIza...`), rồi mới mở khóa `F-20.1` trong `findings.jsonl`. |
| **2** | **GitHub Actions Hosted CI** | Đã xác minh trên container cục bộ `ubuntu:24.04` + `mysql:8.4`; chưa chạy trên runner GitHub thật (`0` remote runs) | Chủ dự án commit và `git push` nhánh `main` (hoặc tạo PR) để kích hoạt `.github/workflows/ci.yml` trên hạ tầng GitHub Actions thật và xác nhận status check xanh. |
| **3** | **VNPay Sandbox Thực tế** | Đã kiểm chứng logic ký/xác thực IPN nội bộ (`24/24` invariants); chưa giao dịch với `sandbox.vnpayment.vn` bên ngoài | Trên Staging có HTTPS/domain hoặc tunnel hợp lệ, cấu hình `VNPAY_TMN_CODE` + `VNPAY_HASH_SECRET` mới, thực hiện thanh toán thử qua `sandbox.vnpayment.vn`, xác minh Return URL + IPN thực tế và test `query.php` / `refund.php`. |
| **4** | **Firebase & SMTP Thực tế** | `FirebaseAuthService` và `EmailService` đã kiểm thử ở mức code/unit với stub/mock; chưa kết nối Firebase/SMTP thật ở Staging | Nạp `FIREBASE_CREDENTIALS` (hoặc `FIREBASE_SERVICE_ACCOUNT_JSON`) mới và `SMTP_*` mới; thử nghiệm thực tế đăng nhập Google (`/api/auth/firebase`), quên mật khẩu gửi email (`/forgot-password` -> `/reset-password`) và worker gửi thông báo. |
| **5** | **Cấu hình Production & Vận hành** | Mới kiểm chứng Docker Staging cô lập dữ liệu mẫu (`wmb_staging`) | Thiết lập `.env` production (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `TRUSTED_HOSTS`, `DB_SSL`), HTTPS reverse proxy, mount volume bền vững kèm `.htaccess`, cấu hình 3 cron CLI, backup định kỳ và giám sát `/health.php`. |

---

## 5. Ghi nhận & Phân loại 2 Vấn đề Nhỏ từ Docker Staging (Không Refactor)

| Quan sát từ Staging E2E | Phân loại | Mức độ | Tác động Release | Ghi chú xử lý sau freeze |
| --- | --- | --- | --- | --- |
| **1. Ảnh sản phẩm mẫu trả `404` (`/public/uploads/products/6868a9dadcb2e_nike.jpg`)** | **Seed Data Hygiene** | **Low** | **Non-Blocking** | Dữ liệu demo trong `data/muabandocu.sql` tham chiếu tên tệp ảnh minh họa lịch sử vốn bị gitignore (`/public/uploads/*`) nên vắng mặt trong volume Staging sạch. Ảnh upload thật từ `/sell` và `/profile` qua `saveUploadedImage()` phục vụ `HTTP 200` và tồn tại bền vững qua restart container. Có thể bổ sung ảnh seed hoặc làm sạch dữ liệu mẫu trước khi public. |
| **2. Redirect `403` sau khi đăng nhập tài khoản `role='user'` kế thừa `?redirect=/admin/`** | **UX Edge Case** *(Auth guard hoạt động đúng thiết kế)* | **Low** | **Non-Blocking** | Trong phiên E2E trước đó, trình duyệt thử vào `/admin` khi chưa đăng nhập -> bị redirect về `/login?redirect=/admin/`; khi đăng nhập tiếp bằng tài khoản khách hàng (`seller`), luồng local redirect đưa về `/admin/` và bị `PolicyMiddleware` từ chối đúng chuẩn với `HTTP 403`. Bảo mật hoàn toàn nguyên vẹn; chỉ là cải tiến UX tùy chọn sau freeze (bỏ qua redirect tới `/admin*` khi user không phải admin). |

---

## 6. Cẩm nang Khởi chạy, Deploy, Migration, Backup, Rollback & QA cho Developer / Agent Tiếp quản

### 6.1 Khởi chạy Local Dev & Docker Staging

- **Local Docker Dev (`docker-compose.yml`):**
  ```powershell
  Copy-Item .env.example .env
  # Điền DB_PASS, CRON_SECRET_KEY, VNPAY_* trong .env
  docker compose up -d --build
  # App: http://localhost:8080/ | Health: http://localhost:8080/health.php | MySQL: 127.0.0.1:3308 | phpMyAdmin: http://localhost:8081/
  ```
- **Isolated Docker Staging (`docker-compose.staging.yml` — cô lập volume & cổng `28080`/`23307`, không chạm cổng `3306`):**
  ```powershell
  # Nếu gặp lỗi BuildKit preface trên Windows/Kiri Engine, tắt BuildKit trước khi build:
  # $env:DOCKER_BUILDKIT = '0'; $env:COMPOSE_DOCKER_CLI_BUILD = '0'
  docker compose -p wmb_staging -f docker-compose.staging.yml up -d --build --wait
  curl.exe -fsS http://127.0.0.1:28080/health.php
  # Dọn sạch khi xong:
  docker compose -p wmb_staging -f docker-compose.staging.yml down -v
  ```

### 6.2 Quy trình Deploy Production

1. Chuẩn bị `.env` / Secret Manager trên máy chủ đích theo `.env.example` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>/`, `TRUSTED_HOSTS=<domain>`, toàn bộ secret đã xoay vòng theo `EXT-01`).
2. Cấu hình web server trỏ `DocumentRoot` trực tiếp vào **`/var/www/html/public`** (khớp `.docker/apache/000-default.conf`), bật `mod_rewrite`, `mod_headers`, `AllowOverride All`, TLS HTTPS, và `expose_php = Off` / `display_errors = Off`.
3. Cài dependency production: `composer install --no-dev --no-interaction --optimize-autoloader`.
4. Tạo & phân quyền ghi `www-data:www-data` cho các thư mục runtime (`public/uploads/products`, `public/uploads/sell`, `public/assets/uploads/{avatars,banners,events,sell}`, `logs`) và đảm bảo hai tệp `.htaccess` bảo vệ trong `public/uploads/.htaccess` và `public/assets/uploads/.htaccess` vẫn hiện diện.
5. Thiết lập **3 Cron Job bắt buộc** (ưu tiên chạy CLI thay vì HTTP):
   ```cron
   */5 * * * * php /var/www/html/app/Cron/expire_orders_cron.php >> /var/www/html/logs/cron_expire.log 2>&1
   */2 * * * * php /var/www/html/app/Cron/send_notifications_cron.php >> /var/www/html/logs/cron_notify.log 2>&1
   0 * * * * php /var/www/html/app/Cron/check_abandoned_carts_cron.php >> /var/www/html/logs/cron_cart.log 2>&1
   ```
6. Hậu kiểm ngay sau deploy: `GET /health.php` phải trả `HTTP 200 {"status":"ok","db":"ok"}`; kiểm tra `/`, `/products`, `/login`, `/admin` (ẩn danh redirect về login), `/app/Models/product/ProductModel.php` (`403`), `/robots.txt`, `/sitemap.xml`.

### 6.3 Quy trình Database Migration (`002` & `003` — Idempotent)

- **Cài đặt mới từ đầu (Fresh DB):** import lần lượt theo đúng thứ tự:
  1. `data/muabandocu.sql`
  2. `data/migrations/002_production_remediation.sql`
  3. `data/migrations/003_release_blocker_remediation.sql`
- **Nâng cấp DB đang vận hành (Legacy Upgrade):**
  1. **Sao lưu đầy đủ DB trước khi chạy DDL** (xem Mục 6.4).
  2. Chạy `002_production_remediation.sql` rồi `003_release_blocker_remediation.sql` bằng tài khoản DB có quyền DDL (`ALTER`, `CREATE INDEX`, `UPDATE`).
  3. Hai file migration đã được kiểm chứng tính idempotent (chạy lặp Pass 2 và phục hồi sau ngắt giữa chừng trên MySQL `8.4` và `9.1`).
  4. Xác minh hậu migration:
     - Số bảng khác `InnoDB` = `0` (`SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE <> 'InnoDB'`).
     - Tổng bảng `InnoDB` = `28`; tồn tại `users.firebase_uid` và các cột/ENUM mới trên `orders` (`inventory_state`, `coupon_consumed`, `reservation_expires_at`, `expired`, `reconciliation_required`).

### 6.4 Quy trình Backup & Kiểm tra Khôi phục

- **Backup Database (nên chạy trước mỗi đợt deploy/migration và định kỳ hằng ngày):**
  ```bash
  mysqldump --single-transaction --routines --triggers --events --default-character-set=utf8mb4 \
    -h "$DB_HOST" -P "$DB_PORT" -u "$DB_MIGRATE_USER" -p "$DB_NAME" \
    | gzip > "backup_${DB_NAME}_$(date +%Y%m%d_%H%M%S).sql.gz"
  ```
- **Backup Upload Volumes (ảnh sản phẩm, tin đăng, avatar, banner, sự kiện):**
  ```bash
  tar -czf "backup_uploads_$(date +%Y%m%d_%H%M%S).tar.gz" public/uploads public/assets/uploads
  ```
- **Kiểm tra khả năng khôi phục:** Định kỳ nạp thử file `.sql.gz` vào DB staging cô lập và xác nhận số lượng bảng + `/health.php` `200`.

### 6.5 Quy trình Rollback

- **Trường hợp 1 — Lỗi mã ứng dụng / container (DB không hỏng dữ liệu):**
  - Vì migration `002` và `003` mang tính bổ sung (`InnoDB`, cột mới mặc định/nullable, chỉ mục mới), mã cũ tương thích schema hoặc container release trước có thể triển khai lại ngay:
    1. Chuyển tag Docker image hoặc `git checkout <previous-release-tag>` về bản trước.
    2. Chạy `composer install --no-dev --no-interaction` (nếu deploy trực tiếp không qua image).
    3. Khởi động lại Apache/container và kiểm tra `GET /health.php` trả `HTTP 200 {"status":"ok","db":"ok"}`.
- **Trường hợp 2 — Cần hoàn tác cả dữ liệu DB (sự cố cutover):**
  1. Bật trang bảo trì / dừng container `app` và tạm tắt 3 cron job.
  2. Khôi phục DB từ bản dump trước nâng cấp: `gunzip -c backup_<ts>.sql.gz | mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_MIGRATE_USER" -p "$DB_NAME"`.
  3. Khôi phục thư mục `public/uploads` & `public/assets/uploads` nếu có thay đổi file.
  4. Triển khai lại container/code bản cũ, kiểm tra `/health.php` + smoke test luồng mua hàng rồi bật lại cron.

### 6.6 Quy trình Chạy QA Tự động (Windows Local QA & Linux CI)

- **Chạy trọn bộ QA cô lập trên Windows (`127.0.0.1:18080` + `127.0.0.1:13307`, tự dọn dẹp trong `finally`, tuyệt đối không chạm cổng `3306`):**
  ```powershell
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget Staging
  ```
- **Kiểm tra idempotent migration (`MutationCheck`) và 4 cổng Ledger:**
  ```powershell
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode MutationCheck -LedgerTarget Staging
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target Schema
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target LocalQA
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target Staging
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target PublicProd -StrictRelease
  ```
- **Chạy trên Linux/Docker CI đang chạy sẵn Apache + MySQL (`tests/run_all.php`):**
  `QA_BASE_URL=http://127.0.0.1:18080 php tests/run_all.php`
