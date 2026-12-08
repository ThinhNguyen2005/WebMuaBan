# Bằng chứng Kiểm toán Phát hành Độc lập (`RA-independent-audit`)

- **Phán quyết:** **`NO-GO`** (Không đủ điều kiện phát hành production)
- **Phạm vi:** Kiểm toán Zero-Trust độc lập cho `WP-1..WP-7` trên `d:\website\WebMuaBan` (`c0f06de67f6708e0dc512ba32cd84399f35307da` + working tree chưa commit).
- **Bất biến mã nguồn:** SHA-256 baseline của `332` tệp sản phẩm/hạ tầng (`app`, `public`, `config`, `data`, `tests`, `Dockerfile`, `docker-compose.yml`, `.docker`, `.github`, `.dockerignore`, `.htaccess`, `index.php`, `health.php`, `composer.json`, `composer.lock`) trước và sau kiểm toán khớp `100%` (`HASH_DIFF_COUNT=0`). Toàn bộ kịch bản probe/mutation/DB-audit chạy ở thư mục tạm ngoài workspace (`scratch\`) và trên cổng cô lập (`127.0.0.1:13307`, `127.0.0.1:18080`).

## Tóm tắt kết quả xác minh định lượng
- **Automated Test Suites (`tests/run_all.php` + `run-qa.ps1 -Mode Full`):** `202/202` assertions PASS (`6/6` suites: `SecurityBoundaries 37/37`, `CsrfAndXss 22/22`, `ArchitectureBoundaries 56/56`, `PaymentAndInventory 30/30`, `FunctionalFlows 33/33`, `ProductionQuality 24/24`); `147` PHP lint OK; `24` JS check OK; Smoke `200`, `28` bảng.
- **Mutation Testing:** `M1` (`vnp_Amount` bypass -> `MUTANT_KILLED=YES`), `M2` (xác nhận `SecurityBoundariesTest:51-58` bị chặn bởi `PolicyMiddleware` `403` do thiếu CSRF; probe có CSRF thực tế xác nhận `ProfileUserController` giữ scope theo session `VICTIM_UNCHANGED=YES`, `ATTACKER_SCOPED_TO_SELF=YES`).
- **Concurrency 8 luồng (`curl_multi_exec`):** COD last-unit (`wins=1, rejects=7, stock=0`), Coupon `usage_limit=1` (`wins=1, rejects=7, used_count=1`), VNPay IPN replay 8x (`RspCode {"00":1,"02":7}, stock=1`).
- **DB Upgrade & Backup/Restore (`13307`):** Nâng cấp schema cũ (`5` bảng `MyISAM`) -> `002_production_remediation.sql` (`0` bảng non-InnoDB, bảo toàn toàn bộ bản ghi, backfill `LEGACYORD001`, idempotent pass 2 `exit=0`, `mysqldump` `76.418` bytes restore `exit=0`, mid-migration fail `exit=1` và chạy lại `002` phục hồi `has_subtotal_after_recover=1`).
- **Composer & Docker:** `composer validate` (`exit=0`), `check-platform-reqs` (`exit=0`), `composer audit` (**`exit=1`** với `CVE-2026-54133` critical, `CVE-2026-6409`/`69246` high); Docker Engine offline (`docker version exit=1` -> live container **`BLOCKED`**); phát hiện lỗi tĩnh trong `docker-compose.yml`, `Dockerfile`, `.dockerignore`, `ci.yml`, `config.php`, `health.php`.
- **Browser E2E & Lighthouse:** Xác nhận thực trên `127.0.0.1:18080` (`BROWSER_HOST_FACTS` verified): UI `/cart:893` lỗi JS `Uncaught SyntaxError`, `/checkout` khóa cứng COD (`disabled`), `/order-details` redirect `404 /order_history.php`, badge giỏ hàng không tự tăng tại `/product?id=22`, thiếu focus indicator nút header; Lighthouse `/` (`Perf 97, A11y 89, BP 96, SEO 83`) & `/products` (`Perf 95, A11y 87, BP 96, SEO 83`).

## Tài liệu đầy đủ
- [`.agents/release-audit/INDEX.md`](../../release-audit/INDEX.md)
- [`.agents/release-audit/FINDINGS_AND_REPRO.md`](../../release-audit/FINDINGS_AND_REPRO.md)
- [`.agents/release-audit/TEST_DB_DEPLOY_QUALITY.md`](../../release-audit/TEST_DB_DEPLOY_QUALITY.md)
