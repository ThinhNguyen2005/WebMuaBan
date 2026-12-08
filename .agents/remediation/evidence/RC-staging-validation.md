# Bằng chứng Xác thực Staging & Release Candidate (`RC-staging-validation`)

- **Thời điểm xác thực:** `2026-12-08`
- **Kết quả tổng hợp:**
  - **Docker Staging (`wmb_staging`):** **PASS** (build image thực tế, PHP `8.3.37`, Apache `2.4`, MySQL `8.4`, `10/10` suite / `433/433` assertions, persistent uploads qua restart, phục hồi sau mất kết nối DB `503 -> 200`, Browser E2E `0` console errors, và COD/VNPay IPN invariants `24/24`).
  - **Linux CI (`.github/workflows/ci.yml` trên `ubuntu:24.04` + `mysql:8.4`):** **PASS** (`LINUX_CI_CONTAINER_EXIT=0`, `10/10` suite / `433/433` assertions).
  - **GitHub Actions Hosted Remote:** `0` remote runs (`gh run list` trống do `.github/workflows/ci.yml` đang nằm ở working tree chưa commit/push lên repo công khai).
  - **Cổng `Staging` (`validate-ledger.ps1 -Target Staging`):** `verified=41`, `verified_staging=41`, `blocked_external=1` (`F-20.1` / `EXT-01`).

---

## 1. Lỗi Khởi chạy Production/Linux Thực tế Phát hiện & Đã Sửa

1. **`app/View/user/ProfileUserView.php:252` (Release Blocker trên Linux):**
   - Trong lần chạy đầu tiên trên Docker Staging Linux (`task-3025`), `AuthAndAdminXssSecurityTest` fail 3 assertion (`45/48`) do `GET /profile` trả `HTTP 500`.
   - Log Apache/PHP ghi rõ: `Failed opening required '/var/www/html/app/View/user/../Components/footer.php'`. Trên Linux phân biệt hoa/thường, thư mục thực tế là `app/View/components/footer.php`.
   - **Khắc phục:** Sửa `ProfileUserView.php:252` thành `../components/footer.php` và sửa fallback đường dẫn tương đối ở `app/Components/footer/Footer.php:4` (`/../../config/config.php` -> `/../../../config/config.php`). Quét toàn bộ `Router.php` (`ROUTER_MISMATCH_COUNT=0`) và toàn bộ `__DIR__` include xác nhận không còn lỗi hoa/thường nào khác.
2. **Môi trường Docker Compose Staging & `.github/workflows/ci.yml`:**
   - Cập nhật [docker-compose.yml](file:///d:/website/WebMuaBan/docker-compose.yml) (tham số hóa cổng, truyền đủ `APP_DEBUG`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_URL`, `FIREBASE_WEB_API_KEY` để `APP_ENV=production` không fail-fast).
   - Tạo [docker-compose.staging.yml](file:///d:/website/WebMuaBan/docker-compose.staging.yml) cô lập (`127.0.0.1:28080`, `127.0.0.1:23307`, `APP_ENV=production`, named volumes riêng `staging_db_data`, `staging_uploads`, `staging_assets_uploads`, không bind-mount mã nguồn host).
   - Cập nhật [.github/workflows/ci.yml](file:///d:/website/WebMuaBan/.github/workflows/ci.yml) cấp quyền thư mục upload cho `www-data` trên Linux + `TRUSTED_HOSTS`.
3. **Tính tương thích Test Suite đa nền tảng:**
   - [tests/DeployConfigAndHealthTest.php](file:///d:/website/WebMuaBan/tests/DeployConfigAndHealthTest.php): đọc `DB_HOST`/`DB_USER`/`DB_PASS` từ env thay vì hardcode; dùng `array_merge(getenv() ?: [], $_ENV)` (vì Ubuntu PHP CLI mặc định `variables_order="GPCS"` để `$_ENV` trống) và chỉ gắn `-n` khi ini là `php-qa.ini` (tránh vô hiệu hóa `conf.d/20-pdo_mysql.ini` trên Linux).
   - [tests/SecurityBoundariesTest.php](file:///d:/website/WebMuaBan/tests/SecurityBoundariesTest.php): hỗ trợ đồng bộ tệp RCE thử nghiệm vào volume container khi đặt `QA_DOCKER_APP_CONTAINER`.

---

## 2. Kết quả Docker Staging (`wmb_staging` — Kiri Engine `27.5.1` / Compose `v5.8.0`)

- **Build & Runtime (`task-3000`, `task-3050`):**
  - `docker compose -p wmb_staging -f docker-compose.staging.yml build` & `up -d --wait`: `wmb_staging-app-1` và `wmb_staging-db-1` (`mysql:8.4`) đều `healthy`.
  - Bên trong `app`: PHP `8.3.37` với đủ module (`pdo_mysql`, `gd`, `intl`, `sodium`, `soap`, `zip`, `bcmath`, `curl`, `openssl`, `fileinfo`, `mbstring`), `display_errors=Off`, `expose_php=Off`, `vendor/autoload.php` tồn tại, `.git`/`.agents`/`tests` bị loại khỏi image (`agents_absent=1 tests_absent=1 git_absent=1`), Apache modules `rewrite`, `headers`, `expires`, `deflate` bật.
- **Ranh giới Bảo mật & SEO (`task-3005`, `task-3025`):**
  - `GET /health.php` -> `200 {"status":"ok","db":"ok"}`.
  - `GET /.env`, `/composer.json`, `/composer.lock`, `/Dockerfile`, `/docker-compose.yml`, `/docker-compose.staging.yml`, `/app/Models/product/ProductModel.php` -> tất cả `HTTP 403`.
  - Bơm tệp PHP thật vào volume upload (`SEEDED=2`): `GET /uploads/rce_stage.php` & `GET /assets/uploads/rce_stage.php` -> `HTTP 403`, `EXECUTED=False`.
  - `Host: evil.attacker.invalid` trên `/robots.txt` và `/sitemap.xml` -> `HTTP 200`, `HAS_POISON=False`, `HAS_CANON=True` (`127.0.0.1:28080`).
- **CSDL, Migration `002` & `003`, Idempotency & Khôi phục (`task-3005`, `task-3025`):**
  - Kiểm tra lịch sử: chưa từng có volume Docker hay bản migration `003` nào áp dụng sẵn trước đó (chưa từng triển khai bền vững).
  - `muabandocu_staging` mới hoàn toàn: `TABLES=28 MYISAM=0`, `ORDERS_COLS=6`, `USERS_FB=1`, `INDEXES_003=6`.
  - Nâng cấp từ `data/muabandocu.sql` cũ (`BEFORE_MYISAM=5`) qua `002` + `003` Pass 1 & Pass 2 (`muabandocu_stg_upgrade`): `AFTER_MYISAM=0`, backfill chính xác `STGLEG_COD` (`reserved`), `STGLEG_PAID` (`committed`), `STGLEG_CANC` (`released`).
  - Khôi phục khi gián đoạn giữa chừng `003` (`muabandocu_stg_recover`): chạy lại `003` hội tụ sạch (`RECOVER_INDEXES_003=6 USERS_FB=1`).
- **Regression Suite trên Docker Staging (`task-3050`):**
  - **`RUN_ALL_PASSED suites=10/10`** (**`433/433`** assertions pass: `40+48+22+56+30+58+64+33+32+50`).
- **Lưu trữ bền vững & Phục hồi sự cố (`task-3050`):**
  - Upload avatar PNG -> `HTTP 200` (`SHA256=5637c9cd...`), `docker compose restart app` -> `HTTP 200`, `SHA256 MATCH=True`.
  - `docker compose stop db` -> `GET /health.php` trả `HTTP 503` (`NO_SQLSTATE=True`); `docker compose start db` -> `GET /health.php` và `GET /` hồi phục `HTTP 200`.

---

## 3. Trình duyệt E2E & Vòng đời Thanh toán trên Docker Staging

- **Browser Subagent (`64a1a77a-8bfe-41fe-9c7e-6e077c9ba3d8`, xác minh qua `BROWSER_HOST_FACTS`):**
  - `visited_origins: http://127.0.0.1:28080`, `blocked_origins: none`, `0` console errors xuyên suốt toàn bộ hành trình; screenshot cuối: `browser_evidence/64a1a77a-8bfe-41fe-9c7e-6e077c9ba3d8/final_step_94.png`.
  - **Auth & Admin Guard:** `/admin` ẩn danh chuyển hướng `/public/index.php?page=login`.
  - **Seller (`/sell`, Chat Widget, POST Logout):** Đăng tin `"Máy Ảnh Fujifilm Staging RC"` (`500.000đ`, ảnh PNG uploaded `HTTP 200`), thấy ở `/my-products` trạng thái `Chờ Duyệt`, gửi chat `"Staging RC chat check"`, logout POST+CSRF.
  - **Admin (`/login-admin`, `/admin`, Moderation):** Duyệt sản phẩm `#73` thành công, kiểm tra màn hình thông báo & hộp thư quản trị (`0` lỗi console), logout POST+CSRF.
  - **Buyer (Cart, Checkout, Coupon `STG10`, COD & Cancel):** `.cart-count` tăng `0 -> 1`, đổi qua lại radio VNPay/COD cập nhật nhãn nút, áp mã `STG10` (`-50.000đ`, tổng `450.000đ`), đặt đơn COD `ORD-20261208071055-8FBE74B2A1` (`id=40`), hủy đơn -> `Đã hủy`.
  - **Mobile `390x844` (`/`, `/products`, `/orders`):** Không tràn ngang (`bodyWidth=375.83px`), footer copyright nằm sạch phía trên `#chat-trigger` (`final_step_94.png`).
  - *Ghi nhận nhỏ:* 1 lỗi 403 do redirect quay lại `/admin/` sau bước guard khi đăng nhập seller ở cùng phiên trình duyệt, và 1 ảnh mẫu cũ trong DB (`6868a9dadcb2e_nike.jpg`) trả 404 vì file không nằm trong named upload volume mới.
- **DB Invariant COD Cancel & VNPay Lifecycle (`task-3085` — `24/24 passed, 0 failed`):**
  - Đơn COD hủy: `status=cancelled`, `inventory_state=released`, hoàn tồn kho `1 -> 2` và `STG10.used_count` về `0`.
  - Đơn VNPay (`create_payment.php`): trả JSON `code=00` kèm URL sandbox VNPay có `vnp_TxnRef` & `vnp_SecureHash`, `inventory_state=reserved`, giữ tồn kho `2 -> 1`.
  - **Callback IPN giả lập nội bộ ký HMAC-SHA512** (không thực thi giao dịch cổng VNPay thật bên ngoài): IPN hợp lệ lần 1 trả `{"RspCode":"00","Message":"Confirm Success"}` (`payment_status=paid`, `inventory_state=committed`); IPN lặp lần 2 trả `{"RspCode":"02","Message":"Order already confirmed"}`, không trừ kho kép.

---

## 4. Kết quả Thực thi CI trên Linux (`task-3146` — `ubuntu:24.04` + `mysql:8.4 --port=13307`)

- Chạy nguyên bản các bước trong `.github/workflows/ci.yml` trên runner `ubuntu:24.04`:
  - `composer validate`, `composer check-platform-reqs` (PHP `8.3.6`), `composer install --no-dev` (`37` gói), `composer audit` (`No security vulnerability advisories found.`).
  - `CI_PHP_LINT_OK files=147`, `CI_JS_CHECK_OK files=23`.
  - `CI_MIGRATIONS_PASS1_AND_PASS2_OK=True` (`data/muabandocu.sql` + Pass 1 & Pass 2 `002`/`003`).
  - Apache2 `18080` `Syntax OK` + `GET /health.php` `{"status":"ok","db":"ok"}`.
  - **`RUN_ALL_PASSED suites=10/10`** (`433/433` assertions, `LINUX_CI_CONTAINER_EXIT=0`, `CI_CLEANUP_DONE=True`).
