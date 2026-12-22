# Chỉ Mục Đánh Giá Chiến Lược (`REPAIR` vs `REFACTOR` vs `REBUILD`)

Thư mục `.agents/strategy/` chứa các tài liệu quyết định kiến trúc dạng mô-đun, đọc độc lập theo từng chủ đề mà không gây tràn context cho các phiên làm việc sau.

## 1. Mục lục điều hướng

| Tài liệu | Nội dung chính | Khi nào nên đọc |
| --- | --- | --- |
| [`ASSET_CLASSIFICATION.md`](ASSET_CLASSIFICATION.md) | Phân loại toàn bộ code, bảng SQL, JS, infra vào 5 nhóm `KEEP`, `REUSE`, `REFACTOR`, `REBUILD`, `REMOVE` kèm bằng chứng | Trước khi giữ, tái sử dụng hoặc xóa bất kỳ module nào |
| [`DOMAIN_KNOWLEDGE.md`](DOMAIN_KNOWLEDGE.md) | 12 Business Rules, 6 User Flows, Design Patterns giá trị và ER Data Model (22 `InnoDB` + 5 `MyISAM`) | Trước khi thiết kế Service, Migration hoặc cổng sang framework mới |
| [`OPTIONS_EVALUATION.md`](OPTIONS_EVALUATION.md) | Phân tích chi tiết 3 phương án (`REPAIR`, `CORE REBUILD`, `FULL REBUILD Laravel`) + Bảng so sánh 7 trục | Để cân nhắc chi phí, rủi ro, bảo mật và tốc độ phát triển cùng AI |
| [`RECOMMENDATION.md`](RECOMMENDATION.md) | Khuyến nghị tối ưu (**Phương án 2: Core Rebuild**), đánh đổi chi tiết, kiến trúc mục tiêu & lộ trình Strangler | Trước khi bắt đầu triển khai giai đoạn kế tiếp |
| [`../FEATURE_MAP.md`](../FEATURE_MAP.md), [`../features/storefront.md`](../features/storefront.md), [`../features/operations.md`](../features/operations.md), [`../features/architecture.md`](../features/architecture.md) | Bản đồ sản phẩm, hành trình storefront, vận hành admin và ranh giới module runtime | Khi tra cứu luồng mua guest, dashboard hoặc module PHP cần tái sử dụng |
| [`../remediation/findings.jsonl`](../remediation/findings.jsonl) | Sổ cái 51 findings chi tiết (`F-01`..`F-20`, hiện `19 verified`, `31 open`, `1 blocked_external`) | Để đối chiếu từng lỗ hổng/khiếm khuyết cụ thể |

## 2. Trạng thái đóng băng Working Tree (tính đến khi tạm dừng)

- **Baseline commit:** `c0f06de67f6708e0dc512ba32cd84399f35307da` (`main...origin/main`).
- **Đã hoàn tất & kiểm chứng trước khi tạm dừng (`WP-1`):** Vá bảo mật phân quyền, chống RCE upload + Apache `.htaccess`, path traversal, secret/PII, session regeneration (`tests/SecurityBoundariesTest.php` đạt **`37/37 PASS`** trên Apache `127.0.0.1:18080` + MySQL `127.0.0.1:13307`).
- **Đang làm dở tại thời điểm nhận lệnh tạm dừng (`WP-2`):** Đã gắn CSRF guard cho controller/helpers, sanitize CSS/banner ở `FrontendThemeRenderer.php` và `URLSearchParams` cho chat JS; chưa xong phần thoát XSS ở `user_review_system.js` + `notifications.js` và chưa chạy lại `tests/CsrfAndXssTest.php` (`RED baseline = 2/20 passed, 18 failed`).
- **Chưa đụng chạm:** Toàn bộ `WP-3` (Schema `MyISAM` -> `InnoDB`, Thanh toán VNPay, Tồn kho, Coupon), `WP-4` (Flow hỏng, UI giả lập), `WP-5` (MVC `app/Models/`, CI), `WP-6` (Performance/SEO), `WP-7` (E2E trình duyệt). Không có tiến trình nền hay migration DB thật nào bị thay đổi.
