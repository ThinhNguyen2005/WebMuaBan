# Hành trình mua sắm storefront

## Trạng thái hiện tại

WebMuaBan phục vụ storefront một thương hiệu, ưu tiên khách mua không cần tài khoản. Runtime dùng `/` cho trang chủ; các URL legacy đã gỡ trả 404 dù file nguồn còn tồn tại. Không dùng tài liệu hoặc test lịch sử để suy ra route còn hoạt động.

| Chặng | Đã xác minh trong mã nguồn | Hướng sản phẩm |
| --- | --- | --- |
| Trang chủ | `/` dùng controller trang chủ. `/home` và `public/index.php?page=home` đã retire và trả 404. | Dẫn nhanh tới danh mục, sản phẩm nổi bật và nội dung hữu ích; giữ một thương hiệu và một CTA mua rõ ràng. |
| Khám phá | `/products`, `/categories`, `/category`, `/search`, `/shop` là route công khai. | Bộ lọc dễ hiểu, giữ trạng thái tìm kiếm khi quay lại; trạng thái rỗng có gợi ý bước tiếp. |
| Sản phẩm | `/product?id=…` là URL chi tiết chuẩn. `/product-detail` và query aliases cũ (`?page=product_detail`) đã retire. API đánh giá khách hàng đã ngừng. | Ảnh, giá, tình trạng, tồn kho, giao nhận và nút thêm giỏ phải dễ quét trên điện thoại. |
| Ưu đãi và bài viết | `/promotions` và `/articles` do `GreenContentController` render; trang chủ có thể hiển thị một phần dữ liệu. | Nội dung hỗ trợ quyết định mua; mã giảm giá phải ghi rõ điều kiện và hạn dùng, không tạo lời hứa ngoài dữ liệu. |
| Giỏ hàng | `/cart` và `/api/cart` hỗ trợ giỏ phiên khách; mutation cần CSRF. Badge lấy trạng thái từ header/cart UI, không dùng endpoint count polling. `/api/cart/count` và direct PHP controller URL đã retire. | Cho sửa số lượng/xóa, xem tạm tính và tiếp tục checkout; báo rõ thay đổi tồn kho hoặc giá. |
| Checkout | `/checkout` là route công khai. `CheckoutOrderService` hỗ trợ đơn khách với tên, số điện thoại và địa chỉ; giá, tồn kho, mã giảm giá và tổng tiền được kiểm tra phía máy chủ. | Đặt hàng không cần đăng nhập. Thu thập dữ liệu tối thiểu, cho xem lại tổng tiền và phương thức thanh toán trước khi gửi. |
| Tra cứu và hỗ trợ | `POST /order-lookup` công khai, cần CSRF; yêu cầu mã đơn và số điện thoại, xử lý qua `GuestOrderLookupController`/`GuestOrderLookupService`. Đây là kênh tự phục vụ hiện có. | Đặt liên kết tra cứu dễ thấy ở xác nhận đơn và footer. Chỉ trả trạng thái khi mã đơn khớp số điện thoại. Kênh hỗ trợ người thật chưa được xác minh. |

## Routes, phụ thuộc và quyền truy cập

- Route chuẩn được khai báo tại `app/Core/Router.php`; giữ URL qua front controller và tránh liên kết trực tiếp tới file PHP.
- Các alias `public/index.php?page=home|products|categories|product_detail|checkout` đã retire và trả 404; dùng `/`, `/products`, `/categories`, `/product?id=…`, `/checkout`.
- Trang đăng nhập khách, đăng ký, hồ sơ, vouchers, thông báo, lịch sử đơn và chi tiết đơn đã retire. `/admin/login`, `/logout` (POST + CSRF), admin front controller và API quản trị được giữ.
- Trang chủ/nội dung: `app/Controllers/GreenContentController.php`, `app/View/Home.php`, `app/View/green/articles.php`, `app/View/green/promotions.php`; style xanh ở `public/assets/css/green-*.css`.
- Sản phẩm: `app/View/product/products.php`, `categories.php`, `category.php`, `Product_detail.php`; dùng catalog controller/model hiện có. Tôn trọng trạng thái sản phẩm và tồn kho từ DB.
- Giỏ: `app/Controllers/cart/CartController.php`, `app/Models/CartModel.php`, `app/Components/header/GreenHeader.php`, `app/View/cart/index.php`, `public/assets/js/green-cart.js`, `cart.js`. `/api/cart/count` và `cart-count-realtime.js` đã retire.
- Checkout: `app/View/checkout/index.php`, `public/assets/js/checkout.js`, `checkout_address.js`, `app/Services/CheckoutOrderService.php`. Coupon được kiểm tra gắn với số điện thoại; không đổi quy tắc một lần/mức dùng nếu chưa sửa service và test tương ứng.
- Thanh toán: `app/Controllers/payment/create_payment.php`, `return.php`, `ipn.php`; `/payment/vnpay/create` yêu cầu CSRF, callback IPN xác thực chữ ký theo middleware/service. Trang thành công không tự xác nhận thanh toán chỉ từ query string.
- Tra cứu: `app/Controllers/order/GuestOrderLookupController.php` và `app/Services/GuestOrderLookupService.php`. Dùng `POST /order-lookup` với mã đơn, số điện thoại và CSRF; `/orders`, `/order-details` không còn route.
- Chat, profile và notification HTTP APIs/direct controller aliases đã retire; service/model hoặc cron nội bộ còn tồn tại thì không có nghĩa API khách vẫn live. Cron vẫn cần secret và vận hành riêng.
- API khách `/api/orders/cancel` và `/api/orders/reorder` đã retire; lifecycle/service tests vẫn kiểm tra quy tắc nghiệp vụ nội bộ, không khẳng định khách có HTTP endpoint tương ứng.

## Hướng dẫn tái sử dụng hoặc thay thế

- **Tái sử dụng** Router, lớp dịch vụ, kiểm tra CSRF, asset helper `assetUrl()`, header/footer xanh và các kiểm tra giá/tồn kho server-side.
- **Điều chỉnh** view/API hiện tại để loại giả định về tài khoản người mua; giỏ khách và checkout khách đã có nền tảng, nhưng cần kiểm tra cùng nhau sau mọi thay đổi.
- **Không quảng bá** chat, review, tài khoản khách, lịch sử đơn cá nhân hoặc coupon toàn cục nếu route/test hiện hành không chứng minh được trải nghiệm đó.
- **Dùng route chuẩn** trong liên kết mới; test 404 bảo vệ các alias đã retire, không tái lập chúng chỉ để giữ tương thích test cũ.
- Mọi dữ liệu do người dùng gửi phải được validate ở service/controller; escape HTML ở view; không tin giá, giảm giá, trạng thái đơn hoặc tổng tiền từ trình duyệt.

## Lỗi và phục hồi

- Giỏ rỗng hoặc sản phẩm hết hàng: giữ trang hoạt động, chỉ rõ mặt hàng lỗi, đưa người dùng về khám phá sản phẩm; không âm thầm tạo đơn.
- Coupon không hợp lệ/hết hạn/đã dùng cho số điện thoại: giữ nguyên giỏ và dữ liệu checkout, giải thích điều kiện thất bại, cho nhập mã khác.
- Lỗi mạng hoặc API: giữ dữ liệu biểu mẫu, ngăn gửi trùng khi request đang chạy, cho thử lại; tránh hiện lỗi SQL hoặc chi tiết nội bộ.
- Lỗi thanh toán: phân biệt đơn chờ thanh toán, thất bại và đã xác nhận; cho tra cứu bằng mã đơn + điện thoại. Không đánh dấu paid từ URL return.
- Tra cứu không khớp: thông báo chung, không tiết lộ đơn có tồn tại hay thông tin của người khác; form giữ nhãn và cho thử lại.

## Accessibility và responsive

- Dùng landmark/header/main/footer, một `h1` rõ ràng mỗi trang, liên kết có tên dễ hiểu và label gắn với input.
- Báo lỗi bằng văn bản cạnh trường và `role="alert"`; trạng thái giỏ/đang lưu dùng vùng live phù hợp; không chỉ dựa vào màu.
- Điều khiển có thể dùng bằng bàn phím, focus nhìn thấy được, nút có vùng chạm đủ lớn; modal xác nhận quản lý focus và đóng được bằng Escape.
- Trên màn hình nhỏ, form checkout xếp một cột, tổng tiền và nút đặt hàng luôn dễ tìm; ảnh không tràn khung, bảng sản phẩm chuyển thành bố cục đọc được hoặc cuộn ngang có chủ đích.
- Ở desktop, giữ phân cấp nội dung và giới hạn chiều rộng form; không kéo giãn dòng chữ dài toàn màn hình.

## Ưu tiên và nghiệm thu production

1. **P0 — Luồng khách liền mạch:** duyệt sản phẩm → thêm giỏ → checkout không đăng nhập → tạo đơn → tra cứu bằng mã đơn và điện thoại. Không yêu cầu tài khoản trong bất kỳ bước nào.
2. **P0 — Tính đúng đắn:** tổng tiền, coupon theo điện thoại, tồn kho, CSRF, xử lý gửi lặp và kết quả thanh toán được xác minh phía server; test lỗi và thành công đều có.
3. **P1 — Tin cậy nội dung:** trang chủ, sản phẩm, ưu đãi và bài viết nhất quán một thương hiệu; trạng thái thiếu nội dung/ảnh có phương án dự phòng.
4. **P1 — Dùng được cho mọi thiết bị:** keyboard, focus, label, thông báo lỗi và layout mobile/desktop được kiểm tra thực tế.
5. **P2 — Hỗ trợ:** nếu bổ sung người thật/chat/email, xác định route, giờ phản hồi, quyền dữ liệu và đường fallback trước khi hiển thị lời hứa hỗ trợ.

### Test liên quan hiện có

- `tests/UserJourneysControllerTest.php`: render trang sản phẩm/giỏ/checkout; route lịch sử đơn cũ được kiểm tra 404.
- `tests/PaymentAndInventoryTest.php`: giá DB, tồn kho, tự mua, coupon giới hạn lượt, tạo đơn và thanh toán.
- `tests/OrderPaymentInvariantsTest.php`: vòng đời đơn, giữ chỗ và xác nhận thanh toán.
- `tests/FunctionalFlowsTest.php`: lifecycle service cho hủy/đặt lại tiếp tục được kiểm thử; HTTP customer cancel/reorder routes đã retire. Review/chat/notification APIs có regression 404 riêng.
- `tests/SecurityBoundariesTest.php`, `tests/CsrfAndXssTest.php`: quyền truy cập, CSRF, notification và bề mặt XSS.

Trước phát hành, chạy test theo cấu hình dự án và kiểm tra trực tiếp các trạng thái: giỏ rỗng/có hàng, coupon hợp lệ/không hợp lệ, lỗi tồn kho, COD hoặc VNPay bật/tắt, lookup đúng/sai dữ liệu, bàn phím và viewport hẹp. Tài liệu này mô tả mã nguồn đã kiểm tra; chưa khẳng định production đã cấu hình cổng thanh toán, cron hay kênh hỗ trợ.
