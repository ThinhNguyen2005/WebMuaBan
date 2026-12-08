# Môi trường phát triển & QA cô lập

Tài liệu này mô tả cấu hình chạy thử, kiểm thử tự động và kiểm chứng trình duyệt cô lập cho `D:\website\WebMuaBan` mà **không** đụng vào dữ liệu WAMP có sẵn (`D:\wamp64\bin\mysql\mysql9.1.0\data`, cổng `3306`) hay thông tin thật.

## 1. Công cụ đã xác minh tại máy

| Thành phần | Đường dẫn thực tế | Phiên bản / Ghi chú |
| --- | --- | --- |
| PHP CLI | `D:\wamp64\bin\php\php8.3.14\php.exe` | PHP 8.3.14 (khớp `composer.lock` yêu cầu `~8.3.0`; bắt buộc dùng `-n -c .agents/remediation/.runtime/php-qa.ini`) |
| PHP Extensions | `D:\wamp64\bin\php\php8.3.14\ext` | `pdo_mysql`, `mysqli`, `mbstring`, `fileinfo`, `gd`, `openssl`, `curl`, `intl`, `zip`, `sodium` |
| Composer | `D:\wamp64\bin\php\php8.3.14\composer.phar` | Chạy bằng PHP 8.3.14 + `php-qa.ini` |
| CA Bundle | `D:\wamp64\apps\phpmyadmin5.2.1\vendor\composer\ca-bundle\res\cacert.pem` | Dùng cho TLS nội bộ Composer/cURL |
| MySQL Server | `D:\wamp64\bin\mysql\mysql9.1.0\bin\mysqld.exe` | MySQL 9.1.0 |
| MySQL Client | `D:\wamp64\bin\mysql\mysql9.1.0\bin\mysql.exe` | Dùng để nạp schema `data/muabandocu.sql` và migration |
| Apache HTTPd | `D:\wamp64\bin\apache\apache2.4.62.1\bin\httpd.exe` | Apache 2.4.62 + `mod_rewrite.so` + `php8apache2_4.dll` |
| Node.js | `node` / `npx.cmd` | Dùng kiểm tra cú pháp JS (`node --check`) và `modern-web-guidance` |

## 2. Cổng & thư mục chạy QA cô lập

- **HTTP (Apache QA hoặc fallback PHP built-in):** `http://127.0.0.1:18080`
- **MySQL QA ephemeral:** `127.0.0.1:13307`, database mặc định `muabandocu_qa`, user `root` (rỗng mật khẩu nội bộ trên loopback `127.0.0.1`)
- **Thư mục runtime tạm (đã `.gitignore`):** `.agents/remediation/.runtime/`
  - `.agents/remediation/.runtime/php-qa.ini`
  - `.agents/remediation/.runtime/mysql-data/`
  - `.agents/remediation/.runtime/apache/` (`httpd-qa.conf`, logs, pid)
  - `.agents/remediation/.runtime/sessions/`
  - `.agents/remediation/.runtime/env.state.json`

## 3. Lệnh chuẩn (Windows PowerShell 5.1)

```powershell
# Kiểm tra tiền điều kiện
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\preflight.ps1

# Khởi động MySQL + Apache QA cô lập và nạp schema
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\start-env.ps1

# Chạy QA (Syntax / Smoke / Full)
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\run-qa.ps1 -Mode Full

# Dừng sạch tiến trình QA và giải phóng lock
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\stop-env.ps1
```

## 4. Ranh giới an toàn bắt buộc

- **KHÔNG** kết nối hay sửa dữ liệu trên cổng MySQL `3306` hoặc `D:\wamp64\bin\mysql\mysql9.1.0\data`.
- **KHÔNG** ghi khóa bí mật, mật khẩu thật, token phiên hoặc dữ liệu cá nhân thật vào `.agents/` hay `tests/`.
- **KHÔNG** chỉnh sửa lịch sử Git (`git rebase`, `git filter-branch`, force-push) hoặc đẩy lên remote `origin` khi chưa có yêu cầu trực tiếp.
- Mọi kiểm thử thanh toán/SMTP/Firebase chạy ở chế độ cô lập nội bộ (`127.0.0.1`, chữ ký sandbox/mock hoặc kiểm chứng đơn vị), không gọi dịch vụ sản xuất bên ngoài.
