# Chứng cứ kiểm chứng WP-4 (Pha 3) — Khôi phục Luồng Tính năng End-to-End

## 1. Phạm vi Findings
- `F-09.1`, `F-09.3`, `F-10.1`, `F-10.2`, `F-11.1`, `F-11.2`, `F-12.1`, `F-12.2`, `F-13.2` (tổng 9 findings).

## 2. Kết quả RED trước khi sửa (`task-1164`)
- `OrderLifecycleService` chưa tồn tại, `/api/orders/cancel` & `/api/orders/reorder` trả `404`.
- `order_details.php` hiển thị dòng phí giả lập `10.000 VNĐ` / `20.000 VNĐ` lệch với DB `total_amount`.
- `Header.php` query sai bảng `cart`, `sell.php` thiếu `name="purchase_date"`, `name="attachments"`, `for="condition"`, `ProductUserController::updateProduct()` giữ nguyên `status='active'` khi sửa bài.
- `LoadReviewsController.php` & `Product_detail.php` luôn gắn badge `"Đã mua"` không kiểm tra đơn hàng thật.
- `NotificationModel` & `UserModel` thiếu class; `createNotification()` trả mảng lỗi truthy khi thất bại; broadcast `user_id IS NULL` không hỗ trợ đánh dấu đọc/xóa theo từng user.
- `FrontendThemeRenderer` thiếu `nextSlide()`; `ExtraController::searchProducts` lỗi SQL `p.condition`; `ProductModel::getFeatured` & `ProductController::deleteProduct` gọi sai `fetchAll()`/`fetch()`/`rowCount()` trên kết quả mảng của `Database::query()`.

## 3. Thay đổi gốc đã triển khai
- `app/Services/OrderLifecycleService.php`, `OrderController::handleApiAction()`, `Router` (`/api/orders/cancel`, `/api/orders/reorder`), `order_history.js`, `order_details.js`, `main.js`, `order_details.php`, `order_history.php`.
- `LoadReviewsController.php` & `Product_detail.php`: Thêm subquery `EXISTS` kiểm tra `orders` + `order_items` (`payment_status='paid' OR status IN ('delivered','success')`).
- `sell.php` & `ProductUserController::updateProduct()`: Bổ sung thuộc tính form chuẩn và ép `status = 'pending'` + xóa cache khi seller chỉnh sửa sản phẩm.
- `app/Services/NotificationService.php`, `app/Models/admin/NotificationModel.php`, `NotificationAPI.php`, `extra/notifications.php`, `send_notifications_cron.php`, `NotificationTemplateController.php`: Thêm `NotificationModel` class, trả `bool` chuẩn, dùng `notification_reads` cho broadcast và `FOR UPDATE` trên hàng đợi InnoDB.
- `Header.php`, `ProfileUserView.php`, `FrontendThemeRenderer.php`, `FrontendProductController.php`, `Search.php`, `ExtraController.php`, `ProductController.php`, `AdminController.php`, `ProductModel.php`, `ThemeModel.php`, `UserModel.php`, `UserController.php`, `Container.php`, `Autoloader.php`: Chuẩn hóa query `carts+cart_items`, `filter_var(in_stock)`, `PDO::PARAM_INT`, `p.condition_status`, `p.featured = 1` + `clearCache()`, `beginTransaction()` cho preset, admin guard & chống trùng hàm global.

## 4. Kết quả GREEN sau khi sửa (`task-1245`)
- `FunctionalFlowsTest SUMMARY: 33/33 passed, 0 failed` (`exit=0`).
- Hồi quy toàn phần: `PaymentAndInventoryTest 30/30`, `ArchitectureBoundariesTest 31/31`, `SecurityBoundariesTest 37/37`, `CsrfAndXssTest 22/22`, `run-qa.ps1 -Mode Smoke`: `QA_PASSED mode=Smoke`.
