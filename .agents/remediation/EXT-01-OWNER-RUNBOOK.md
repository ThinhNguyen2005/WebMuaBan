# EXT-01 (`F-20.1`) — Tài liệu Bàn giao cho Chủ Dự án: Thu hồi Secret & Phân biệt Firebase Keys

> [!IMPORTANT]
> Tài liệu này **không chứa bất kỳ secret, token, mật khẩu hay dữ liệu nhạy cảm thô nào**. Các khóa từng xuất hiện trong lịch sử Git cũ (`c0f06de` trở về trước, trước khi tái cấu trúc và tách khỏi fork gốc) phải được kiểm soát trước khi Go-Live Public. Trong ledger, `F-20.1` vẫn giữ trạng thái **`blocked_external`** cho tới khi hoàn tất đầy đủ điều kiện phát hành Public Production.

---

## 1. Bối cảnh & Trạng thái Hiện tại (`F-20.1` — `blocked_external`)

- Mã nguồn ở working tree hiện tại (`WP-1`..`WP-13`, `RC-staging-validation`, đồng bộ Firebase mới & ẩn danh seed SQL) đã loại bỏ secret cứng khỏi `config/config.php` và đọc từ biến môi trường / `.env`.
- Kho lưu trữ `ThinhNguyen2005/WebMuaBan` đã tách khỏi mạng fork (`fork=false`), chuyển sang **`PRIVATE`**, và xác thực GitHub Actions CI thật trên `ubuntu-24.04` (`Run #47999139564`, `Run #48001498556`).
- Dữ liệu seed cá nhân còn sót trong `data/muabandocu.sql` (`notifications`, `notification_queue`, `orders`, `review_products`) đã được ẩn danh hoàn toàn ở `HEAD`.
- **Trạng thái từng nhóm tích hợp ngoài (cập nhật theo kiểm chứng thực tế):**
  - **Firebase (`webmuaban-edf7a`) — ĐÃ CÀI ĐẶT & XÁC MINH PHẦN LỚN:**
    - Đã tạo project Firebase mới **`webmuaban-edf7a`** (thay thế hoàn toàn project cũ `shoptnd-ac1b6`).
    - Web API Key mới đã bật **HTTP Referrer restrictions** (`https://webmuaban-edf7a.firebaseapp.com/*`, `http://localhost:28080/*`, `http://127.0.0.1:28080/*`, `http://localhost:8080/*`, `http://127.0.0.1:18080/*`) và **API restrictions** (chỉ `Firebase Installations API`, `Identity Toolkit API`, `Token Service API`).
    - Service Account JSON hợp lệ (`7d9709f07a...`) đã được cài tại `config/firebase_admin_sdk.json` (bị `.gitignore` chặn commit), đồng thời key thừa `d11e900f50...` đã bị xóa trên Google Cloud Console (chỉ còn 1 key active).
    - Kiểm thử trực tiếp trên QA cô lập (`127.0.0.1:28080`) đã xác nhận Google JWKS signature verification, HTTP Referrer allow/deny (`403 ACCESS_DENIED` với `https://evil.example/`), và endpoint `/api/auth/firebase` (CSRF + `sign_in_provider` boundary).
    - **Lưu ý còn lại:** Trên môi trường browser sandbox bị chặn truy cập `https://accounts.google.com`, nên chủ dự án nên bấm thử 1 lần nút **"Đăng nhập bằng Google"** bằng trình duyệt desktop thật (cùng Authorized Domains hợp lệ) và khi đưa lên domain production phải cập nhật HTTP Referrer + Authorized Domains cho tên miền thật, xóa các origin `localhost`/`127.0.0.1` dev nếu tách môi trường.
  - **VNPay — DÙNG DEMO THEO XÁC NHẬN CHỦ DỰ ÁN:**
    - Chủ dự án xác nhận hiện dùng chế độ VNPay demo (`DEMO_VNPAY_TMN` + secret CSPRNG cục bộ trong `.env` bị gitignore), **chưa** kiểm thử merchant `sandbox.vnpayment.vn` / production thật. Khi chuyển sang thu tiền thật hoặc kiểm thử VNPay Sandbox chính thức, cần cập nhật `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_RETURN_URL` từ cổng VNPay Merchant và test callback IPN HTTPS thật.
  - **Email / SMTP (`app/Models/EmailService.php`) — CẦN QUYẾT ĐỊNH TRƯỚC GO-LIVE PUBLIC:**
    - Kiểm tra lịch sử (`git show c0f06de:config/config.php`) cho thấy **không có** SMTP username/password hardcode trong commit cũ.
    - Kiểm tra thực tế `app/Models/EmailService.php`: `sendWithPHPMailer()` hiện chỉ ghi `error_log` rồi fallback sang `sendWithMailFunction()` (và `composer.json` hiện **chưa** cài `phpmailer/phpmailer`). Ở `APP_ENV=development` hệ thống log nội dung email thay vì gửi; ở `APP_ENV=production` hệ thống gọi hàm PHP `mail()`.
    - Trước khi Go-Live Public, cần có MTA nội bộ cho `mail()` trên server production hoặc bổ sung SMTP client thực tế (như PHPMailer) kèm tài khoản SMTP chuyên dụng nếu tính năng quên mật khẩu/email thông báo hoạt động ở production.
  - **MySQL / `CRON_SECRET_KEY` / Hạ tầng Production:**
    - `.env` cục bộ đã dùng `DB_PASS` và `CRON_SECRET_KEY` ngẫu nhiên 64 ký tự hex. Khi triển khai production thật, bắt buộc dùng thông tin DB production riêng, bật `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, `TRUSTED_HOSTS`, `DB_SSL`, persistent storage cho uploads, backup định kỳ và cron.

---

## 2. Phân biệt Chính thức: Firebase Web API Key vs Service Account Private Key

Căn cứ theo tài liệu chính thức của Firebase ([API keys for Firebase](https://firebase.google.com/docs/projects/api-keys) và [Firebase FAQ](https://firebase.google.com/support/faq)):

| Tiêu chí | Firebase Web API Key (`apiKey: "AIza..."` trong `login.php`, `register.php` / `FIREBASE_WEB_API_KEY`) | Firebase Admin SDK Service Account Private Key (`config/firebase_admin_sdk.json`, `FIREBASE_CREDENTIALS`, `FIREBASE_SERVICE_ACCOUNT_JSON`) |
| --- | --- | --- |
| **Bản chất** | **Định danh công khai phía client ("Public by design")**: chỉ định danh project `webmuaban-edf7a` và ứng dụng web khi gọi Google/Firebase API từ trình duyệt; **không** cấp quyền quản trị và **không** dùng để phân quyền đọc-ghi CSDL backend. | **Secret đặc quyền backend** (chứa `private_key` RSA PEM của service account `firebase-adminsdk-*`): cấp toàn quyền quản trị Firebase Admin (xác minh/tạo/sửa user, bỏ qua Security Rules). |
| **Mức độ bảo vệ** | Giới hạn **Application restrictions (HTTP Referrer)** + **API restrictions** (chỉ Firebase Auth Web APIs) trong Google Cloud Console và Authorized Domains trong Firebase Console. | Tuyệt đối không commit vào Git; lưu ngoài `public/` (`config/firebase_admin_sdk.json` cục bộ đã `.gitignore`, trên server dùng mount `/etc/secrets/...` `chmod 600` hoặc `FIREBASE_SERVICE_ACCOUNT_JSON`). |

---

## 3. Hướng dẫn Áp dụng cho Môi trường Production Thật (Khi Go-Live Public)

1. **Firebase (`webmuaban-edf7a`):** Thêm domain production `https://<domain>/*` vào HTTP Referrer allowlist (Google Cloud Credentials) và Authorized Domains (Firebase Authentication); kiểm thử 1 lần nút Google Sign-In trên trình duyệt thật. Nếu từng dùng project cũ `shoptnd-ac1b6` ở đâu khác, bảo đảm đã thu hồi toàn bộ key cũ.
2. **VNPay (nếu bật thanh toán thật / Sandbox thật):** Đăng ký / xoay `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET` trên VNPay Merchant Portal, cấu hình `VNPAY_URL` và `VNPAY_RETURN_URL=https://<domain>/app/Controllers/payment/return.php`, kiểm thử callback IPN HTTPS.
3. **Email Reset Password / Thông báo:** Quyết định dùng MTA cục bộ cho PHP `mail()` hay cài thêm `phpmailer/phpmailer` dùng SMTP thật (`SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`) trước khi mở công khai.
4. **Database & Cron Production:** Không mở cổng `3306` ra Internet; tạo user MySQL tối thiểu quyền cho runtime, bật `DB_SSL=true`, đặt `CRON_SECRET_KEY` 64 hex riêng và chạy `app/Cron/*.php` qua CLI/scheduler.
5. **Lịch sử Git (Tùy chọn):** Kho lưu trữ `ThinhNguyen2005/WebMuaBan` hiện là **PRIVATE** và seed PII trong `HEAD` đã sạch; nếu sau này chuyển thành public hoặc muốn xóa triệt để commit cũ có dữ liệu/secret lịch sử, cần sao lưu mirror rồi chạy `git filter-repo` và bật GitHub Secret Scanning + Push Protection.

---

## 4. Điều kiện Mở khóa `F-20.1` trong Ledger

Chỉ cập nhật `F-20.1` từ `blocked_external` sang `verified_staging` / `verified` khi chủ dự án xác nhận hạ tầng production, chính sách VNPay (demo hay merchant thật), email delivery và bài test đăng nhập Google trên trình duyệt thật đã hoàn tất, sau đó xác minh:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target PublicProd -StrictRelease
```
