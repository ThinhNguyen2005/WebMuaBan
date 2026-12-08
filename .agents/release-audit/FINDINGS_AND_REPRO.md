# Chi tiết Lỗ hổng & Bằng chứng Tái hiện (`RA-01` .. `RA-07`, `EXT-01`)

Tất cả lỗ hổng dưới đây đã được xác minh trực tiếp qua đọc mã nguồn và/hoặc tái hiện runtime trên môi trường QA cô lập (`127.0.0.1:18080`, `127.0.0.1:13307`). Mọi token/secret đều được ẩn (`<REDACTED_*>`).

---

## `RA-01` [CRITICAL] Đơn VNPay `0đ` (coupon 100%) lệch trạng thái & thổi phồng tồn kho khi hủy
- **Vị trí:**
  - `app/Services/CheckoutOrderService.php:228-257`
  - `app/Controllers/payment/create_payment.php:110-119`
  - `app/Services/OrderLifecycleService.php:57-75`
- **Nguyên nhân gốc:**
  1. `CheckoutOrderService::createOrder()` chỉ trừ `stock_quantity` ngay khi `$paymentMethod === 'cod'`, **không** trừ kho đối với `vnpay` dù `total_amount === 0`.
  2. `create_payment.php:110` coi `(int) $orderSummary['total_amount'] === 0` với bất kỳ `payment_method` nào là thành công ngay (`payment_successful=1`), nhưng không cập nhật `orders.payment_status = 'paid'` và cũng không trừ kho.
  3. `OrderLifecycleService::cancelOrder()` (dòng 57–75) hoàn lại `stock_quantity` khi `payment_method === 'cod' || (int) $order['total_amount'] === 0`.
- **Tái hiện thực tế (Verified Runtime):**
  - Tạo sản phẩm `stock_quantity = 1`, giá `100.000`, áp mã giảm cố định `100.000` và gửi `POST /payment/vnpay/create` với `payment_method=vnpay`.
  - Kết quả HTTP: `status=200`, `code=00`; DB ghi `total_amount=0`, `payment_status='pending'`, **`stock_quantity=1`**, `status='active'`.
  - Gửi `POST /api/orders/cancel` -> trả về `HTTP 200 {"success":true}`; DB ghi **`stock_quantity=2`** (vượt mức tồn ban đầu `1`!). Lần hủy thứ 2 bị chặn (`400`).

---

## `RA-02` [CRITICAL] Bán vượt tồn khi 2 đơn VNPay đồng thời (IPN trả tiền bị `RspCode: 99`) & nhận `order_id` từ client
- **Vị trí:**
  - `app/Services/CheckoutOrderService.php:141-257`
  - `app/Services/PaymentConfirmationService.php:145-163`
  - `app/Controllers/payment/create_payment.php:90`
- **Nguyên nhân gốc:**
  - Đơn `vnpay` không giữ chỗ tồn kho khi tạo đơn. Nếu 2 người mua tạo đơn VNPay cho 1 sản phẩm cuối cùng và cả hai đều thanh toán thành công phía VNPay, IPN thứ 1 trừ `stock_quantity: 1 -> 0` (`RspCode: 00`), IPN thứ 2 chạy `UPDATE products ... WHERE stock_quantity >= ?` cập nhật `0` dòng -> ném `RuntimeException` -> bắt ở outer `catch` trả `RspCode: 99` ("Unknown error"), để lại **đơn đã thu tiền thực tế ở `payment_status='pending'`**.
  - Ngoài ra `create_payment.php:90` nhận trực tiếp `$_POST['order_id']` gán vào `order_number` thay vì luôn sinh nội bộ.
- **Tái hiện thực tế (Verified Runtime):**
  - `RA02_CLIENT_ORDER_ID_ACCEPTED=YES (INJECTED-RA02-...)`
  - Cả Buyer A và Buyer B tạo đơn VNPay thành công (`ok_a=YES ok_b=YES`) trên cùng sản phẩm `stock=1`.
  - IPN hợp lệ chữ ký (`ResponseCode=00`) cho đơn A: `RspCode: "00"`.
  - IPN hợp lệ chữ ký (`ResponseCode=00`) cho đơn B: **`RspCode: "99"`**, DB giữ `payment_status='pending'`.

---

## `RA-03` [HIGH] Lỗ hổng Xác thực, Open Redirect, CSRF Auth & Rate Limiter hỏng
- **Vị trí & Bằng chứng:**
  1. **Open Redirect (`app/View/user/login.php:37-42`, `app/View/user/login_admin.php:42-49`):**
     - Điều kiện `filter_var($_GET['redirect'], FILTER_VALIDATE_URL) === FALSE || parse_url(..., PHP_URL_HOST) === null` bị qua mặt bởi URL tương đối giao thức `//evil.com`.
     - **Verified Runtime:** `POST /login?redirect=//evil.com` và `POST /login-admin?redirect=//evil.com` đều trả **`HTTP 302 Location: //evil.com`**.
  2. **`GET /logout` thiếu CSRF (`app/Core/Router.php:81-94, 179-192, 282-283`):**
     - **Verified Runtime:** Đăng nhập -> `GET /profile` trả `200` -> `GET /logout` trả `302` -> `GET /profile` ngay sau đó trả `302` (phiên đã bị hủy bởi GET request, cho phép ép đăng xuất qua thẻ `<img>`).
  3. **Firebase Auth thiếu `email_verified` & rò rỉ exception (`app/Controllers/user/FirebaseAuthController.php:65-80, 123-127`):**
     - Đọc `email` từ token rồi đăng nhập vào tài khoản khớp email (kể cả admin) **không kiểm tra `email_verified === true`**, không có CSRF trên `/api/auth/firebase`, và in nguyên `$e->getMessage()` trong JSON khi lỗi.
  4. **Auth Views & Reset Password thiếu CSRF + Rate Limit fail-open + Lộ tồn tại email:**
     - `login.php`, `login_admin.php`, `register.php`, `forgot_password.php`, `reset_password.php` không kiểm tra CSRF khi `POST`; `register.php` bỏ qua chính sách 8 ký tự ở `UserController::register()`; `reset_password.php:16,34,271` giữ reset token trên query URL (`?token=...`) dễ rò qua `Referer`.
     - `UserController::checkRateLimit()` (`390-418`) và `PasswordResetController::checkRateLimit()` (`141-144`) gọi `->fetch()` trên kết quả `array` của `Database::query()` và thiếu cột `NOT NULL identifier` của bảng `rate_limits`, rơi vào `catch` rồi `return true` (**fail-open**).
     - **Verified Runtime:** `POST /forgot-password` không CSRF trả HTTP `200` với thông báo phân biệt `"Email không tồn tại"` vs tạo bản ghi `password_resets`.
  5. **Router Auth/Admin Inconsistency (`app/Core/Router.php:328-329, 363-365`):**
     - `/app/Controllers/payment/query.php` và `refund.php` gắn `POLICY_ADMIN_VIEW` thay vì `POLICY_ADMIN_CSRF`.
     - `UserController::updateUserStatus()` (`246-278`) thiếu kiểm tra quyền admin & CSRF (chưa nối route nhưng lỗi gọi `->rowCount()` trên `array`).

---

## `RA-04` [HIGH] Lỗi vỡ luồng UI Giỏ hàng/Thanh toán/Hóa đơn & thiếu ràng buộc dữ liệu Controller
- **Vị trí & Bằng chứng:**
  1. **`/cart` lỗi cú pháp JS (`app/View/cart/index.php:276-288`):**
     - **Browser E2E & Code Confirmed:** Console báo `Uncaught SyntaxError: Unexpected end of input` tại `/cart:893` vì các dòng từ `// Checkbox Logic` (dòng 277) đến dòng 287 bị gộp/nuốt bởi comment `//`, làm liệt chọn tất cả / cập nhật tổng tiền; hàm `addToCart()` (dòng 276) gọi `CartController.php` **không gửi `X-CSRF-Token`** (sẽ bị `403`).
  2. **`/checkout` khóa cứng COD (`app/View/checkout/index.php:386, 395-400`):**
     - **Browser E2E & Code Confirmed:** Radio `#cod` gắn thuộc tính `disabled` (*"Hiện đang tạm khóa bảo trì"*), người dùng thực không thể đặt COD qua UI dù backend (`FunctionalFlowsTest`) test với `payment_method=cod`. Logo VNPay sandbox (`logo-vnpay.png`) lỗi `404`/`ERR_BLOCKED_BY_ORB`, `mobile-checkout-page.css` fail load trong E2E.
  3. **`/order-details` redirect 404 & CSS sai đường dẫn (`app/View/order/order_details.php:21, 29, 49`):**
     - **Browser E2E & Code Confirmed:** Truy cập `/order-details?id=1` không sở hữu redirect tới URL tương đối `order_history.php` -> **`HTTP 404`**; thẻ `<link href="../../../public/assets/css/footer.css">` sai khi chạy qua clean route `/order-details`.
  4. **Badge giỏ hàng không tự cập nhật ngay tại `/product?id=22` (Browser E2E Confirmed):**
     - Nhấn `"Thêm vào giỏ"` trả `CartController` 200 & `CartCountAPI` 200 kèm toast thành công nhưng badge trên header vẫn rỗng cho đến khi chuyển sang `/cart`.
  5. **`ProductUserController` (`app/Controllers/product/ProductUserController.php:36, 65-85, 105-116`, `app/View/product/Product.php:20`):**
     - **Verified Runtime:** `edit_ajax` cho phép lưu giá âm (`status=200, db_price=-50000`); `my-products?page=0` gây lỗi `LIMIT -6, 6` trả **`HTTP 500`**; `delete_ajax` xóa luôn sản phẩm đã từng bán (`status=200`), làm `order_items.product_id = NULL` (khác `ProductController.php:147-152` chặn xóa).
  6. **Admin `NotificationController::send` biến `user_id` sai định dạng thành broadcast toàn hệ thống (`app/Controllers/admin/NotificationController.php:21-22`):**
     - **Verified Runtime:** `POST /app/Controllers/admin/NotificationController.php?action=send` với `user_id=nonnumeric` trả `HTTP 200` và ghi vào DB với **`user_id = NULL`** (gửi cho mọi user).
  7. **Rò rỉ `$e->getMessage()` & thiếu validate khác:** `CouponController.php:42`, `AdminProductApiController.php:295`, `ThemeController.php:411,424,700`, `admin/NotificationController.php:52,68,78`, `DashboardController.php:48`; `QuanLyTaiKhoanController.php:18-24` cho phép admin tự khóa chính mình; `Search.php:134-137` & `DashboardController.php:344-424` dùng `LIMIT ?` chưa bind `PDO::PARAM_INT` (dù route hiện tại trả `200` qua `ExtraController`/fallback không chạm path lỗi đó).

---

## `RA-05` [HIGH] Stored DOM XSS trong Giao diện Quản trị
- **Vị trí:**
  - `public/assets/js/admin_Product.js:142, 147, 313`
  - `public/assets/js/admin_chat_system.js:43, 45-58, 207`
  - `app/View/admin/notifications.php:164-169`, `app/View/admin/products.php:340, 357-368`, `app/Components/admin/AdminThemeRenderer.php:39-119`
- **Cơ chế:**
  - Seller đăng sản phẩm có `<img src=x onerror=...>` hoặc user đặt `full_name` chứa payload: Blade/PHP escape khi render bảng/danh sách, nhưng JS quản trị đọc lại bằng `.textContent` (giải mã HTML entities) rồi nối chuỗi thô vào `overlay.innerHTML` (`admin_Product.js:313`) hoặc `chatHeader.innerHTML` (`admin_chat_system.js:45-58`).

---

## `RA-06` [HIGH] Lỗi Cấu hình Docker, Production Fail-Fast, Healthcheck & CI
- **Vị trí:**
  - `docker-compose.yml:9, 32, 36-49`
  - `Dockerfile:47-48`, `.docker/entrypoint.sh:14-15`, `.dockerignore:11`
  - `config/config.php:108-112, 176, 297-299`
  - `health.php`, `public/health.php`, `.env.example`, `.github/workflows/ci.yml`
- **Các điểm sai xác thực được:**
  1. `docker-compose.yml:32` chỉ mount `./data/muabandocu.sql` mà **không chạy `data/migrations/002_production_remediation.sql`** -> khởi tạo DB Docker thiếu cột `orders` & giữ 5 bảng `MyISAM`.
  2. `docker-compose.yml:9` bind-mount `.:/var/www/html` ghi đè `/var/www/html/vendor` cài trong image.
  3. `docker-compose.yml:36-49` bật `phpmyadmin` với `PMA_ARBITRARY: 1` và mật khẩu mẫu `rootpassword`.
  4. `.dockerignore:11` viết `.agent` (thiếu chữ `s`, làm lộ `.agents/` gồm dữ liệu runtime khi build nếu có), và không loại `tests/`, `data/`, `.git/`.
  5. `Dockerfile:47` & `.docker/entrypoint.sh:14-15` chỉ tạo `public/uploads/products` & `logs`, bỏ sót `public/uploads/{banners,hero,backgrounds,events}` và `public/assets/uploads/avatars`.
  6. `config/config.php:108-112` im lặng fallback về `localhost/root/empty` kể cả khi `APP_ENV=production`; dòng `298-299` tin cậy `$_SERVER['HTTP_HOST']` tạo `$vnp_Returnurl` khi thiếu `VNPAY_RETURN_URL`.
  7. `health.php` và `public/health.php` chỉ in `{"status":"ok"}` (`200`) mà không kiểm tra kết nối MySQL.
  8. `.github/workflows/ci.yml` thiếu `CRON_SECRET_KEY`, `composer audit`, thiếu kiểm tra `index.php`/`health.php`, và cài `libapache2-mod-php8.3` từ apt mà không cài gói extension tương ứng (`php8.3-mysql`, `php8.3-gd`).

---

## `RA-07` [HIGH] Thư viện Composer có CVE nghiêm trọng (`composer audit`)
- **Bằng chứng (`composer.phar audit --format=json` exit `1`):**
  - `mtdowling/jmespath.php` (<2.9.1): **`CVE-2026-54133`** (`critical` — CompilerRuntime code injection).
  - `google/protobuf` (<4.33.6): **`CVE-2026-6409`** (`high` — DoS).
  - `guzzlehttp/guzzle`: **`CVE-2026-69246`** (`high` — Noncanonical host bypass) + 8 advisory `medium` (`CVE-2026-69245`, `67354`, `67355`, `67353`, `59883`, `67339`, `55767`, `55568`).
  - `guzzlehttp/psr7` (<2.12.3): 4 advisory `medium` (`CVE-2026-59882`, `55766`, `49214`, `48998`).
  - `grpc/grpc` (<1.84.1): `GHSA-gvrc-7wf9-p7hg` (bundled CA store).

---

## <a id="ext-01"></a>`EXT-01` (`F-20.1`) [CRITICAL] Secret thật trong lịch sử Git chưa xoay vòng
- **Bằng chứng Git:** Các commit `c0f06de`, `3a0ede1`, `159ec0d` trong lịch sử nhánh vẫn chứa `<REDACTED_VNPAY_HASH_SECRET>`, `<REDACTED_VNPAY_TMN_CODE>`, và commit `3a0ede1` trong `data/muabandocu.sql` vẫn lưu địa chỉ email thật.
- **Trạng thái:** **`BLOCKED (Chủ sở hữu hệ thống phải xoay vòng manual)`** trên VNPay, SMTP, Firebase, Database trước khi triển khai public; đồng thời quyết định có `git filter-repo` hay không.
