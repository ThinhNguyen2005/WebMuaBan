# WP-05
## Phân loại module và target tối giản

Target là **PHP modular monolith** theo capability cửa hàng: catalog/content; guest cart + COD checkout/order lookup; admin catalog/stock/orders/coupons/revenue/log; identity cho admin; payment reconciliation lịch sử. Front controller, Router/policy, PDO và schema hiện tại giữ contract. Không thêm layer/module wrapper để làm sơ đồ đẹp; nhập/gộp chỉ khi caller, data owner và test contract chứng minh an toàn. Nhãn là hướng kiến trúc, chưa phải change hay signoff.

Graph summary có 33 module key chính xác; bảng dưới liệt kê mỗi key đúng một lần. “Owner” nghĩa capability chịu trách nhiệm, không gán cá nhân. `UNVERIFIED` nghĩa chưa đủ bằng chứng cho quyết định cấu trúc lớn hơn.

| Module (key nguyên dạng) | Phân loại | Owner theo capability | Lý do / hành động tối thiểu | Test anchor |
|---|---|---|---|---|
| `app/Core` | KEEP | HTTP/bootstrap/security | Giữ front controller, Router, policy; contract route và CSRF dùng chung. | `ArchitectureBoundariesTest`, `SecurityBoundariesTest`, `RetiredRoutesTest` |
| `app/Controllers/_root` | REFACTOR | Home + shared request helpers | Helper/controllers lẫn nhau; chỉ tách function theo capability khi sửa một use case và kiểm đủ callers. | `UserJourneysControllerTest`, `ArchitectureBoundariesTest` |
| `app/Services` | KEEP | Order/payment business rules | Giữ service làm chủ invariant giá/tồn/order/callback; không bọc thêm facade. | `GuestCheckoutTest`, `OrderPaymentInvariantsTest`, `PaymentAndInventoryTest` |
| `app/Controllers/cart` | KEEP | Guest cart | Cart HTTP boundary/session + CSRF; giữ hành vi khách. | `GuestCheckoutTest`, `CsrfAndXssTest` |
| `app/Models/admin` | KEEP | Admin operations/reporting | Query/log/coupon/revenue thuộc các capability admin đã chạy; sửa theo endpoint/use case. | `AdminOperationsTest`, `AdminRevenueQueryTest`, `AdminCouponDefaultsTest`, `AdminThemeLogsTest` |
| `app/_root` | UNVERIFIED | Bootstrap/shared utilities | Graph gom file root; chưa đủ inventory contract để nhập/xóa utility. | `ProductionQualityTest`, `ArchitectureBoundariesTest` |
| `app/Components/header` | DEFER | Storefront navigation/cart | Nhiều renderer cùng module; chỉ gộp legacy variants sau kiểm include/layouts thực tế. | `UserJourneysControllerTest`, `GuestCheckoutTest` |
| `app/Controllers/extra` | REFACTOR | Search + newsletter/content endpoints | Gom theo capability nếu có thay đổi; giữ search và subscribe contracts riêng, validation/CSRF. | `NewsletterSubscriptionTest`, `UserJourneysControllerTest`, `SecurityBoundariesTest` |
| `app/Controllers/product` | KEEP | Catalog/product reads | Giữ public catalog + product data boundary; không kéo business rules vào view. | `UserJourneysControllerTest`, `PaymentAndInventoryTest` |
| `app/Models/product` | KEEP | Catalog/inventory persistence | Giữ read/write catalog/tồn trong model hiện hữu; inventory transaction thuộc service. | `PaymentAndInventoryTest`, `GuestCheckoutTest` |
| `app/Models/user` | KEEP | Admin identity | Cần auth/session and admin identity; không mở lại customer account flow. | `AuthAndAdminXssTest`, `SecurityBoundariesTest` |
| `app/Controllers/admin` | KEEP | Admin catalog/order/stock/coupon/dashboard | Đây là route-backed admin operations; giữ server authorization/CSRF. | `AdminOperationsTest`, `AdminCouponDefaultsTest`, `AdminRevenueQueryTest`, `SecurityBoundariesTest` |
| `app/Controllers/user` | KEEP | Admin login/password recovery | Giữ `/admin/login`, logout và password recovery có caller; không khôi phục customer login/register. | `AuthAndAdminXssTest`, `SecurityBoundariesTest`, `CsrfAndXssTest` |
| `app/Controllers/payment` | REFACTOR | COD initiation + historical reconciliation | Tách policy initiation COD-only khỏi callback/history contract; server phải chặn VNPay order mới. | `OrderPaymentInvariantsTest`, `PaymentAndInventoryTest`, `GuestCheckoutTest` |
| `app/Models/cart` | KEEP | Guest cart persistence | Giữ session cart data access hiện đang được checkout dùng. | `GuestCheckoutTest`, `PaymentAndInventoryTest` |
| `app/View/admin` | KEEP | Admin operator UI | Giữ các page/modal/layout đang được chọn qua admin front controller. | `AdminOperationsTest`, `AdminThemeLogsTest`, `AdminRevenueQueryTest` |
| `app/View/product` | KEEP | Catalog presentation | Giữ canonical categories/product/shop pages; retire candidate phải chứng minh route/include/link không còn. | `UserJourneysControllerTest`, `RetiredRoutesTest` |
| `app/Controllers/sell` | KEEP | Admin catalog creation | Route live, admin-only và có CSRF cho mutation; đây là catalog admin, không phải seller community. Giữ contract hiện hành. | `SecurityBoundariesTest`, `ArchitectureBoundariesTest` |
| `app/Models/_root` | REFACTOR | Shared account/order/product query ownership | Cross-capability helpers làm ranh giới khó đọc; chuyển từng query cùng caller/test, không tạo generic repository. | `ArchitectureBoundariesTest`, `UserJourneysControllerTest` |
| `app/Models/order` | KEEP | Order lookup/history persistence | Order record/query cần cho guest lookup và reconciliation; giữ schema semantics. | `GuestCheckoutTest`, `OrderPaymentInvariantsTest` |
| `app/View/user` | DEFER | Admin auth UI | Giữ login_admin/reset paths; các customer login/register/profile views retired. Chỉ gỡ file sau direct route/include checks. | `AuthAndAdminXssTest`, `RetiredRoutesTest` |
| `app/Components/frontend` | KEEP | Shared storefront layout | Giữ layout renderer đang wrap storefront; không thay stack trong UX/refactor pass. | `UserJourneysControllerTest`, `ProductionQualityTest` |
| `app/Controllers/Api` | KEEP | Extra API dispatch | Router maps `/api/extra` to `app/Controllers/extra/api.php`; its fallback requires and dispatches `ApiRouter`. Keep this runtime dependency and its route policy. | `RetiredRoutesTest`, `ArchitectureBoundariesTest` |
| `app/Controllers/order` | KEEP | Guest order lookup | `GuestOrderLookupController` là POST mã đơn + phone; giữ privacy/CSRF boundary. | `GuestCheckoutTest`, `SecurityBoundariesTest` |
| `app/Cron` | DEFER | Scheduled operations | Tác vụ không thuộc critical storefront/admin flow; giữ CLI/secret gating và xử lý riêng theo ops contract. | `ProductionQualityTest`, `SecurityBoundariesTest` |
| `app/View/_root` | KEEP | Storefront home | `/` render home qua controller; giữ entry page và catalog links. | `UserJourneysControllerTest`, `ProductionQualityTest` |
| `app/View/checkout` | REFACTOR | COD-only checkout | Hiện UI ưu tiên VNPay dù scope COD-only; gỡ lựa chọn/initiation VNPay mới ở UI, giữ shared order create nếu COD cần. | `GuestCheckoutTest`, `OrderPaymentInvariantsTest`, `PaymentAndInventoryTest` |
| `app/Models/extra` | KEEP | Search data | Search model là query owner cho public search; thay đổi dưới search contract. | `UserJourneysControllerTest`, `ProductionQualityTest` |
| `app/View/cart` | KEEP | Guest cart UI | Giữ cart edits/selection/checkout affordance; state follows session model. | `GuestCheckoutTest`, `UserJourneysControllerTest` |
| `app/View/extra` | KEEP | Search UI | Keep canonical search paths; empty/error states handled at view/API boundary. | `UserJourneysControllerTest`, `RetiredRoutesTest` |
| `app/Components/admin` | KEEP | Admin theme/layout | Shared admin renderer/layout is called by admin pages; avoid duplicating layout. | `AdminThemeLogsTest`, `ProductionQualityTest` |
| `app/View/green` | KEEP | Store content | Articles/promotions are current content routes; avoid extra CMS layer. | `UserJourneysControllerTest`, `ProductionQualityTest` |
| `app/View/payment` | KEEP | Payment result display | Preserve result/status display needed by existing order reconciliation; do not advertise VNPay for new orders. | `PaymentAndInventoryTest`, `OrderPaymentInvariantsTest` |

### COD-only compatibility boundary

COD-only applies to **new checkout/payment initiation**: hide/remove new VNPay choice in UI and reject new VNPay initiation at the server even if a client posts it. Keep shared order creation if COD depends on it. Preserve old callback/signature/replay, inventory, coupon and order reconciliation controls for historical or pending orders; do not remove a shared payment adapter solely because initiation is deferred. Relevant anchors: `app/View/checkout/index.php`, `public/assets/js/checkout.js`, `app/Controllers/payment/create_payment.php`, `app/Services/CheckoutOrderService.php`, `app/Services/PaymentConfirmationService.php` and tests above.

This classification is a review proposal, not completed implementation or pass evidence. `/sell` and `/api/sell/create` are `KEEP` as admin catalog routes: Router policy and `SecurityBoundariesTest` cover view access and create authorization/CSRF. `app/Controllers/Api` is `KEEP`: `Router.php` maps `/api/extra` to `app/Controllers/extra/api.php`, whose fallback requires `ApiRouter` and calls `handleRequest()`. A direct 404 for an unrelated legacy URL does not make this route-backed dependency dead.

See [`graph/cycles.md`](graph/cycles.md) for cycle evidence and [`metrics-task-proxy-report.md`](metrics-task-proxy-report.md) for bounded metrics evidence and limitations. Neither link represents a pass or signoff.

## Kiến trúc, hợp đồng và threat review

**Trạng thái review:** WP-05 passed cho architecture và locked scoped `BEFORE` tại runtime HEAD `041e657`; runtime không đổi trong lần đo này. Graph và kết luận dưới đây chỉ áp dụng phạm vi evidence nêu rõ, không thay việc xác minh runtime rộng hơn.

**Bối cảnh nghiệp vụ đã được owner chuyển:** miễn phí vận chuyển cho mọi đơn; COD là phương thức mở bán; hủy/đổi trả/hoàn tiền và đối soát cửa hàng do người vận hành xử lý thủ công; VNPay tạm hoãn hoàn toàn, chỉ xem xét lại sau nghiệm thu thật. Đây là quyết định scope, không phải xác nhận tất cả đã được triển khai trong source.

## Phương pháp và bằng chứng graph

- Dùng Codebase Memory CLI local `codebase-memory-mcp 0.12.1`, project `D-website-WebMuaBan`, root `D:/website/WebMuaBan`. `index_status` lần cuối ghi `2026-12-22T13:25:38Z`, status ready, 21 parse-partial và 32 parse-unusable; shared worktree đang được cập nhật nên đây là snapshot tại thời điểm query, không pin theo commit.
- Lọc endpoints dưới `app/`; chia module theo `app/{Controllers,Models,View,Components}/<subdirectory>`; root file thành `_root`; các khu vực app khác gom theo thư mục con đầu tiên. Cạnh là `CALLS` hoặc `IMPORTS` giữa các file; loại self-module edges khi tính fan-in/out.
- Query đầy đủ: `CALLS` có 264/264 file-pairs và 954 call references; `IMPORTS` có 47/47 pairs. Cả hai raw query trả `truncated=false`, không dùng bản `114/954` cũ đã bỏ. Query chính xác: `MATCH (a)-[r:CALLS]->(b) WHERE a.file_path STARTS WITH "app/" AND b.file_path STARTS WITH "app/" RETURN a.file_path, b.file_path, count(*) AS calls LIMIT 99998`; IMPORTS dùng cùng query với loại cạnh `IMPORTS` và alias đếm `imports`. Sau gom về module boundaries: 33 module, 106 directed cross-module pairs; 651 call refs và 40 import refs cross-module.
- Fan-in là số module khác gọi/import vào module; fan-out là số module khác module đó gọi/import tới. SCC dùng Kosaraju trên graph có hướng caller/module → dependency. Co SCC rồi tính longest directed path theo số cạnh. Kết quả: 14 SCC, một SCC 20 module và 13 singleton, độ sâu DAG sau co SCC là 1. Source review xác nhận hai SCC nhỏ là coupling có điều kiện: `CartController` ↔ `OrderLifecycleService` qua luồng `reorder()`; `auth_helper` ↔ `Auth` qua audit function được bảo vệ bằng `function_exists`. `cancelOrder()` không gọi CartController; reservation-expiry/stock paths là lifecycle dependency riêng. Đây không phải bằng chứng recursion. Source xác nhận `setupContainer()` đăng ký factory `cartController`; `Container::get()` gọi factory lười và cache instance, còn Router có callable tự require/khởi tạo controller. Không có binding `OrderLifecycleService` trong `setupContainer()`, nên cạnh service → controller ở `reorder()` là khởi tạo trực tiếp. Cut nhỏ nhất là bỏ cạnh này bằng thao tác CartModel hiện hữu trong reorder; chỉ tách audit logger nếu giảm coupling mà vẫn giữ actor/DB semantics. SCC lớn còn chứa cạnh Router/route callback và resolver động, cần source/runtime verification, không diễn giải thành 20 lỗi độc lập.

**Hai cut cần giữ nhỏ và có kiểm tra:** (1) `OrderLifecycleService::reorder()` tự khởi tạo `CartController` để thêm từng item; nếu bỏ dependency này thì chuyển đúng phần thêm item sang `CartModel`/API hiện hữu, giữ kiểm tra ownership, lỗi từng item và kết quả trả về. Chạy `FunctionalFlowsTest` (đặc biệt wrong-owner và reorder), `GuestCheckoutTest` và `OrderPaymentInvariantsTest`; rủi ro là đổi hành vi giỏ của reorder hoặc bỏ qua quyền sở hữu. `cancelOrder()` không tham gia cạnh service-controller này. (2) `Auth` gọi `log_user_action()` trong `auth_helper.php`, còn helper dùng `Auth` để resolve identity; giữ guard `function_exists` hoặc chuyển audit qua dependency đã có chỉ trong một lát cắt. Chạy `AuthAndAdminXssSecurityTest`, `SecurityBoundariesTest` và test audit liên quan; rủi ro là include order, audit bị mất/lặp hoặc khác thông tin actor. Đây là đề xuất nếu chạm code về sau, không phải yêu cầu refactor WP-05.
- `architecture.json` của Codebase Memory còn báo một cycle JS với các function `green-cart.load`, `green-cart.render`, `green-cart.change`; đây là cycle khác graph `app/` bên trên.
- [Graph artifacts](graph/module_summary.json): raw grouped CALLS/IMPORTS tại `graph/module_edges.json` và `graph/import_edges.json`; query args tại `graph/calls_query.json`, `graph/imports_query.json`, `graph/architecture_query.json`; callback trace tại `graph/payment_callback_trace.json`; raw architecture tại `graph/architecture.json`; index status tại `graph/index_status.json`; script tái lập aggregation tại `graph/analyze_graph.py`. Chạy `python evidence/WP-05/graph/analyze_graph.py` sau khi lấy lại hai raw query.

| Module | Fan-in | Fan-out |
|---|---:|---:|
| `app/Core` | 26 | 15 |
| `app/Controllers/_root` | 14 | 5 |
| `app/_root` | 9 | 1 |
| `app/Models/admin` | 8 | 2 |
| `app/Services` | 6 | 5 |
| `app/Controllers/cart` | 6 | 4 |
| `app/Components/header` | 0 | 8 |
| `app/Controllers/extra` | 4 | 3 |
| `app/Models/product` | 6 | 1 |
| `app/Controllers/product` | 2 | 5 |

The complete fan-in/out list for all 33 modules is in [`graph/module_summary.json`](graph/module_summary.json).

**Giới hạn:** đây là bounded source graph, không bao gồm `public/`, tests, schema, CSS, JS ngoài cycle report, SQL string references hay files cố ý bị ignore. Index ghi 21 parse-partial và 32 parse-unusable files; `app/View/checkout/index.php` là parse-unusable toàn file. Kết luận trọng yếu tại đây được xác nhận thủ công bằng `rg`/source. Graph positive result không chứng minh absence, dead code hay completeness.

## Runtime edges đã đối chiếu bằng source + CLI + `rg`

- `public/index.php` nạp bootstrap và `app/Core/Router.php`. Router giữ allowlist map route→target/policy; callable/file target được require/dispatch ở runtime. `public/admin/index.php` xác thực admin rồi `require $viewFile` đã chọn. Đây là dynamic/include edges, không đọc hết được từ CALLS graph.
- Checkout form trong `app/View/checkout/index.php:151,349-370` POST `/payment/vnpay/create`; `public/assets/js/checkout.js:86` đọc radio payment và fallback `vnpay`. `Router.php:148-153` gắn `POLICY_PUBLIC_CSRF` cho create và webhook policy cho IPN; `create_payment.php:13-14` gọi `requirePostAndCsrf`, lấy giỏ guest theo session, validate địa chỉ, rồi gọi `CheckoutOrderService::createOrder`. Controller `:63` và service `CheckoutOrderService.php:55` đều mặc định `vnpay`, chấp nhận `vnpay|cod`; controller `:95-103` đưa COD tới success trước build URL gateway (`:110-142`). UI đánh dấu VNPay selected mặc định. `isCodPaymentEnabled()` chỉ bật/tắt COD; không tự vô hiệu hóa VNPay.
- **Quyết định scope:** VNPay không được dùng cho đơn mới. Chưa đổi runtime trong WP-05. Lát cắt COD-only về sau cần đổi default/offer ở view + JS, server/controller/service phải reject VNPay mới (không tin lựa chọn client), xác nhận free-shipping rule ở source/test, và xử lý config prod hiện yêu cầu `VNPAY_TMN_CODE`/`VNPAY_HASH_SECRET`. Không gỡ callback/signature/replay controls cho các order/đối soát hiện hữu; chỉ decommission callbacks sau quyết định riêng và đối chiếu mọi nghĩa vụ pending. Chưa có gateway thật nghiệm thu.
- `/webhooks/vnpay/ipn` dùng `POLICY_WEBHOOK_VNPAY`; `/payment/vnpay/return` là public return/display, nhưng cả `return.php:17` và `ipn.php:20` gọi `PaymentConfirmationService::processVnpayCallback`. Service `PaymentConfirmationService.php:17-40,48-114` kiểm HMAC qua `hash_equals`, khóa order `FOR UPDATE`, đối chiếu amount ×100, status/idempotency; các transaction tiếp tục khóa inventory/coupon. `PaymentAndInventoryTest`, `OrderPaymentInvariantsTest`, `GuestCheckoutTest` có các test callback/replay. Giữ những controls này dù initiation bị hoãn.
- **Admin catalog authorization đã được xác minh, không còn blocker route-owner:** Router maps `GET /sell` to `app/View/product/sell.php` with `POLICY_ADMIN_VIEW` and `POST /api/sell/create` to `SellController` with `POLICY_ADMIN_CSRF`. `SecurityBoundariesTest.php:59-84` proves a normal customer receives 403 and creates no row, then a logged-in admin can publish through the same endpoint; policy middleware enforces admin + CSRF before dispatch. Keep these as admin catalog routes; stale seller-retired wording does not justify removing them. `/api/my-products` also remains admin-only. No production/runtime test was run for this review.

**Owner các dependency động trọng yếu và cách xác minh:** `public/index.php` → bootstrap → Router sở hữu chọn route và policy; allowlist Router sở hữu ánh xạ route sang file/callable. `public/admin/index.php` sở hữu kiểm tra session admin và dispatch view được chọn. `setupContainer()` trong `app/Core/Container.php` đăng ký factory `cartController`; `Container::get()` gọi factory lười và cache singleton. Tuy nhiên, `CartController::__construct($pdo)` yêu cầu PDO còn factory lại gọi `new CartController()` không đối số; không thấy caller source cho `service('cartController')`/`get('cartController')`. Đây là binding latent có khả năng lỗi nếu resolve; không dùng nó làm bằng chứng runtime hoạt động, và không sửa trong evidence scope. Router còn có callable `/api/cart` tự `require_once` `CartController`; view/checkout/payment khởi tạo controller trực tiếp bằng PDO. `OrderLifecycleService::reorder()` cũng tự khởi tạo `CartController` (không qua container). Xác minh các cạnh này bằng `ArchitectureBoundariesTest`, `GuestCheckoutTest`, `FunctionalFlowsTest`; kiểm tra policy bằng security tests. Route tạo payment do Router policy + `create_payment.php` + `CheckoutOrderService` sở hữu; IPN/return do Router policy + adapter + `PaymentConfirmationService` sở hữu. Xác minh bằng `GuestCheckoutTest`, `PaymentAndInventoryTest`, `OrderPaymentInvariantsTest`. Đây là source verification các include/policy đã biết, không phải trace exhaustive runtime.

**Lệnh/đối chiếu:**

- `codebase-memory-mcp.exe cli index_status --project D-website-WebMuaBan --format json --diagnostics summary`
- `codebase-memory-mcp.exe cli query_graph --args-file evidence/WP-05/graph/calls_query.json` và `.../imports_query.json`; file raw lưu ở `graph/`, kiểm `returned == total` và `truncated == false` trước aggregate.
- `codebase-memory-mcp.exe cli get_architecture --args-file evidence/WP-05/graph/architecture_query.json`
- `codebase-memory-mcp.exe cli check_index_coverage` cho Router, CheckoutOrderService, PaymentConfirmationService, controller/config/tests và checkout view; checkout view báo `unusable`, nên đọc source trực tiếp.
- `rg -n 'require_once|require |include_once|include |payment/vnpay/create|webhooks/vnpay/ipn|isCodPaymentEnabled' app/Core/Router.php app public/index.php public/admin/index.php config/config.php`
- `rg -n 'payment_method|buildVnpayUrl|processVnpayCallback|verifyVnpaySignature|hash_equals|FOR UPDATE|vnp_Amount' app/View/checkout/index.php public/assets/js/checkout.js app/Controllers/payment app/Services/CheckoutOrderService.php app/Services/PaymentConfirmationService.php tests/GuestCheckoutTest.php tests/PaymentAndInventoryTest.php tests/OrderPaymentInvariantsTest.php`

## Hợp đồng và owner theo module

| Hợp đồng | Source owner (module, không suy ra cá nhân) | Invariant/coverage |
|---|---|---|
| Canonical routes, HTTP policy | `public/index.php`, `app/Core/Router.php`, `PolicyMiddleware.php` | Route allowlist; POST/API CSRF; server policy. `ArchitectureBoundariesTest`, `SecurityBoundariesTest`, `RetiredRoutesTest`. |
| Guest cart/session | `CartController`, `CartModel`, header/cart JS | `guest_token`, cart selection/mutation; guest cannot access other cart. `GuestCheckoutTest`, cart/security coverage. |
| Order, price, coupon, inventory | `CheckoutOrderService`, `OrderLifecycleService`, order/cart/product models | Server-side price/stock, transaction, reservation lifecycle/replay; COD and coupon rules. `PaymentAndInventoryTest`, `OrderPaymentInvariantsTest`, `GuestCheckoutTest`. |
| Payment callback | `PaymentConfirmationService`; VNPay controller adapters | Signature, amount, order lock, one-time confirmation, inventory/coupon accounting. VNPay deferred for new initiation; callback contract remains protected. |
| Admin mutation/auth | `public/admin/index.php`, `auth_helper.php`, Admin controllers | `requireAdmin`/JSON auth + CSRF per mutation; admin order/status writes, gồm xác nhận COD paid chỉ sau delivered (`AdminOrderController.php:46-65`). `AdminOperationsTest`, `SecurityBoundariesTest`, CSRF tests. |
| Persistence/config | `Database.php`, PDO callers/models, `config/config.php`, migrations | MySQL/PDO; order/payment states and explicit config. No schema or secret change in review. |

**Contract detail (current source; COD-only rejection is a future cutover requirement):**

- **Checkout/order creation:** `POST /payment/vnpay/create` (Router `POLICY_PUBLIC_CSRF`) accepts cart selection from session plus `shipping_name`, `shipping_phone`, `specific_address`/`shipping_address`, optional ward/province, `coupon_code`, `payment_method`, `order_notes`; browser totals and order IDs are not trusted. Current controller/service accept `vnpay|cod` and default to VNPay. Success JSON is `code=00`, `message=success`, redirect/payment URL in `data`, and `order_number`; errors return HTTP 400 with `code=99` and message (form submissions return to checkout with an error). Service inserts `orders` with server-generated `order_number`, buyer/recipient/shipping fields, subtotal/discount/total, coupon fields, status/payment fields, `inventory_state`, `reservation_expires_at`; `order_items` snapshot product title/price/quantity/subtotal; `products.stock_quantity` decrements atomically. COD currently starts `pending/pending/reserved` with no expiry; VNPay starts `pending/pending/reserved` with 15-minute expiry; zero-total orders start `confirmed/paid/committed`. The future WP-08 COD-only cutover must explicitly reject submitted `payment_method=vnpay` server-side and move UI/default to COD; this is not current behavior and is outside the WP-06 read-only pilot. Anchors: `GuestCheckoutTest`, `PaymentAndInventoryTest`, `OrderPaymentInvariantsTest`.
- **Admin stock:** `POST /api/admin/products/stock` requires admin + CSRF; inputs `product_id`, nonnegative integer `stock_quantity`. Success JSON `{success:true}`; invalid fields 400, missing/deleted product 404, wrong method 405, authorization/CSRF denied before handler. Persists `products.stock_quantity`, updates `updated_at`, reactivates `sold` when stock becomes positive, and writes an admin audit event with old/new stock. Anchors: `SecurityBoundariesTest` (customer denied/admin update persisted), `AdminOperationsTest`.
- **Admin order/COD:** `POST /api/admin/orders/status` requires admin + CSRF; inputs `order_id`, `status` in `confirmed|shipping|delivered|mark_cod_paid`. Success is `{success:true,status:<value>}`; invalid input 400, absent order 404, invalid lifecycle/payment/inventory transition 409, internal failure 500. Status changes lock the order row and require `inventory_state` reserved/committed; fulfillment allows paid orders or pending COD only. `mark_cod_paid` requires COD + pending payment + delivered, then atomically sets `orders.payment_status=paid`, `inventory_state=committed`; all successful changes are audited. Anchors: `AdminOperationsTest`, `SecurityBoundariesTest`.

**Boundary findings:** views still read request/session and some SQL directly (e.g. checkout view reads user info; admin/catalog controllers and payment handler issue PDO statements). `Models → Services`, `Services → Controllers`, and `Controllers → View/Core` edges appear in graph/source; layering is not a fully acyclic MVC boundary. Treat as constrained legacy hotspots; move only when a use case change has an owner, contract, test and measured benefit. No new wrapper solely to make the diagram cleaner.

**Duplication candidates:** payment method default `vnpay` exists in view radio, JS fallback, controller input fallback and service option fallback. This is a real single-source-of-truth risk for COD-only cutover; server must own final acceptance. COD flag appears both in UI rendering and service validation by design (display vs enforcement), not a reason to remove server check. Compare `AdminOrderController` status logic with `OrderLifecycleService` before any future consolidation; do not merge without invariant/test mapping.

**Dead-code candidates:** none certified by this review. Retired-route docs conflict with current live seller/admin routes noted above. Direct includes, route aliases, scripts and test callers must all be proven absent before any retirement. Chat/profile/review or old services are not marked dead merely because customer HTTP aliases are retired.

## Locked scoped `BEFORE` baseline — passed

PM verified the locked scoped baseline at unchanged runtime HEAD `041e657`. Architecture map: **33/33 modules**, **2 conditional cycles**, dependency depth **1** after SCC collapse. The locked agent task trials have median **12.411944 s** and **2,632 visible context/task bytes**; hidden prompt/context bytes are excluded and are not claimed as measured. Three fresh QA DB/process pairs produced **69/69** checks for the targeted AdminOperations run and **18/18** suites for `run_all`; medians are **3,798 ms** and **34,834 ms**, respectively. Six PHP lint checks passed. No runtime files were edited and no approval gates were bypassed. Earlier exploratory coding-trial timings in this document are superseded for the locked task-time baseline; they remain separate exploratory evidence and do not establish a speedup.

**PM-controlled QA baseline at unchanged runtime HEAD `041e657`:** three fresh QA databases and server processes used PHP 8.3.14, the project QA runtime config, seeded `data/muabandocu.sql` plus migrations, and loopback Apache/MySQL. For each pair, timing excludes server/database startup; `AdminOperationsTest` ran before the full `run_all` suite. Admin timings: 3,799 / 3,781 / 3,798 ms (median **3,798 ms**). Full-suite timings: 34,834 / 33,958 / 35,776 ms (median **34,834 ms**); all three reported 18/18 suites passing. Raw `.time` contents, suite `SUMMARY` lines and `RUN_ALL_PASSED` markers are in [`graph/qa-before.txt`](graph/qa-before.txt). OS cache was warm, but OS cache and machine load were not isolated or controlled; these are repeatability samples, not a speedup claim. No test was rerun for this documentation update.

## Threat review — checkout, admin, payment

- **Checkout and inventory:** treat guest token, cart IDs/quantities, coupon, address, payment method and all client totals as untrusted. CSRF and service-side validation guard the request; DB price/stock and coupon limits are authoritative. Concurrent checkout, stale reservation expiry and admin stock writes must remain transaction/lock safe: reject insufficient stock, avoid double reservation/release, keep quantity nonnegative, and make callbacks/retries idempotent. Tests: `PaymentAndInventoryTest`, `OrderPaymentInvariantsTest`, `GuestCheckoutTest`; verify race/lock behavior with isolated DB tests before any implementation that changes these paths. Free shipping is the approved rule; current source/test conformance is still unverified. Guest order lookup must match both code and phone and retain rate limiting/privacy behavior.
- **Admin:** unauthorized page/API requests must fail server-side; CSRF for mutation; retain admin state/status transaction, audit log, and no direct endpoint bypass. UI hiding is not authorization.
- **Payment:** new VNPay initiation deferred; do not weaken retained signature, constant-time compare, amount equality, lock, replay/idempotency, late callback, inventory/coupon reconciliation or log redaction. Return query alone must not declare paid. Preserve callbacks while needed for reconciliation.
- **Future WP-08 implementation constraint:** COD is the sole new checkout method; free shipping applies to every order; cancellation/returns/refunds and store reconciliation remain manual. The future checkout cutover must reject VNPay initiation server-side while retaining payment-history callback controls needed for existing orders. These checkout and payment changes are outside the WP-06 read-only pilot. No schema/migration or production data change is implied by this architecture evidence.
- **Privacy:** order address/phone and any consent/retention decisions remain sensitive; no token/secret in logs/evidence. WP-01 still owns explicit consent/retention policy; no consent rule is asserted as already implemented.

## ADR-05.1 — Quyết định kiến trúc (accepted)

**Decision:** giữ PHP/MySQL/PDO modular monolith và public route/auth/data contracts; không migration framework. Chỉ tách ranh giới theo use case khi contract/test/impact chứng minh lợi ích. Giữ callback/payment controls cho đối soát và nghĩa vụ hiện hữu.

**Context:** storefront guest và admin hiện có đã qua QA. Graph tĩnh báo SCC lớn và route/controller/data cycle, nhưng nhiều cạnh đến từ require/route resolver/runtime dispatch. Rewrite lớn sẽ đổi nhiều caller/security/payment contracts trong khi chưa có bằng chứng cần thay stack.

**Consequence:** ưu tiên vertical slices, contract owner và targeted tests; chấp nhận boundary debt đã ghi nhận và đo DX trước/sau bằng protocol riêng. Không thêm abstraction chỉ để làm graph đẹp. Acceptance ghi nhận WP-05 architecture + locked scoped `BEFORE`; WP-06 và WP-08 vẫn giữ các cổng riêng theo scope.
## Quyết định và cổng còn lại

1. Business direction recorded: free shipping every order, COD only, manual cancellation/return/refund and store reconciliation; VNPay deferred. No implementation/change is part of this evidence task.
2. WP-06 pilot gate: zero new ownership-boundary, dependency-cycle, or authorization/CSRF failures; on the same fixed task and measurement protocol, context/task bytes and files touched must not increase, while CSS conflict count should decrease. Any security or customer/admin contract regression is a stop, not a tradeoff. Preserve evidence of the same task, baseline/after values, changed-file list, active CSS selector conflict definition, viewport captures and targeted tests before claiming improvement.
4. WP-05 acceptance is limited to the architecture and locked scoped `BEFORE` evidence above. CSS runtime sampling covers 21 Chrome route/viewport samples and 143 assigned matched-rule overlap units; these units are open overlap debt, not 143 user-visible defects. Coverage boundaries remain as recorded in the CSS section.
5. Evidence scope check: Codebase Memory generation has best-effort coverage; specific checkout template was read directly. No tests or production integrations were run for this documentation review.

## Artifacts

- Static dependency data and reproducible aggregation: [`graph/module_summary.json`](graph/module_summary.json), [`graph/module_edges.json`](graph/module_edges.json), [`graph/import_edges.json`](graph/import_edges.json), [`graph/analyze_graph.py`](graph/analyze_graph.py).
- Index/architecture snapshots: [`graph/index_status.json`](graph/index_status.json), [`graph/architecture.json`](graph/architecture.json).
- Product/runtime source anchors: Router, checkout view/script, `create_payment.php`, `CheckoutOrderService`, `PaymentConfirmationService`, IPN/return, `config.php`; mapped to tests above.









## CSS conflict audit — WP-05 bounded review

**Scope/evidence:** read-only source review plus Playwright CSSOM/computed-style capture on QA `127.0.0.1:18080`; raw evidence and current sample limits are linked below. Initial localhost:28080 attempt failed and was superseded by the QA capture.

**Observed amplification causes (source evidence):**

- Global theme injection in `app/Components/frontend/FrontendThemeRenderer.php` emits `:root` token overrides with `!important`, generic `html`, `body`, `footer`, and button rules. This inline style is page-dependent and competes with file CSS; footer and broad button ownership can override component intent.
- `public/assets/css/green-shell.css` imports `storefront-type.css`, then has several generations of header adjustments. In particular `body:has(.green-header)` selectors (around lines 295–357) bypass `body.green-home`/`body.green-shop` scope, while repeated `@media` blocks and `!important` patches make order/specificity determine outcome. Header is rendered through `app/Components/header/GreenHeader.php` on multiple pages, so the same shell file has broad reach.
- `storefront-type.css` is linked directly on checkout and imported by green-shell; typography ownership thus differs by route. Source has a storefront-specific `body:has(.green-header) :is(h1,h2,h3)` override (also observed in prior proxy report), creating a high-specificity override path.
- Admin styles are split by layout and page: `AdminHeader.php` links `admin-type.css`; product/stock/sell views separately link `admin-products.css`; `PaymentsView.php` links `admin-orders-revenue.css`. Admin page rules therefore rely on page CSS loading after shared admin type. Existing proxy notes a `.stock-save` 13px vs `.catalog-primary` 16px utility difference at 1440px, but not enough to certify conflict without runtime evidence.
- Breakpoint ownership is inconsistent in the audited set: green shell contains multiple narrow-width media blocks and late `body:has` overrides; admin revenue uses `max-width:760px`, while other admin CSS uses distinct cutoffs. This raises change amplification at shared selectors; exact collisions are unmeasured.

**Pilot A+B CSS ownership contract for WP-06 (recommendation):**

1. **A — shared tokens/type:** `storefront-type.css` owns only documented `--store-*` tokens and base typography under an explicit storefront root (e.g. `.storefront`); `admin-type.css` owns admin-only type/tokens under `.admin-app`. No unscoped `body`, `html`, `footer`, element-wide button, or `:root !important` rules from component/page CSS. Theme data may set tokens only on the storefront root.
2. **B — component/page CSS:** each component stylesheet owns classes beneath its component root; page CSS owns page layout only. Shared header rules live in one header owner and route-specific variants use explicit root modifiers, not `body:has`. Each property has one declared owner; overrides require a documented reason and remain adjacent to the owning component. Keep breakpoint tokens/cutoffs in one contract and test target viewport boundaries.



### QA runtime follow-up (2026-12-22)

A later read-only capture succeeded on parent-provided QA `127.0.0.1:18080`. Raw observations are in [`css-runtime-samples.json`](css-runtime-samples.json). Storefront home returned 200 at 1440px and 390px; body font was Be Vietnam Pro, H1 Playfair Display (80px desktop, 39px mobile), and `scrollWidth == viewport width` in both samples. Stylesheet order included Bootstrap, index, mobile responsive, unified product cards, home improvements, green-home, home-products, green-shell, footer and green-cart; asset query versions were captured raw.

Admin login was captured and authenticated admin pages were captured in the follow-up below.

### Matched-rule conflict count — runtime sample, QA 127.0.0.1:18080

**Operational definition:** for each page/viewport, inspect the first matching probe element for `h1`, `header/#mainHeader/.green-header`, `button`, `a`, and `.product-card/.gc-card/article`. Count one conflict per probe-element × property when at least two *distinct declaration values* appear in CSS rules that match the element and whose media conditions are active. Same-value duplicate declarations are excluded. The raw file includes matched selectors, values, importance, stylesheet source, computed values, URL/status, and probe counts. CSSOM inaccessible cross-origin stylesheets are listed separately; their declarations are excluded from this count, so treat it as an in-scope/local CSS lower bound, not a complete page-wide conflict count.

| Route | 1440px conflict pairs | 390px conflict pairs | Result |
|---|---:|---:|---|
| `/` | 6 | 9 | 200 |
| `/products` | 8 | 12 | 200 |
| `/articles?slug=mua-do-gia-dung-cu-co-trach-nhiem` | 4 | 8 | 200 |
| `/admin/login` | 2 | 2 | 200 |

These are matched declaration overlaps, not user-visible defects by definition. Under the owner assignment below, every measured pair is open debt unless a documented exception is later approved; no current pair is classified as accepted.

Raw file: [`css-conflict-runtime-raw.json`](css-conflict-runtime-raw.json).

### Owner assignment and scope lock for the 51 measured overlaps

The historical 51 metric units are the per-route/probe totals in `css-conflict-runtime-raw.json` (home 15, catalog 20, article 12, admin login 4 across 1440px and 390px). Ownership below is normative for WP-06; it does not infer ownership from the current cascade. Every measured pair is assigned. **Accepted-intent count: 0** because no approved exception record was found. **Unassigned count: 0** by this assignment decision. Until an owner documents intent and links evidence, all 51 remain open CSS debt; this count is an overlap inventory, not a claim of 51 user-visible defects.

| Route / probes | Units (1440 + 390) | Normative owner | Classification and anchors |
|---|---:|---|---|
| `/` — h1 | 2 desktop + 2 mobile | Home hero (`green-home.css`) | Open debt: generic `h1` plus repeated `.green-home .gh-hero h1` declarations; responsive values may be intentional but have no approved exception. `green-home.css:51,397,417,618` and `storefront-type.css:18,21`. |
| `/` — header/button | 4 desktop + 5 mobile | Shared storefront header (`GreenHeader.php` + `green-shell.css`) | Open debt: scoped header selectors overlap `body:has(.green-header)` late overrides, with differing display/padding/font-size/width. `green-shell.css:295-357`; root reset also hits controls. |
| `/` — link | 2 desktop + 2 mobile | Home content link/skip-link (`green-home.css`) | Open debt: generic `*` reset/`.green-home a` and `.green-home .gh-skip-link` compete for padding/color. |
| `/products` — h1 | 3 desktop + 3 mobile | Catalog page title (`green-shop.css`) | Open debt: `.section-title` rules repeated across responsive blocks and overlap generic `h1`; font family/color also differ. |
| `/products` — header/button/link | 2 + 5 + 1 desktop; 2 + 5 + 2 mobile | Shared storefront header (`green-shell.css`) for header/button; catalog nav (`green-shop.css`) for page link | Open debt: shared header layered selectors as above; page link padding is declared across generic and route-scoped rules. |
| `/products` — product card | 3 desktop + 3 mobile | Catalog product card (`green-shop.css`) | Open debt: `.product-card` from `unified-product-cards.css` conflicts with green-shop background/radius/shadow rules. `unified-product-cards.css:25` and `green-shop.css` product-card declarations. |
| `/articles?slug=mua-do-gia-dung-cu-co-trach-nhiem` — h1 | 1 desktop + 1 mobile | Article content (`green-content.css`) | Open debt: `.gc-intro h1` and `.gc-article h1` size declarations overlap; no approved precedence note (`green-content.css` around responsive article rules). |
| Article — header/button/link | 2 + 4 + 1 desktop; 2 + 5 + 2 mobile | Shared storefront header (`green-shell.css`) for header/button; article navigation (`green-content.css`) for content links | Open debt: header generation overlap; link typography/padding is duplicated between shell and content scopes. |
| `/admin/login` — button/link | 1 + 1 desktop; 1 + 1 mobile | Admin auth controls (`auth-editorial.css`) | Open debt: `.toggle-password` and `.auth-close` each have competing color declarations, including duplicate `.auth-close` rules. `auth-editorial.css:1-70`. |

**Amplification details:** repeated selector/value variants and high-specificity `body:has(...)` in shared shell make a local header change affect home, catalog, and article routes. `storefront-type.css` declares `:root` tokens while `unified-product-cards.css:6,264,286,338,398` redeclares root card tokens at breakpoints; `FrontendThemeRenderer::renderThemeStyles()` emits another runtime `:root` token layer and broad `html/body/footer/button` rules (`FrontendThemeRenderer.php:76-145`). This is a three-source token/cascade chain. `GreenHeader.php:49-50` injects the common shell/footer stylesheet links; home additionally loads index/mobile/unified/home-improvements/green-home/home-products before shell and footer (order is captured in raw samples), while catalog/article load route-specific files. Breakpoint drift is present across home (`green-home.css` 560/700/850px and `home-improvements.css` 480/767/768/991px), shell (`green-shell.css`, including 360px), content (`green-content.css` 480/760px), catalog (`green-shop.css`) and admin auth (520px). Keep these as current open debt, not “intentional” by assumption.

**Inline/template duplication:** runtime theme variables and broad rules come from `FrontendThemeRenderer.php`; generated banner markup adds inline style attributes and a further `<style>` block (`:407+`). Multiple storefront page templates/components insert their own stylesheet links, so CSS ownership and source order are coupled to PHP template composition. WP-06 pilot recommendation remains `/articles` as a read-only content page: give it one `.gc-*` root owner in `green-content.css`, retain `green-shell.css` solely for `.green-header` and footer solely for footer, move shared type/tokens to scoped roots, and record any approved responsive override beside the owning rule. Do not include checkout mutation in the pilot.

These route/probe allocations replace the earlier provisional statement that an accepted/unowned split could not be made: ownership is now assigned by architecture decision, while **all 51 measured overlaps remain open debt and no overlap is marked accepted** until an owner provides a written exception and evidence.

### Authenticated admin and expanded viewport follow-up

Admin capture now used a temporary account created with `TestHarness::createTestUser('admin','active')`, signed in through the standard `/admin/login` form, and fetched the final routes below. The temporary account was deleted by matching its captured QA id, username, email and `role='admin'`; deletion reported one row. No password or user identifier is stored in evidence. Read-only pages returned 200:

- `/public/admin/index.php?page=products`
- `/public/admin/index.php?page=stock`
- `/public/admin/index.php?page=payments` (revenue view)

Home and catalog were captured at 1440px, 1024px and 390px as requested; article, admin login, and the three authenticated admin views were captured at the same widths for consistent comparison. The raw JSON was refreshed with those 21 samples. Metric counts by probe are: home H1 2 at all widths, button 2/2/5, link 2 at all widths; catalog H1 3 at all widths, button 1/1/5, link 1 at all widths, card 3 at all widths; article H1 1 all widths, button 1/1/5, link 2 all widths; admin login button/link 1 each all widths. Authenticated products and stock each: H1 3 all widths, header 2 all widths, link 2 all widths, plus button 2 at 390px. Revenue: H1 2, header 2, link 2 and card 2 at all widths, plus button 2 at 390px.

Normative owner assignment for the expanded sample: home H1/button/link → `green-home.css` home hero/link owner except buttons inside shared header → `green-shell.css`; catalog H1/card/content links → `green-shop.css`, catalog header/buttons → `green-shell.css`; article title/body links → `green-content.css`, header/buttons → `green-shell.css`; admin login controls → `auth-editorial.css`; admin product/stock H1 and content links → page view CSS (`admin-products.css`) with base typography owned by `admin-type.css`, shared header → `AdminHeader.php`/admin layout CSS, buttons under the relevant page owner; revenue H1/cards/content links → `admin-orders-revenue.css`, base typography and shared header → admin type/layout owner. All units remain open debt absent approved exception.

The 51 count is the historical subset at 1440px + 390px for the original four public/login routes. Expanded unique route/viewport inventory has 143 probe-property overlap units across 7 routes × 3 widths (sums across the 5 first-match probes; 1024px adds the middle viewport). No route/probe is unassigned under this ownership mapping. The exact calculation remains reproducible from per-probe `conflictCount` fields in raw JSON. Admin computed evidence is now present; earlier “authenticated pages not captured” notes above are superseded by this follow-up.


**Inline-style boundary:** the measured CSS rule overlap count does not count declarations on `style=` attributes, generated `<style>` blocks, or CSS properties assigned through JS `.style`. Source anchors found in this pass include `FrontendThemeRenderer.php:348-407` (inline banner layout, generated markup and style block), `public/assets/js/checkout.js:105-137` (checkout toast display/animation and inline toast markup), `public/assets/js/main.js:137,158,212,223-228` (cart badge/toast/hover properties), and `public/assets/js/green-home.js:158` (scroll-driven transform). These are presentation owners that can outrank stylesheet declarations and should be represented as explicit state/classes in the WP-06 pilot where applicable; they are excluded from the 143 matched-rule overlap units. No inline style mutation was changed.


