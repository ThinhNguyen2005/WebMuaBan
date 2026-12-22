# WebMuaBan — Đồ gia dụng và phong cách sống xanh (PHP 8.3 / MySQL 8.4)

WebMuaBan là cửa hàng thương hiệu duy nhất về đồ gia dụng và phong cách sống xanh. Ứng dụng thương mại điện tử xây dựng theo kiến trúc **Modular Monolith** trên **PHP 8.3**, **MySQL 8.4 / 9.1 (`InnoDB`)**, **Apache 2.4 (`DocumentRoot = public/`)** và **Bootstrap 5.3**. Hệ thống tích hợp thanh toán **VNPay Gateway (HMAC-SHA512 + IPN idempotent)**, đăng nhập Google qua **Firebase Authentication (`kreait/firebase-php ^8.0`)**, hệ thống giữ chỗ tồn kho có thời hạn, và bộ kiểm thử tự động **`10` suites (`433` assertions)** chạy trên GitHub Actions (`ubuntu-24.04`).

> [!IMPORTANT]
> **Trạng thái phát hành hiện tại:** `Staging: GO` | `Public Production: NO-GO` (chờ cấu hình hạ tầng production thật và nghiệm thu các mục bên ngoài mã nguồn tại [.agents/remediation/EXT-01-OWNER-RUNBOOK.md](.agents/remediation/EXT-01-OWNER-RUNBOOK.md)). Xem hướng dẫn bàn giao & vận hành chi tiết tại [.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md](.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md).

---

## 1. Kiến trúc & Bảo mật Cốt lõi

- **Cô lập Webroot (`DocumentRoot = public/`):** Chỉ thư mục `public/` được phép truy cập qua HTTP. Toàn bộ `app/`, `config/`, `data/`, `tests/`, `vendor/` và tệp nhạy cảm (`.env`, `composer.*`, `firebase_admin_sdk.json`, `*.sql`, `*.log`) đều bị chặn ở tầng Apache & Front Controller.
- **Định tuyến & Chính sách Truy cập Tập trung (`Router` + `PolicyMiddleware`):**
  - `POLICY_PUBLIC`: Trang chủ, danh mục, tìm kiếm, chi tiết sản phẩm, SEO (`robots.txt`, `sitemap.xml`).
  - `POLICY_AUTH_USER` / `POLICY_AUTH_USER_CSRF`: Giỏ hàng, thanh toán, đơn hàng, hồ sơ, chat, đánh giá, thông báo.
  - `POLICY_ADMIN_VIEW` / `POLICY_ADMIN_CSRF`: Quản trị viên được xác minh trực tiếp từ CSDL (`role = 'admin' AND status = 'active'`) trên từng request; hạ quyền có hiệu lực tức thì.
  - `POLICY_WEBHOOK_VNPAY`: Xác thực chữ ký `HMAC-SHA512` độc lập cho IPN callback (`/webhooks/vnpay/ipn`), tách biệt khỏi session/CSRF trình duyệt.
  - `POLICY_CRON_SECRET`: Bảo vệ tác vụ nền bằng `CRON_SECRET_KEY` (hoặc chạy trực tiếp qua PHP CLI).
- **Toàn vẹn Giao dịch, Tồn kho & Mã giảm giá (`app/Services/`):**
  - `CheckoutOrderService`, `PaymentConfirmationService`, `OrderLifecycleService` sử dụng transaction `InnoDB` kèm khóa dòng `SELECT ... FOR UPDATE`.
  - Giá bán và tổng tiền luôn tính lại từ CSDL phía server; tồn kho không bao giờ âm, hủy đơn không hoàn kho kép, callback IPN trùng lặp xử lý idempotent (`RspCode = 02`), đơn VNPay treo quá hạn được cron tự động thu hồi giữ chỗ.
- **An toàn Tải tệp & Phiên đăng nhập:**
  - Ảnh tải lên được kiểm tra MIME thực tế, re-encode qua thư viện `GD` với tên file ngẫu nhiên và chặn thực thi script bằng `.htaccess` tại `public/uploads/` và `public/assets/uploads/`.
  - Chống Session Fixation (`session_regenerate_id(true)`), chống Open Redirect, chống Host Header Poisoning trên `robots.txt` / `sitemap.xml`, và khóa giới hạn tần suất (`rate_limits`) trên các luồng nhạy cảm.
  - Log user/admin lấy IP từ `REMOTE_ADDR` theo mặc định. Chỉ khi hạ tầng đặt `TRUSTED_PROXY_IPS` thành danh sách IP chính xác, phân tách bằng dấu phẩy, mới đọc `X-Forwarded-For`; mọi hop phải là IPv4/IPv6 hợp lệ và chỉ các proxy trong allowlist được bỏ qua khi duyệt từ phải sang trái. Không dùng wildcard hoặc cấu hình IP proxy nếu chưa xác minh proxy thực tế.

---

## 2. Cấu trúc Thư mục

```text
WebMuaBan/
├── public/                        # Apache DocumentRoot duy nhất mở ra HTTP
│   ├── index.php                  # Front Controller -> app/Core/Router.php
│   ├── admin/index.php            # Admin Front Controller (DB-verified admin guard)
│   ├── health.php                 # Endpoint kiểm tra sức khỏe JSON (200 ok / 503 degraded)
│   ├── robots.php, sitemap.php    # Endpoint SEO dùng canonical APP_URL
│   ├── uploads/.htaccess          # Chặn thực thi PHP/script trong thư mục upload
│   └── assets/                    # CSS, JS, images, uploads/.htaccess
├── app/
│   ├── Core/                      # Router, PolicyMiddleware, Autoloader, Container, Database, ViewHelper
│   ├── Services/                  # CheckoutOrder, PaymentConfirmation, OrderLifecycle, Notification, FirebaseAuth, AbandonedCart
│   ├── Controllers/               # Controllers xử lý HTTP & JSON API (admin, cart, extra, message, order, payment, product, review, sell, user)
│   ├── Models/                    # Tầng truy vấn dữ liệu PDO + EmailService (bị chặn gọi HTTP trực tiếp -> 403)
│   ├── Components/                # Header (HeaderFull/HeaderSimple), Footer, Sidebar, ChatWidget, ThemeRenderers
│   ├── View/                      # Giao diện người mua/bán & bảng điều khiển Admin
│   ├── Cron/                      # expire_orders_cron.php, send_notifications_cron.php, check_abandoned_carts_cron.php
│   └── helpers.php                # Xử lý ảnh upload an toàn, định dạng tiền tệ, slug tiếng Việt, assetUrl cache-busting
├── config/
│   ├── config.php                 # Nạp biến môi trường/.env, kết nối PDO/SSL, fail-fast khi APP_ENV=production
│   ├── bootstrap.php              # Khởi tạo hằng số đường dẫn & Service Container
│   └── cacert.pem                 # CA bundle phục vụ kết nối TLS/HTTPS ngoại vi
├── data/
│   ├── muabandocu.sql             # Schema nền 28 bảng InnoDB (dữ liệu mẫu đã ẩn danh @example.test)
│   └── migrations/                # 002_production_remediation.sql, 003_release_blocker_remediation.sql (idempotent)
├── tests/                         # 10 bộ kiểm thử tích hợp, bảo mật & bất biến thương mại (tests/run_all.php)
├── docs/                          # Tài liệu quy ước mã nguồn, sơ đồ luồng và hướng dẫn PaaS
├── .docker/ & Dockerfile          # Cấu hình image php:8.3-apache, php.ini và entrypoint phân quyền upload
├── docker-compose.yml             # Môi trường Docker phát triển cục bộ
├── docker-compose.staging.yml     # Môi trường Docker Staging cô lập (127.0.0.1:28080 / 23307)
└── .github/workflows/ci.yml       # Pipeline GitHub Actions (Ubuntu 24.04 + PHP 8.3 + MySQL 8.4 + Apache 2.4)
```

---

## 3. Yêu cầu Hệ thống & Cài đặt

### Yêu cầu Runtime (khi không dùng Docker)
- **PHP `8.3+`** kèm các extension: `pdo_mysql`, `mbstring`, `curl`, `gd`, `fileinfo`, `openssl`, `sodium`, `intl`, `zip`.
- **MySQL `8.0+` / `8.4` / `9.1`** (`InnoDB`, `utf8mb4`).
- **Apache `2.4+`** bật `mod_rewrite`, `mod_headers`, `mod_env`, cấu hình `DocumentRoot` trỏ thẳng vào thư mục `public/`.
- **Composer `2.x`** (cài đặt `kreait/firebase-php`).

### Bước 1: Tạo tệp cấu hình `.env`

```bash
cp .env.example .env
```

Thiết lập các nhóm biến chính trong `.env` (tuyệt đối **không** commit `.env` hoặc `config/firebase_admin_sdk.json`):

| Nhóm | Biến môi trường chính | Ghi chú |
| --- | --- | --- |
| **Ứng dụng** | `APP_ENV`, `APP_DEBUG`, `APP_URL`, `TRUSTED_HOSTS`, `BASE_URL` | Khi `APP_ENV=production`, bắt buộc đặt `APP_DEBUG=false`, `APP_URL` hợp lệ và danh sách `TRUSTED_HOSTS`. |
| **Cơ sở dữ liệu** | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL` | Hỗ trợ thêm `MYSQL_URL` / `DATABASE_URL` cho môi trường PaaS; production bắt buộc có `DB_PASS` khác rỗng. |
| **Thanh toán** | `PAYMENT_ENABLE_COD`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_URL`, `VNPAY_RETURN_URL` | Có thể dùng giá trị demo cục bộ khi phát triển hoặc thông tin Merchant Sandbox/Production từ VNPay. |
| **Firebase Auth** | `FIREBASE_WEB_API_KEY`, `FIREBASE_CREDENTIALS` (hoặc `FIREBASE_SERVICE_ACCOUNT_JSON`) | Đặt file JSON Admin SDK tại `config/firebase_admin_sdk.json` (đã gitignore) hoặc mount ngoài webroot. |
| **Email & Cron** | `CRON_SECRET_KEY`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD` | `CRON_SECRET_KEY` nên là chuỗi hex ngẫu nhiên >= 32 ký tự. Lưu ý: `EmailService` hiện ghi log ở `development` và gọi hàm PHP `mail()` ở `production` (cần cấu hình MTA trên server hoặc tích hợp thêm thư viện SMTP nếu gửi mail trực tiếp). |

### Bước 2A: Khởi chạy nhanh bằng Docker Development

```bash
docker compose up -d --build
curl -fsS http://localhost:8080/health.php
```

- Website: `http://localhost:8080/`
- MySQL `8.4`: `127.0.0.1:3308`
- phpMyAdmin (chỉ dùng cho dev): `http://localhost:8081/`

### Bước 2B: Khởi chạy Docker Staging cô lập (Production-like)

```bash
docker compose -p wmb_staging -f docker-compose.staging.yml up -d --build --wait
curl -fsS http://127.0.0.1:28080/health.php

# Dọn dẹp container & volume sau khi kiểm thử:
docker compose -p wmb_staging -f docker-compose.staging.yml down -v
```

### Bước 2C: Cài đặt thủ công (Apache / WAMP / VPS)

```bash
composer install --no-dev --optimize-autoloader
```

Nạp cơ sở dữ liệu theo **đúng thứ tự** (hai bản migration `002` và `003` đều idempotent, an toàn khi chạy lại; luôn sao lưu bằng `mysqldump --single-transaction` trước khi nâng cấp DB hiện có):

1. `data/muabandocu.sql`
2. `data/migrations/002_production_remediation.sql`
3. `data/migrations/003_release_blocker_remediation.sql`

> **Tài khoản mẫu trong `data/muabandocu.sql` (chỉ phục vụ dev/QA):**
> `admin@example.test` (`demo_admin`), `buyer@example.test` (`demo_buyer`). Bắt buộc xóa hoặc đổi mật khẩu toàn bộ tài khoản mẫu trước khi triển khai công khai.

---

## 4. Kiểm thử Tự động & Cổng Phát hành (QA)

Dự án đi kèm hệ thống kiểm thử cô lập trong `.agents/skills/project-qa/` (tự khởi tạo MySQL cổng `13307` + Apache riêng kèm `APP_SKIP_DOTENV=1`, **không** đụng tới MySQL cổng `3306` hay dữ liệu cục bộ của máy).

### Chạy trọn gói trên Windows PowerShell 5.1

```powershell
# Chạy toàn bộ lint PHP/JS, Composer audit, kiểm tra migration idempotent và 10/10 test suites:
powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget Staging

# Nếu cổng 18080 bị Windows Hyper-V/WinNAT giữ chỗ (OS 10013), chuyển sang cổng 28080:
powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget Staging -HttpPort 28080
```

### Danh sách 10 Test Suites (`tests/run_all.php`)
1. `SecurityBoundariesTest.php` — Phân quyền user/admin, chống IDOR, upload RCE guard, password reset hash, cron secret.
2. `AuthAndAdminXssSecurityTest.php` — CSRF auth/logout, chống Open Redirect, Firebase identity linking rules, DOM XSS admin, rate limit.
3. `CsrfAndXssTest.php` — Kiểm tra CSRF và chống XSS trên thông báo, đánh giá, theme frontend.
4. `ArchitectureBoundariesTest.php` — Cô lập `public/` DocumentRoot, chặn `/app/Models/*` (`403`), kiểm chứng router & webhook boundary.
5. `PaymentAndInventoryTest.php` — Tính tiền phía server, giới hạn coupon, xác thực chữ ký VNPay IPN & chống trừ kho kép.
6. `OrderPaymentInvariantsTest.php` — Bất biến trạng thái đơn COD/VNPay/0đ, tranh chấp mua đơn cuối cùng, hoàn kho & hết hạn giữ chỗ.
7. `UserJourneysControllerTest.php` — Hành trình giỏ hàng, thanh toán, sản phẩm, phân trang và lịch sử đơn khi xóa sản phẩm.
8. `FunctionalFlowsTest.php` — Hủy đơn, đặt mua lại, hóa đơn thực, chat hai chiều, đánh giá xác thực mua hàng, cô lập thông báo.
9. `DeployConfigAndHealthTest.php` — Fail-fast cấu hình production, `/health.php` (`200` / `503`), kiểm tra cấu hình Docker & CI.
10. `ProductionQualityTest.php` — Chuẩn SEO (`robots.txt`, `sitemap.xml`, JSON-LD, OpenGraph), trợ năng (`:focus-visible`, tương phản, `<main>`), chỉ mục SQL.

### Kiểm tra Cổng Phát hành (Ledger Gates)

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target Staging
powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target PublicProd -StrictRelease
```

---

## 5. Tác vụ Nền (Cron) & Tài liệu Tham chiếu

Khi vận hành thực tế, cấu hình scheduler / crontab chạy định kỳ bằng PHP CLI:

```bash
*/5 * * * * php /var/www/html/app/Cron/expire_orders_cron.php
*/2 * * * * php /var/www/html/app/Cron/send_notifications_cron.php
0   * * * * php /var/www/html/app/Cron/check_abandoned_carts_cron.php
```

- **Bản đồ 14 tính năng & luồng dữ liệu:** [.agents/FEATURE_MAP.md](.agents/FEATURE_MAP.md)
- **Hướng dẫn deploy, backup, rollback & tiếp quản:** [.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md](.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md)
- **Checklist bảo mật bên ngoài trước Go-Live (`EXT-01`):** [.agents/remediation/EXT-01-OWNER-RUNBOOK.md](.agents/remediation/EXT-01-OWNER-RUNBOOK.md)
- **Triển khai PaaS & Quy ước mã nguồn:** [docs/DEPLOY_PAAS.md](docs/DEPLOY_PAAS.md), [docs/CODE_CONVENTIONS.md](docs/CODE_CONVENTIONS.md)
# Admin log access

Admin log pages require `user_role=admin`. To limit viewing to specific admin user IDs, set `ADMIN_LOG_VIEW_IDS` to a comma-separated list (for example `ADMIN_LOG_VIEW_IDS=992,1004`); when unset, all authenticated admins can view logs. CSV export is off by default and is granted only to IDs listed in `ADMIN_LOG_EXPORT_IDS` (for example `ADMIN_LOG_EXPORT_IDS=992`). Restart the app after changing these environment variables. Exports include the currently selected page (up to 50 rows) and are recorded in the admin action log.
