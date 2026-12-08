# Kiểm toán Test Suite, Nâng cấp DB, Triển khai & Chất lượng Vận hành

---

## 1. Kiểm toán 6 Test Suite & Mutation Testing

### Kết quả chạy lại độc lập (`run_all.php` + `run-qa.ps1 -Mode Full` trên `13307`/`18080`)
- **Tổng hợp:** **`202/202` assertions PASS (`6/6` suites)**; PHP lint `147/147` OK; JS check `24/24` OK; Smoke HTTP `200`, `28` bảng.
  - `SecurityBoundariesTest.php`: `37/37`
  - `CsrfAndXssTest.php`: `22/22`
  - `ArchitectureBoundariesTest.php`: `56/56`
  - `PaymentAndInventoryTest.php`: `30/30`
  - `FunctionalFlowsTest.php`: `33/33`
  - `ProductionQualityTest.php`: `24/24`

### Điểm mù & Kiểm định suy yếu (Weak Assertions Audit)
| Suite | Đánh giá độ phủ thực & Điểm yếu đã phát hiện | Bằng chứng |
| --- | --- | --- |
| `SecurityBoundariesTest.php` | Dòng 51–58 kiểm tra IDOR `ProfileUserController.php` **không gửi CSRF token**, nên thực chất bị `PolicyMiddleware` chặn `403` trước khi chạm controller. Có các assertion đọc chuỗi tĩnh `file_get_contents()` (dòng 37, 226–237). Không kiểm tra Open Redirect `/login?redirect=//evil.com`, `GET /logout`, hay Firebase `email_verified`. | Xác minh bởi Mutation M2 (`M2_NO_CSRF_STATUS=403`) |
| `CsrfAndXssTest.php` | Kiểm tra XSS cho review/notifications dùng `strpos()` trên JS nguồn (dòng 131–141) thay vì chạy DOM thật; bỏ sót `admin_Product.js:313` & `admin_chat_system.js:45-58` (`innerHTML` Admin XSS). | Static audit + Browser |
| `ArchitectureBoundariesTest.php` | Không kiểm tra `/login-admin`, `/forgot-password`, `DashboardController?action=get_stats`, hay `ProductUserController` các edge case âm giá/`page=0`/xóa đơn đã bán. | Runtime `D3` probes |
| `PaymentAndInventoryTest.php` | Chỉ chạy tuần tự 1 luồng (`sequential`), không có race song song đa tiến trình thật (`curl_multi_exec`); không kiểm tra VNPay coupon `total_amount=0` + hủy đơn (`RA-01`), không kiểm tra 2 đơn VNPay tranh 1 tồn kho (`RA-02`). Quirk ở dòng 185: truyền 4 tham số cho `assertEquals()` chỉ nhận 3 tham số (`TestHarness.php:238`). | Tái hiện `RA-01`, `RA-02` |
| `FunctionalFlowsTest.php` | Gọi `POST /payment/vnpay/create` trực tiếp với `payment_method=cod`, **bỏ qua thực tế trên UI `/checkout` radio `#cod` bị `disabled`**. Không test UI `/cart` hay `/order-details` đường dẫn redirect. | Browser E2E |
| `ProductionQualityTest.php` | Chỉ kiểm tra chuỗi HTML cơ bản ở `/` & `/product?id=...`, không kiểm tra console error trên `/cart`, không kiểm tra Lighthouse Contrast/Landmarks/Meta Description/Link Name. | Lighthouse + Browser |

### Kết quả Mutation Testing (trên bản sao tạm ngoài repo `scratch/`)
1. **M1 (`PaymentConfirmationService` bỏ qua kiểm tra số tiền `vnp_Amount`):**
   - Bản gốc: `M1_ORIGINAL_RSP=04 payment_status=pending`
   - Bản đột biến (`false && $receivedVnpAmount !== $expectedVnpAmount`): `M1_MUTANT_RSP=00 payment_status=paid` -> **Assertion `04` bắt được (`MUTANT_KILLED=YES`)**.
2. **M2 (`ProfileUserController` IDOR vs CSRF blind-spot):**
   - Tái hiện lại đúng dòng `51-58` (không CSRF): `HTTP 403` tại `PolicyMiddleware` (không đụng controller).
   - Gửi kèm `X-CSRF-Token` hợp lệ với `user_id = victim['id']` (và email attacker để qua unique email): **`HTTP 200`**, `VICTIM_UNCHANGED=YES`, `ATTACKER_SCOPED_TO_SELF=YES` -> Controller thực tế đã khóa đúng theo session, chỉ là bài test cũ không test đường dẫn thật sau lớp CSRF.

---

## 2. Kiểm toán Triển khai, Composer & Docker

| Thành phần | Trạng thái | Kết quả xác minh trực tiếp |
| --- | --- | --- |
| `composer validate --no-check-publish` | **PASS (Cảnh báo nhẹ)** | Exit `0` (chỉ cảnh báo thiếu trường `license` trong `composer.json`) |
| `composer check-platform-reqs` | **PASS** | Exit `0` — PHP `8.3.14` đáp ứng đủ `ext-ctype`, `filter`, `iconv`, `json`, `mbstring` (polyfill), `openssl`, `sodium` |
| `composer audit --format=json` | **FAIL** | Exit `1` — `1` Critical (`mtdowling/jmespath.php`), `2` High (`google/protobuf`, `guzzlehttp/guzzle`), cùng các advisor `medium`/`unrated` trên `guzzlehttp/psr7`, `grpc/grpc` |
| Docker Desktop Runtime Build / Up | **BLOCKED** | `docker version` trả `exit=1` (`open //./pipe/docker_engine: The system cannot find the file specified` — Docker Engine cục bộ chưa bật) |
| Phân tích tĩnh Dockerfile/Compose/CI | **FAIL** | Phát hiện 8 khuyết điểm thực tế (chi tiết ở `RA-06` trong `FINDINGS_AND_REPRO.md`) |

---

## 3. An toàn Nâng cấp CSDL, Backup/Restore & Khôi phục Lỗi

Thử nghiệm trên cổng cô lập `127.0.0.1:13307` với 3 DB tạm `muabandocu_audit_{up,restore,fail}` (đã `DROP DATABASE` sạch sau khi chạy):

1. **Nâng cấp từ schema cũ (`data/muabandocu.sql`) + dữ liệu giả lập -> `002_production_remediation.sql`:** **PASS**
   - Trước nâng cấp: `5` bảng `MyISAM` (`coupons`, `notification_queue`, `notification_settings`, `notification_templates`, `theme_presets`).
   - Sau pass 1: `non_innodb_after = 0`; toàn bộ số dòng trước/sau khớp 100% (`users=5, products=20, coupons=2, orders=15, notifications=96, notification_queue=8, user_logs=1`).
   - Backfill: `LEGACYORD001` tự động điền `subtotal_amount=100000`, `discount_amount=0`, `total_amount=100000`.
   - Khóa ngoại & ENUM: `20` khóa ngoại (`fk_nr_notification`, `fk_nr_user`, v.v.) và đầy đủ ENUM `orders.status`, `orders.payment_status`, `products.status`.
2. **Idempotency Pass 2 (chạy đè `002_production_remediation.sql` lần 2):** **PASS (`MIGRATION_PASS_2_EXIT=0`)**.
3. **Backup & Restore (`mysqldump --routines --single-transaction`):** **PASS**
   - Tạo dump `76.418 bytes`, exit `0`; khôi phục vào `muabandocu_audit_restore` exit `0`, khớp toàn bộ bảng (`users=5, orders=15, coupons=2, notification_reads=0`).
4. **Khôi phục lỗi giữa chừng (Step 4E — tiêm lỗi SQL trước `sp_apply_migration_002`):** **PASS (kèm lưu ý vận hành DDL)**
   - Chạy lỗi trả `MID_FAIL_EXIT=1` (`ERROR 1146 Table 'non_existent_table_boom' doesn't exist`).
   - Do MySQL tự **implicit commit** với lệnh DDL (`ALTER TABLE`), 5 bảng đã chuyển sang `InnoDB` (`non_innodb_after_fail=0`) trong khi `has_subtotal=0` (migration dở dang).
   - Chạy lại file `002_production_remediation.sql` chuẩn phục hồi thành công (`RECOVER_WITH_CLEAN_002_EXIT=0`, `has_subtotal_after_recover=1`), chứng minh script có tính idempotent dù không rollback được DDL giữa chừng.

---

## 4. Kiểm thử Đồng thời (`curl_multi_exec`), API & DB E2E

- **C1 (8 luồng song song đặt COD cùng 1 sản phẩm `stock=1`):** **PASS (`wins=1, rejects=7, final_stock=0`)**
- **C2 (8 luồng song song dùng 1 coupon `usage_limit=1`):** **PASS (`wins=1, rejects=7, used_count=1`)**
- **C3 (8 luồng song song phát lại cùng 1 VNPay IPN `00` hợp lệ):** **PASS (`RspCode={"00":1, "02":7}, final_stock=1` từ 2)**
- **D4 (VNPay IPN mã thất bại `24`):** **PASS** (trả `RspCode=00` theo chuẩn VNPay ACK và giải phóng `coupons.used_count: 1 -> 0`)
- **D5 (IDOR `/order-details`):** **PASS** (người dùng khác bị chặn redirect `302`, không lộ `order_number`), nhưng lỗi redirect đích về `order_history.php` gây `404` trên trình duyệt.
- **Tất cả lỗi khác (`RA-01..RA-05`):** đã liệt kê chi tiết tại [FINDINGS_AND_REPRO.md](FINDINGS_AND_REPRO.md).

---

## 5. Chất lượng Vận hành (Lighthouse, Browser E2E, `EXPLAIN` & Log Hygiene)

### Browser E2E thực tế (`browser` subagent trên `http://127.0.0.1:18080`, xác minh đối chiếu `BROWSER_HOST_FACTS`)
- **`visited_origins`:** `http://127.0.0.1:18080` (`blocked_origins: none`, screenshot cuối: `browser_evidence/.../final_step_62.png`).
- **Desktop `1280x800`:** Trang chủ `HTTP 200` (0 console errors), nhưng Tab keyboard focus mất viền outline ở nút `"Tìm kiếm"` và `"Tài khoản"`; Đăng ký & đăng nhập hoạt động; `/product?id=22` thêm giỏ thành công (`200`) nhưng **cart badge header không cập nhật ngay**; `/cart` dính **`Uncaught SyntaxError: Unexpected end of input` (`/cart:893`)**; `/checkout` load được tỉnh/phường (`provinces.open-api.vn` v2 trả `200`, 35 tỉnh / 169 phường xã) nhưng **radio COD bị `disabled`**, `logo-vnpay.png` lỗi `404/ERR_BLOCKED_BY_ORB`, `mobile-checkout-page.css` fail; `/order-details?id=1` redirect ra **`404 /order_history.php`**; Chat widget gửi `Audit & Test = OK` hiển thị an toàn, lưu qua chuyển trang.
- **Mobile `390x844` (`/`, `/cart`, `/orders`):** Không tràn ngang (`0px horizontal scroll`, `HTTP 200`), lỗi nhỏ: `<footer>` tràn 15px nhưng bị clip, nút chat nổi đè bản quyền footer, thanh sticky giỏ hàng che phần đáy.

### Chrome Lighthouse CLI (`--headless=new`)
| Trang | Performance | Accessibility | Best Practices | SEO | LCP | FCP | TBT | CLS | Các audit bị trừ điểm chính |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `/` | `97` | `89` | `96` | `83` | `2.3 s` | `1.9 s` | `0 ms` | `0.002` | `color-contrast`, `landmark-one-main`, `link-name`, `meta-description`, `robots-txt`, `errors-in-console` |
| `/products` | `95` | `87` | `96` | `83` | `2.5 s` | `2.2 s` | `40 ms` | `0` | Thêm `heading-order` và `max-potential-fid` |

### Tải đồng thời 20 luồng & SQL `EXPLAIN`
- **20 concurrent GET `/`:** `20/20 HTTP 200`, `p50 = 104.12 ms`, `p95 = 162.38 ms`.
- **20 concurrent GET `/products`:** `20/20 HTTP 200`, `p50 = 87.30 ms`, `p95 = 104.94 ms`.
- **`EXPLAIN` truy vấn lõi:**
  - `products_list`: `p:type=ALL, key=NULL, rows=30` (**full table scan**, thiếu composite index `(status, stock_quantity, created_at)`).
  - `notifications_unread`: `n:type=ref_or_null, key=fk_notifications_user, rows=88 | nr:type=eq_ref, key=PRIMARY, rows=1` (có dùng index).
  - `chat_box`: `b:type=ref, key=fk_box_chat_user, rows=1 | m:type=ALL, key=NULL, rows=24` (`messages` full scan khi không có filter/index tốt).
  - `orders_buyer`: `orders:type=ALL, key=NULL, rows=14` (**full table scan** khi bảng nhỏ; cần kiểm tra hiệu năng khi dữ liệu lớn).
- **Vệ sinh Log:** `logs/payment_debug.log` (`77.893 bytes`), `apache/logs/error.log` (`60.522 bytes`), `mysql-error.log` (`3.275 bytes`) đều **`has_secret=NO`** (không rò secret QA HMAC mới); `payment_debug.log` có 1 dòng `PDOException`/`Fatal` cũ.
