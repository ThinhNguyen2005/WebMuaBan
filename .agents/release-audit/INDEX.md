# Kiểm toán Phát hành Độc lập (Zero-Trust Verification) — WebMuaBanDoCu

- **Phán quyết phát hành:** **`NO-GO`** (Không đạt điều kiện phát hành production)
- **Thời điểm đánh giá:** `2026-12-07` | Commit gốc: `c0f06de67f6708e0dc512ba32cd84399f35307da` + working tree `WP-1..WP-7`
- **Tính toàn vẹn mã nguồn kiểm toán:** Kiểm tra SHA-256 trên toàn bộ `332` tệp sản phẩm/hạ tầng (`app/`, `public/`, `config/`, `data/`, `tests/`, Docker, CI, Composer) trước và sau kiểm toán xác nhận **0 thay đổi (`HASH_DIFF_COUNT=0`)**.

---

## 1. Bảng điểm tổng hợp theo 8 hạng mục

| Hạng mục | Kết quả | Tóm tắt bằng chứng thực tế | Tài liệu chi tiết |
| --- | --- | --- | --- |
| 1. Core Rebuild (`WP-1..WP-7`) | **PARTIAL / FAIL** | `DocumentRoot=public/`, `PolicyMiddleware` DB role/CSRF hoạt động tốt cho admin & JSON API; nhưng sót Open Redirect, `GET /logout`, Firebase thiếu `email_verified`, JS `/cart` syntax error, COD bị `disabled` trên UI, `RA-01`, `RA-02`, XSS Admin | [FINDINGS_AND_REPRO.md](FINDINGS_AND_REPRO.md) |
| 2. Test Suite & Mutation | **PASS (Suite) / WEAK (Coverage)** | Chạy lại độc lập đạt `202/202` (`6/6` suites, `run_all.php` + `run-qa.ps1 -Mode Full`), nhưng mutation test (`M1`, `M2`) & audit phát hiện mù vùng (`SecurityBoundariesTest:51-58` không gửi CSRF, không có concurrency test, lạm dụng static `file_get_contents`) | [TEST_DB_DEPLOY_QUALITY.md](TEST_DB_DEPLOY_QUALITY.md#1-kiểm-toán-6-test-suite--mutation-testing) |
| 3. Deployment, Composer & Docker | **FAIL / BLOCKED** | `composer validate/check-platform-reqs` `PASS`, `composer audit` **`FAIL` (16 advisories / 5 packages: 1 Critical, 2 High, 12 Medium, 1 null)** | [TEST_DB_DEPLOY_QUALITY.md](TEST_DB_DEPLOY_QUALITY.md#2-kiểm-toán-triển-khai-composer-docker--ci) |
| 4. Nâng cấp DB, Backup/Restore | **PASS (Migration/Backup) / WARN (DDL)** | Import `muabandocu.sql` + dữ liệu tổng hợp -> nâng cấp `002_production_remediation.sql` -> `0` bảng MyISAM, bảo toàn đủ dữ liệu & backfill `LEGACYORD001`; chạy lại pass 2 idempotent (`exit=0`); `mysqldump` (`76.418 bytes`) & restore sạch; lỗi giữa chừng dừng ở `exit=1` (DDL implicit commit `InnoDB`), chạy lại `002` phục hồi sạch | [TEST_DB_DEPLOY_QUALITY.md](TEST_DB_DEPLOY_QUALITY.md#3-an-toàn-nâng-cấp-csdl-backuprestore--khôi-phục-lỗi) |
| 5. API+DB & Concurrency & UI E2E | **FAIL** | Concurrency 8 luồng `C1..C3` (`FOR UPDATE`) khóa tồn kho COD/coupon/IPN đúng; **nhưng** `RA-01` thổi phồng tồn kho `1 -> 2` qua đơn VNPay `0đ`, `RA-02` khiến IPN hợp lệ đã trả tiền nhận `RspCode: 99`, UI `/checkout` khóa COD, `/cart:893` lỗi JS `SyntaxError`, `/order-details` redirect `404` | [FINDINGS_AND_REPRO.md](FINDINGS_AND_REPRO.md), [TEST_DB_DEPLOY_QUALITY.md](TEST_DB_DEPLOY_QUALITY.md#4-kiểm-thử-đồng-thời-api--db-e2e) |
| 6. Production Quality (CWV/A11y/Logs) | **PARTIAL** | Lighthouse `/` (`Perf 97, A11y 89, BP 96, SEO 83, LCP 2.3s`), `/products` (`Perf 95, A11y 87, BP 96, SEO 83, LCP 2.5s`); 20 req đồng thời `p95=162.38ms`/`104.94ms`; thiếu chỉ mục trên `products`/`messages`/`orders` (`EXPLAIN ALL`), thiếu focus ring bàn phím, `has_secret=NO` trong logs | [TEST_DB_DEPLOY_QUALITY.md](TEST_DB_DEPLOY_QUALITY.md#5-chất-lượng-vận-hành-lighthouse-e2e-sql-explain--log-hygiene) |
| 7. External Blockers (`EXT-01`) | **BLOCKED (OPEN)** | `F-20.1`: Secret thật (VNPay `<REDACTED_VNPAY_TMN_CODE>` / `<REDACTED_VNPAY_HASH_SECRET>`, Gmail PII) vẫn tồn tại trong các commit Git lịch sử (`c0f06de`, `3a0ede1`, `159ec0d`); VNPay/SMTP/Firebase production chưa xoay vòng | [FINDINGS_AND_REPRO.md](FINDINGS_AND_REPRO.md#ext-01) |
| 8. Ledger & Bằng chứng | **PASS (Ledger Sync)** | Đã thêm `RA-01..RA-07` (`status=open`) vào `.agents/remediation/findings.jsonl` giữ nguyên 51 dòng gốc (`total=58`), cập nhật `NEXT.md` | [RA-independent-audit.md](../remediation/evidence/RA-independent-audit.md) |

---

## 2. Danh sách Release Blockers bắt buộc xử lý trước khi Go-Live

1. **`RA-01` (Critical — Financial/Inventory):** Đơn `vnpay` + mã giảm 100% (`total_amount=0`) bỏ qua VNPay và bỏ qua trừ kho, nhưng hủy đơn qua `/api/orders/cancel` vẫn hoàn kho -> **thổi phồng `stock_quantity` vượt mức ban đầu (`1 -> 2`)**.
2. **`RA-02` (Critical — Financial/Concurrency):** Hai đơn VNPay đồng thời trên 1 sản phẩm cuối cùng đều tạo được đơn; IPN hợp lệ đã thu tiền của người thứ 2 thất bại (`RspCode: 99`), để lại đơn `payment_status='pending'`; đồng thời `create_payment.php:90` nhận `order_id` do client gửi lên.
3. **`RA-03` (High — Security/Auth):** Open Redirect `//evil.com` trên `/login` & `/login-admin`; `GET /logout` không CSRF; `FirebaseAuthController` không kiểm tra `email_verified === true` và lộ `$e->getMessage()`; thiếu CSRF trên toàn bộ auth form + rate limiter hỏng (fail-open) + enum email ở `/forgot-password`.
4. **`RA-04` (High — Checkout/Cart UI & Controller Integrity):** `/cart` vỡ JS (`Uncaught SyntaxError`) + `addToCart` thiếu CSRF; `/checkout` khóa cứng radio COD (`disabled`); `/order-details` redirect sai sang `order_history.php` (`404`) + vỡ CSS đường dẫn tương đối; `/product?id=...` thêm giỏ không cập nhật badge; `ProductUserController` cho lưu `price < 0`, xóa sản phẩm đã có đơn (`order_items.product_id=NULL`), crash `500` tại `?page=0`; Admin `NotificationController` biến `user_id` không phải số thành thông báo toàn hệ thống (`NULL`).
5. **`RA-05` (High — Admin Stored XSS):** `admin_Product.js` (modal từ chối) và `admin_chat_system.js` (header chat) giải mã thực thể qua `.textContent` rồi chèn thẳng vào `.innerHTML`.
6. **`RA-06` (High — Deployment/Docker/CI):** `docker-compose.yml` thiếu chạy `002_production_remediation.sql`, bind-mount ghi đè `vendor/`, mở `PMA_ARBITRARY=1`; `Dockerfile`/`entrypoint.sh` thiếu các thư mục upload con; `.dockerignore` viết nhầm `.agent`; `.github/workflows/ci.yml` thiếu `CRON_SECRET_KEY`, `php8.3-mysql`/`gd`, `composer audit`.
7. **`RA-07` (High — Supply Chain):** `composer audit` báo lỗi với các lỗ hổng đã công bố (`mtdowling/jmespath.php` Critical `CVE-2026-54133`, `google/protobuf` High `CVE-2026-6409`, `guzzlehttp/guzzle` High `CVE-2026-69246`, v.v.).
8. **`EXT-01` / `F-20.1` (Critical — External Manual):** Bắt buộc xoay vòng toàn bộ secret thật trong lịch sử Git trước khi mở mạng công khai.

## 3. Điều hướng tài liệu
- [Chi tiết Lỗ hổng & Bằng chứng tái hiện (`RA-01..RA-07`, `EXT-01`)](FINDINGS_AND_REPRO.md)
- [Kiểm toán Test Suite, DB Upgrade, Deployment, Concurrency & Quality](TEST_DB_DEPLOY_QUALITY.md)
- [Bằng chứng đối soát Ledger (`RA-independent-audit.md`)](../remediation/evidence/RA-independent-audit.md)
- [Bản đồ tính năng (`FEATURE_MAP.md`)](../FEATURE_MAP.md) & [Kế hoạch xử lý tiếp theo (`NEXT.md`)](../remediation/NEXT.md)
