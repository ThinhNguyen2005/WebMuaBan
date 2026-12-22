# Kiến trúc hiện tại và hướng tái sử dụng

Tài liệu này mô tả các module PHP runtime đang phục vụ WebMuaBan và cách nâng cấp từng bước theo mô hình cửa hàng một thương hiệu. Bản đồ sản phẩm và hành trình nằm trong [FEATURE_MAP.md](../FEATURE_MAP.md); chi tiết storefront và vận hành nằm trong [storefront.md](storefront.md) và [operations.md](operations.md).

## Runtime hiện tại

```mermaid
flowchart LR
  Web[HTTP request] --> Public[public/index.php]
  Public --> Router[app/Core/Router.php]
  Router --> Policy[app/Core/PolicyMiddleware.php]
  Policy --> View[app/View hoặc API handler]
  View --> Controller[app/Controllers]
  Controller --> Service[app/Services]
  Controller --> Model[app/Models]
  Service --> Model
  Model --> DB[(MySQL qua PDO)]
  Admin[public/admin/index.php] --> Auth[requireAdmin]
  Auth --> AdminView[app/View/admin]
```

`public/index.php` là front controller web; `app/Core/Router.php` ánh xạ URL sang callable hoặc file và gắn policy. `public/admin/index.php` là front controller quản trị riêng, xác thực admin rồi chọn view. HTTP dùng route được khai báo; alias truy cập trực tiếp vào `app/View/*` hoặc controller PHP đã retire và trả 404. Một số view vẫn đọc request/session trực tiếp nên cấu trúc chưa phải ranh giới MVC tuyệt đối.

## Module có thể tái sử dụng

| Nhu cầu | File hiện có | Phụ thuộc / trách nhiệm | Ranh giới đích hợp lý |
| --- | --- | --- | --- |
| Routing và quyền | `app/Core/Router.php`, `app/Core/PolicyMiddleware.php`, `app/Controllers/auth_helper.php` | Đường dẫn, session, role, CSRF, policy | Route chỉ ánh xạ request và policy; kiểm tra quyền tại đây và tiếp tục bảo vệ API handler |
| Trang storefront | `app/Controllers/HomeController.php`, `app/Controllers/product/FrontendProductController.php`, `app/View/product/*`, `app/Components/frontend/FrontendThemeRenderer.php` | Catalog, category, content/theme, asset URL | Controller dựng dữ liệu trang; view chỉ render; module theme không sở hữu nghiệp vụ checkout |
| Giỏ khách | `app/Controllers/cart/CartController.php`, `app/Models/cart/CartModel.php`, `app/View/cart/index.php` | Session `guest_token`, `carts`, `cart_items`, tồn kho sản phẩm | Cart application service xử lý lựa chọn và mutation; repository/model thực hiện truy vấn; session token không rò sang tầng DB |
| Checkout và đơn | `app/Services/CheckoutOrderService.php`, `app/Services/OrderLifecycleService.php`, `app/Models/order/OrderModel.php`, `app/View/checkout/index.php` | PDO transaction, cart, coupon, orders/items, inventory | Checkout service điều phối use case; payment và lifecycle dùng interface/use-case riêng; view không tự cập nhật tồn kho |
| Thanh toán | `app/Controllers/payment/create_payment.php`, `return.php`, `ipn.php`, `app/Services/PaymentConfirmationService.php` | VNPay config/signature, order state, reservation | Adapter cho cổng thanh toán gọi payment application service; callback idempotency và kiểm tra chữ ký tập trung |
| Catalog admin | `public/admin/index.php`, `app/View/admin/manage_products.php`, `stock.php`, `app/Controllers/admin/AdminCatalogController.php`, `AdminProductApiController.php`, `AdminController.php` | Admin auth, products/images/categories, API moderation/update/stock | Admin page controller chuẩn bị view model; command/query service tách theo use case khi có nhu cầu; schema và API hiện tại giữ ổn định |
| Dashboard và vận hành | `app/Controllers/admin/DashboardController.php`, `AdminOrderController.php`, `CouponController.php`, `app/View/admin/DashboardView.php`, `PaymentsView.php`, `coupons.php`, `AdminLogsView.php` | Aggregate queries, order/coupon/log models, admin APIs | Read model riêng cho dashboard; mutation theo controller/service; định nghĩa KPI tập trung để tránh số liệu không nhất quán |
| Schema và PDO | `config/config.php`, `app/Core/Database.php`, `app/Models/**` | Connection/bootstrap, query, transactions | Giữ một PDO boundary; model/repository sở hữu SQL; service điều phối nhiều model trong transaction |

## Hiện hành và dormant

Runtime evidence gồm route trong Router, route admin trong `public/admin/index.php`, link được render, script được nhúng và include/require động. File PHP còn trên đĩa nhưng không được truy cập từ các đường này là dormant source; không mô tả nó như luồng đang dùng. Các legacy page/API aliases và preview `/cocoon-preview/` đã retire, có regression HTTP 404. URL chuẩn gồm `/`, `/products`, `/product?id=…`, `/cart`, `/checkout`, `/order-lookup`, `/admin/login`, `/logout` và API routes hiện hành.

Trang tùy biến theme cũ đã rời admin menu/page map, nhưng `ThemeController`, `ThemeModel` và `FrontendThemeRenderer` vẫn có runtime callers. Chat/profile/notification guest APIs, review API và preview đã retire; dữ liệu/bảng/service lịch sử không làm HTTP endpoint sống lại. Các trang `/sell`, `/my-products`, `/profile`, `/orders` và `/order-details` không còn route; `/api/my-products` vẫn là API admin và phải giữ policy.

## Đích kiến trúc

Tiến tới các ranh giới nhỏ sau mà không cần viết lại toàn bộ ứng dụng:

1. **HTTP:** Router/policy parse request, xác thực, CSRF và chọn handler.
2. **Application:** use-case service điều phối checkout, catalog, inventory, order, payment và admin operations.
3. **Domain:** quy tắc trạng thái đơn, reservation tồn, coupon và catalog ownership không phụ thuộc HTML.
4. **Infrastructure:** PDO repositories, VNPay adapter, email/notification, file/image storage.
5. **Presentation:** controller tạo view model/response; PHP view và JS chỉ trình bày/tương tác.

Không chuyển SQL chỉ để đạt sơ đồ lý tưởng. Mỗi ranh giới mới nên phục vụ một use case cần thay đổi hoặc kiểm thử độc lập; tránh tạo lớp forwarding không thêm invariant hay khả năng thay thế.

## Lộ trình nâng cấp tăng dần

1. **Giữ public contracts:** ghi nhận URL, response shape, session key, schema và auth policy trước khi refactor.
2. **Catalog ownership:** trang seller aliases đã gỡ khỏi runtime; giữ `/api/my-products` phía admin. Không đổi schema dữ liệu lịch sử chỉ vì trang đã retire.
3. **Tách use case theo thay đổi:** ưu tiên checkout/inventory và dashboard query; chuyển SQL từ view/controller sang service/repository trong từng lát nhỏ.
4. **Tách tích hợp:** VNPay callback, notification, email và file storage có adapter rõ, giữ signature, retry/idempotency và cấu hình hiện có.
5. **HTTP contract:** giữ canonical routes và test 404 cho aliases/query-page paths đã retire; không tái thêm redirect hoặc handler tương thích nếu không có yêu cầu sản phẩm mới.

## Cổng kiểm chứng

- Route và quyền: `tests/ArchitectureBoundariesTest.php`, `tests/SecurityBoundariesTest.php`, `tests/CsrfAndXssTest.php`.
- Guest checkout, dashboard và inventory: `tests/GuestCheckoutTest.php`, `tests/PaymentAndInventoryTest.php`, `tests/OrderPaymentInvariantsTest.php`.
- Catalog và hành trình người dùng: `tests/FunctionalFlowsTest.php`, `tests/UserJourneysControllerTest.php`.
- Trước production: chạy test liên quan trên DB QA cô lập; kiểm tra schema migration lặp an toàn, quyền/CSRF, transaction, replay callback, tồn kho, logs và health endpoint. Không tuyên bố production readiness chỉ từ lint hoặc test cục bộ.
