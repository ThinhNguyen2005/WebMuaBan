# Bàn giao refactor WebMuaBan

## LocalQA — xác minh cuối

- Chuỗi chạy Full trên DB QA cô lập (start trong terminal riêng; sau khi QA hoàn tất, stop môi trường):
  1. `powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\start-env.ps1 -DbName muabandocu_guest_qa -KeepAlive`
  2. `powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\run-qa.ps1 -Mode Full -LedgerTarget LocalQA -DbName muabandocu_guest_qa`
  3. `powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\stop-env.ps1`
- Full **18/18 suite, 737 PASS**, gồm `RetiredRoutesTest` **96 PASS**; kiểm tra tĩnh **PHP 135, JS 17, Composer 0 lỗi**. PM đã rerun cuối và xác nhận lại; kiểm tra guest cart strict pass.
- Chrome QA đã mở **20 URL khách/admin**; không thấy liên kết đã retire hoặc lỗi local. Luồng giỏ khách tại **390px/1440px**: thêm, đổi số lượng, xóa và tới checkout; tổng checkout **472.000 đồng**.
- Đây là LocalQA trên môi trường cô lập, không dùng production data và không gọi gateway thanh toán ngoài. VNPay vẫn cần nghiệm thu callback/giao dịch qua gateway thật trước production.

## Công việc P0–P3 đã thực hiện

- **P0 — QA ledger:** xử lý mapping FT-03 và chạy lại Full cùng validator; giữ coverage/assertion. Kết quả validator hiện có một blocker external, không phải lỗi LocalQA.
- **P1 — Catalog/storefront/admin:** tách chuẩn bị dữ liệu catalog khỏi `app/View/admin/manage_products.php` và `app/View/admin/stock.php` sang `app/Controllers/admin/AdminCatalogController.php`; chia sẻ xử lý ảnh catalog. Hoàn thiện header responsive, dialog, filter/table/button và lưu tồn kho có bảo toàn nhiều dòng chưa lưu, lỗi input và focus.
- **P1 — Tồn kho/visibility:** xác minh các trạng thái lưu kho và hiển thị qua admin/API/checkout; browser QA xác nhận dữ liệu chưa lưu và lỗi không bị mất. Không thay schema hoặc contract API.
- **P2 — Checkout/doanh thu:** kiểm tra guest COD và đối chiếu biểu đồ 7 ngày cùng 21 điều kiện doanh thu. VNPay thật chưa được xác minh.
- **P3 — Dead code/HTTP cleanup:** hai CSS không còn được nạp đã xóa. Preview `/cocoon-preview/`, page/query aliases cũ và customer chat/profile/notification routes đã retire, regression mong đợi HTTP 404. Giữ `ThemeController` cùng admin APIs, cron và payment handlers còn runtime caller.

## Giới hạn và an toàn

- LocalQA không chứng minh production readiness hay callback VNPay thật. Một mục ledger vẫn `blocked_external`.
- Giữ auth, CSRF, schema, API, giao dịch tồn kho/đơn và payment idempotency. Mọi kiểm thử checkout/admin dùng DB QA cô lập `muabandocu_guest_qa`; không chạy trên production.
- Khi tiếp tục audit source, chỉ xóa candidate có bằng chứng route, include, caller, manifest và test; không dùng kết quả graph âm làm bằng chứng duy nhất.

## Rollback

- Rollback theo file/thay đổi riêng; không đảo ngược phần việc đồng thời của người khác. Khi gặp lỗi data/API, dừng rollout, giữ DB và khôi phục code/asset trước. Chỉ rollback migration riêng đã diễn tập; không xóa dữ liệu để khắc phục lỗi.

## P3 — route và asset đã retire

- Gỡ bảy stylesheet không còn consumer (`admin-banner`, `admin-dynamic-theme`, `product_detail`, `product-card-compact`, `product-detail-shopee`, `sell`, `shopee-style`), hai ảnh nền `nen2.jpg`/`nen3.png`, các helper PHP `dd()`/`adminLogDescription()`, cùng markup và script banner admin đã mất caller. Xóa checkbox giỏ trùng và coupon JS cũ; version `cart.js`; thêm fallback khi Bootstrap JS từ CDN không tải được.
- Preview `/cocoon-preview/`, legacy route aliases, customer auth/profile/history/chat/notification HTTP routes và direct PHP counterparts đã retire; kiểm thử 404 là hợp đồng hiện tại. Dùng route chuẩn và service-level tests cho nghiệp vụ giữ lại.
- QA viewport và guest cart phía trên là lần xác minh LocalQA cuối; không xem đây là nghiệm thu production hay thanh toán thật.
