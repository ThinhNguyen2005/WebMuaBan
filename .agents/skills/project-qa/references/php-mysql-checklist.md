# Checklist Kiểm Chứng PHP / Apache / MySQL Cô Lập

1. **Biến môi trường bắt buộc khi chạy test/server:**
   - `DB_HOST=127.0.0.1`, `DB_PORT=13307`, `DB_NAME=muabandocu_qa`, `DB_USER=root`, `DB_PASS=`
   - `BASE_URL=/`, `APP_ENV=development`, `APP_DEBUG=false`, `QA_BASE_URL=http://127.0.0.1:18080`
2. **Vì sao bắt buộc dùng Apache cho QA:**
   - `public/uploads/.htaccess` và `.docker/apache/000-default.conf` chỉ phát huy tác dụng trên Apache; `php -S` bỏ qua `.htaccess` và cho kết quả sai với các kiểm tra upload RCE / chặn thư mục `app/Models/`.
3. **Nghiêm cấm:**
   - Không kết nối cổng `3306` hoặc sửa `D:\wamp64\bin\mysql\mysql9.1.0\data`.
   - Không chạy `php.exe` thiếu `-n -c .agents/remediation/.runtime/php-qa.ini`.
