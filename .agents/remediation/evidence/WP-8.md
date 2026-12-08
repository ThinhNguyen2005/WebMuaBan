# Bằng chứng Khắc phục `WP-8` — Thanh toán, Tồn kho & Bất biến Đơn hàng

- **Trạng thái:** **`verified_local`** (`127.0.0.1:13307`, `127.0.0.1:18080`, PHP `8.3.14`)
- **Finding đã xác minh:** `RA-01.1`, `RA-02.1`, `RA-02.2`, `RA-02.3`, `RA-01`, `RA-02`, `F-06.1`, `F-06.2`, `F-09.1`
- **Tài liệu đối chiếu kỹ thuật:** PHP PDO transactions & InnoDB row locks (`SELECT ... FOR UPDATE`), VNPay Payment Gateway v2.1.0 (`vnp_Amount`, `vnp_TxnRef`, `vnp_ExpireDate`, HMAC-SHA512), MySQL 8.0 / 9.1 implicit DDL commit & `information_schema` migration guards.

---

## 1. Bảng chuyển trạng thái vòng đời đơn hàng (State Transition Table)

| Kịch bản | `orders.status` | `payment_status` | `inventory_state` | `coupon_consumed` | Hành vi `products.stock_quantity` & hệ thống |
| --- | --- | --- | --- | --- | --- |
| 1. Tạo đơn **COD** (`PAYMENT_ENABLE_COD=true`) | `pending` | `pending` | `reserved` | `1` (nếu có mã) | Trừ kho ngay trong giao dịch `FOR UPDATE`; `reservation_expires_at = NULL`; dọn giỏ; từ chối `400` nếu cờ tắt |
| 2. Tạo đơn **VNPay** (`total_amount > 0`) | `pending` | `pending` | `reserved` | `1` (nếu có mã) | Giữ chỗ tồn kho ngay trong giao dịch (`reservation_expires_at = NOW() + 15p`), gửi `vnp_ExpireDate`; dọn giỏ |
| 3. Tạo đơn **0đ** (mã giảm 100%, mọi phương thức) | `confirmed` | `paid` | `committed` | `1` | Trừ kho ngay & xác nhận thanh toán ngay; không redirect cổng VNPay |
| 4. Thanh toán **thành công đúng hạn** (`vnp_ResponseCode=00`, `inv=reserved`) | `success` | `paid` | `committed` | giữ `1` | Không trừ kho lần 2; xóa `reservation_expires_at`; báo người bán |
| 5. Thanh toán **thất bại / khách hủy** (`vnp_ResponseCode!=00`) | `failed` | `failed` | `released` | `0` | Hoàn kho `0 -> 1` (khôi phục `active`), trả lượt coupon `1 -> 0` đúng 1 lần; trả `RspCode 00` |
| 6. **Quá hạn giữ chỗ** (>15p chưa thanh toán) | `expired` | `pending` | `released` | `0` | `expireStaleReservations()` / `/cron/expire-orders` tự trả tồn kho & coupon idempotent |
| 7. **Khách hủy đơn** (`pending` / `confirmed`, chưa `paid` hoặc `total_amount=0`) | `cancelled` | giữ (`pending` / `paid` nếu 0đ) | `released` | `0` | Chỉ hoàn kho nếu `inventory_state IN ('reserved','committed')` (hoặc COD legacy `none`), chống hoàn 2 lần |
| 8. **Hủy trùng lặp** (`cancelled` đã xử lý) | giữ `cancelled` | giữ nguyên | giữ `released` | `0` | Từ chối HTTP `400`; tuyệt đối không hoàn kho thêm |
| 9. **Callback trùng lặp** (`paid` / `failed` đã chốt) | giữ nguyên | giữ nguyên | giữ nguyên | giữ nguyên | Trả về **`RspCode 02`** idempotent; không thay đổi tồn kho hay coupon |
| 10. **Callback trễ thành công khi còn hàng** (`released` -> `00`) | `success` | `paid` | `committed` | tái chiếm nếu còn lượt | Khóa `products FOR UPDATE`, kiểm tra đủ hàng -> trừ kho lại + xác nhận đơn (`RspCode 00`) |
| 11. **Callback trễ thành công khi hết hàng** (`released` -> `00`, `stock < qty`) | `reconciliation_required` | `paid` | `released` | giữ nguyên | Không để kho âm; ghi nhận tiền đã thu + cảnh báo Admin hoàn tiền thủ công + trả **`RspCode 00`** (không trả `99`) |
| 12. **Sai chữ ký / sai số tiền** (`97` / `04`) | giữ nguyên | giữ `pending` | giữ `reserved` | giữ nguyên | Rollback; không thay đổi tồn kho hoặc đơn hàng |

---

## 2. Log RED -> GREEN & Tệp thay đổi

### Trước sửa (`RED` — `tests/OrderPaymentInvariantsTest.php` chạy trên mã gốc)
- `RA-01`: đơn VNPay `0đ` ghi `payment_status='pending'`, `stock=1`, hủy đơn thổi phồng `stock` lên `2` (`actual=2`).
- `RA-02` client `order_id`: lưu nguyên `SPOOFED_CLIENT_ID_999`.
- `RA-02` giữ chỗ: 8 phiên checkout VNPay song song trên `stock=1` thắng cả `8/8` (`actual=8`).
- Callback trễ hết hàng: ném ngoại lệ trả `RspCode='99'` giữ `payment_status='pending'`.

### Sau sửa (`GREEN` — chạy cô lập `start-env.ps1 -ResetDb` + `tests/run_all.php`)
- `MIGRATION_003_IDEMPOTENT_EXIT=0` (chạy đè pass 2 không lỗi).
- `tests/OrderPaymentInvariantsTest.php`: **`58/58 passed, 0 failed` (`INVARIANTS_EXIT=0`)**.
- `tests/run_all.php`: **`RUN_ALL_PASSED suites=7/7` (`RUN_ALL_EXIT=0`)**:
  - `SecurityBoundariesTest`: `37/37`
  - `CsrfAndXssTest`: `22/22`
  - `ArchitectureBoundariesTest`: `56/56`
  - `PaymentAndInventoryTest`: `30/30`
  - `OrderPaymentInvariantsTest`: `58/58`
  - `FunctionalFlowsTest`: `33/33`
  - `ProductionQualityTest`: `24/24`

### Tệp tạo mới / chỉnh sửa
- [data/migrations/003_release_blocker_remediation.sql](file:///d:/website/WebMuaBan/data/migrations/003_release_blocker_remediation.sql)
- [config/config.php](file:///d:/website/WebMuaBan/config/config.php) (`isCodPaymentEnabled()`)
- [app/Services/CheckoutOrderService.php](file:///d:/website/WebMuaBan/app/Services/CheckoutOrderService.php)
- [app/Services/PaymentConfirmationService.php](file:///d:/website/WebMuaBan/app/Services/PaymentConfirmationService.php)
- [app/Services/OrderLifecycleService.php](file:///d:/website/WebMuaBan/app/Services/OrderLifecycleService.php)
- [app/Controllers/payment/create_payment.php](file:///d:/website/WebMuaBan/app/Controllers/payment/create_payment.php)
- [app/Controllers/cart/CartController.php](file:///d:/website/WebMuaBan/app/Controllers/cart/CartController.php)
- [app/Cron/expire_orders_cron.php](file:///d:/website/WebMuaBan/app/Cron/expire_orders_cron.php) & [app/Core/Router.php](file:///d:/website/WebMuaBan/app/Core/Router.php)
- [app/helpers.php](file:///d:/website/WebMuaBan/app/helpers.php), [app/Controllers/order/OrderController.php](file:///d:/website/WebMuaBan/app/Controllers/order/OrderController.php), [app/Controllers/review/LoadReviewsController.php](file:///d:/website/WebMuaBan/app/Controllers/review/LoadReviewsController.php), [app/View/admin/PaymentsView.php](file:///d:/website/WebMuaBan/app/View/admin/PaymentsView.php)
- [tests/OrderPaymentInvariantsTest.php](file:///d:/website/WebMuaBan/tests/OrderPaymentInvariantsTest.php) & [tests/run_all.php](file:///d:/website/WebMuaBan/tests/run_all.php)
