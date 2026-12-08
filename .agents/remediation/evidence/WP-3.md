# Chứng cứ kiểm chứng WP-3 (Pha 2) — Migration 002, Thanh toán & Toàn vẹn Tồn kho/Coupon

## 1. Phạm vi Findings
- `F-08.1`, `F-08.2`, `F-06.1`, `F-06.2`, `F-06.3`, `F-06.4` (tổng 6 findings).

## 2. Kết quả RED trước khi sửa
- Migration `002_production_remediation.sql` ban đầu báo lỗi cú pháp MySQL 9.1 trước khi thêm dấu phẩy ngăn cách `ENGINE=InnoDB, CONVERT TO ...`; bản sửa chạy thông và tái chạy idempotent (`IDEMPOTENT_MIGRATION_EXIT=0`).
- `tests/PaymentAndInventoryTest.php` chạy trước khi triển khai service: `11/14 passed, 3 failed` (seller tự thêm hàng mình vào giỏ trả `200`, thiếu `CheckoutOrderService` và `PaymentConfirmationService`); `ipn.php` gốc còn chứa `require_once vnpay_debug_logger.php` không tồn tại và BOM gây lỗi `json_decode`.

## 3. Thay đổi gốc đã triển khai
- `data/migrations/002_production_remediation.sql`: Chuyển 5 bảng `MyISAM` (`coupons`, `notification_queue`, `notification_templates`, `notification_settings`, `theme_presets`) sang `InnoDB`; chuẩn hóa ENUM `orders.status`, `orders.payment_status`, `products.status`; thêm `user_logs.details` và các cột đối soát `orders` (`subtotal_amount`, `coupon_id`, `coupon_code`, `discount_amount`, `shipping_address`, `shipping_phone`) cùng bảng `notification_reads`.
- `app/Controllers/auth_helper.php`: Gỡ bỏ runtime `CREATE TABLE IF NOT EXISTS` trong `log_admin_action()` và `log_user_action()`.
- `app/Models/cart/CartModel.php` & `app/Controllers/cart/CartController.php`: Chặn người bán tự thêm/cập nhật sản phẩm của chính mình vào giỏ, kiểm tra tồn kho và gói `CartController::handleHttpRequest()` chạy sạch qua Front Controller.
- `app/Services/CheckoutOrderService.php` & `app/Controllers/payment/create_payment.php`: Transaction khóa dòng `products ... FOR UPDATE`, tính tổng hoàn toàn theo `products.price` trong DB (bỏ qua giá client/giỏ cũ), khóa và trừ lượt `coupons` nguyên tử (`usage_limit = 0 OR used_count < usage_limit`), kiểm tra dùng lặp theo user, hỗ trợ COD & VNPay v2.1.0.
- `app/Services/PaymentConfirmationService.php`, `app/Controllers/payment/ipn.php`, `app/Controllers/payment/return.php`: Gỡ `vnpay_debug_logger.php` thừa & UTF-8 BOM, kiểm tra HMAC bằng `hash_equals`, đối khớp chính xác `vnp_Amount === round(total_amount * 100)`, cập nhật idempotent (`RspCode=00` lần đầu, `02` replay, `04` sai số tiền, `97` sai chữ ký) và trừ tồn kho / chuyển `sold` nguyên tử.

## 4. Kết quả GREEN sau khi sửa (`task-1103`)
- `PaymentAndInventoryTest SUMMARY: 30/30 passed, 0 failed` (`exit=0`) — bao gồm test HTTP `POST /payment/vnpay/create` bỏ qua giá client giả mạo `amount=1` và giữ đúng giá DB `100000`.
- Hồi quy `ArchitectureBoundariesTest`: `31/31 passed`, `SecurityBoundariesTest`: `37/37 passed`, `CsrfAndXssTest`: `22/22 passed`, `run-qa.ps1 -Mode Smoke`: `QA_PASSED mode=Smoke`.
