# Next Remediation Package — `RELEASE CANDIDATE FREEZE` (`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`)

- **Trạng thái dự án:** **`RELEASE CANDIDATE FREEZE`** — dừng toàn bộ hoạt động refactor và phát triển tính năng.
- **Checkpoint hiện tại:** **`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`** (`Staging GO` / `Public Production NO-GO`). Toàn bộ `WP-1`..`WP-13` và xác thực trên Docker Staging (`wmb_staging`, PHP `8.3.37`, Apache `2.4`, MySQL `8.4`) + Linux CI (`ubuntu:24.04` + `mysql:8.4`) đã hoàn tất.
- **Tóm tắt Ledger (`findings.jsonl`):** `83` dòng (`20` parent `F-01`..`F-20`) -> `82/83` đạt (`verified=41`, `verified_staging=41`, bao gồm `RA-06` và `RA-06.4`); chỉ còn **1 blocker bên ngoài** (`F-20.1` / `EXT-01` = `blocked_external`).

## Tài liệu Bàn giao Chính thức

- **Kế hoạch Commit, Kiểm toán Pre-Commit & Cẩm nang Vận hành Tiếp quản:** [RELEASE_CANDIDATE_HANDOFF.md](RELEASE_CANDIDATE_HANDOFF.md)
- **Hướng dẫn Thu hồi / Xoay vòng Secret & Phân biệt Firebase Keys:** [EXT-01-OWNER-RUNBOOK.md](EXT-01-OWNER-RUNBOOK.md)
- **Bằng chứng Docker Staging & Linux CI:** [RC-staging-validation.md](evidence/RC-staging-validation.md)

## 5 Điều kiện Phát hành Còn lại (Chủ dự án / DevOps Thực hiện Thủ công)

1. **`EXT-01` (`F-20.1` — Bắt buộc trước Go-Live Public):** Thu hồi/xoay vòng toàn bộ secret thật từng lộ trong lịch sử Git (Firebase Service Account private key, VNPay `TMN_CODE`/`HASH_SECRET`, SMTP App Password, MySQL production password, `CRON_SECRET_KEY`), đồng thời cấu hình HTTP Referrer & API Restrictions cho Firebase Web API Key (`AIza...`) theo [EXT-01-OWNER-RUNBOOK.md](EXT-01-OWNER-RUNBOOK.md).
2. **GitHub Actions Hosted CI:** Chủ dự án rà soát và thực hiện commit theo 7 nhóm hợp lý rồi `git push` để kích hoạt `.github/workflows/ci.yml` chạy thật trên GitHub-hosted runner.
3. **VNPay Sandbox / Production Thực tế:** Chạy thử thanh toán đầu-cuối với cổng `sandbox.vnpayment.vn` thật và URL callback công khai HTTPS để xác thực IPN/Return với merchant credentials mới.
4. **Firebase Auth & SMTP Thực tế:** Thử nghiệm đăng nhập Google (`FirebaseAuthController.php` với `FIREBASE_CREDENTIALS` / `FIREBASE_SERVICE_ACCOUNT_JSON` thật) và gửi email đặt lại mật khẩu / thông báo qua SMTP thật (`SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`).
5. **Cấu hình Production & Vận hành:** Thiết lập `.env` chuẩn production (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `TRUSTED_HOSTS`, `DB_SSL`), Apache `DocumentRoot=public/`, persistent volumes kèm `.htaccess`, lịch cron (`expire_orders_cron.php`, `send_notifications_cron.php`, `check_abandoned_carts_cron.php`), backup định kỳ và cảnh báo `/health.php`, sau đó mới mở khóa `F-20.1` và xác minh `validate-ledger.ps1 -Target PublicProd -StrictRelease`.
