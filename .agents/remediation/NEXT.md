# Next Remediation Package — `RELEASE CANDIDATE FREEZE` (`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`)

- **Trạng thái dự án:** **`RELEASE CANDIDATE FREEZE`** — dừng refactor/tính năng mới; đồng bộ vận hành & kiểm chứng phát hành.
- **Checkpoint hiện tại:** **`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`** (`Staging GO` / `Public Production NO-GO`). `WP-1`..`WP-13`, Docker Staging (`wmb_staging`), Linux CI trên GitHub-hosted runner (`ubuntu-24.04` + `mysql:8.4`), ẩn danh seed PII trong `data/muabandocu.sql`, và xác thực Firebase Admin SDK live (`webmuaban-edf7a`) đã hoàn tất.
- **Tóm tắt Ledger (`findings.jsonl`):** `83` dòng (`20` parent `F-01`..`F-20`) -> `82/83` đạt (`verified=41`, `verified_staging=41`); giữ nguyên **1 blocker ngoài mã nguồn** (`F-20.1` / `EXT-01` = `blocked_external`) cho Public Production.

## Tài liệu Bàn giao Chính thức

- **Kế hoạch Commit, Kiểm toán Pre-Commit & Cẩm nang Vận hành Tiếp quản:** [RELEASE_CANDIDATE_HANDOFF.md](RELEASE_CANDIDATE_HANDOFF.md)
- **Hướng dẫn Secret, VNPay Demo/Merchant, SMTP & Firebase Keys:** [EXT-01-OWNER-RUNBOOK.md](EXT-01-OWNER-RUNBOOK.md)
- **Bằng chứng Docker Staging & Linux CI:** [RC-staging-validation.md](evidence/RC-staging-validation.md)

## Trạng thái các Điều kiện Phát hành (Cập nhật Thực tế)

1. **Repo Private & Hosted GitHub Actions CI — ĐÃ XONG:** `ThinhNguyen2005/WebMuaBan` đã tách fork thành repo **PRIVATE** (`fork=false`), PR `#1` đã chạy pass GitHub Actions CI (`Run #47999139564`, `ubuntu-24.04`) và push sau cùng trên `release-candidate` cũng sẽ được CI kiểm chứng lại.
2. **Firebase Auth (`webmuaban-edf7a`) — ĐÃ CÀI ĐẶT & XÁC MINH SERVER-SIDE / JWKS:** Đã chuyển sang project mới `webmuaban-edf7a`, giới hạn HTTP Referrer + 3 API cho Web API Key, cài `config/firebase_admin_sdk.json` (gitignored), xóa key thừa `d11e900f50...`, xác minh live Google JWKS + Referrer guard (`403 ACCESS_DENIED` khi sai referer) + `/api/auth/firebase`. Còn 1 bước khuyến nghị: chủ dự án bấm thử nút Google Sign-In trên trình duyệt desktop thật (sandbox browser chặn `accounts.google.com`).
3. **Seed PII trong `data/muabandocu.sql` — ĐÃ ẨN DANH:** Toàn bộ tên người dùng thật, số điện thoại cá nhân và địa chỉ thật trong `notifications`, `notification_queue`, `orders`, `review_products` đã thay bằng dữ liệu demo tổng hợp.
4. **VNPay — DÙNG DEMO (`DEMO_VNPAY_TMN`) THEO XÁC NHẬN CHỦ DỰ ÁN:** `.env` cục bộ dùng credential demo ngẫu nhiên; chưa kết nối `sandbox.vnpayment.vn` hoặc merchant thật (sẽ cần trước Go-Live nếu bật thanh toán VNPay thật).
5. **Cấu hình Production, Email & Mở khóa `F-20.1` — CÒN CHỜ TRƯỚC GO-LIVE PUBLIC:**
   - Quyết định giao thức gửi email production (`app/Models/EmailService.php` hiện không có PHPMailer trong `composer.json`, `development` log ra `error_log`, `production` gọi PHP `mail()`).
   - Thiết lập server/VPS production (domain, HTTPS, `.env` chuẩn production, `DocumentRoot=public/`, persistent uploads, MySQL production + `DB_SSL`, backup, cron, monitoring `/health.php`).
   - Sau cùng mới mở khóa `F-20.1` và xác minh `validate-ledger.ps1 -Target PublicProd -StrictRelease`.
