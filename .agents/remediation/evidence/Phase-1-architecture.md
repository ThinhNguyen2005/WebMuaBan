# Chứng cứ kiểm chứng Pha 1 — Cô lập Webroot `public/` & Unified Front Controller

## 1. Phạm vi kiến trúc & Findings
- Thiết lập kiến trúc Modular Monolith thực dụng: `DocumentRoot` chỉ-`public/`, `PolicyMiddleware` (7 policy phân quyền tách biệt Public / Auth / Admin DB / Cron Token / VNPay HMAC IPN), `Router` thống nhất.
- Giải quyết trực tiếp `F-09.2` (ẩn/redirect checkout khi chưa đăng nhập) và dựng hàng rào nền tảng cho `F-13.1`.

## 2. Kết quả kiểm thử (`tests/ArchitectureBoundariesTest.php` + hồi quy)
Chạy qua `start-env.ps1` -> `tests/ArchitectureBoundariesTest.php` -> `tests/SecurityBoundariesTest.php` -> `tests/CsrfAndXssTest.php` -> `run-qa.ps1 -Mode Smoke` -> `stop-env.ps1`:
- `ArchitectureBoundariesTest SUMMARY: 31/31 passed, 0 failed`:
  - Truy cập trực tiếp HTTP tới `config/config.php`, `.env`, `composer.json`, `data/muabandocu.sql`, `tests/TestHarness.php`, `app/Controllers/auth_helper.php`, `app/helpers.php`, `app/Models/user/Auth.php`, `logs/payment_debug.log` đều bị chặn (`403`/`404`), không rò rỉ bí mật.
  - Tài nguyên tĩnh cả đường dẫn sạch (`/assets/css/index.css`) và đường dẫn tương thích (`/public/assets/css/index.css`) đều trả `HTTP 200`.
  - `/health.php` -> `200 {"status":"ok"}`; `/` và `/products` -> `200`.
  - `/checkout` và `app/View/checkout/index.php` khi chưa đăng nhập đều trả `302` redirect (`F-09.2`).
  - `/admin/index.php` kiểm tra quyền admin trực tiếp qua CSDL (user thường `403`, admin `200`, admin vừa bị hạ quyền lập tức `403`).
  - `/webhooks/vnpay/ipn` đi qua `POLICY_WEBHOOK_VNPAY` miễn session/CSRF, còn `/cron/send-notifications?secret_key=wrong` trả `403`.
- Hồi quy `SecurityBoundariesTest`: `37/37 passed, 0 failed`.
- Hồi quy `CsrfAndXssTest`: `22/22 passed, 0 failed`.
- `run-qa.ps1 -Mode Smoke`: `PHP_LINT_OK files=149`, `JS_CHECK_OK files=26`, `SMOKE_OK http=200 tables=27`, `QA_PASSED mode=Smoke`.
