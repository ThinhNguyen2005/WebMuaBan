# EXT-01 (`F-20.1`) — Tài liệu Bàn giao cho Chủ Dự án: Thu hồi Secret & Phân biệt Firebase Keys

> [!IMPORTANT]
> Tài liệu này **không chứa bất kỳ secret, token, mật khẩu hay dữ liệu nhạy cảm thô nào**. Toàn bộ thông tin xác thực thật từng lộ trong lịch sử Git cũ (`c0f06de`, `3a0ede1`, `159ec0d` và các nhánh đã push trước khi tái cấu trúc) phải do **chủ dự án** tự thu hồi/xoay vòng trực tiếp trên từng nhà cung cấp bên ngoài trước khi Go-Live Public.

---

## 1. Bối cảnh & Trạng thái Hiện tại (`F-20.1` — `blocked_external`)

- Mã nguồn ở working tree hiện tại (`WP-1`..`WP-13` và `RC-staging-validation`) đã loại bỏ secret cứng khỏi `config/config.php` và đọc từ biến môi trường / `.env` (`F-03.3`, `WP-1`, `WP-12`).
- Các cổng chặn trước đây trên Docker/CI (`RA-06`, `RA-06.4`) **đã đạt `verified_staging`** sau kiểm chứng Docker Staging + Ubuntu 24.04 CI (`.agents/remediation/evidence/RC-staging-validation.md`).
- Tuy nhiên, theo nguyên tắc Zero-Trust, mọi secret từng xuất hiện trong lịch sử Git đều phải xem như **đã bị lộ** dù đã xóa khỏi `HEAD`. Do đó `F-20.1` vẫn giữ trạng thái **`blocked_external`** cho tới khi chủ dự án hoàn tất thu hồi/xoay vòng các khóa thật ở bên dưới.

---

## 2. Phân biệt Chính thức: Firebase Web API Key vs Service Account Private Key

Căn cứ theo tài liệu chính thức của Firebase ([API keys for Firebase](https://firebase.google.com/docs/projects/api-keys) và [Firebase FAQ](https://firebase.google.com/support/faq)):

| Tiêu chí | Firebase Web API Key (`apiKey: "AIza..."` trong `login.php:482`, `register.php:509` / `FIREBASE_WEB_API_KEY`) | Firebase Admin SDK Service Account Private Key (`config/firebase_admin_sdk.json`, `FIREBASE_CREDENTIALS`, `FIREBASE_SERVICE_ACCOUNT_JSON`) |
| --- | --- | --- |
| **Bản chất** | **Định danh công khai phía client ("Public by design")**: chỉ định danh project `shoptnd-ac1b6` và ứng dụng web khi gọi Google/Firebase API từ trình duyệt; **không** cấp quyền quản trị và **không** dùng để xác thực/phân quyền đọc-ghi CSDL backend. | **Secret đặc quyền backend** (chứa `private_key` RSA PEM của service account `firebase-adminsdk-*`): cấp toàn quyền quản trị Firebase Admin (xác minh/tạo/sửa user, bỏ qua Security Rules). |
| **Mức độ khẩn cấp** | Trung bình — không cần ẩn như password backend nếu đã giới hạn đúng cách; chỉ tạo key mới nếu Cloud Monitoring ghi nhận lạm dụng quota hoặc từng gắn API ngoài Firebase không giới hạn. | **CỰC KỲ KHẨN CẤP (Bắt buộc thu hồi ngay)** nếu file JSON từng tồn tại hoặc bị lộ trước/tại các commit cũ. |
| **Hành động bắt buộc** | **Không** cần xem như secret backend, nhưng **BẮT BUỘC cấu hình Application Restrictions (HTTP Referrer) + API Restrictions** trong Google Cloud Console và Authorized Domains trong Firebase Console. | **BẮT BUỘC Revoke/Delete key ID cũ** trong Google Cloud Console -> IAM & Admin -> Service Accounts -> Keys, tạo JSON mới và lưu **ngoài repository / ngoài `public/`**. |

---

## 3. Hướng dẫn Từng bước Thu hồi & Xoay vòng cho Chủ Dự án

### Bước A — Firebase Admin SDK Service Account Private Key (Thu hồi Bắt buộc)
1. Đăng nhập **Google Cloud Console** (chọn project `shoptnd-ac1b6`) hoặc **Firebase Console -> Project Settings -> Service accounts**.
2. Vào **IAM & Admin -> Service Accounts**, chọn tài khoản dịch vụ `firebase-adminsdk-*@shoptnd-ac1b6.iam.gserviceaccount.com` -> tab **Keys**.
3. Kiểm tra danh sách key hiện tại: **Delete** (thu hồi vĩnh viễn) mọi JSON private key cũ được tạo từ trước thời điểm đóng băng Release Candidate.
4. Nhấn **Add Key -> Create new key -> JSON** để tải khóa mới.
5. Triển khai khóa mới an toàn trên server Staging/Production:
   - Cách 1 (File mount ngoài webroot): lưu ngoài `public/` (ví dụ `/etc/secrets/firebase_admin_sdk.json`, `chmod 600`), trỏ `FIREBASE_CREDENTIALS=/etc/secrets/firebase_admin_sdk.json` trong `.env`. (Nếu đặt cục bộ tại `config/firebase_admin_sdk.json`, tệp này đã được `.gitignore` chặn commit).
   - Cách 2 (Secret Manager / PaaS env): nạp nội dung JSON một dòng vào biến môi trường `FIREBASE_SERVICE_ACCOUNT_JSON`.

### Bước B — Giới hạn Firebase Web API Key (`AIza...`) & Authorized Domains
1. Vào **Google Cloud Console -> APIs & Services -> Credentials**, mở Browser/Web API Key của project `shoptnd-ac1b6`.
2. Tại **Application restrictions**, chọn **Websites** và chỉ cho phép HTTP referrers chính thức:
   - `https://<ten-mien-chinh-thuc>/*`
   - `https://shoptnd-ac1b6.firebaseapp.com/*`
   - (Khuyến nghị tách project/key riêng cho môi trường dev nếu cần giữ `http://localhost/*`).
3. Tại **API restrictions**, chọn **Restrict key** và **chỉ** cho phép các API Firebase Auth Web cần thiết (`Identity Toolkit API`, `Token Service API`, `Firebase Installations API`). Tuyệt đối **không** mở quyền cho Maps/Places, Gemini Developer API hay các Google Cloud API tính phí khác trên key công khai này.
4. Vào **Firebase Console -> Authentication -> Settings -> Authorized domains**, xóa các domain test không còn dùng, chỉ giữ domain production chính thức và `shoptnd-ac1b6.firebaseapp.com`; bật App Check nếu triển khai công khai quy mô lớn.

### Bước C — VNPay Merchant (`VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`) (Thu hồi Bắt buộc)
- **Lý do khẩn cấp:** Endpoint IPN (`/webhooks/vnpay/ipn`) dùng `VNPAY_HASH_SECRET` để xác thực chữ ký HMAC-SHA512. Nếu khóa cũ còn hiệu lực, bất kỳ ai đọc được lịch sử Git đều có thể giả mạo callback `RspCode=00` xác nhận đơn đã thanh toán.
1. Đăng nhập cổng quản trị **VNPay Merchant Portal** (Sandbox và/hoặc Production) hoặc liên hệ đầu mối kỹ thuật VNPay yêu cầu **cấp mới / xoay vòng `VNPAY_HASH_SECRET`** (và `VNPAY_TMN_CODE` nếu thay đổi mã terminal).
2. Vô hiệu hóa chuỗi `HashSecret` cũ ngay sau khi cắt chuyển sang secret mới.
3. Cập nhật vào biến môi trường runtime (`.env` / Secret Manager trên server, **không commit vào Git**):
   - `VNPAY_TMN_CODE=<NEW_TMN_CODE>`
   - `VNPAY_HASH_SECRET=<NEW_HASH_SECRET>`
   - `VNPAY_URL=https://sandbox.vnpayment.vn/paymentv2/vpcpay.html` (hoặc URL production khi Go-Live)
   - `VNPAY_RETURN_URL=https://<domain>/app/Controllers/payment/return.php`
   - `APP_URL=https://<domain>/` và `TRUSTED_HOSTS=<domain>`

### Bước D — Gmail / SMTP App Password (`SMTP_USERNAME`, `SMTP_PASSWORD`) (Thu hồi Bắt buộc)
> [!NOTE]
> `app/Models/EmailService.php` đọc các biến **`SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`** (khớp `.env.example`).
1. Truy cập **Google Account -> Security -> 2-Step Verification -> App passwords** của tài khoản gửi mail cũ (hoặc nhà cung cấp transactional SMTP).
2. Xóa (**Delete / Revoke**) App Password cũ từng dùng trong dự án.
3. Tạo App Password mới (hoặc chuyển sang SMTP chuyên dụng như Resend/SES/Mailgun cho production).
4. Cập nhật trong `.env` / Secret Manager: `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`.

### Bước E — Tài khoản CSDL MySQL Production (`DB_USER`, `DB_PASS`) (Xoay vòng Bắt buộc)
1. Tuyệt đối **không mở cổng `3306` ra Internet công cộng**; chỉ cho phép kết nối từ mạng nội bộ ứng dụng hoặc qua TLS (`DB_SSL=true`).
2. Đổi mật khẩu toàn bộ user MySQL từng xuất hiện hoặc dùng chung mật khẩu từ lịch sử commit.
3. Tạo user runtime theo nguyên tắc tối thiểu quyền cho ứng dụng web (chỉ `SELECT, INSERT, UPDATE, DELETE` trên `muabandocu.*`), tách riêng với user quản trị chạy DDL migration `002`/`003`.
4. Cập nhật `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` (hoặc `MYSQL_URL`) vào `.env` / Secret Manager.

### Bước F — Cron Secret Nội bộ (`CRON_SECRET_KEY`)
1. Sinh khóa ngẫu nhiên mới dài ít nhất 64 ký tự hex (`openssl rand -hex 32`).
2. Nạp vào `CRON_SECRET_KEY` trong `.env`; ưu tiên gọi cron qua CLI (`php /var/www/html/app/Cron/*.php`) thay vì mở qua HTTP.

---

## 4. Xác nhận Hậu kiểm & Dọn Lịch sử Git (Tùy chọn sau khi Đã Thu hồi)

1. **Xác nhận lại trên Staging thật** với bộ secret mới: `/health.php` trả `HTTP 200 {"status":"ok","db":"ok"}`, test đăng nhập Google (`FirebaseAuthController`), quên mật khẩu gửi email (`PasswordResetController`), và thanh toán VNPay Sandbox IPN thật.
2. **Dọn lịch sử Git (chỉ làm SAU khi mọi khóa cũ ở Mục 3 đã bị thu hồi hoàn toàn):**
   - Sao lưu mirror (`git clone --mirror ...`) trước khi thao tác.
   - Dùng `git filter-repo` (hoặc BFG Repo-Cleaner) để xóa secret lịch sử nếu muốn sạch cảnh báo GitHub Secret Scanning, phối hợp toàn nhóm `git push --force-with-lease`.
   - Bật **GitHub Secret Scanning & Push Protection** trên repository.

---

## 5. Điều kiện Mở khóa `F-20.1` trong Ledger

Chỉ cập nhật `F-20.1` từ `blocked_external` sang `verified_staging` / `verified` khi chủ dự án xác nhận đã hoàn tất xoay vòng toàn bộ khóa thật tại Mục 3 và chạy kiểm tra lại:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\.agents\skills\project-qa\scripts\validate-ledger.ps1 -Target PublicProd -StrictRelease
```
