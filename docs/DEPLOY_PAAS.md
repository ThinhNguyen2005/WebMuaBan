# Hướng dẫn Deploy WebMuaBan lên PaaS (Phương án 1: Docker + MySQL + Persistent Volume)

Tài liệu này hướng dẫn đưa dự án **PHP 8.2 + Apache + MySQL 8.0** lên mạng bằng **Railway** (khuyên dùng nhất vì hỗ trợ sẵn Dockerfile, MySQL, Volume và HTTPS tự động), kèm lưu ý cho **Render** và **Fly.io**.

---

## 1. Chuẩn bị trước khi deploy
1. Đẩy toàn bộ code mới nhất (bao gồm `Dockerfile`, `.dockerignore`, `.docker/`, `health.php`, `config/config.php`) lên GitHub.
2. Không commit `.env`, `config/firebase_admin_sdk.json`, hay ảnh test không cần thiết (đã có trong `.gitignore` và `.dockerignore`).
3. Lưu ý ảnh mặc định của sản phẩm mẫu đang nằm sẵn trong Git (`public/uploads/products/`), nhưng khi gắn Volume mới lên `/var/www/html/public/uploads`, thư mục mount trên server ban đầu sẽ **trống** — nếu cần giữ ảnh mẫu cũ, copy chúng vào Volume sau khi mount (xem Mục 4).

---

## 2. Triển khai từng bước trên Railway (Khuyên dùng)

### Bước 1: Tạo Project & Database MySQL
1. Đăng nhập [Railway](https://railway.com/), chọn **New Project** → **Deploy from GitHub repo** → chọn repo `WebMuaBan`.
2. Trong cùng Project, bấm **+ Create** → **Database** → **Add MySQL** (Railway tạo sẵn MySQL 8 và cấp các biến `MYSQL_URL`, `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD`).

### Bước 2: Gắn Persistent Volume cho ảnh upload
1. Chọn service web (`WebMuaBan`) → tab **Volumes** (hoặc **Add Volume**).
2. Đặt **Mount Path** chính xác là:
   ```text
   /var/www/html/public/uploads
   ```
   > Container `entrypoint.sh` sẽ tự tạo thư mục `products/` và cấp quyền `www-data` mỗi lần khởi động.

### Bước 3: Cấu hình biến môi trường (Variables)
Trong tab **Variables** của service web, thêm các biến sau:

| Biến | Giá trị | Ghi chú |
| --- | --- | --- |
| `APP_ENV` | `production` | Tắt `display_errors`, ẩn chi tiết lỗi DB |
| `BASE_URL` | `/` | Bắt buộc là `/` ở domain gốc |
| `DB_HOST` | `${{MySQL.MYSQLHOST}}` | Hoặc dùng `MYSQL_URL=${{MySQL.MYSQL_URL}}` |
| `DB_PORT` | `${{MySQL.MYSQLPORT}}` | Thường là `3306` |
| `DB_NAME` | `${{MySQL.MYSQLDATABASE}}` | Tên database trên Railway |
| `DB_USER` | `${{MySQL.MYSQLUSER}}` | User MySQL |
| `DB_PASS` | `${{MySQL.MYSQLPASSWORD}}` | Password MySQL |
| `VNPAY_TMN_CODE` | `<mã TMN của bạn>` | Mã sandbox hoặc production |
| `VNPAY_HASH_SECRET` | `<secret của bạn>` | Chuỗi bí mật VNPay |
| `VNPAY_URL` | `https://sandbox.vnpayment.vn/paymentv2/vpcpay.html` | Hoặc URL production khi chạy thật |
| `VNPAY_RETURN_URL` | `https://<domain-cua-ban>/app/Controllers/payment/return.php` | Cập nhật sau khi có domain |
| `FIREBASE_SERVICE_ACCOUNT_JSON` | `<nội dung JSON hoặc base64>` | Nội dung file `firebase_admin_sdk.json` |
| `SMTP_HOST` / `SMTP_PORT` / `SMTP_USERNAME` / `SMTP_PASSWORD` | Thông tin Gmail/SMTP | Nếu dùng tính năng gửi mail reset mật khẩu |

*(Nếu dùng MySQL ngoài yêu cầu TLS như Aiven/TiDB/RDS, thêm `DB_SSL=true`.)*

### Bước 4: Healthcheck & Domain HTTPS
1. Trong **Settings → Deploy → Healthcheck Path**, điền: `/health.php` (trả về HTTP 200 `{"status":"ok"}`).
2. Trong **Settings → Networking → Public Networking**, bấm **Generate Domain** (hoặc gắn Custom Domain). Railway tự cấp chứng chỉ HTTPS.

### Bước 5: Import dữ liệu MySQL
Kết nối vào MySQL cloud bằng thông số public connection trên Railway (hoặc `railway connect mysql` / MySQL Workbench / DBeaver) và import file:
1. `data/muabandocu.sql` (đã bao gồm các bảng chính và `admin_theme_settings`, `admin_theme_events`, `admin_banner_images`).
2. Nếu bảng theme chưa có dữ liệu hoặc bạn tự tạo schema trống, chạy thêm `data/migrations/create_admin_theme_tables.sql`.

---

## 3. Lưu ý nếu chọn Render hoặc Fly.io

### Render
- Chọn **New → Web Service → Runtime: Docker**.
- Health Check Path: `/health.php`.
- Render **không có MySQL managed sẵn** → tạo MySQL ngoài (Aiven / TiDB Cloud / Railway MySQL), điền `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` và bật `DB_SSL=true`.
- Cần gắn **Persistent Disk** (chỉ có từ gói trả phí) tại `/var/www/html/public/uploads`.
- File `firebase_admin_sdk.json` có thể thêm vào **Secret Files** rồi đặt `FIREBASE_CREDENTIALS=/etc/secrets/firebase_admin_sdk.json` hoặc dùng `FIREBASE_SERVICE_ACCOUNT_JSON`.

### Fly.io
- Cần tạo `fly.toml` trỏ tới `Dockerfile`, gắn `internal_port = 80`, `[mounts]` với `destination = "/var/www/html/public/uploads"`, và dùng MySQL ngoài (hoặc Fly MySQL cluster) + `fly secrets set ...` cho các biến môi trường.

---

## 4. Checklist kiểm tra sau khi lên mạng
- [ ] Truy cập `https://<domain>/health.php` trả về `{"status":"ok"}`.
- [ ] Truy cập `https://<domain>/.env`, `https://<domain>/data/muabandocu.sql`, `https://<domain>/composer.json` đều bị chặn (`403 Forbidden`).
- [ ] Trang chủ, đăng nhập, giỏ hàng hoạt động bình thường (cookie session tự động bật `Secure` qua HTTPS).
- [ ] Vào **Firebase Console → Authentication → Settings → Authorized domains** và thêm `<domain-cua-ban>` (nếu không đăng nhập Google sẽ bị chặn).
- [ ] Cập nhật `VNPAY_RETURN_URL` (và IPN URL trên cổng VNPay nếu dùng: `https://<domain>/app/Controllers/payment/ipn.php`).
- [ ] Thử đăng sản phẩm kèm ảnh, sau đó **Redeploy** lại container và kiểm tra ảnh vẫn hiển thị (xác nhận Volume hoạt động đúng).
- [ ] Nếu cần giữ các ảnh sản phẩm mẫu ban đầu trong `public/uploads/products/`, tải/copy vào Volume (ví dụ qua `railway ssh` hoặc SCP trên VPS).
