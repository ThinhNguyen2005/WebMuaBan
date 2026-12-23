# WP-04 — Responsive storefront và admin prototype review

**Trạng thái:** Product Owner Design Approval — **PASSED** cho Storefront và Admin, đủ cả bốn quyết định bên dưới; Browser Prototype Verification — **PASSED trong phạm vi đã kiểm tra**. Representative User Usability Testing — **PENDING**; Comprehensive WCAG 2.2 AA Audit — **PENDING**; Production Readiness — **NOT VERIFIED**. Bằng chứng browser kiểm tra bản xem trước cục bộ, không phải production runtime.

## Prototype artifacts

- [Storefront prototype](storefront.html) · [desktop capture](desktop.png) · [mobile capture](mobile.png)
- [Admin prototype entry](admin/index.html) · [Admin test report / acceptance matrix](admin/README.md)

## Browser evidence

**Storefront:** Chrome local review tại 360px, 390px và 1440px. Mở chi tiết, thêm giỏ, checkout bằng dữ liệu demo và tra cứu đơn tới **Chờ xác nhận · COD**; document overflow 0 ở cả ba viewport.

**Admin:** bảy trang review tại 768, 1024, 1280, 1366, 1440 và 1920 CSS px; 42/42 phép đo document overflow đều bằng 0. Cả bảy trang qua kiểm tra Chrome 200% trên màn hình 1440 CSS px với viewport nội dung 712 CSS px, DPR 2. Bảng hẹp cuộn trong vùng bảng. Hành vi bàn phím, sản phẩm/ảnh, tồn kho, đơn, hủy, coupon, reduced motion và dashboard được ghi trong [báo cáo admin](admin/README.md). Axe-core subset tại 1440px trên bảy màn hình admin chính ghi nhận 0 violation cho năm rule được chọn: color-contrast, label, button-name, link-name và aria-valid-attr-value; màu lịch sử được chỉnh từ 4.03:1 BEFORE lên 6.83:1 AFTER (`#505e55` trên nền trắng). Đây không phải đánh giá WCAG toàn diện.

Prototype admin mở trực tiếp bằng Chrome từ `evidence/WP-04/admin/index.html`. QA quan sát tìm theo số điện thoại trả về `MB1008`, bộ lọc đơn đã giao + chưa thanh toán trả về `MB1004`; preview ảnh cũ được khôi phục sau khi hủy thay ảnh. Ở tablet 768px, Escape tại form thay đổi hiện xác nhận hủy và không làm thay đổi dữ liệu. Làm mới dashboard chuyển từ loading sang success; chart đổi mốc 7/30/90 và sort index được quan sát là 0, 2, 3, 4, 5, 6. Cài đặt preview có chế độ chỉ đọc và mô phỏng lỗi lưu một lần; reload khởi động lại phiên demo. Artifact `empty.png` và `readonly.png` được liệt kê trong báo cáo admin.

## Trạng thái các cổng

- [x] Prototype storefront happy path đã được mở qua tra cứu đơn khách.
- [x] Bảy trang admin và các viewport nêu trên đã được kiểm tra overflow.
- [x] Luồng admin được thử gồm keyboard, ảnh/sửa sản phẩm, tồn kho, đơn, hủy và coupon; xem ma trận bằng chứng.
- [x] PO duyệt Storefront và Admin, gồm cả bốn quyết định workflow/nhãn liệt kê tại `admin/README.md`.
- [x] Chạy Axe-core subset cho năm rule trên bảy màn hình admin chính; 0 violations. Kết quả không đại diện WCAG toàn diện.
- [ ] Representative user usability testing task-based, ghi blocker và disposition.
- [ ] Comprehensive WCAG 2.2 AA audit.
- [ ] Production readiness verification.

Product Owner Design Approval và Browser Prototype Verification đã đạt trong phạm vi kiểm tra. Hai kết quả này cho phép tiếp tục qua **Implementation Readiness Gate tại WP-06 sau WP-05**; chúng không đóng **Production Release Gate**. Usability, comprehensive accessibility, security, data integrity và các cổng phát hành khác vẫn bắt buộc trước production.
