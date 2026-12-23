# WP-04 — Báo cáo thử prototype quản trị

**Trạng thái:** Product Owner Design Approval — **PASSED** cho Storefront và Admin, đủ cả bốn quyết định liệt kê dưới đây; Browser Prototype Verification — **PASSED trong phạm vi đã kiểm tra**. Representative User Usability Testing — **PENDING**; Comprehensive WCAG 2.2 AA Audit — **PENDING**; Production Readiness — **NOT VERIFIED**. Bản xem trước dùng dữ liệu cục bộ; không phải production runtime.

## Mở bản xem trước và cấu hình phiên QA

Mở `evidence/WP-04/admin/index.html` trực tiếp từ checkout repo bằng Chrome (File → Open File hoặc kéo file vào tab). Đường dẫn tương đối của CSS/JS và ảnh hoạt động khi mở file này; prototype không cần server hay tài khoản. Dữ liệu chỉ tồn tại trong phiên/tab và không ghi vào production.

Trong sidebar chọn **Cài đặt cửa hàng** (hoặc bấm hồ sơ ở thanh trên) để mở **Cài đặt bản xem trước**. Bật **chế độ chỉ đọc** để chặn thao tác ghi demo, hoặc bật **Mô phỏng lỗi lưu một lần**; lần lưu kế tiếp báo lỗi và giữ nội dung nhập trong form. Tải lại trang sẽ khởi động lại phiên demo và xóa các cấu hình mô phỏng/trạng thái phiên.

## Phạm vi và bằng chứng Chrome

Đã chạy lại 42/42 phép đo document overflow trên bảy trang admin ở 768, 1024, 1280, 1366, 1440 và 1920 CSS px; cả 42 đều bằng 0. Bảng hẹp cuộn trong vùng bảng. Với Chrome tạm thời ở 200% trên màn hình 1440 CSS px bên ngoài (viewport nội dung 712 CSS px, DPR 2), cả bảy trang đều qua kiểm tra, document overflow 0.

| Artifact | Trang / tình huống |
|---|---|
| [dashboard.png](dashboard.png) | Tổng quan |
| [revenue.png](revenue.png) | Doanh thu |
| [products.png](products.png) | Sản phẩm |
| [stock.png](stock.png) | Tồn kho |
| [orders.png](orders.png) | Đơn hàng |
| [coupons.png](coupons.png) | Mã giảm giá |
| [history.png](history.png) | Lịch sử quản trị |
| [error-product.png](error-product.png) | Thử lỗi lưu sản phẩm |
| [error-stock.png](error-stock.png) | Thử lỗi tồn kho |
| [error-coupon.png](error-coupon.png) | Thử lỗi mã giảm giá |
| [empty.png](empty.png) | Trạng thái sản phẩm rỗng sau khi tìm kiếm không có kết quả |
| [readonly.png](readonly.png) | Chế độ chỉ đọc đang bật trong cài đặt preview |

## Ma trận nghiệm thu prototype

| Area | Hành vi đã quan sát | Kết quả | Còn lại |
|---|---|---|---|
| Responsive / tables | 7 trang ở sáu viewport; thêm tình huống zoom 200% / viewport 712 CSS px | Document overflow 0; bảng cuộn nội bộ | Representative user usability review |
| Keyboard / motion | Tab tới Sản phẩm, Enter mở Sửa; focus ring 3px thấy rõ; Tab trong dialog; Escape trả focus về nút mở; reduced motion đang bật | Luồng bàn phím và motion preference hoạt động trong phiên QA | Comprehensive WCAG 2.2 AA audit chưa chạy |
| Product image / draft | Chọn ảnh, bỏ ảnh vừa chọn, trường tên còn nguyên, chọn lại và lưu; sửa sản phẩm với mô phỏng lỗi rồi thử lại | Ảnh cũ còn khi bỏ/chưa lưu; lưu lại dùng ảnh blob được chọn | Representative user usability review |
| Product search / empty | Tìm kiếm theo số điện thoại | Trả về `MB1008`; tìm không có kết quả hiển thị trạng thái rỗng (ảnh `empty.png`) | Representative user usability review |
| Product validation / unsaved | Escape khi form thay đổi | Có cảnh báo thay đổi chưa lưu | Representative user usability review |
| Stock | Nhập `-999` bị từ chối; `+2` đổi tồn `7 → 9` sau xác nhận và tạo lịch sử | Không có tồn âm; xác nhận trước mutation; audit entry được ghi | Representative user usability review |
| Orders / revenue | Đơn `MB1008` `478.000₫`: xác nhận → giao → đã giao → thu tiền đúng một lần; tổng doanh thu demo `867.000₫ → 1.345.000₫` | Trạng thái đơn và thu tiền quan sát được riêng; doanh thu đổi đúng trong demo | Representative user usability review |
| Combined order filters | Chọn đồng thời trạng thái đã giao và chưa thanh toán | Lọc ra `MB1004` | Representative user usability review |
| Dashboard / table interactions | Làm mới dashboard, đổi điểm biểu đồ 7/30/90 ngày, sắp xếp bảng | Tải chuyển từ loading sang success; chart đổi đúng mốc; sort index quan sát được `0, 2, 3, 4, 5, 6` | PO review cách trình bày dữ liệu |
| Cancellation | Phiên riêng hủy đơn với lý do | Hủy có lý do và audit entry | Representative user usability review |
| Coupons | `120%` bị từ chối; `25%` lưu thành công trong demo | Validation chặn phần trăm ngoài giới hạn thử; dữ liệu cập nhật sau success | Representative user usability review |
| Axe subset | axe-core tại 1440px trên bảy màn hình admin chính; kiểm tra `color-contrast`, `label`, `button-name`, `link-name`, `aria-valid-attr-value` | 0 violations trong các rule đã chọn. Lịch sử được chỉnh từ 4.03:1 BEFORE lên 6.83:1 AFTER (`#505e55` trên nền trắng). | Chỉ là subset; không phải audit WCAG toàn diện |

## Quyết định PO — đã duyệt

1. Cấu trúc bảy mục và cách dùng cuộn ngang nội bộ cho bảng ở viewport hẹp.
2. Nhãn/trạng thái Sản phẩm: ẩn tách riêng khỏi hết hàng; lý do và xác nhận điều chỉnh tồn.
3. Luồng đơn: trạng thái đơn tách khỏi thu tiền COD và thu một lần; lý do hủy/audit.
4. Giới hạn coupon và thông báo validation.

PO Design Approval cho Storefront và Admin đã PASSED cho cả bốn quyết định. Browser Prototype Verification đã PASSED trong phạm vi đã kiểm tra; usability review task-based và Comprehensive WCAG 2.2 AA Audit vẫn PENDING. Production Readiness NOT VERIFIED. Kết quả Axe chỉ áp dụng cho subset/rule đã liệt kê, không phải WCAG toàn diện; không có production behavior nào được kiểm tra.
