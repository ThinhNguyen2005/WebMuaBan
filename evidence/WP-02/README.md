# WP-02 — UX research, sitemap và journey

## Phạm vi và độ tin cậy

**Trạng thái nghiệm thu:** closed for Product Owner Design Approval D1–D4 and UX direction. This closes the PO design decision gate only; it is not a usability-testing pass. Carry representative buyer/staff usability testing and critical-task completion to the pre-release acceptance gate.

Đây là bản kiểm kê desk research từ route/runtime source, tài liệu sản phẩm, seed demo và bằng chứng browser WP-00. Chưa có usability test với người mua xanh/nhân sự shop hoặc người đại diện hoàn thành critical tasks. Các quyết định D1–D4 và UX direction đã được PO duyệt; usability testing vẫn là việc phải hoàn tất ở gate trước release. Insight dưới đây là giả thuyết kiểm tra, không phải kết quả đại diện. Không truy vấn DB production hoặc DB QA trong bước này.

Các nguồn chính: `app/Core/Router.php`, `app/Core/PolicyMiddleware.php`, `public/admin/index.php`, `app/View/admin/layouts/AdminSidebar.php`, `.agents/features/storefront.md`, `.agents/features/operations.md`, `docs/green-store-demo.md`, `docs/green-store-photo-sources.md`, `docs/kim-chi-nam-san-pham-xanh.md`, `tests/RetiredRoutesTest.php`, `tests/GuestCheckoutTest.php`, `tests/UserJourneysControllerTest.php`. Graph index phù hợp với Router/policy; template PHP có parse gaps nên đã đọc route, view, sidebar và test trực tiếp.

## Quyết định và giả định UX đang dùng

| Quyết định | Trạng thái | Hệ quả trải nghiệm |
|---|---|---|
| Miễn phí vận chuyển cho mọi đơn | Owner đã duyệt; chưa user-validated | Hiển thị rõ trước checkout và trong tổng tiền; không đặt ngưỡng tối thiểu hay tạo coupon shipping. Chờ xác nhận cách diễn đạt và vùng áp dụng nếu có ngoại lệ vận hành. |
| COD là luồng thanh toán duy nhất trong scope hiện tại | Owner đã duyệt; chưa user-validated | Chỉ hiển thị COD trong scope hiện tại, rõ cách thanh toán khi nhận; khách có thể đặt không tạo tài khoản. |
| VNPay | Deferred hoàn toàn sang scope tương lai | Không đưa vào journey hoặc offer UI trong scope hiện tại. Router vẫn khai báo create/return/IPN VNPay; đây là runtime gap cần owner triage/disable, không phải phê duyệt bật payment. |
| Đổi trả/hoàn tiền do shop xử lý thủ công, đối soát | Owner đã duyệt; chưa user-validated | Hướng dẫn phải nói cách liên hệ và thông tin cần cung cấp. Chưa có self-service return/refund route; không hứa hoàn tiền tự động hay thời hạn chưa được chốt. |
| Seller không chuyên cần xem trước/thay ảnh dễ hiểu | Feedback người dùng trước đó | Trong luồng quản lý ảnh, cần thumbnail preview, tên file, nút bỏ/thay rõ ràng và giữ ảnh hiện tại nếu lựa chọn mới bị hủy. Đây là yêu cầu UX, chưa ghi nhận là đã kiểm thử đại diện. |
| Mobile ≤600px cần icon dễ nhận ở điều khiển chính | Feedback người dùng trước đó | Ưu tiên icon kèm nhãn cho giỏ, tìm kiếm, menu và thao tác quản trị; không để icon đơn lẻ thay tên accessible. Cần kiểm tra kích thước chạm, focus và tránh tràn ngang. |

## Sitemap runtime hiện tại

```text
Cửa hàng (khách, không cần tài khoản)
├─ /                         Trang chủ
├─ /products                 Catalog
├─ /categories               Danh mục
├─ /category                 Sản phẩm theo danh mục
├─ /product?id=…             Chi tiết sản phẩm
├─ /shop                     Shop/catalog
├─ /search                   Tìm kiếm
├─ /promotions               Ưu đãi
├─ /articles                 Bài viết
├─ /cart                     Giỏ khách theo session
├─ /checkout                 Nhập giao nhận, xem tổng và đặt COD
├─ POST /order-lookup        Tra cứu bằng mã đơn + số điện thoại + CSRF
└─ /admin/login              Cổng đăng nhập nhân sự

Vận hành (admin policy)
├─ /admin                    Dashboard
├─ /admin/stock              Tồn kho
└─ /public/admin/index.php?page=dashboard|payments|products|stock|orders|coupons|admin_logs
```

Các API phải giữ policy ở Router/server: `/api/cart` (mutation CSRF), `/api/search`, `/api/newsletter/subscribe` (CSRF), `/api/admin/products/{detail,stock,update,moderate}` và API coupon/dashboard admin. Router vẫn khai báo các route tạo/return/IPN VNPay dù payment này đã deferred hoàn toàn; đây là runtime gap cần owner triage hoặc disable trước scope COD-only, không quảng bá và không suy ra gateway đã nghiệm thu thật. Logout là POST + CSRF. Tránh tạo link trực tiếp vào controller PHP.

**Retired, không đưa vào navigation hoặc prototype như tính năng chạy được:** `/home`, `/product-detail`, customer `/login`, `/register`, `/profile`, `/vouchers`, `/notifications`, `/orders`, `/order-details`, `/my-products`; page aliases `public/index.php?page=…` cũ; `/api/cart/count`, customer chat/profile/notification APIs, cancel/reorder HTTP APIs và `/cocoon-preview/`. `tests/RetiredRoutesTest.php` là anchor kiểm tra 404; file view/service còn trên đĩa không khôi phục contract HTTP.

## Kiểm kê nội dung và dữ liệu

Mã và seed minh họa một cửa hàng một thương hiệu, catalog đồ gia dụng/lifestyle xanh; seed demo mô tả 10 sản phẩm với ảnh riêng, taxonomy, bài biên tập, coupon demo và đơn mẫu paid/pending/cancelled. Ảnh và nguồn ghi tại `docs/green-store-photo-sources.md`; không dùng seed để khẳng định số lượng hoặc tồn kho catalog đang chạy. Chưa xác nhận inventory nội dung/live product data từ DB hiện tại. Các trường quyết định mua cần có: ảnh thật, tên, giá, tình trạng, tồn, mô tả/vật liệu, giao hàng, đổi trả và CTA; nội dung thiếu ảnh/giá/tồn phải có trạng thái an toàn thay vì lời hứa giả.

## Journey và trạng thái cần thiết

### Tiêu chí nghiệm thu khi triển khai

- Client và server áp dụng cùng quy tắc validation; server là nguồn quyết định và lỗi chỉ ra trường cần sửa, còn input hợp lệ vẫn được giữ sau lỗi.
- Browser autofill được kiểm tra thực tế trên checkout: tên người nhận dùng `autocomplete="name"`, số điện thoại dùng `autocomplete="tel"`, và địa chỉ đường giao hàng dùng `autocomplete="shipping address-line1"` trên field địa chỉ cụ thể (hoặc token chuẩn tương đương khớp đúng field); xác nhận profile autofill điền đúng field, không đưa dữ liệu vào ghi chú.
- Retry dùng cùng idempotency key sau timeout/response không rõ kết quả phải trả về cùng một đơn đã tạo, kể cả khách chưa nhận được mã đơn; retry không tạo đơn mới, giữ nguyên kết quả coupon và không trừ tồn/tiêu coupon lần hai. Có đường recovery để khách lấy lại mã đơn qua tra cứu phù hợp.
- Ghi chú giao hàng/đơn hàng là field riêng, không ghép vào địa chỉ nhận hàng.
- Trang xác nhận hiển thị mã đơn và thao tác sao chép; báo rõ thành công/thất bại khi copy, có mã dễ chọn thủ công nếu clipboard không dùng được.
- Browser QA mobile xác nhận không có fixed bottom navigation trùng lặp header/drawer navigation; nếu có thanh cố định, chỉ có một và không che nội dung/CTA.
- Tình trạng hết hàng và đã bán là hai trạng thái riêng, có nhãn và hành vi khác nhau.
- Trạng thái đơn hàng và trạng thái thanh toán được trình bày riêng, không suy diễn COD delivered là đã paid trước khi shop xác nhận thu.
- Khi chọn ảnh mới bị huỷ hoặc upload/save thất bại, ảnh hiện tại vẫn được giữ và UI không báo lưu thành công.

| Journey | Happy path | Empty/loading/error branch và yêu cầu |
|---|---|---|
| Khám phá/mua | Home → products/category/search → product → add cart | Catalog rỗng: giải thích và link danh mục/search. Search đang tải: chỉ báo tiến trình; lỗi mạng: giữ query/filter và thử lại. Không có kết quả: gợi ý bỏ filter. Product thiếu ảnh: ảnh dự phòng có alt; hết hàng: không cho add và nêu bước tiếp. |
| Giỏ → COD → tra cứu | Cart session → chỉnh quantity/remove → checkout → xem tổng/COD → đặt đơn → mã đơn → POST lookup bằng mã + phone | Giỏ rỗng hoặc hết hàng: ngăn checkout và dẫn về catalog. Đang gửi: khoá submit để tránh gửi trùng. Validation/CSRF/mạng/API lỗi: giữ input, báo cạnh trường bằng chữ, cho thử lại; giá/tồn đổi: cập nhật tổng và yêu cầu xác nhận lại. Checkout rỗng đã quan sát trong WP-00 chuyển về cart. Lookup sai mã/phone: thông báo chung, không tiết lộ đơn có tồn tại. |
| Ưu đãi/nội dung | Promotions/articles → product/cart | Nội dung/ảnh rỗng: ẩn block không dùng được hoặc hiển thị trạng thái giải thích; lỗi external asset không được làm mất CTA/ảnh local chính. Coupon nêu điều kiện/hạn dùng, kiểm tra server theo số điện thoại. |
| Admin xử lý | Dashboard → orders/stock/products/coupons/revenue/logs → lưu và kiểm tra kết quả | Dashboard loading có skeleton/tiến trình; empty orders/low stock/log filters nói rõ chưa có dữ liệu. Lỗi quyền/API/CSRF/save hiện thông báo, giữ dữ liệu chưa lưu và focus lỗi; đừng chỉ đổi màu. Catalog ảnh có preview/cancel/replace; khi huỷ giữ ảnh đang dùng. |
| Return/refund | Khách liên hệ shop; shop rà soát đơn/payment rồi xử lý và đối soát thủ công | Chưa có route self-service; form, SLA, điều kiện, người nhận xử lý và trạng thái hoàn tiền chưa chốt. Không thiết kế hành động “refund now” chưa có contract. |

## Accessibility và responsive review

- Landmark và heading theo thứ bậc; mỗi trang một `h1`; label liên kết với field; link/button có tên có nghĩa, `aria-current` ở navigation.
- Icon trang trí ẩn khỏi screen reader; icon-only control phải có accessible name. Lỗi có chữ, gắn field, focus tới lỗi đầu; loading/giỏ count/save status dùng live region tiết chế.
- Keyboard đi qua menu, filter, ảnh, modal và form; focus nhìn thấy; không phụ thuộc hover, màu hoặc gesture. Tôn trọng `prefers-reduced-motion`.
- Mốc kiểm tra đã có ở browser evidence: 390px mobile và 1440px desktop; bổ sung chiều rộng 600px cùng kiểm tra zoom 200%, keyboard-only, reflow và hit target. ≤600px: ưu tiên icon kèm nhãn trong thao tác chính, form một cột, tổng/CTA đặt hàng dễ tìm, bảng không ép text nhỏ.
- Đây là tiêu chí review, không phải xác nhận WCAG hoặc screen-reader test đã hoàn tất. `docs/wcag-kiem-tra.md` liệt kê việc còn phải chạy axe, keyboard và screen reader trên môi trường đích.

## Cocoon làm benchmark có giới hạn

`docs/kim-chi-nam-san-pham-xanh.md` ghi nhận benchmark ở cấp nguyên tắc: ảnh rộng, khoảng thở, typography có cá tính, minh bạch vật liệu/nguồn gốc; dùng ảnh thật và lớp xanh/rừng trên nền trung tính. `docs/green-store-demo.md` cùng WP-00 captures ghi nhận hero, rail sản phẩm snap, hover/focus đổi ảnh, reduced motion và CTA; prior Cocoon preview route đã retire, không dùng nó làm runtime prototype. WebMuaBan giữ bản sắc một shop/giỏ khách và tránh sao chép logo, ảnh hoặc layout Cocoon. Nên đánh giá ảnh sản phẩm, mô tả vật liệu, phí ship/đổi trả và tín hiệu tin cậy trước khi ưu tiên hiệu ứng.

## P0 gap: checkout đang ưu tiên VNPay

PM xác nhận trên Chrome QA (1440px) checkout hiển thị tổng **472.000 VND**, radio VNPay hiển thị và đang chọn (`checked=true`), trong khi COD hiển thị nhưng không chọn (`value=cod`, `visible=true`, `checked=false`). Không submit form; không tạo đơn hay gọi payment gateway trong lần quan sát này. Đây là bằng chứng UI runtime trái với scope COD-only đã chốt, không phải bằng chứng thanh toán VNPay thành công/thất bại.

Source anchors: `app/View/checkout/index.php:349-351` render lựa chọn payment; `app/Controllers/payment/create_payment.php:63-64` và `app/Services/CheckoutOrderService.php:55-56` hiện đặt mặc định `vnpay`. Router còn khai báo create/return/IPN routes như trên. Cần xác minh contract thực tế end-to-end trước khi sửa: **disable new VNPay initiation cả UI lẫn server; giữ đường tạo order dùng chung nếu COD cần nó; bảo toàn khả năng reconciliation/đối soát đơn payment cũ và callback cũ.** Chưa có fix hoặc nghiệm thu ở WP-02.
## Bằng chứng browser có sẵn và giới hạn

WP-00 có 31 ảnh tại `D:\website\backups\WMB-WP00-1797943961717\`: Chrome 390/1440px, ảnh `chrome*.png` với external requests blocked/reduced motion và sáu `live*.png` với mạng bình thường. Đã quan sát luồng cart: thêm #348 và #75, bỏ chọn tất cả, chọn #348, tăng quantity 2, xoá #75, checkout tổng 472.000 đ; không gửi payment. Checkout rỗng chuyển về cart. Khi block external requests, promotions tràn ngang 24px; khi mạng bình thường, overflow đo 0px ở 390 và 1440px. Không có lỗi local HTTP/JS trong lượt ghi WP-00. Đây là smoke evidence cho luồng cụ thể, không usability study hoặc đại diện hoàn tất của critical tasks.

## Task cards cho review người dùng

**Người mua — “Tìm và quyết định”**: “Bạn đang tìm một món đồ bền dùng trong nhà. Hãy tìm một sản phẩm phù hợp, kiểm tra chất liệu, giá và tình trạng hàng. Hãy nói rõ thông tin nào còn thiếu để bạn tin tưởng.” Ghi lại: hoàn thành không trợ giúp, thời gian, điểm do dự, đường link/nhãn không rõ, thông tin cần thêm.

**Người mua — “Đặt COD như khách”**: “Thêm sản phẩm vào giỏ, đổi số lượng, xem tổng gồm phí giao hàng, đặt COD và tìm cách tra cứu đơn. Không tạo tài khoản.” Ghi lại sai bước, lỗi form, kỳ vọng phí/đổi trả, đọc lại mã đơn và hiểu cách dùng mã + phone.

**Nhân sự shop — “Sửa ảnh sản phẩm”**: “Tìm sản phẩm, xem ảnh hiện tại, chọn ảnh mới, xem trước, đổi lại hoặc huỷ; sau đó giải thích ảnh nào sẽ được lưu.” Ghi nhận preview dễ hiểu, ảnh cũ có được giữ khi huỷ, keyboard/focus, feedback lỗi file.

**Nhân sự shop — “Xử lý công việc hôm nay”**: “Từ dashboard tìm đơn mới, xử lý cảnh báo tồn thấp, mở product/catalog và kiểm tra coupon; mô tả cách bạn sẽ xử lý một yêu cầu trả hàng/hoàn tiền.” Ghi lại lối đi, quyền/CSRF feedback, thao tác mất dữ liệu chưa lưu, điểm chưa có chính sách.

Chỉ gọi task “được hoàn thành” sau khi quan sát người đại diện thực tế làm được với prototype/runtime và ghi lại trở ngại; hiện chưa có kết quả đó.

## Ưu tiên và quyết định còn mở

1. **P0:** đường mua khách không đăng nhập, tổng/miễn phí ship rõ, COD trước; giữ lookup mã + phone và thông báo lỗi có thể sửa.
2. **P0:** xác minh với owner vùng/điều kiện free shipping và câu chữ return/refund, contact path cùng kỳ vọng thời gian phản hồi.
3. **P1:** preview/replace ảnh seller và icon+label ≤600px; review với người bán không chuyên.
4. **P1:** empty/loading/error states, keyboard/focus, 390/600/1440, ảnh local và fallback; đo overflow/API failures.
5. **P0 gap:** checkout hiện cho VNPay visible + checked, COD visible + unchecked, và service mặc định `vnpay`; UI và server phải chặn initiation mới trong scope COD-only, giữ order creation dùng chung nếu COD cần và bảo toàn reconciliation payment cũ.

PO approval D1–D4 and UX direction are closed. Research interviews, live inventory/content audit, representative usability task completion, screen-reader test, verified return/refund operations, shipping exceptions and VNPay (deferred future scope) remain unknown/pending. Usability task completion must be checked before release; this closure is not a usability pass.







