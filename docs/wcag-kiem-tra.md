# Bàn giao kiểm tra WCAG

## Phạm vi và bằng chứng

Đã kiểm tra trên Chrome ở chế độ tối, viewport 390 px và 1440 px, bằng axe với các quy tắc WCAG 2.2 A/AA. Các trang được rà gồm trang chủ, danh sách sản phẩm, cả hai URL chi tiết sản phẩm (`/product?id=...` và `/product-detail?id=...`), giỏ hàng, khuyến mãi, bài viết, đăng nhập, đăng ký, hồ sơ, đơn hàng, thanh toán, trang hành vi quản trị và nhật ký quản trị.

Đã sửa các lỗi tương phản văn bản và thành phần giao diện tìm thấy trong lượt rà; thêm văn bản thay thế mô tả ảnh sản phẩm, nhãn cho điều khiển chọn món và số lượng trong giỏ, cùng tên truy cập cho nút tài khoản quản trị. Các trạng thái đánh giá và thao tác sản phẩm được đưa vào vùng thông báo `aria-live`. Đã rà thao tác bàn phím cho điều khiển số lượng và nút yêu thích.

Đây là kết quả của lượt kiểm tra tự động axe và các thao tác bàn phím được nêu trên, không phải chứng nhận tuân thủ WCAG. Axe không xác nhận toàn bộ trải nghiệm trình đọc màn hình, phóng đại, công nghệ hỗ trợ hoặc mọi trạng thái dữ liệu.

## Quản trị và vận hành

CSV nhật ký quản trị chỉ xuất trang hiện tại, tối đa 50 dòng; quyền xuất được giới hạn bằng allowlist `ADMIN_LOG_EXPORT_IDS`. Cấu hình xem nhật ký dùng `ADMIN_LOG_VIEW_IDS`. Chi tiết và ví dụ cấu hình nằm trong phần **Admin log access** của [README](../README.md).

Chỉ migration `index` được chạy trên QA và đã chạy lại hai lần. Không suy rộng kết quả này thành xác nhận cho các migration khác. Mặc định proxy trust chưa được cấu hình; không có cơ chế tự động xóa dữ liệu được xác nhận trong lần bàn giao này.

## Việc còn lại trước khi phát hành

- Chạy lại axe sau khi triển khai trên môi trường đích ở 390 px và 1440 px.
- Kiểm tra thủ công bằng trình đọc màn hình và xác nhận keyboard flow trên các luồng quan trọng, gồm sản phẩm, giỏ hàng, đăng nhập/đăng ký và quản trị.
- Xác nhận cấu hình proxy theo hạ tầng triển khai trước khi bật tin cậy proxy.
- Chốt chính sách lưu giữ và xóa dữ liệu riêng; không bật xóa tự động khi chưa có quyết định vận hành.
- Chạy và xác nhận riêng các migration còn lại theo quy trình phát hành của môi trường đích.
