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
| `app/Controllers/sell` | DEFER | Catalog administration vs legacy seller | Stale docs nói `/sell` retired, nhưng Router map `/sell` và `/api/sell/create`; admin CSRF test tạo product. Chỉ đổi sau owner quyết định route/catalog contract. | `ArchitectureBoundariesTest` |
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

This classification is a review proposal, not completed implementation or pass evidence. `/sell` is deliberately `DEFER`: source and `ArchitectureBoundariesTest` show a live admin-gated catalog-create path despite stale docs describing retirement. `app/Controllers/Api` is `KEEP`: `Router.php` maps `/api/extra` to `app/Controllers/extra/api.php`, whose fallback requires `ApiRouter` and calls `handleRequest()`. A direct 404 for an unrelated legacy URL does not make this route-backed dependency dead.

See [`graph/cycles.md`](graph/cycles.md) for cycle evidence and [`metrics-task-proxy-report.md`](metrics-task-proxy-report.md) for bounded metrics evidence and limitations. Neither link represents a pass or signoff.

## Kiến trúc, hợp đồng và threat review

**Trạng thái review:** đã ghi nhận kiến trúc/contract evidence; chưa tuyên bố WP-05 đạt toàn bộ cổng. Bảng task/CI DX do owner khác thực hiện; audit CSS do PM thực hiện. Graph và kết luận dưới đây chỉ áp dụng phạm vi tĩnh đã nêu, không thay việc xác minh runtime.

**Bối cảnh nghiệp vụ đã được owner chuyển:** miễn phí vận chuyển cho mọi đơn; COD là phương thức mở bán; hủy/đổi trả/hoàn tiền và đối soát cửa hàng do người vận hành xử lý thủ công; VNPay tạm hoãn hoàn toàn, chỉ xem xét lại sau nghiệm thu thật. Đây là quyết định scope, không phải xác nhận tất cả đã được triển khai trong source.

## Phương pháp và bằng chứng graph

- Dùng Codebase Memory CLI local `codebase-memory-mcp 0.12.1`, project `D-website-WebMuaBan`, root `D:/website/WebMuaBan`. `index_status` lần cuối ghi `2026-12-22T13:25:38Z`, status ready, 21 parse-partial và 32 parse-unusable; shared worktree đang được cập nhật nên đây là snapshot tại thời điểm query, không pin theo commit.
- Lọc endpoints dưới `app/`; chia module theo `app/{Controllers,Models,View,Components}/<subdirectory>`; root file thành `_root`; các khu vực app khác gom theo thư mục con đầu tiên. Cạnh là `CALLS` hoặc `IMPORTS` giữa các file; loại self-module edges khi tính fan-in/out.
- Query đầy đủ: `CALLS` có 264/264 file-pairs và 954 call references; `IMPORTS` có 47/47 pairs. Cả hai raw query trả `truncated=false`, không dùng bản `114/954` cũ đã bỏ. Query chính xác: `MATCH (a)-[r:CALLS]->(b) WHERE a.file_path STARTS WITH "app/" AND b.file_path STARTS WITH "app/" RETURN a.file_path, b.file_path, count(*) AS calls LIMIT 99998`; IMPORTS dùng cùng query với loại cạnh `IMPORTS` và alias đếm `imports`. Sau gom về module boundaries: 33 module, 106 directed cross-module pairs; 651 call refs và 40 import refs cross-module.
- Fan-in là số module khác gọi/import vào module; fan-out là số module khác module đó gọi/import tới. SCC dùng Kosaraju trên graph có hướng caller/module → dependency. Co SCC rồi tính longest directed path theo số cạnh. Kết quả: 14 SCC, một SCC 20 module và 13 singleton, độ sâu DAG sau co SCC là 1. Source review xác nhận hai SCC nhỏ là coupling có điều kiện: `CartController` ↔ `OrderLifecycleService` qua các flow `cancel()`/`reorder()` riêng, và `auth_helper` ↔ `Auth` qua audit function được bảo vệ bằng `function_exists`. Đây không phải bằng chứng recursion. Container vẫn `UNVERIFIED`: graph chưa chứng minh cạnh ngược hay runtime resolution đầy đủ. Các cut nhỏ nhất là bỏ cạnh service → controller bằng thao tác `CartModel` tương đương trong `reorder()`, và chuyển audit function ra logger/service hiện hữu nếu phù hợp; chưa cần thêm abstraction. SCC lớn còn chứa cạnh Router/route callback và resolver động, cần source/runtime verification, không diễn giải thành 20 lỗi độc lập.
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
- Source/docs discrepancy cần owner xác nhận: feature docs nói seller `/sell` đã retire, nhưng Router hiện map `/sell` tới `app/View/product/sell.php` với `POLICY_ADMIN_VIEW`, và `/api/sell/create` tới `SellController` với `POLICY_ADMIN_CSRF`; ArchitectureBoundariesTest còn kiểm tra POST route. Không gọi đây là dead code và không xóa trong scope review. `/api/my-products` cũng là admin-only còn hoạt động.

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

**Boundary findings:** views still read request/session and some SQL directly (e.g. checkout view reads user info; admin/catalog controllers and payment handler issue PDO statements). `Models → Services`, `Services → Controllers`, and `Controllers → View/Core` edges appear in graph/source; layering is not a fully acyclic MVC boundary. Treat as constrained legacy hotspots; move only when a use case change has an owner, contract, test and measured benefit. No new wrapper solely to make the diagram cleaner.

**Duplication candidates:** payment method default `vnpay` exists in view radio, JS fallback, controller input fallback and service option fallback. This is a real single-source-of-truth risk for COD-only cutover; server must own final acceptance. COD flag appears both in UI rendering and service validation by design (display vs enforcement), not a reason to remove server check. Compare `AdminOrderController` status logic with `OrderLifecycleService` before any future consolidation; do not merge without invariant/test mapping.

**Dead-code candidates:** none certified by this review. Retired-route docs conflict with current live seller/admin routes noted above. Direct includes, route aliases, scripts and test callers must all be proven absent before any retirement. Chat/profile/review or old services are not marked dead merely because customer HTTP aliases are retired.

## Bounded `BEFORE` architecture baseline — passed

PM verified three timed coding trials in isolated copies for the same combined two-edit task. Elapsed times were 38.2630964 s, 26.4165874 s, and 26.0567679 s; median **26.417 s**. Six PHP lint checks passed, the module mapping is **33/33**, and the existing checkout/admin/payment threat controls were reviewed. No approval gates were bypassed, and no runtime files were edited by these trials. The measurements are evidence for this bounded `BEFORE` baseline only: repeated trials were performed by a warm agent, the recorded scope is file bytes/task diff rather than a general productivity or speedup measure, and there is no claim of general speedup. Full WP-05 acceptance criteria and downstream eligibility remain governed by the plan; this bounded baseline does not satisfy unrelated unknown metrics such as a global CSS conflict audit.

## Threat review — checkout, admin, payment

- **Checkout:** untrusted POST/cart/coupon/guest token/price/address. Route CSRF plus server-side field/price/stock/coupon validation; guest lookup uses code + phone, with rate limiting. Maintain duplicate submit/idempotency, transaction boundaries and no oversell. Approved shipping is free per order; source/test conformance remains to be mapped before implementation.
- **Admin:** unauthorized page/API requests must fail server-side; CSRF for mutation; retain admin state/status transaction, audit log, and no direct endpoint bypass. UI hiding is not authorization.
- **Payment:** new VNPay initiation deferred; do not weaken retained signature, constant-time compare, amount equality, lock, replay/idempotency, late callback, inventory/coupon reconciliation or log redaction. Return query alone must not declare paid. Preserve callbacks while needed for reconciliation.
- **Privacy:** order address/phone and any consent/retention decisions remain sensitive; no token/secret in logs/evidence. WP-01 still owns explicit consent/retention policy; no consent rule is asserted as already implemented.

## ADR-05.1 — Quyết định kiến trúc (draft, chưa tuyên bố signoff)

**Decision:** giữ PHP/MySQL/PDO modular monolith và public route/auth/data contracts; không migration framework. Chỉ tách ranh giới theo use case khi contract/test/impact chứng minh lợi ích. Giữ callback/payment controls cho đối soát và nghĩa vụ hiện hữu.

**Context:** storefront guest và admin hiện có đã qua QA. Graph tĩnh báo SCC lớn và route/controller/data cycle, nhưng nhiều cạnh đến từ require/route resolver/runtime dispatch. Rewrite lớn sẽ đổi nhiều caller/security/payment contracts trong khi chưa có bằng chứng cần thay stack.

**Consequence:** ưu tiên vertical slices, contract owner và targeted tests; chấp nhận boundary debt đã ghi nhận và đo DX trước/sau bằng protocol riêng. Không thêm abstraction chỉ để làm graph đẹp.
## Quyết định và cổng còn lại

1. Business direction recorded: free shipping every order, COD only, manual cancellation/return/refund and store reconciliation; VNPay deferred. No implementation/change is part of this evidence task.
3. Unresolved source conflict `/sell` and `/api/sell/create` needs product/route owner decision; source routes and tests take precedence over stale feature-doc wording until decided.
4. The bounded `BEFORE` architecture baseline above is passed. This does not claim completion of every WP-05 acceptance criterion: global CSS conflict/computed-style review remains with PM, and no broader owner signoff is claimed.
5. Evidence scope check: Codebase Memory generation has best-effort coverage; specific checkout template was read directly. No tests or production integrations were run for this documentation review.

## Artifacts

- Static dependency data and reproducible aggregation: [`graph/module_summary.json`](graph/module_summary.json), [`graph/module_edges.json`](graph/module_edges.json), [`graph/import_edges.json`](graph/import_edges.json), [`graph/analyze_graph.py`](graph/analyze_graph.py).
- Index/architecture snapshots: [`graph/index_status.json`](graph/index_status.json), [`graph/architecture.json`](graph/architecture.json).
- Product/runtime source anchors: Router, checkout view/script, `create_payment.php`, `CheckoutOrderService`, `PaymentConfirmationService`, IPN/return, `config.php`; mapped to tests above.








