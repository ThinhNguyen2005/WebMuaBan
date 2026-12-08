# Đánh Giá 3 Phương Án Chiến Lược: `REPAIR` vs `CORE REBUILD` vs `FULL REBUILD`

Mỗi phương án được đánh giá dựa trên hiện trạng thực tế (`50` files đang có thay đổi `WP-1`/`WP-2` trong working tree, `WP-1` đã đạt `37/37 PASS`, `WP-3`..`WP-7` chưa triển khai) và dữ kiện kiến trúc từ `codebase-memory-mcp` + Context7.

---

## 1. Phương án 1 — `REPAIR` (Sửa chữa trực tiếp trên kiến trúc hiện tại)

- **Cách làm:** Tiếp tục lộ trình `WP-2` -> `WP-7` tại chỗ: giữ cấu trúc đa điểm vào (`public/index.php`, `public/admin/index.php`, file `.php` trong `app/Controllers/**`), dời 7 endpoint từ `app/Models/` sang `app/Controllers/`, chạy migration `002` chuyển 5 bảng `MyISAM` sang `InnoDB`, bổ sung `PaymentConfirmationService`, sửa bug JS/UI/SEO và dọn file chết.
- **Tận dụng working tree hiện tại:** **100%** công sức `WP-1` + `WP-2` + bộ test `tests/` đều giữ nguyên.
- **Điểm yếu cấu trúc còn sót lại:**
  - `DocumentRoot` Apache vẫn trỏ vào **thư mục gốc repo** (`.docker/apache/000-default.conf`), phải duy trì nhiều quy tắc chặn danh sách đen (`data/`, `logs/`, `vendor/`, `app/Models/`) thay vì cô lập vật lý chỉ `public/` ra ngoài mạng.
  - Nhiều view Admin/Product vẫn dài **1.000–1.607 dòng** (`ThemeCustomizationView.php`, `DashboardView.php`, `Product_detail.php`) pha trộn SQL/HTML/JS trong cùng 1 tệp.
  - Không có **Middleware pipeline** bắt buộc ở cấp khung: chỉ cần một lần vibe-coding thêm endpoint `.php` mới trong `app/Controllers/`, tác giả hoàn toàn có thể quên `requirePostAndCsrf()` hoặc `requireAdminJson()`.

---

## 2. Phương án 2 — `CORE REBUILD / HYBRID` (Tái thiết phần lõi, giữ tài sản có giá trị)

- **Cách làm:** Giữ toàn bộ tài sản `KEEP` & `REUSE` (22 bảng `InnoDB` + migration `002`, quy tắc nghiệp vụ `DOMAIN_KNOWLEDGE.md`, `FirebaseAuthController`, `saveUploadedImage()`, `checkout_address.js`, CSS tokens, `tests/TestHarness.php`), nhưng **thay hẳn phần lõi vận hành**:
  1. **Webroot Isolation:** Đưa `DocumentRoot` chỉ vào **`public/`** (`public/index.php` cho HTTP web + API + webhook); **không một tệp PHP nào dưới `app/` hay `config/` có thể truy cập trực tiếp qua URL**.
  2. **Front Controller & Middleware Pipeline:** Dựng Router + PSR-15/Middleware đơn giản (có thể dùng **Slim 4** `/websites/slimframework_v4` hoặc micro-router PSR-4 thuần <= 300 dòng, chọn khi bắt đầu thực thi) ép **4 lớp mặc định**: Error Handler (ẩn chi tiết ở production) -> Session/Auth Guard -> DB Role Guard (khu `/admin`) -> Global CSRF Guard (chỉ ngoại lệ webhook chữ ký HMAC `/payment/vnpay/ipn`).
  3. **Transactional Service Layer:** Gom toàn bộ nghiệp vụ rủi ro cao vào `app/Services/`: `CheckoutOrderService`, `PaymentConfirmationService` (`SELECT ... FOR UPDATE`), `CouponService`, `OrderLifecycleService`, `NotificationService` (hàng đợi `InnoDB` + `notification_reads`).
  4. **Chia nhỏ View/JS:** Tách mega-view (1.000–1.600 dòng) thành layout + partials nhỏ; chuẩn hóa `assetUrl()` (`filemtime()`), `escapeHtml()` và polling thông minh.

---

## 3. Phương án 3 — `FULL REBUILD` (Xây dựng website mới hoàn toàn trên Framework chuẩn — Laravel 12)

- **Cách làm:** Khởi tạo dự án mới hoàn toàn trên **Laravel 12** (`/laravel/docs`: Router + Middleware mặc định, Eloquent ORM + `DB::transaction()->lockForUpdate()`, Blade Templates có sẵn `{{ }}` auto-escape chống XSS & `@csrf`, Sanctum/Session Auth, Queue + Scheduler chuẩn hóa, PHPUnit/Pest test suite), và chỉ port **Data Model (qua Migrations/Seeders)** + **12 Business Rules** + giao diện HTML/CSS sang Blade components.
- **Ưu điểm dài hạn:** Chuẩn công nghiệp 100%, loại bỏ toàn bộ nợ kỹ thuật tích tụ (`Auth.php` 654L, `ThemeCustomizationView` 1,607L, trộn Bootstrap + Tailwind Play CDN), IDE/AI cực kỳ am hiểu Laravel.
- **Nhược điểm & rủi ro ngắn hạn:** Đòi hỏi viết lại toàn bộ ~150+ tệp giao diện/controller, bỏ phần lớn code PHP hiện tại (trừ logic nghiệp vụ, schema và assets CSS/ảnh), thời gian tới bản chạy lại đầy đủ dài nhất (cao gấp 2.5–3.5x so với Phương án 1).

---

## 4. Bảng so sánh 7 tiêu chí

*(Chi phí/Thời gian mang tính tương đối theo quy mô ~14 tính năng đã kiểm toán; 1 = Rất thấp/Kém, 5 = Tối ưu/Cao nhất cho chất lượng, riêng Chi phí & Rủi ro ghi rõ Thấp/Trung bình/Cao.)*

| Tiêu chí đánh giá | Phương án 1: `REPAIR` (Tại chỗ) | Phương án 2: `CORE REBUILD` (Lai — Thay lõi) | Phương án 3: `FULL REBUILD` (Laravel mới) |
| --- | --- | --- | --- |
| **Chi phí & Thời gian triển khai tương đối** | **Thấp (1x)** — Hoàn tất `WP-2`..`WP-7` nhanh | **Trung bình (1.6x–2.0x)** — Viết lại lõi + nối từng module | **Cao (3.0x–4.0x)** — Viết lại 100% Controller/View/Auth/Migration |
| **Độ phức tạp chuyển đổi** | **Thấp** — Giữ luồng hiện hành | **Trung bình** — Cần giữ tương thích URL/route khi cắt từng tính năng | **Trung bình–Cao** — Phải port toàn bộ UI Tailwind + Bootstrap + JS |
| **Rủi ro hồi quy (Regression Risk)** | **Trung bình–Cao** — Sửa rải rác 50+ tệp dễ sót caller ẩn (`/modules/order/*`, `cart` vs `carts`) | **Thấp–Trung bình** — Có thể chuyển theo Strangler từng nhóm (`Checkout/Payment` trước) + giữ `tests/` | **Cao ở giai đoạn đầu** — Mất toàn bộ tính năng cho tới khi port xong 14 FT |
| **Khả năng bảo trì (6–18 tháng)** | **Trung bình** — Vẫn còn mega-file 1,000L+ và tự quản autoloader | **Tốt** — Tách rõ `Http -> Service -> Model -> View`, tệp <= 250L | **Rất tốt** — Chuẩn framework, migrations, DI, testing built-in |
| **Bảo mật cấu trúc (Structural Security)** | **Trung bình** — Phụ thuộc kỷ luật thêm guard ở mọi file mới; webroot vẫn là repo root | **Rất tốt** — `public/` webroot cô lập + CSRF/Auth Middleware mặc định "fail-closed" | **Xuất sắc** — CSRF, XSS escaping, cookie encryption, SQL binding mặc định ở tầng framework |
| **Hiệu năng & SEO** | **Tốt** (sau `WP-6`) — Không cần overhead framework nặng | **Rất tốt** — Lõi PHP 8.3 mỏng, `ATTR_EMULATE_PREPARES=false`, `filemtime()`, dọn CDN thừa | **Tốt–Rất tốt** — Eager loading chống N+1, OPcache/Route cache, queue worker chuẩn |
| **Thuận lợi khi phát triển tiếp bằng AI** | **Khó dần** — Tệp 1,000L+ tốn context, dễ sinh lại anti-pattern vibe coding nếu thiếu middleware | **Rất thuận lợi** — Cấu trúc nhất quán, tệp nhỏ, AI chỉ cần sinh Controller/Service tuân theo hợp đồng | **Cực kỳ thuận lợi** — Kiến trúc Laravel chuẩn hóa giúp AI viết code & test ít lỗi nhất |
