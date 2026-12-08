# Tri Thức Nghiệp Vụ, Luồng Người Dùng & Data Model Đáng Giữ

Tài liệu trích xuất các tài sản tri thức miền nghiệp vụ (domain knowledge) cần bảo toàn dù chọn sửa chữa hay xây dựng lại.

## 1. Quy tắc nghiệp vụ cốt lõi (12 Business Rules đã xác minh)

1. **Quy trình kiểm duyệt tin đăng C2C (`products.status`):** Tin mới người bán đăng mặc định `pending` (`SellModel`/`SellController`), chỉ hiển thị trên catalog công khai khi Admin duyệt `active`, hoặc chuyển `rejected`, `inactive`, `sold`, `deleted`. *(Lỗ hổng hiện tại: người bán sửa bài không quay về `pending`).*
2. **Thang phân loại tình trạng đồ cũ (`condition_status`):** Đúng 5 cấp chuẩn: `'new'` (Mới), `'like_new'` (Như mới), `'good'` (Tốt), `'fair'` (Khá), `'poor'` (Cũ). *(Cần giữ 1 bộ nhãn duy nhất trong `app/helpers.php`, bỏ các bản dịch mâu thuẫn ở `ExtraController` & `FrontendProductController`).*
3. **Giới hạn ảnh tin đăng C2C (`SellModel.php:35`):** 1 ảnh chính (`is_primary = 1`) + tối đa 3 ảnh mô tả (`images[]`), kích thước <= `5MB`, định dạng JPEG/PNG/GIF/WEBP.
4. **Quy tắc C2C không tự mua sản phẩm của mình:** Người bán (`products.user_id`) không được thêm sản phẩm của chính mình vào giỏ hàng hoặc tạo đơn thanh toán (`F-06.1`, `F-06.4`).
5. **Quy tắc tính giá & tồn kho đơn hàng (`orders`, `order_items`):** Giá bán phải lấy từ `products.price` hiện hành trong DB (không tin giá snapshot `cart_items.added_price` khi chốt đơn); khóa dòng sản phẩm với `SELECT ... FOR UPDATE`; khi `stock_quantity` giảm về `0` chuyển `status = 'sold'`.
6. **Chính sách mã giảm giá (`coupons`):** Hỗ trợ 2 kiểu `percent` (có trần `max_discount_amount`) và cố định (`fixed`), điều kiện `min_order_value`, cửa sổ `start_date`/`end_date`, `status = 1`, giới hạn tổng lượt `used_count < usage_limit` cập nhật nguyên tử.
7. **Hai phương thức thanh toán (`orders.payment_method`):** `cod` (trả sau) và `vnpay` (thanh toán online v2.1.0, `vnp_Amount = total_amount * 100`, hết hạn 15 phút, kiểm tra chữ ký HMAC-SHA512 và đối khớp số tiền trước khi chuyển `payment_status: pending -> paid`).
8. **Vòng đời đơn hàng (`orders.status`):** `'pending' -> 'confirmed' -> 'shipping' -> 'delivered'` hoặc `'cancelled'`. Hủy đơn hàng hợp lệ phải hoàn trả `stock_quantity` và khôi phục `status = 'active'` nếu sản phẩm trước đó vừa chuyển `'sold'`.
9. **Giới hạn 1 đánh giá / sản phẩm / người dùng (`review_products.ux_user_product`):** Rating `[1..5]`, `is_recommended` (`0/1`), chỉ hiển thị badge `"Đã mua hàng"` khi user thực sự có đơn `paid`/`delivered` chứa `product_id`.
10. **Quy tắc hộp thoại hỗ trợ khách-admin (`box_chat`, `messages`):** Mỗi user có 1 `box_chat`; admin chỉ được sửa hoặc xóa tin nhắn của admin trong cửa sổ **10 phút** kể từ `sent_at` (`UpdateMessageController.php:39-45`, `DeleteMessageController.php:38-45`).
11. **Giới hạn tốc độ xác thực (`rate_limits`):** Đăng nhập tối đa `5` lần/giờ/IP, đăng ký `3` lần/giờ/IP (`UserController.php:396`), giới hạn thử reset mật khẩu (`PasswordResetController.php:40`).
12. **Tùy biến giao diện theo sự kiện & nhắc giỏ bỏ quên (`admin_theme_events`, `AbandonedCartService`):** Nếu có sự kiện `is_active = 1` đang trong `[start_date, end_date]`, theme & banner sự kiện ghi đè theme mặc định; giỏ hàng bỏ quên xếp hàng đợi vào `notification_queue` theo `notification_templates`.

## 2. Sáu luồng người dùng chính (Core User Flows)

1. **Auth Flow:** Truy cập `login` / Firebase Google Sign-In (`verifyIdToken`) -> cấp session mới (`session_regenerate_id(true)`) + tùy chọn Remember Me (SHA-256 hash trong `remember_tokens`) -> điều hướng theo role.
2. **Seller Listing Flow:** Đăng nhập -> `sell.php` tải tối đa 1+3 ảnh -> duyệt bởi Admin (`products_pending`) -> hiển thị trên `Home`/`products`/`Product_detail` -> quản lý tại `Product.php`.
3. **Cart -> Checkout -> VNPay Flow:** Thêm giỏ (`carts`/`cart_items`) -> chọn sản phẩm sang `checkout` + địa chỉ 2 cấp (`provinces.open-api.vn/api/v2`) + mã giảm giá -> tạo đơn `pending` -> chuyển VNPay Sandbox -> nhận `return.php` & webhook `ipn.php` xác nhận đơn `paid` & trừ kho (`ipn.php` hiện đang fatal vì thiếu file `vnpay_debug_logger.php`).
4. **Order Lifecycle Flow:** Xem `order_history` -> `order_details` -> `CancelOrder` (hủy & hoàn kho) hoặc `ReOrder` (kiểm tra tồn kho hiện tại và đưa lại vào giỏ).
5. **Customer Support & Review Flow:** Mua hàng xong -> đánh giá sao trên `Product_detail`; nhắn tin realtime (polling) với Admin qua `ChatWidget` <-> `DanhSachBoxChatView`.
6. **Admin Operations Flow:** Quản lý user (`block`/`unlock`), duyệt tin, xem `Dashboard`/`UserBehavior` (`Chart.js`), quản lý coupon, gửi thông báo/template, tùy biến màu/banner/preset.

## 3. Design Patterns & Kỹ thuật đáng tái sử dụng

- **Purchase-Time Snapshot (`order_items`):** Lưu `product_title` và `product_price` tại thời điểm đặt hàng để lịch sử hóa đơn không bị sai lệch nếu người bán đổi tên/giá sau này.
- **Tách riêng Audit Trails (`admin_action_logs`, `user_logs`, `product_status_logs`):** Theo dõi đầy đủ ai thay đổi trạng thái tin đăng, hành vi người dùng, IP/User-Agent.
- **CSS Custom Properties Runtime Theme (`FrontendThemeRenderer`):** Đẩy 5 token màu (`--primary`, `--secondary`, `--accent`, `--theme-bg`, `--theme-text`) từ DB vào `:root` không cần biên dịch lại CSS (chỉ cần sanitize chặt như đã vá ở `WP-2`).
- **Two-Tier VN Address Integration (`checkout_address.js`):** Phù hợp cơ cấu hành chính Việt Nam 2025 (Tỉnh/Thành phố -> Phường/Xã/Đặc khu trực tiếp, 2 cấp).
- **Cloud-Ready DB Resolver (`config/config.php`):** Hỗ trợ đồng thời `.env` cục bộ và DSN PaaS (`MYSQL_URL`/`DATABASE_URL`, `DB_SSL_CA`).

## 4. Mô hình dữ liệu & Lỗi lưu trữ (`data/muabandocu.sql`)

```mermaid
erDiagram
    users ||--o{ products : owns
    categories ||--o{ products : classifies
    products ||--o{ product_images : has
    users ||--o| carts : has
    carts ||--o{ cart_items : contains
    products ||--o{ cart_items : referenced_in
    users ||--o{ orders : places
    orders ||--o{ order_items : contains
    products ||--o{ order_items : ordered_as
    users ||--o{ review_products : writes
    products ||--o{ review_products : receives
    users ||--o| box_chat : opens
    box_chat ||--o{ messages : contains
    users ||--o{ notifications : receives
    coupons ||..o{ orders : "applied_to (missing FK & cols)"
```

- **Thống kê thực tế từ `data/muabandocu.sql`:**
  - **22 bảng `InnoDB`:** `users`, `products`, `product_images`, `categories`, `carts`, `cart_items`, `orders`, `order_items`, `review_products`, `box_chat`, `messages`, `notifications`, `system_notifications`, `admin_action_logs`, `user_logs`, `product_status_logs`, `password_resets`, `remember_tokens`, `rate_limits`, `admin_theme_settings`, `admin_banner_images`, `admin_theme_events`.
  - **5 bảng `MyISAM` (NGUY CƠ MẤT TOÀN VẸN):** `coupons`, `notification_queue`, `notification_templates`, `notification_settings`, `theme_presets` — **bắt buộc chuyển sang `InnoDB`** ở bất kỳ phương án nào để hỗ trợ transaction & row lock.
  - **18 Foreign Keys & 3 điểm lệch schema thực tế (`data/muabandocu.sql`):** Dump hiện có sẵn 18 ràng buộc `FOREIGN KEY` (`fk_*`) trên các bảng cốt lõi (`orders`, `order_items`, `carts`, `cart_items`, `products`, `product_images`, `box_chat`, `messages`, `notifications`, `remember_tokens`, `review_products`, `user_logs`, `product_status_logs`). Tuy nhiên, ENUM gốc chưa khớp với toàn bộ code (`orders.status = enum('pending','success','failed','cancelled')`, `orders.payment_status = enum('pending','paid','failed')`, `products.status = enum('pending','active','reject','sold')`), thiếu bảng `notification_reads`, `user_logs` thiếu cột `details`, và `orders` thiếu cột `subtotal_amount`, `coupon_id`, `coupon_code`, `discount_amount`, `shipping_address`, `shipping_phone`.
