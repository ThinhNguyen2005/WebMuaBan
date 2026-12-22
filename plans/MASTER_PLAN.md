# WebMuaBan — kế hoạch greenfield có kiểm soát

> **Trạng thái:** WP-00 đạt; WP-01 đạt cho PRD/phạm vi giai đoạn 1 (consent/retention và SLA vận hành vẫn là cổng production); WP-02 đóng phần Product Owner Design Approval D1–D4 và UX direction, chưa phải usability-testing pass; WP-03 đang chạy và chờ PO chọn hướng thiết kế; WP-05 đang làm, bounded `BEFORE` architecture baseline đã được xác minh; WP-04, WP-06–13 đang chờ. Usability task completion vẫn là gate trước release. Đây là kế hoạch triển khai, không phải cam kết rằng các hạng mục pending đã được thực hiện.
>
> **Bằng chứng WP-00:** [evidence/WP-00/README.md](../evidence/WP-00/README.md)
>
> **Nguyên tắc:** khởi đầu mới ở mức sản phẩm, trải nghiệm và kiến trúc mục tiêu; triển khai tăng dần trên repo đang chạy. Không mặc định thay stack, schema, URL, API hoặc luồng xác thực. Mọi thay đổi đi theo lát cắt dọc có thể phát hành và quay lui độc lập.

## Mục tiêu và phạm vi

Xây dựng cửa hàng một thương hiệu WebMuaBan cho hàng hóa xanh, với catalog và nội dung đáng tin, mua hàng trọn luồng không cần tài khoản, thanh toán/vận hành đúng dữ liệu, và khu admin dễ dùng cho người quản lý không chuyên kỹ thuật. Cocoon là tham chiếu định hướng hình ảnh và trải nghiệm hàng xanh, không phải yêu cầu sao chép giao diện hoặc nội dung. Thương hiệu, ảnh, tuyên bố sản phẩm và thông tin giao nhận phải thuộc WebMuaBan và được kiểm chứng.

**AI-friendly Architecture & Developer Experience (DX):** giúp người và agent hiểu đúng module, tìm đúng quy tắc/hợp đồng, dự đoán phạm vi thay đổi và kiểm tra nhanh mà vẫn giữ được ranh giới bảo mật. Đo được tiến bộ qua thay đổi tối thiểu, ownership rõ, kiểm thử theo impact và context nạp theo tầng; không tối ưu số liệu bằng cách giảm kiểm thử bảo mật hoặc tạo abstraction sớm.

Không đưa các luồng cộng đồng C2C, seller approval, chat, đánh giá, hồ sơ/tài khoản khách, hay lịch sử đơn cá nhân trở lại chỉ vì mã hoặc dữ liệu cũ còn trong repo. Guest checkout và tra cứu đơn bằng mã đơn + số điện thoại là hành trình mua được ưu tiên. Admin tiếp tục có đúng bảy mục: Tổng quan, Doanh thu, Sản phẩm, Tồn kho, Đơn hàng, Mã giảm giá, Lịch sử quản trị.

## Quy tắc thực thi và cổng kiểm soát

- WP-00 ghi nhận baseline và rủi ro trước khi đổi; các WP sau phụ thuộc bằng chứng và quyết định của WP-00.
- Mỗi WP là một gói công việc có người phụ trách, đầu vào, đầu ra, tiêu chí đạt/không đạt, bằng chứng, trạng thái và phương án quay lui. Chỉ chuyển `chờ → đang làm → đạt` khi có bằng chứng đường dẫn/lệnh thực tế. `blocked` ghi rõ điều kiện gỡ chặn; `failed` không được che bằng việc hạ tiêu chí.
- Ưu tiên nhỏ nhất đủ hoàn chỉnh (Ponytail): tái sử dụng module đang có, chỉ tạo ranh giới mới nếu cần cho use case/test độc lập; không thêm abstraction, dependency hay prose/feature “để sau”.
- Giữ policy server-side và CSRF cho mọi POST/API; ẩn nút không phải authorization. Không chạy QA trên dữ liệu production. Không commit, migration dữ liệu production hoặc bật gateway thật trong phạm vi kế hoạch.
- Mỗi lát cắt chạy targeted checks và QA liên quan; test không thay thế browser QA cho UI, cũng không chứng minh readiness production. Giai đoạn hiện tại COD-only; VNPay deferred khỏi phạm vi triển khai này. Legacy VNPay callback/code có thể giữ dormant để bảo toàn safeguards, nhưng trước release phải chặn initiation mới ở cả server lẫn UI. Mọi đề xuất bật VNPay cần phạm vi/PRD tương lai riêng.
- Trước rollout: sao lưu đã kiểm tra khôi phục, secrets/config xác thực, health/log/metric và rollback code/asset/migration đã diễn tập. Khi fail: dừng rollout, bảo toàn DB và bằng chứng, rollback phần release đã khoanh vùng; không xóa dữ liệu để sửa lỗi.

## Bản đồ hiện trạng: reuse, rewrite có kiểm soát, retire

| Khu vực | Tái sử dụng hiện có | Xây/viết lại theo lát cắt khi có yêu cầu | Không khôi phục mặc định |
|---|---|---|---|
| HTTP, auth, quyền | `public/index.php`, `app/Core/Router.php`, `PolicyMiddleware.php`, `auth_helper.php`; admin front controller `public/admin/index.php` | Ranh giới handler/application khi lát cắt cần; giữ canonical route, response, session và policy | Alias PHP/query cũ và preview đã retire, giữ 404 |
| Storefront, nội dung, thương hiệu | `GreenContentController.php`, `FrontendThemeRenderer.php`, `GreenHeader.php`, `app/View/green/`, `Home.php`, các view catalog; `public/assets/css/green-*.css` | Thiết kế nội dung, component và layout theo WP-02–04; thay từng template sau kiểm thử route/link | Store đa người bán hoặc khẳng định marketing chưa có dữ liệu xác thực |
| Catalog và tìm kiếm | `FrontendProductController.php`, `ProductModel.php`, `app/View/product/*`, canonical `/products`, `/categories`, `/category`, `/product?id=…`, `/search` | UX filter, sort, search và empty/error states; query/index cải tiến chỉ khi đo được nhu cầu | Legacy seller/C2C journey và review/chat API retired |
| Cart, checkout, đơn | `CartController.php`, `CartModel.php`, `green-cart.js`, `CheckoutOrderService.php`, `OrderModel.php`, guest checkout và `GuestOrderLookupService.php` | Từng bước checkout/review/confirmation sau đối chiếu contracts; bổ sung bảo vệ idempotency nếu thiếu bằng chứng | Đòi đăng nhập, dựa tổng tiền trình duyệt hoặc customer cancel/reorder HTTP routes retired |
| Payment, inventory | `CheckoutOrderService.php`, COD lifecycle, inventory transaction; legacy VNPay code/callback tồn tại | Chốt/QA COD và inventory hiện hành; giữ callback safeguards dormant, không triển khai hoặc bật VNPay trong scope này | Chặn mọi initiation mới ở UI và server trước release; VNPay chỉ có thể được xem xét trong kế hoạch/PRD tương lai |
| Admin | `DashboardController.php`, `AdminCatalogController.php`, `AdminProductApiController.php`, order/coupon/revenue models/controllers, bảy views/menu | UX cho nontechnical seller/operator, dashboard KPI liên kết thao tác; chỉ tách use case có nhu cầu | Không giả định RBAC con, realtime, one-click undo hay workflow engine hiện có |
| Persistence, media, delivery | `Database.php`, PDO/models, migration hiện có, upload/storage docs | Migration tương thích và riêng biệt chỉ nếu dữ liệu/đặc tả yêu cầu; storage/backup diễn tập trước rollout | Không tự thay MySQL/PDO, deploy platform, schema đại trà hoặc media store |
| QA/CI/ops | `tests/`, project-qa scripts, CI và LocalQA baseline trong `.agents/REFACTOR_PLAN.md` | hành trình nghiệm thu mới, cổng môi trường staging, bảng theo dõi vận hành/cảnh báo theo WP-13 | Không suy production readiness từ test local; không dùng production DB làm fixture |

**Cắt chuyển:** chạy song song chỉ ở mức route/template/feature slice có ranh giới rõ; tránh dual-write đơn hàng, payment hoặc tồn kho. Pilot một lát storefront không ghi dữ liệu quan trọng (nội dung/catalog đọc) trước; checkout/admin mutation chỉ chuyển sau khi contract, quyền, CSRF, transaction và rollback được xác minh. Dùng route/config/flag hiện có nếu phù hợp; không thêm framework flag mới chỉ cho kế hoạch. Chuyển traffic theo cohort/route có quan sát, giữ đường quay lại bản render trước; xóa code cũ chỉ ở WP riêng sau khi chứng minh không còn caller, link, include hoặc test.

## Work packages

### WP-00 — Đóng băng baseline và lập hồ sơ chứng cứ
**Priority:** P0 · **Status:** `passed` · **Dependencies:** none · **Evidence:** `evidence/WP-00/README.md` (archive an toàn SHA-256 `C1DD04A3F434DDFD50C4454A95E015C184B166993934EE4F39E93C3316DFEC6C`, manifest khớp 336/336 file, QA 737 PASS, 31 PNG; chưa có phép đo hiệu năng). Bản sao tạm cũ đã được PM xác minh vắng mặt bằng `Test-Path -LiteralPath`; blocker cleanup đã gỡ. Không thực hiện thêm thao tác xóa.

**Phạm vi:** ghi nhận nhánh và trạng thái thư mục làm việc, phân biệt thay đổi có sẵn; lập danh sách route đang chạy, xác thực/CSRF, hợp đồng schema/dữ liệu, tài nguyên giao diện, môi trường, kiểm thử/QA, lỗi hồi quy đã biết, phụ thuộc bên ngoài và giới hạn. Xác nhận cửa hàng một thương hiệu, COD khách đã qua QA, cổng VNPay thật chưa nghiệm thu. Chưa có số đo hiệu năng baseline; không suy diễn số liệu. Không sửa ứng dụng hoặc dữ liệu.

**Deliverables:** `evidence/WP-00/README.md` ghi ngày, commit/nhánh, lưu ý thư mục làm việc có thay đổi, nguồn kiểm tra, lệnh/kết quả, hành trình đã xác minh, rủi ro/điểm chưa rõ và quyết định còn mở; kèm danh sách route và mốc quay lui nếu cần.

**Pass:** README tồn tại; mỗi claim trọng yếu gắn source/test/log path hoặc ghi `unknown`; lệnh được chạy ghi kết quả thật; scope có thể dùng làm mốc so sánh. **Fail:** dùng tài liệu lịch sử như runtime proof, giấu thay đổi worktree, hoặc đánh đồng LocalQA với production. **Bằng chứng:** README và artifacts/log có thể tái đọc. **Rollback:** chỉ xóa/sửa artifact WP-00 nếu sai; không chạm app/data.

### WP-01 — PRD, phạm vi và quy tắc nghiệp vụ
**Priority:** P0 · **Status:** `passed — stage 1 scope` · **Dependencies:** WP-00 · **Evidence:** [evidence/WP-01/README.md](../evidence/WP-01/README.md). Owner đã chấp nhận phạm vi giai đoạn 1: guest, một thương hiệu, COD-only, free shipping mọi đơn giữ nguyên totals, returns/refunds thủ công có đối soát, lookup mã + phone và admin login. Consent/retention legal signoff và SLA vận hành chi tiết vẫn bắt buộc trước production; đây không phải xác nhận runtime readiness. VNPay deferred ngoài scope hiện tại; callback/code cũ giữ dormant; trước release chặn khởi tạo thanh toán mới cả server lẫn UI. Không cần gateway thật để nghiệm thu COD.

**Phạm vi:** xác định người mua guest, người quản lý, catalog ownership một thương hiệu, KPI và non-goals. Chốt rule giá/tồn/coupon/địa chỉ/phí ship, COD-only hiện hành, đơn pending/paid/cancel/refund, checkout idempotency, dữ liệu PII, lookup chống enumeration, audit và trách nhiệm nội dung. Ghi VNPay là ngoài scope hiện hành; phân loại “đang có / cần xác nhận / chưa làm”. Không phát sinh spec tài khoản khách hoặc marketplace.

**Deliverables:** PRD có câu chuyện người dùng, tiêu chí nghiệm thu, bảng trạng thái/quyết định, định nghĩa chỉ số, phụ thuộc và quyết định còn mở kèm người phụ trách. **Pass:** mọi P0 journey có thể kiểm thử thành công/thất bại; số tiền, timezone, stock/payment states, consent/PII và COD-only boundary định nghĩa rõ; stakeholder vận hành chấp nhận. **Fail:** rule quan trọng còn mơ hồ hoặc mâu thuẫn source mà không có quyết định. **Bằng chứng:** PRD review record + mapping từng rule tới source/test hoặc quyết định. **Rollback:** quay PRD về bản được duyệt trước; không sửa schema/runtime.

### WP-02 — UX research, sitemap và journey
**Priority:** P0 · **Status:** `closed — PO Design Approval D1–D4 + UX direction; usability testing pending at pre-release gate` · **Dependencies:** WP-00, WP-01 · **Evidence:** [evidence/WP-02/README.md](../evidence/WP-02/README.md). Approval closes the PO design decision only; representative buyer/staff testing and critical-task completion remain required before release. WP-05 proceeds independently.

**Phạm vi:** nghiên cứu ngắn với người mua hàng xanh và nhân sự quản lý; kiểm kê content/product data thực tế; thiết kế sitemap, navigation, taxonomy, task flows và trạng thái empty/loading/error. Lập journey home → browse/search/filter → product → giỏ khách → checkout → confirmation/lookup; admin dashboard → xử lý tồn/đơn/catalog/coupon/log. Đánh giá Cocoon như visual benchmark về chất liệu, ảnh, thông tin sản phẩm và tín nhiệm; ghi nhận điểm cần khác theo nhận diện WebMuaBan.

**Deliverables:** ghi chép nghiên cứu có nguồn/giả định, sơ đồ trang, bản đồ hành trình, mô hình nội dung, rủi ro tiếp cận và thứ tự ưu tiên vấn đề. **Pass:** đại diện người dùng hoàn thành critical tasks trong prototype/flow review; không yêu cầu login; lookup dùng mã + phone; mọi route canonical được map hoặc chủ động retire. **Fail:** flow thiếu nhánh lỗi hoặc thiết kế hứa feature unsupported. **Evidence:** artifacts + task findings/decision log. **Rollback:** revert sitemap/content proposals, không đổi route chạy.

### WP-03 — Art direction và design system
**Priority:** P0 · **Status:** `in progress — awaiting PO direction choice` · **Dependencies:** WP-01, WP-02 · **Evidence:** [evidence/WP-03/README.md](../evidence/WP-03/README.md), [mockups.html](../evidence/WP-03/mockups.html) ([a.png](../evidence/WP-03/a.png), [b.png](../evidence/WP-03/b.png), [c.png](../evidence/WP-03/c.png)), [system.html](../evidence/WP-03/system.html)

**Phạm vi:** WebMuaBan green goods, Cocoon làm tham chiếu chứ không sao chép: xác định brand voice, palette, typography hỗ trợ tiếng Việt, spacing, grid, iconography, ảnh/chụp, component states, contrast và motion principles. Đánh giá font/assets hiện có trước khi thêm tải hoặc dependency; định nghĩa fallback nếu font/ảnh lỗi.

**Deliverables:** bảng token, thang kiểu chữ, danh mục thành phần, quy tắc nội dung/hình ảnh và yêu cầu tương phản/focus theo WCAG. **Pass:** token và component dùng được cả storefront/admin; contrast đạt WCAG 2.2 AA mục tiêu cho text/UI; typography Việt không lỗi dấu; asset licensing/source được ghi. **Fail:** chỉ có moodboard, không có token/state/contrast hoặc dựa ảnh không có quyền. **Evidence:** design artifacts và asset inventory. **Rollback:** revert theme tokens/assets theo trang, giữ asset URL/version chính sách.

### WP-04 — Responsive prototypes và usability gate
**Priority:** P0 · **Status:** `pending` · **Dependencies:** WP-02, WP-03 · **Evidence:** `evidence/WP-04/README.md`

**Phạm vi:** prototype cho trang chủ, catalog/search, product detail, giỏ khách/checkout, order lookup và các tác vụ admin ưu tiên. Kiểm tra mobile-first, keyboard/focus, zoom/reflow, form errors, empty/loading, table alternatives, reduced motion, ảnh tải lỗi và CSS/JS asset version/cache.

**Deliverables:** tập màn hình prototype theo route, quy tắc breakpoint, mô tả tương tác/trạng thái và danh sách phát hiện cần xử lý. **Pass:** task chính có thể hoàn thành ở viewport hẹp ~360–390 CSS px và desktop 1280+; không có focus trap/lost state; labels/errors/status bằng text; key user test không có critical blocker. **Fail:** chỉ screenshot happy path hoặc asset/font failure làm thao tác bất khả thi. **Evidence:** prototype links/recordings, checklist và defect dispositions. **Rollback:** bỏ prototype release / quay về UI hiện hữu theo route; không chạy hai checkout song song.

### WP-05 — Kiến trúc modular monolith và hợp đồng module
**Priority:** P0 · **Status:** `in_progress — bounded BEFORE verified` · **Dependencies:** WP-00, WP-01 · **Evidence:** `evidence/WP-05/README.md`, [cycle evidence](../evidence/WP-05/graph/cycles.md), [metrics task proxy report](../evidence/WP-05/metrics-task-proxy-report.md), [repeatable proxy script](../evidence/WP-05/metrics-task-proxy.ps1), [raw runs](../evidence/WP-05/metrics-task-proxy.csv). PM verified three timed coding trials (38.2630964 / 26.4165874 / 26.0567679 s; median 26.417 s) for the combined two-edit task, six PHP lint checks, 33/33 module mapping, and review of existing threat controls. Limits: warm-agent repeats, file-byte/task-diff scope only, no general speedup claim, and no runtime edits. Remaining WP-05 scope includes the locked DX task-time/context baseline under the unchanged protocol, complete dynamic-edge ownership/verification, and the global CSS conflict/computed-style audit. WP-02 PO design approval is closed, so WP-03 may proceed; usability testing remains due at the pre-release gate. Other downstream WPs remain gated by their listed dependencies.

**Phạm vi**

- Xác nhận PHP/MySQL/PDO, front controllers, Router/Policy, admin entry, services/models/views; ánh xạ request/response/session/schema/payment/storage.
- Định nghĩa và ánh xạ năm nguyên tắc thành ranh giới có thể kiểm tra: **High Cohesion** (module sở hữu use case/quy tắc gắn kết), **Loose Coupling** (hợp đồng rõ, fan-out có kiểm soát), **Separation of Concerns** (HTTP/nghiệp vụ/persistence/presentation không trộn trách nhiệm), **Single Source of Truth** (mỗi quy tắc có một chủ sở hữu), **Explicit Module Boundaries** (khai báo module được phép gọi/đọc/ghi gì).
- Giữ modular monolith và stack hiện tại; chỉ tạo ranh giới nếu có lợi ích kiểm thử/thay đổi được chứng minh. Lập threat model riêng cho checkout, admin và payment, gồm trust boundaries, auth/CSRF, PII, signature, replay, transaction và failure modes.
- Lập dependency graph gồm cạnh tĩnh và cạnh động: route/config/container/reflection/include/asset/CSS/API. Ghi cạnh động chưa suy ra tự động và cách xác minh thủ công bằng caller/link/include, runtime trace hoặc test.
- Ghi SCC/cycle; sau khi gộp strongly connected components, đo **dependency depth** là số cạnh dài nhất trên DAG module đã co SCC. Ghi change amplification bằng số module/file bị ảnh hưởng cho task mẫu. Phân loại dead-code candidate và logic nghiệp vụ trùng lặp; không kết luận code chết nếu chưa kiểm tra caller/link/include/test.
- Rà CSS override conflict theo selector, specificity, thứ tự nạp, `!important`, media/breakpoint và computed style tại viewport đại diện. Mỗi conflict cần file/selector, component sở hữu, nơi khai báo và cách tái hiện; phân biệt cố ý với xung đột chưa sở hữu.
- Áp dụng **Context Locality** và **Progressive Context Loading**. Mô hình hướng dẫn là `root → module → task-only references`: root nêu policy bắt buộc/chỉ dẫn chung; module chỉ bổ sung context sở hữu; task chỉ mở tài liệu/source cần thiết. `AGENTS.md` lồng chỉ là đề xuất cho module tương lai khi giảm được context, phải tuân thủ policy bắt buộc ở root; không sửa hoặc vô hiệu hóa policy hiện có.

**Protocol đo cố định và baseline `BEFORE` (trong WP-05)**

Đo và đóng băng `BEFORE` trên revision baseline đã hiệu chỉnh **trong WP-05**. Đo tiếp các revision `WP-06 intermediate` và `WP-09 intermediate`; đo revision cuối `AFTER` **trong WP-12, trước khi nghiệm thu**. Dùng cùng máy/OS, PHP/tool versions, dependency lock, DB seed/config, cache state, network, lệnh, task mẫu/mô tả và người/agent thực hiện; mỗi mốc ghi hash revision, cấu hình, tối thiểu ba lần lặp và raw output, báo median cùng min–max. Đây là một protocol xuyên suốt; không đổi task hoặc điều kiện giữa các mốc. Nếu baseline chưa đóng băng hoặc chưa thể tái lập, không ghi kết quả giả; khi đó deliverable baseline và WP-05 status vẫn pending. Status hiện tại chỉ ghi nhận bounded `BEFORE` architecture baseline ở trên, không xác nhận đã đạt protocol đo locked DX/task-time/context baseline này.

| Chỉ số | Định nghĩa vận hành và cách ghi | Task mẫu so sánh |
|---|---|---|
| Dependency fan-in/out | Số module phụ thuộc trực tiếp vào/ra mỗi module từ graph đã xác minh; ghi top modules và cạnh động riêng. | Đổi quy tắc validate một field catalog. |
| Cycle và dependency depth | Số SCC có nhiều module và số cạnh dài nhất trên DAG sau khi co SCC; nêu graph tool/script và phạm vi module. | Truy vết từ route catalog tới persistence. |
| Change amplification | Số module và file phải đổi cho một yêu cầu giữ contract; loại generated/vendor files theo quy tắc cố định. | Sửa một trạng thái lỗi form admin. |
| Logic trùng lặp | Đếm các bản triển khai cùng business rule sau xác minh source/test; ghi rule, nơi sở hữu dự kiến, không đếm text giống nhau đơn thuần. | Tìm và cập nhật quy tắc validation chung. |
| CSS conflict | Số conflict chưa được owner chấp nhận; xác định conflict bằng cascade/computed style tại viewports và breakpoint cố định. | Sửa kiểu nút dùng ở hai trang storefront. |
| Context locality | Số file hướng dẫn/source phải mở để xác định nơi sửa và hoàn tất task; phân loại root/module/task reference. | Thêm một thay đổi nhỏ ở module catalog. |
| Agent context cost | Số byte/token thực nạp theo log của cùng agent/tool/context budget; không dùng ước lượng cảm tính. | Cùng task catalog mẫu ở dòng trên. |
| Kiểm thử | Wall-clock thời gian test mục tiêu và full suite, cùng cache state; ghi lệnh và số test. | Chạy test tác động catalog, rồi full suite tại gate quy định. |
| Thời gian task | Từ lúc bắt đầu đọc task tới diff hoàn tất và checks đạt; ghi thời gian người/agent và lần lặp. | Task catalog và task form admin nêu trên. |

Trước pilot WP-06, phê duyệt ngưỡng cho chỉ số DX không trọng yếu cần cải thiện dựa trên baseline và đặt ngưỡng không thoái lui cho security/test gates. Nếu build vượt ngưỡng DX đã duyệt, pilot bị chặn cho tới khi sửa hoặc có ngoại lệ được owner phê duyệt kèm lý do/bằng chứng; ngoại lệ chỉ áp dụng cho ngân sách DX không trọng yếu, không bao giờ áp dụng cho cổng bảo mật, kiểm thử hoặc production. Không tự đổi ngưỡng sau khi thấy kết quả.

**Deliverables:** sơ đồ component/context và graph, bảng owner cho component/CSS/API/schema/business rules, danh mục contract và dynamic-edge verification, cycle/depth/change-amplification/CSS audit, ADR giữ stack, threat model, task protocol và bảng baseline có revision/hash/raw evidence.

**Pass:** mọi contract trọng yếu/caller và dynamic edge rủi ro cao có owner cùng bằng chứng; năm nguyên tắc map tới constraint; threat model checkout/admin/payment được review; cycle/depth, fan-out, dead code, duplication và CSS conflict được phân loại; baseline `BEFORE` tái lập được trên revision baseline đã hiệu chỉnh trong WP-05 và môi trường cố định. WP-05 chỉ nghiệm thu baseline `BEFORE`; các mốc WP-06/WP-09 và kết quả cuối `AFTER` trong WP-12 trước nghiệm thu do các WP đó đo theo protocol này. Nếu metric bắt buộc chưa đo được thì ghi `unknown` và chặn kết luận/so sánh cho tới khi có dữ liệu. Không đề xuất rewrite stack không có PRD/chi phí/bằng chứng. **Fail:** thiếu owner cho hợp đồng trọng yếu, cạnh động chưa có cách xác minh, CSS conflict không owner, baseline không so sánh được hoặc threat model thiếu phạm vi. **Bằng chứng:** `evidence/WP-05/README.md` liên kết ADR, graph, contract/owner matrix, CSS report, threat model, task protocol và output đo. **Rollback:** supersede ADR; WP-05 không sửa runtime hay chạy migration.

### WP-06 — Foundation, component library và CI
**Priority:** P0 · **Status:** `pending` · **Dependencies:** WP-03, WP-04, WP-05 · **Evidence:** `evidence/WP-06/README.md`

**Phạm vi**

- Triển khai tokens/shared components/layout contract trong stack hiện tại; mỗi component, CSS contract, API contract và business rule có owner rõ.
- Tạo **Architecture Fitness Functions** trong CI: positive fixtures hợp lệ phải pass; negative fixtures vi phạm module boundary phải fail. Kiểm tra dependency/cycle, ownership và CSS conflict rules đã chốt tại WP-05. Lập baseline debt hiện có; CI chặn vi phạm mới, không yêu cầu xử lý hết debt cũ trong một đợt.
- Kiểm tra tự động route/asset version và PHP/JS/static theo lệnh sẵn có. Không thêm toolchain/framework nếu lệnh hiện tại đủ. Pilot một trang nội dung/catalog chỉ đọc; chưa bật checkout mutation.
- Sau **mỗi diff**: chạy checks/test mục tiêu theo module và callers thay đổi; sửa xong phải chạy lại test trượt và test callers bị ảnh hưởng. Sau đó chạy contract/integration checks. Chỉ chạy full regression ở milestone/release gate hoặc khi impact xuyên hệ thống; nếu impact/cạnh động không rõ thì kiểm tra bảo thủ các contract/suite liên quan. Không bỏ auth, CSRF, payment/inventory, QA DB cô lập hay production gate.

**Nghiệm thu và phép đo**

- Pass: positive fixture pass, mọi negative fixture fail; không có vi phạm boundary hoặc CSS conflict mới không owner; CI tái lập trên checkout sạch; cách chọn test có impact rationale và chạy lại test lỗi/callers; pilot đạt responsive/keyboard/empty/error, asset đổi version có hiệu lực và regression routes vẫn 404.
- Đây là mốc đo giữa kỳ `WP-06 intermediate`, so với `BEFORE` theo cùng task/môi trường/tooling/cache state/số lần lặp. Báo graph/cycle/depth, change amplification, logic trùng đã xác minh, CSS conflict, file đọc, context agent, test duration và task time cùng raw evidence. Không gọi đây là kết quả cuối hoặc tuyên bố cải thiện khi không đo được.
- **Ngưỡng đã duyệt bị vượt:** chặn pilot/release cho tới khi khắc phục hoặc có ngoại lệ được owner duyệt; không đổi ngưỡng hồi cứu. **Fail:** fixture âm lọt, xuất hiện vi phạm mới, test trượt chưa được rerun, CSS conflict mới không owner, gate chập chờn, contract/auth/route/schema ngoài scope bị đổi hoặc so sánh không tương đương.

**Deliverables:** UI primitives, fitness functions và fixtures, test-selection record, pilot và bảng DX/architecture trước/sau. **Evidence:** `evidence/WP-06/README.md` liên kết CI jobs, fixture outputs, browser QA, test/caller list, revision hashes và metrics raw. **Rollback:** quay lui pilot hoặc check false-positive theo phạm vi; giữ security gates và components còn caller.
### WP-07 — Catalog, search và content storefront
**Priority:** P0 · **Status:** `pending` · **Dependencies:** WP-01, WP-02, WP-04, WP-06 · **Evidence:** `evidence/WP-07/README.md`

**Phạm vi:** đưa taxonomy, product facts/images, search/filter/sort, promotions/articles và brand pages vào UX đã duyệt. Reuse canonical routes/controllers/models; đo query trước indexing/schema changes; content không tự sinh claims. Bảo존 ownership một cửa hàng và server-side availability.

**Deliverables:** vertical slice browse → search/category → product detail, content workflow và operator guide. **Pass:** link/filter/back navigation giữ state hợp lý; giá/stock/status lấy server data; empty/error/image fallback hoạt động; route/accessibility/browser checks đạt. **Fail:** catalog bán item inactive/zero-stock sai rule, dead link hoặc fabricated claim. **Evidence:** source tests + DB QA + browser routes/assets. **Rollback:** route/template switch về renderer trước; không xóa dữ liệu/media. **Rollout:** pilot đọc-only trước, expand sau telemetry/error review.

### WP-08 — Guest cart, checkout, orders và inventory
**Priority:** P0 · **Status:** `pending` · **Dependencies:** WP-01, WP-05, WP-06, WP-07 · **Evidence:** `evidence/WP-08/README.md`

**Phạm vi:** end-to-end giỏ khách → server repricing/stock/coupon validation → order creation → COD → confirmation → order lookup. Xác nhận duplicate submit, transactional stock reservation/fulfillment, cancellation/expiry, exact-once inventory restore, validation, privacy và retry. Client/server validation phải nhất quán; browser autofill được kiểm tra với `autocomplete="name"`, `autocomplete="tel"` và `autocomplete="shipping address-line1"` (hoặc token chuẩn tương đương khớp field địa chỉ thực tế); ghi chú tách khỏi địa chỉ. Retry cùng idempotency key sau timeout phải khôi phục cùng order dù khách chưa nhận mã, không tạo order mới, không trừ tồn lần hai và không tiêu coupon lần hai. Confirmation hỗ trợ copy mã đơn success/failure/manual fallback; browser QA mobile xác nhận fixed bottom navigation không trùng header/drawer và không che CTA; hết hàng khác với đã bán; order/payment status tách riêng; cancel/upload/save failure giữ ảnh cũ. VNPay deferred khỏi scope hiện tại; kiểm tra callback cũ chỉ giữ regression/safeguard cho dormant code, không là điều kiện release COD.

**Deliverables:** journey and state matrix, QA DB fixtures, checkout operations view, observability for failures. **Pass:** COD guest order saves full necessary delivery details, admin sees it, lookup requires matching code+phone, no oversell, price/totals server-owned, duplicate/error/retry recovery paths verified; client/server validation is consistent; browser autofill is verified for recipient `name`, telephone `tel`, and shipping street `shipping address-line1` (or equivalent token matching the actual address field); notes are separate from address; retrying with the same idempotency key recovers the same order even when its code was not received, without a second order, stock decrement, or coupon consumption; confirmation supports copy success/failure and manual fallback; mobile browser QA verifies fixed bottom navigation does not duplicate header/drawer navigation or cover the CTA; out-of-stock and sold are distinct; order and payment statuses are distinct; cancel/upload/save failure preserves the old image; CSRF and payment-initiation-disabled UI/server checks verified. VNPay real-gateway checks are outside this scope and are not a release blocker. **Fail:** partial order/stock mutation, false paid, PII leak or unverified enabled payment initiation. **Evidence:** targeted tests, isolated QA logs, browser viewport run. **Rollback:** stop checkout rollout, route to previous stable checkout or maintenance state; preserve orders and reconcile before retry; no destructive DB rollback.

### WP-09 — Admin cho người quản lý không chuyên kỹ thuật
**Priority:** P0 · **Status:** `pending` · **Dependencies:** WP-01, WP-03, WP-04, WP-05, WP-08 · **Evidence:** `evidence/WP-09/README.md`

**Phạm vi:** task-based dashboard, product/stock/order/coupon/audit workflows; plain-language labels, safe confirmations, visible unsaved/error states, exact KPI definitions, actionable links. Giữ bảy menu areas và admin login/session; authorize every page/API server-side and CSRF every mutation. No implied sub-role model without requirement.

**Deliverables:** admin journeys, view states, operator runbook, KPI dictionary. **Pass:** nontechnical operator completes core tasks without SQL/support; all seven links correct; direct unauthorized page/API blocked; failed save preserves edits and never claims success; KPI matches stated date/status rules. **Fail:** hidden-button-only security or silent/partial success. **Evidence:** role matrix (at least anonymous/non-admin/admin), API tests, browser keyboard/responsive QA and reconciliation sample. **Rollback:** revert page slice while preserving endpoint policy/audit; no broad auth rollback.

**Mốc đo DX giữa kỳ WP-09:** đo revision `WP-09 intermediate` theo nguyên protocol, task, môi trường, tooling, cache state và số lần lặp đã khóa ở WP-05; so sánh với `BEFORE` và WP-06 intermediate. Ghi đầy đủ metric/raw evidence, chênh lệch và ngưỡng đã duyệt. Nếu metric bắt buộc `unknown` thì chặn kết luận; không thay đổi auth/security/test/production gates để đạt mục tiêu DX. Bằng chứng nằm trong `evidence/WP-09/README.md`.

### WP-10 — GSAP motion, progressive enhancement
**Priority:** P1 · **Status:** `pending` · **Dependencies:** WP-03, WP-04, WP-06, WP-07 · **Evidence:** `evidence/WP-10/README.md`

**Phạm vi:** use GSAP only for purposeful, short transitions where it improves orientation; first verify installed dependency/current bundle and avoid adding plugin for simple CSS. Respect `prefers-reduced-motion`, keyboard, interaction latency, content visibility without JS and no animation on checkout/admin critical actions unless usability evidence supports it.

**Deliverables:** danh mục chuyển động, cách xử lý chế độ giảm chuyển động, kết quả đo hiệu năng và QA trình duyệt. **Pass:** không nội dung/thao tác nào phụ thuộc animation; chế độ giảm chuyển động tắt các hiệu ứng không thiết yếu; không phát sinh lỗi focus, CLS hoặc chặn thao tác; đo được dung lượng bundle và hành vi so với baseline. **Fail:** nội dung bị ẩn, cuộn trang bị chiếm quyền, gây khó chịu hoặc thêm dependency nặng không cần thiết. **Evidence:** trace trình duyệt, kiểm tra chế độ giảm chuyển động, số đo asset trước/sau. **Rollback:** gỡ lớp animation hoặc tắt tính năng; bố cục cơ bản vẫn dùng được.

### WP-11 — SEO, WCAG, performance and security hardening
**Priority:** P1 (security acceptance gate P0) · **Status:** `pending` · **Dependencies:** WP-05, WP-07, WP-08, WP-09; WP-10 where motion exists · **Evidence:** `evidence/WP-11/README.md`

**Phạm vi:** metadata/URL chuẩn, quy tắc crawl và nội dung cấu trúc chỉ khi có dữ kiện; rà soát WCAG 2.2 AA; ngân sách ảnh/font/cache; đo truy vấn và Core Web Vitals; CSRF/XSS/xác thực/session, giới hạn tần suất, kiểm tra upload/lưu trữ, quyền riêng tư/che PII trong log, chữ ký/thử lại thanh toán và bí mật cấu hình. WP-00 chưa ghi nhận số đo hiệu năng và snapshot baseline còn cần hiệu chỉnh. WP-11 chốt ngân sách bằng số từ baseline và các mốc trung gian đã đo theo protocol WP-05; phép đo phát hành cuối được xác nhận tại WP-12 trên cùng route, thiết bị, mạng và cấu hình. Không tự đặt số baseline hoặc tuyên bố đạt khi chưa đo.

**Deliverables:** báo cáo khắc phục theo ưu tiên và báo cáo phát hành, có số đo baseline, ngân sách hiệu năng, bằng chứng và ngoại lệ. **Pass:** không còn phát hiện bảo mật mức nghiêm trọng/cao; bộ kiểm tra auth/CSRF, bàn phím/tương phản/form, responsive và cache asset đạt. WP-11 xác lập ngân sách từ các mốc đã đo; WP-12 đo lặp lại trên cùng route, thiết bị, mạng và cấu hình cho `BEFORE` và revision `AFTER` cuối, báo số lần đo, p75 cho Web Vitals, kích thước tải xuống và chênh lệch. Chỉ đạt hiệu năng khi các ngân sách bằng số được duyệt trước và `AFTER` đáp ứng tất cả ngân sách. **Fail:** thiếu baseline hoặc phép đo có thể lặp lại, tuyên bố “nhanh” không có số liệu, lộ secret/PII hoặc có đường bypass. **Evidence:** `evidence/WP-11/README.md` liên kết báo cáo scanner/kiểm tra tay, test và trace trình duyệt/mạng/hiệu năng, gồm raw results baseline và revision `AFTER` cuối được đo trong WP-12 trước nghiệm thu. **Rollback:** quay lui thay đổi tối ưu/bảo mật theo phạm vi hẹp, chỉ khi có kiểm soát bù; chặn phát hành nếu còn lỗ hổng nghiêm trọng chưa xử lý.

### WP-12 — Independent end-to-end acceptance
**Priority:** P0 · **Status:** `pending` · **Dependencies:** WP-07, WP-08, WP-09, WP-11 · **Evidence:** `evidence/WP-12/README.md`

**Phạm vi:** người phụ trách QA độc lập với người viết lát cắt chính chạy nghiệm thu trên DB cô lập và ứng dụng gần staging: hành trình khách ẩn danh/admin, lỗi route, quyền API trực tiếp, CSRF, trạng thái COD/payment, đồng thời tồn kho/thử lại callback, coupon, upload, responsive/bàn phím và bộ hồi quy. Ghi riêng test chập chờn/phụ thuộc ngoài; không hạ phạm vi để lấy kết quả đạt.

**Deliverables:** ma trận nghiệm thu được ký, ánh xạ requirement → test/lệnh/phiên bản → DB/môi trường → artifact → lỗi/retest; có quyết định test theo impact và lý do mở rộng suite, cùng mốc đo cuối `AFTER` DX/architecture/performance theo protocol WP-05. **Pass:** mọi tiêu chí P0 đạt; không còn lỗi nghiêm trọng/cao; suite liên quan tới impact đạt; ngoại lệ chỉ được chấp nhận cho ngân sách DX không trọng yếu, có owner/ngày xử lý; không được miễn hoặc hạ cổng bảo mật, kiểm thử hay production. Full regression chạy ở release/milestone gate hoặc khi có impact xuyên hệ thống; unknown impact được xử lý bảo thủ. Đo revision `AFTER` cuối trong WP-12, trước khi nghiệm thu, theo cùng protocol, task, môi trường, tooling, cache state và tối thiểu ba lần lặp như `BEFORE`, WP-06 và WP-09; báo median/min–max, raw results và bảng so sánh cả bốn mốc. Metric bắt buộc `unknown` làm nghiệm thu/so sánh chưa đạt. Security, CSRF, payment, inventory, dữ liệu production và rollback gates luôn giữ nguyên. **Fail:** chạy sai DB/môi trường, bỏ assertion, bỏ suite liên quan do impact unknown hoặc có lệch giữa test và browser. **Evidence:** `evidence/WP-12/README.md` liên kết CI/QA output, browser captures, impact rationale, revision hash, số lần đo/raw results, bảng so sánh `BEFORE`–WP-06–WP-09–`AFTER` và signoff reviewer độc lập. **Rollback:** nghiệm thu trượt thì chặn promote, trả candidate về WP sở hữu và giữ lại artifacts lỗi.

### WP-13 — Staging, backup, monitoring and production promotion
**Priority:** P0 · **Status:** `pending` · **Dependencies:** WP-00, WP-08, WP-11, WP-12 · **Evidence:** `evidence/WP-13/README.md`. Current release scope is COD-only; VNPay enablement is deferred and not a release gate.

**Phạm vi:** đưa đúng artifact/cấu hình phát hành lên staging; xác minh media bền vững và quyền lưu trữ; diễn tập khôi phục backup và quay lui; theo dõi health/cảnh báo/log cho HTTP/DB, lỗi checkout, đối soát payment, bất thường tồn kho, xác thực admin và lỗi asset; lập kế hoạch nâng cấp từng bước ít rủi ro, có người trực theo dõi. Xác nhận chủ sở hữu/luân chuyển secret, cron, gateway, TLS/cache và liên hệ sự cố. Kế hoạch này không thực hiện thay đổi production.

**Deliverables:** danh sách kiểm tra phát hành, bằng chứng diễn tập khôi phục/quay lui, bảng theo dõi/cảnh báo, khung thời gian/runbook thay đổi và biên bản quyết định phát hành/dừng. **Pass:** restore meets approved RPO/RTO; health and alerts exercised; COD smoke journeys pass without real customer data; new payment initiation is disabled at UI and server; rollback restores code/assets/config and migration strategy is safe; operations owner accepts. VNPay remains deferred; no gateway activation/test is required for this release. **Fail:** backup untested, observability blind, secrets missing, destructive migration without tested restore, enabled out-of-scope payment initiation, or unresolved critical/high issue. **Evidence:** staging release ID, backup/restore logs, alert drill, smoke and rollback record. **Rollback:** halt promotion; restore last known-good release and compatible schema/assets, isolate failed integration, preserve order/payment records and reconcile before retry; notify operator using incident runbook.

## Thứ tự phụ thuộc và phát hành

```mermaid
flowchart TD
  W00[WP-00 baseline] --> W01[WP-01 PRD]
  W00 --> W05[WP-05 architecture/contracts]
  W01 --> W02[WP-02 research/journeys]
  W01 --> W05
  W02 --> W03[WP-03 design system]
  W02 --> W04[WP-04 prototypes]
  W03 --> W04
  W03 --> W06[WP-06 foundation/CI]
  W04 --> W06
  W05 --> W06
  W06 --> W07[WP-07 catalog/content]
  W07 --> W08[WP-08 checkout/orders]
  W05 --> W08
  W08 --> W09[WP-09 admin]
  W06 --> W10[WP-10 motion]
  W07 --> W10
  W07 --> W11[WP-11 quality/security]
  W08 --> W11
  W09 --> W11
  W11 --> W12[WP-12 independent acceptance]
  W12 --> W13[WP-13 production gate]
```

Các WP độc lập có thể chạy song song khi ownership file/module tách rời và contract đã chốt; không giao hai WP cùng sửa một component/CSS/API/business rule nếu chưa có owner điều phối. Bắt buộc tích hợp qua gate và đối chiếu contract trước khi promote. WP-09 có thể phát triển song song với WP-08 sau khi khóa hợp đồng admin/dữ liệu và dùng vùng sở hữu tách biệt; sơ đồ thể hiện gate tích hợp, không bắt buộc chờ hết coding. WP-10 không chặn checkout/release nếu không có motion requirement. Ưu tiên release: baseline → PRD/contracts → prototype/pilot đọc-only → catalog → checkout/inventory → admin workflows → hardening → independent acceptance → staging rehearsal → production go/no-go.

## Bảng trạng thái tổng hợp

| WP | Ưu tiên | Trạng thái | Phụ thuộc | Bằng chứng đạt |
|---|---|---|---|---|
| WP-00 | P0 | passed | — | `../evidence/WP-00/README.md` — archive SHA-256/manifest 336/336, QA 737 PASS, 31 PNG; bản sao cũ được xác minh vắng mặt |
| WP-01 | P0 | passed (stage 1 scope) | WP-00 | [evidence/WP-01/README.md](../evidence/WP-01/README.md) — owner-approved COD-only, guest lookup, free-shipping/totals, manual returns/refunds; privacy retention/legal and SLA remain production gates |
| WP-02 | P0 | closed (PO Design Approval D1–D4 + UX direction; usability testing pending at pre-release gate) | WP-00, WP-01 | [evidence/WP-02/README.md](../evidence/WP-02/README.md) + research/sitemap/journeys; no usability-testing pass claimed |
| WP-03 | P0 | in progress — awaiting PO direction choice | WP-01, WP-02 | [evidence/WP-03/README.md](../evidence/WP-03/README.md) + [mockups.html](../evidence/WP-03/mockups.html) ([a.png](../evidence/WP-03/a.png), [b.png](../evidence/WP-03/b.png), [c.png](../evidence/WP-03/c.png)) + [system.html](../evidence/WP-03/system.html) |
| WP-04 | P0 | pending | WP-02, WP-03 | `evidence/WP-04/README.md` + prototype/phát hiện |
| WP-05 | P0 | in progress — bounded BEFORE verified | WP-00, WP-01 | `evidence/WP-05/README.md` + cycle/ADR/contract map + bounded coding-trial/lint evidence; remaining locked DX task-time/context baseline, dynamic-edge ownership/verification, and global CSS conflict/computed-style audit |
| WP-06 | P0 | pending | WP-03–WP-05 | `evidence/WP-06/README.md` + CI/pilot |
| WP-07 | P0 | pending | WP-01, WP-02, WP-04, WP-06 | `evidence/WP-07/README.md` + lát cắt catalog |
| WP-08 | P0 | pending | WP-01, WP-05–WP-07 | `evidence/WP-08/README.md` + bằng chứng vòng đời guest |
| WP-09 | P0 | pending | WP-01, WP-03–WP-05, WP-08 | `evidence/WP-09/README.md` + nghiệm thu admin |
| WP-10 | P1 | pending | WP-03, WP-04, WP-06, WP-07 | `evidence/WP-10/README.md` + QA chuyển động |
| WP-11 | P1 (security gate P0) | pending | WP-05, WP-07–WP-10 | `evidence/WP-11/README.md` + báo cáo chất lượng/bảo mật |
| WP-12 | P0 | pending | WP-07–WP-09, WP-11 | `evidence/WP-12/README.md` + biên bản nghiệm thu |
| WP-13 | P0 | pending | WP-00, WP-08, WP-11, WP-12 | `evidence/WP-13/README.md` + khôi phục/theo dõi/quyết định |


















