# Khuyến Nghị Phương Án Tối Ưu & Kiến Trúc Mục Tiêu

## 1. Kết luận khuyến nghị: **Phương án 2 — `CORE REBUILD / HYBRID` (Tái thiết phần lõi, giữ tài sản có giá trị)**

Dựa trên bằng chứng kiểm toán và thực nghiệm trong dự án `D:\website\WebMuaBan`, **Phương án 2** đạt cân bằng tối ưu giữa **tính an toàn cấu trúc lâu dài** và **chi phí triển khai thực tế**:

1. **Vì sao loại bỏ `REPAIR` thuần túy (Phương án 1) cho vận hành lâu dài:**
   - Ngay cả khi vá xong hết `F-01`..`F-19`, kiến trúc repo-root làm `DocumentRoot` + 30+ script `.php` tự thực thi riêng lẻ vẫn khiến **chỉ một lần quên `requirePostAndCsrf()` hoặc `requireAdminJson()` ở tính năng mới sẽ tái phát lỗ hổng Critical**.
   - Các tệp siêu lớn (`ThemeCustomizationView.php` 1,607L, `DashboardView.php` 1,195L, `Product_detail.php` 1,000L, `ThemeController.php` 931L) làm AI dễ mất ngữ cảnh và sinh code trùng lặp.
2. **Vì sao chưa cần `FULL REBUILD` từ số 0 (Phương án 3) trừ khi dự án là sản phẩm thương mại dài hạn (>1 năm / nhiều dev):**
   - Toàn bộ phần giao diện khách hàng/admin (`Bootstrap 5` + `Tailwind` + `Chart.js` + `checkout_address.js` + `Firebase Auth` + 22 bảng `InnoDB` + `WP-1` security helpers + `tests/`) đều **tái sử dụng được ngay**, giúp tiết kiệm ~50–60% công sức so với đập đi viết lại từ đầu.
3. **Ngưỡng rẽ nhánh cho người quyết định:**
   - **Chọn Phương án 1 (`REPAIR`)** NẾU đây là đồ án/bản demo ngắn hạn cần chốt gấp trong vài ngày và tận dụng ngay `WP-1` đã xong để hoàn thành `WP-2`..`WP-7` tối thiểu.
   - **Chọn Phương án 2 (`CORE REBUILD` — ĐỀ XUẤT MẶC ĐỊNH)** NẾU tiếp tục vận hành thật hoặc phát triển thêm tính năng bằng AI mà vẫn muốn giữ bộ giao diện & CSDL hiện có.
   - **Chọn Phương án 3 (`FULL REBUILD` Laravel 12)** NẾU xác định đầu tư sản phẩm thương mại dài hạn với team nhiều người và sẵn sàng bỏ toàn bộ code PHP hiện tại để xây mới theo chuẩn Laravel.

---

## 2. Đánh đổi (Trade-offs) phải chấp nhận ở Phương án 2

| Khía cạnh | Được gì | Hy sinh / Rủi ro phải quản trị |
| --- | --- | --- |
| **Bảo mật & Webroot** | Cô lập hoàn toàn `app/`, `config/`, `logs/`, `vendor/` ngoài `DocumentRoot` (`public/`); Middleware tự động ép Auth + CSRF + Admin DB check | Cần cập nhật URL gọi từ ~15 tệp JS/form (chủ yếu đổi `/app/Controllers/...` & `/app/Models/...` về `/api/...` hoặc `/checkout/...`) |
| **Thanh toán & Kho** | Gộp `create_payment`, `return`, `ipn`, `CancelOrder`, `ReOrder`, `coupons` về `CheckoutOrderService` + `PaymentConfirmationService` có `FOR UPDATE` | Phải chạy migration `002` chuyển 5 bảng `MyISAM` -> `InnoDB` và thêm cột đối soát trên `orders` trước khi bật |
| **Công sức đã làm (`WP-1`/`WP-2`)** | Giữ nguyên toàn bộ `saveUploadedImage()`, `resolveContainedPath()`, `Auth` SHA-256 reset + session regeneration, `FrontendThemeRenderer` sanitizer, bộ test `tests/` | Một phần CSRF wiring thủ công ở từng controller rời sẽ được thay bằng `CsrfMiddleware` tập trung (đơn giản hơn, an toàn hơn) |

---

## 3. Kiến trúc mục tiêu cho Phương án 2 (`CORE REBUILD`)

### 3.1. Luồng xử lý Request qua 1 Front Controller duy nhất

```mermaid
flowchart TD
    Client["Browser / VNPay Webhook / Cron"] --> PublicRoot["DocumentRoot = public/ (duy nhất)"]
    PublicRoot --> Static["public/assets/* & public/uploads/* (chặn tuyệt đối .php)"]
    PublicRoot --> FrontCtrl["public/index.php (Front Controller duy nhất)"]
    FrontCtrl --> Router["Router (FastRoute/Slim 4 hoặc PSR-4 Router gọn)"]
    Router --> MwErr["Middleware 1: ErrorHandler (JSON/HTML chuẩn, ẩn stacktrace ở prod)"]
    MwErr --> MwAuth["Middleware 2: Auth & Role Guard (Verify DB users.role + active)"]
    MwAuth --> MwCsrf["Middleware 3: CsrfMiddleware (Bắt buộc POST/PUT/DELETE; miễn riêng HMAC VNPay IPN)"]
    MwCsrf --> Ctrl["Thin Controllers (app/Http/Controllers/*)"]
    Ctrl --> Svc["Domain Services (app/Services/* — Transaction + Lock + Business Rules)"]
    Svc --> Repo["Repositories / Models (app/Models/* — Pure PDO, KHÔNG chứa HTML/HTTP)"]
    Repo --> DB[("MySQL 8.x/9.x InnoDB 100%")]
    Ctrl --> View["PHP Views / Partials (app/Views/* — escape mặc định e())"]
```

### 3.2. Cấu trúc thư mục đề xuất

```text
public/                          # Apache DocumentRoot duy nhất (không còn .htaccess lộ app/)
  index.php                      # Front Controller thống nhất Web + Admin + API + Webhook
  robots.txt, sitemap.php, health.php
  assets/                        # CSS, JS (đã bỏ jQuery 1.11.3), images, uploads/avatars
  uploads/                       # Ảnh sản phẩm/banner (deny .php bằng VHost + .htaccess)
app/
  Http/
    Middleware/                  # ErrorMiddleware, AuthMiddleware, AdminDbMiddleware, CsrfMiddleware
    Controllers/                 # Web/, Admin/, Api/, Webhook/ (mỗi controller <= 250 dòng)
  Services/
    AuthService.php              # Login, Firebase verify, SHA-256 reset token
    MediaUploadService.php       # Kế thừa saveUploadedImage() + resolveContainedPath()
    CheckoutOrderService.php     # Tính giá DB, chặn tự mua, khóa kho + coupon InnoDB
    PaymentConfirmationService.php # Xác minh HMAC + vnp_Amount + idempotent paid/sold
    OrderLifecycleService.php    # Cancel + Restock + Reorder nguyên tử
    NotificationService.php      # Queue InnoDB + notification_reads
  Models/                        # Pure DB access (không echo/exit/$_POST/header)
  Views/                         # layouts/ (main, admin), partials/, pages/ (tách khỏi mega-files)
config/                          # Đọc từ .env / PaaS env (nằm ngoài DocumentRoot)
data/migrations/                 # 001_base, 002_innodb_and_remediation.sql
tests/                           # Giữ & mở rộng Security, CsrfXss, PaymentInventory, FunctionalFlows
```

### 3.3. Thiết kế Transaction Thanh toán & IPN (Khắc phục triệt để `F-06`, `F-08`, `F-09`)

```mermaid
sequenceDiagram
    actor Buyer
    participant UI as CheckoutController
    participant Svc as CheckoutOrderService
    participant DB as MySQL InnoDB
    participant VNPay as VNPay Gateway
    participant IPN as PaymentConfirmationService

    Buyer->>UI: POST /checkout (selected_ids, coupon_code)
    UI->>Svc: placeOrder(buyerId, items, coupon)
    Svc->>DB: BEGIN TRANSACTION
    Svc->>DB: SELECT products WHERE id IN (...) FOR UPDATE
    Note over Svc,DB: Chặn nếu user_id == buyerId hoặc stock < qty; dùng giá products.price
    Svc->>DB: UPDATE coupons SET used_count = used_count + 1 WHERE id=? AND used_count < usage_limit
    Svc->>DB: INSERT orders (pending) + order_items
    Svc->>DB: COMMIT
    UI-->>Buyer: Redirect sang VNPay (vnp_Amount = total_amount * 100)
    VNPay->>IPN: GET /payment/vnpay/ipn + GET /payment/vnpay/return
    IPN->>DB: BEGIN TRANSACTION
    IPN->>IPN: Verify HMAC-SHA512 + check intval(vnp_Amount) === round(total_amount*100)
    IPN->>DB: SELECT * FROM orders WHERE order_number=? FOR UPDATE
    alt payment_status == 'pending' & ResponseCode == '00'
        IPN->>DB: UPDATE products SET stock_quantity = stock_quantity - qty, status = IF(stock=0,'sold',status)
        IPN->>DB: UPDATE orders SET payment_status='paid', status='confirmed'
    end
    IPN->>DB: COMMIT
```

### 3.4. Lộ trình cắt chuyển an toàn (Strangler Cutover — không đập vỡ hệ thống)

1. **Pha 1 (1–2 ngày):** Đóng bộ `WP-2` đang dở + chạy migration `002` (5 bảng `MyISAM` -> `InnoDB`, bảng `notification_reads`, cột `orders` & `user_logs.details`).
2. **Pha 2 (2–3 ngày):** Dựng `public/index.php` Front Controller + 4 Middleware + `MediaUploadService` + `CheckoutOrderService` + `PaymentConfirmationService` + `OrderLifecycleService` (giải quyết dứt điểm nút thắt `FT-07`/`FT-08`/`FT-09`/`FT-12`).
3. **Pha 3 (2–3 ngày):** Chuyển toàn bộ endpoint Ajax còn lại (đặc biệt 7 file `app/Models/*`) về `app/Http/Controllers/`, cập nhật URL gọi trong JS, rồi khóa `DocumentRoot` Apache strictly chỉ vào `public/`.
4. **Pha 4 (1–2 ngày):** Tách mega-view (`ThemeCustomizationView`, `DashboardView`, `Product_detail`), dọn 100% file `REMOVE` và chạy full regression (`tests/run_all.php` + E2E trình duyệt).
