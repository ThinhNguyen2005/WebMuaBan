# WebMuaBanDoCu — Nền tảng Mua Bán Đồ Cũ C2C (PHP 8.3 / MySQL 8.4)

Ứng dụng thương mại điện tử C2C xây dựng theo kiến trúc **Modular Monolith** trên **PHP 8.3**, **MySQL 8.4 (InnoDB)**, **Apache 2.4 (`DocumentRoot = public/`)**, **Bootstrap 5.3**, tích hợp **VNPay Gateway (HMAC-SHA512 + IPN)**, **Firebase Auth**, **PHPMailer**, và bộ kiểm thử tự động `10` suites.

> [!IMPORTANT]
> **Trạng thái hiện tại:** `RELEASE CANDIDATE FREEZE` (`Staging: GO` | `Public Production: NO-GO` chờ hoàn tất xoay vòng secret lịch sử `EXT-01` và kiểm thử tích hợp thật bên ngoài). Xem chi tiết bàn giao tại [.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md](.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md) và [.agents/remediation/EXT-01-OWNER-RUNBOOK.md](.agents/remediation/EXT-01-OWNER-RUNBOOK.md).

---

## Kiến trúc Thư mục

```text
WebMuaBan/
├── public/                      # Apache DocumentRoot duy nhất được phép truy cập HTTP
│   ├── index.php                # Front Controller -> app/Core/Router.php
│   ├── admin/index.php          # Admin Console Front Controller (DB-verified requireAdmin)
│   ├── health.php               # Healthcheck endpoint JSON (200 ok / 503 db error)
│   ├── robots.php, sitemap.php  # SEO endpoints chống Host header poisoning
│   ├── uploads/.htaccess        # Chặn thực thi PHP/script & giữ quyền đọc ảnh
│   └── assets/                  # CSS, JS, images, uploads/.htaccess
├── app/
│   ├── Core/                    # Router, PolicyMiddleware, Autoloader, Container, Database, ViewHelper
│   ├── Services/                # CheckoutOrder, PaymentConfirmation, OrderLifecycle, Notification, FirebaseAuth
│   ├── Controllers/             # HTTP & JSON API controllers (auth, admin, cart, order, payment, sell, ...)
│   ├── Models/                  # Data access layer (bị chặn truy cập HTTP trực tiếp)
│   ├── View/ & Components/      # Storefront & Admin views, Header/Footer, ThemeRenderers, ChatWidget
│   └── Cron/                    # expire_orders_cron, send_notifications_cron, check_abandoned_carts_cron
├── config/
│   ├── config.php               # Nạp cấu hình từ env/.env (fail-fast ở APP_ENV=production)
│   └── bootstrap.php            # Khởi tạo Container & PDO
├── data/
│   ├── muabandocu.sql           # Schema chuẩn 28 bảng InnoDB (dữ liệu mẫu an toàn @example.test)
│   └── migrations/              # 002_production_remediation.sql, 003_release_blocker_remediation.sql
├── tests/                       # 10 integration/security/invariant suites (php tests/run_all.php)
├── .docker/ & Dockerfile        # PHP 8.3-apache + extensions + non-public DocumentRoot
├── docker-compose.yml           # Môi trường phát triển Docker cục bộ
├── docker-compose.staging.yml   # Môi trường Staging cô lập (127.0.0.1:28080 / 23307)
└── .github/workflows/ci.yml     # Pipeline CI Ubuntu + MySQL 8.4 + PHP 8.3 + Apache2
```

---

## Cài đặt & Khởi chạy Nhanh

### 1. Cấu hình Biến Môi trường (Không hardcode secret vào mã nguồn)

```bash
cp .env.example .env
```

Cập nhật các biến trong `.env` (tuyệt đối không commit `.env` hay `config/firebase_admin_sdk.json`):
- `APP_ENV`, `APP_DEBUG`, `APP_URL`, `TRUSTED_HOSTS`, `BASE_URL`
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` (hoặc `MYSQL_URL` + `DB_SSL`)
- `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_URL`, `VNPAY_RETURN_URL`
- `FIREBASE_WEB_API_KEY`, `FIREBASE_CREDENTIALS` (hoặc `FIREBASE_SERVICE_ACCOUNT_JSON`)
- `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`
- `CRON_SECRET_KEY` (khuyến nghị chuỗi hex >= 32 ký tự)

### 2. Chạy với Docker Development

```bash
docker compose up -d --build
curl -fsS http://localhost:8080/health.php
```

- Ứng dụng: `http://localhost:8080/`
- MySQL `8.4`: `127.0.0.1:3308`
- phpMyAdmin: `http://localhost:8081/`

### 3. Chạy Docker Staging Cô lập

```bash
docker compose -p wmb_staging -f docker-compose.staging.yml up -d --build --wait
curl -fsS http://127.0.0.1:28080/health.php
# Dọn sạch khi hoàn tất:
docker compose -p wmb_staging -f docker-compose.staging.yml down -v
```

### 4. Import Schema & Migrations (Thứ tự Bắt buộc)

1. `data/muabandocu.sql`
2. `data/migrations/002_production_remediation.sql`
3. `data/migrations/003_release_blocker_remediation.sql`

*(Các migration `002` và `003` hỗ trợ chạy lại idempotent trên DB hiện có; luôn `mysqldump --single-transaction` trước khi chạy trên production.)*

---

## Kiểm thử & Vận hành

- **Chạy trọn bộ QA cô lập trên Windows (`127.0.0.1:18080` + `127.0.0.1:13307`, bảo vệ cổng `3306`):**
  ```powershell
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget Staging
  ```
- **Kiểm tra Release Gates:**
  ```powershell
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target Staging
  powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target PublicProd -StrictRelease
  ```
- **Cron định kỳ khi vận hành:**
  - `app/Cron/expire_orders_cron.php` (mỗi 5 phút — giải phóng giữ chỗ tồn kho VNPay quá hạn)
  - `app/Cron/send_notifications_cron.php` (mỗi 2 phút — xử lý hàng đợi thông báo)
  - `app/Cron/check_abandoned_carts_cron.php` (mỗi giờ — nhắc giỏ hàng bỏ quên)

Xem thêm bản đồ 14 tính năng tại [.agents/FEATURE_MAP.md](.agents/FEATURE_MAP.md) và hướng dẫn deploy / backup / rollback chi tiết tại [.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md](.agents/remediation/RELEASE_CANDIDATE_HANDOFF.md).
