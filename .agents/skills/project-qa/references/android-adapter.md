# Hướng Dẫn Mở Rộng Kiểm Chứng Giao Diện Trên Trình Duyệt (Browser Adapter — Non-Blocking)

Khi thực hiện kiểm thử giao diện (Desktop `1280x800` & Mobile viewport `390x844`) hoặc Lighthouse:

1. **Khởi động bất đồng bộ + Kiểm tra sẵn sàng giới hạn:**
   - Bật daemon QA bằng `start-env.ps1 -ResetDb -KeepAlive -MaxKeepAliveSec 1800` (hoặc tái sử dụng instance đang khỏe bằng `-ReuseExisting`).
   - Lập tức chạy `wait-env-ready.ps1 -TimeoutSec 30` ở lệnh tách biệt để xác nhận `ENV_READY ... health=200` trước khi mở trình duyệt — **không chờ daemon thoát** và **không khởi động nhiều server QA trùng lặp**.
2. **Ủy quyền `browser` subagent (`Model: "flash"`, KHÔNG dùng `page.evaluate`):**
   - Kiểm tra `http://127.0.0.1:18080/` và các luồng mục tiêu trên Desktop (`1280x800`) và Mobile (`390x844`), thu thập console errors, network status, focus ring (`Tab`), contrast, footer clearance, và screenshot.
   - Luôn đối chiếu báo cáo subagent với thông điệp hệ thống `BROWSER_HOST_FACTS` (`visited_origins`, `blocked_origins`, `latest_screenshot`).
3. **Dọn dẹp tất yếu (`finally`):**
   - Dùng `manage_task` (`kill`) chấm dứt daemon wrapper (nếu có) và chạy `stop-env.ps1` để tắt đúng các PID `mysqld.exe`/`httpd.exe` thuộc sở hữu QA, xác nhận `ENV_STOPPED clean=True` (không chạm cổng `3306`).
