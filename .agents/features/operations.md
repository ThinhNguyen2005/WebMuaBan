# Hướng dẫn vận hành quản trị WebMuaBan

## Trạng thái hiện tại

Đây là tài liệu vận hành cho cửa hàng WebMuaBan: storefront phục vụ khách và một khu quản trị dùng chung thương hiệu. Điều hướng hiện tại có đúng bảy mục: **Tổng quan, Doanh thu, Sản phẩm, Tồn kho, Đơn hàng, Mã giảm giá, Lịch sử quản trị**. Front controller `public/admin/index.php` kiểm tra quyền quản trị qua `requireAdmin()` và chọn view theo `?page=`; route storefront/API được khai báo tại `app/Core/Router.php`. Đăng nhập admin dùng `/admin/login`; `/login-admin` đã retire.

Không coi các chức năng đã bị gỡ khỏi điều hướng là đang vận hành. Trang `?page=users` trả 404. Các thao tác quản trị phải đi qua route hiện hành, không gọi trực tiếp model hay tự sửa dữ liệu trong DB.

Các handler payment VNPay (create/return/IPN) và cron hiện có vẫn được giữ; IPN cần xác minh chữ ký, cron cần secret. QA callback cục bộ không thay nghiệm thu gateway thật và không xác nhận VNPay production.

## Bảy khu vực và cách dùng

| Khu vực | Route và mã nguồn | Quy trình quản lý |
|---|---|---|
| **Tổng quan** | `/public/admin/index.php?page=dashboard` — `app/View/admin/DashboardView.php`, `app/Controllers/admin/DashboardController.php`, `public/assets/css/admin-dashboard.css` | Bắt đầu ca bằng doanh thu đã thanh toán theo kỳ, đơn chờ xử lý và tồn kho dưới 5. Mở liên kết đơn chờ/tồn thấp để xử lý. Biểu đồ và danh sách tải qua `DashboardController`; khi lỗi tải, dùng Thử lại và xác nhận trạng thái ở trang nghiệp vụ. |
| **Doanh thu** | `?page=payments` — `app/View/admin/PaymentsView.php`, `app/Controllers/payment/` | Đối soát thanh toán và trạng thái giao dịch theo dữ liệu giao dịch. Kiểm tra đơn và kết quả cổng thanh toán trước khi xử lý lại một giao dịch; không tự đánh dấu đã trả tiền chỉ để xóa cảnh báo. |
| **Sản phẩm** | `?page=products` — `app/View/admin/manage_products.php`, `app/Controllers/admin/AdminProductApiController.php`, `public/assets/js/admin_Product.js`, `public/assets/js/admin_products_manage.js`, `public/assets/css/admin-products.css` | Tìm và lọc sản phẩm; kiểm tra trạng thái, tình trạng và tồn; mở chỉnh sửa qua trang Tồn kho. Duyệt/ẩn/nổi bật/xóa bằng thao tác quản trị hiện có. Kiểm tra kết quả trên storefront sau khi đổi trạng thái. |
| **Tồn kho** | `/admin/stock` — `app/View/admin/stock.php`, `public/assets/js/admin-stock.js`, `public/assets/css/admin-products.css` | Dùng tìm kiếm hoặc bộ lọc tồn dưới 5; cập nhật số lượng rồi bấm Lưu tồn kho. Theo dõi thông báo thay đổi chưa lưu; chờ xác nhận đã lưu trước khi rời trang. Trang tự ẩn sản phẩm hết hàng theo logic hiện tại. |
| **Đơn hàng** | `?page=orders` — cùng `PaymentsView.php`; cập nhật qua `/api/admin/orders/status` | Mở đơn chờ từ Tổng quan, xác nhận mã đơn, khách, thanh toán và trạng thái trước khi chuyển bước. Kiểm tra lại trạng thái sau khi lưu; không cập nhật lặp nếu phản hồi bị gián đoạn. |
| **Mã giảm giá** | `?page=coupons` — `app/View/admin/coupons.php`, `app/Controllers/admin/CouponController.php` | Tạo hoặc sửa mã theo quy tắc, thời hạn và giới hạn hiển thị trên biểu mẫu; thử áp dụng ở storefront bằng điều kiện phù hợp. Khi lưu thất bại, giữ nguyên dữ liệu form và xác minh mã chưa được tạo trước khi thử lại. |
| **Lịch sử quản trị** | `?page=admin_logs` — `app/View/admin/AdminLogsView.php`, `app/Models/admin/AdminLogModel.php` | Tra cứu tác nhân, thời điểm và hành động sau thay đổi quan trọng hoặc khi cần điều tra sự cố. Dùng log để đối chiếu; không sửa/xóa log như một cách khắc phục dữ liệu nghiệp vụ. |

Liên kết storefront nằm ở chân sidebar. Trang `/sell`, `/my-products`, `/profile`, `/vouchers`, `/notifications`, `/orders` và `/order-details` đã retire. API catalog `/api/my-products` vẫn tồn tại cho admin và phải giữ server-side authorization; request thường bị từ chối.

## Quy tắc thao tác, phục hồi và kiểm toán

1. **Xác định phạm vi trước khi đổi:** tìm đúng sản phẩm/đơn/mã bằng ID hoặc thông tin nhận diện; xem trạng thái hiện tại và liên kết nghiệp vụ liên quan.
2. **Chỉ lưu một lần:** gửi thao tác một lần, đợi thông báo thành công rồi tải/đối chiếu lại. Nếu timeout hoặc lỗi mạng, đọc lại bản ghi trước khi gửi lại để tránh cập nhật trùng.
3. **Phục hồi giao diện:** khi dashboard không tải, thử lại rồi mở trang đơn/tồn trực tiếp. Với form có cảnh báo chưa lưu, sao chép nội dung cần thiết trước khi tải lại. Sau lỗi lưu, giữ nguyên giá trị gốc cho tới khi đã xác minh trạng thái phía server.
4. **Phục hồi dữ liệu:** nếu trạng thái hoặc số lượng sai, kiểm tra lịch sử quản trị và đơn liên quan, sau đó thực hiện một cập nhật bù có thể giải thích. Không xóa log, bỏ qua CSRF, gọi endpoint trái phép hoặc sửa DB thủ công như quy trình vận hành thường ngày.
5. **Ghi nhận sự cố:** lưu thời điểm, route, mã bản ghi, thao tác, thông báo lỗi và kết quả kiểm tra lại; không đưa token CSRF, mật khẩu hay bí mật cấu hình vào ghi chú.
6. Các POST quản trị phải giữ CSRF và kiểm tra quyền admin ở server. `/api/admin/*`, `/api/my-products`, `/admin/login` và `/logout` là luồng xác thực/quản trị cần được kiểm tra theo policy; direct PHP aliases đã retire. Tái dùng header/sidebar, controller tương ứng, `admin-shell.js`, `assetUrl()` và quy tắc hiển thị hiện có.

## Hiện có và hướng đề xuất

**Đã có:** bảy mục điều hướng trên; xác thực admin ở front controller; dashboard có doanh thu, đơn chờ và tồn thấp; thao tác sản phẩm/tồn kho/đơn/mã giảm giá; lịch sử quản trị; thông báo lỗi và một số trạng thái lưu chưa hoàn tất ở giao diện.

**Chưa khẳng định là đã có:** phân quyền theo vai trò con, thông báo realtime, hàng đợi công việc, cơ chế hoàn tác tổng quát, sao lưu/phục hồi một chạm, hay nhật ký cho mọi hành động đọc. Không mô tả các năng lực này như cam kết sản phẩm.

**Ưu tiên đề xuất nếu lập kế hoạch tiếp:** (1) chuẩn hóa trạng thái thành công/thất bại và cách thử lại giữa bảy trang; (2) bổ sung liên kết từ cảnh báo Tổng quan đến đúng bộ lọc nghiệp vụ; (3) làm rõ xác nhận cho hành động khó đảo ngược và khả năng phục hồi; (4) mở rộng audit có cấu trúc cho thay đổi trạng thái, tồn kho và mã giảm giá. Mỗi mục cần được xác nhận bằng yêu cầu, thiết kế và kiểm thử trước khi coi là năng lực hiện hành.

## Tiêu chí chấp nhận thay đổi vận hành

- Chỉ quản trị viên đang hoạt động truy cập được trang quản trị; request thay đổi dữ liệu có CSRF hợp lệ.
- Sidebar hiển thị đúng bảy mục và mỗi liên kết mở đúng trang hiện hành.
- Sau thao tác lưu, trang cho biết kết quả rõ ràng; lỗi không bị trình bày như thành công và người vận hành có thể kiểm tra lại trạng thái.
- Dashboard chỉ dẫn được tới trang xử lý đơn chờ/tồn thấp; số liệu doanh thu được gắn nhãn là đã thanh toán.
- Thay đổi quan trọng có thể được đối chiếu bằng dữ liệu nghiệp vụ và lịch sử quản trị.
- Giao diện quản trị và storefront vẫn dùng cùng thương hiệu WebMuaBan, responsive, có focus bàn phím và trạng thái chờ/lỗi dễ hiểu.

## Mã nguồn và kiểm thử liên quan

- Điều hướng/quyền: `public/admin/index.php`, `app/View/admin/layouts/AdminHeader.php`, `AdminSidebar.php`, `AdminFooter.php`, `app/Core/Router.php`, `app/Controllers/auth_helper.php`.
- Catalog/tồn: `app/View/admin/manage_products.php`, `stock.php`, `app/Controllers/admin/AdminProductApiController.php`, `public/assets/js/admin_Product.js`, `admin_products_manage.js`, `admin-stock.js`, `public/assets/css/admin-products.css`.
- Đơn/doanh thu: `app/View/admin/PaymentsView.php`, `app/Controllers/admin/AdminOrderController.php`, `app/Controllers/admin/DashboardController.php`, `app/Controllers/payment/`.
- Mã giảm giá/audit: `app/View/admin/coupons.php`, `app/Controllers/admin/CouponController.php`, `app/View/admin/AdminLogsView.php`, `app/Models/admin/AdminLogModel.php`.
- Chạy bộ kiểm thử dự án bằng `php tests/run_all.php`. Các kiểm thử trọng tâm: `tests/AdminOperationsTest.php`, `tests/ArchitectureBoundariesTest.php`, `tests/SecurityBoundariesTest.php`, `tests/CsrfAndXssTest.php`, `tests/FunctionalFlowsTest.php`, `tests/ProductionQualityTest.php`, `tests/PaymentAndInventoryTest.php`.
