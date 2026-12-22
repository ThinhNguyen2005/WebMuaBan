# WP-00 — Đóng băng baseline nguồn

## Thời điểm và trạng thái

- Ngày chụp: 2026-12-22; branch: `release-candidate`.
- HEAD: `983457f8d835ff19ad348777d52a1e7acc3da7de`.
- Worktree lúc chụp có 237 đường dẫn thay đổi, trong đó 76 untracked. Snapshot là bản source đã checkout, gồm sửa đổi, xóa và file untracked; không đại diện riêng cho HEAD sạch.
- Archive an toàn: `D:\website\WebMuaBan-source-freeze-safe-20261222\source.zip`.
- Manifest ngoài repo: `D:\website\WebMuaBan-source-freeze-safe-20261222\manifest.sha256`; bản copy tại đây. 336 file được băm; giải nén archive và so từng SHA-256: PASS.

## Phạm vi, loại trừ và khôi phục

Archive gồm source hiện tại, tài liệu, test, migration, asset và script. Loại trừ mọi `.env*`, gồm `.env.example`; không có `config/firebase_admin_sdk.json`, `.agents/**/.runtime`, uploads, log, cache, database dump/data, `.git`, `vendor`, `node_modules`, `plans` hoặc `evidence/WP-00`. Đã quét file trong source snapshot: không thấy tên/đuôi credential hoặc runtime đã loại trừ. Snapshot nằm ngoài checkout và không sửa app/data.

Khôi phục vào một thư mục side mới, trống: giải nén `source.zip`, rồi xác minh từng đường dẫn tương đối bằng `Get-FileHash -Algorithm SHA256` theo manifest. Snapshot không chứa `config/cacert.pem`, `public/assets/uploads/.htaccess` và `public/uploads/.htaccess`; phục hồi các file bảo vệ này riêng từ Git hoặc checkout tin cậy. Đọc lại trước khi chép file vào checkout; không giải nén đè lên worktree đang chạy. Giữ archive ngoài repo làm mốc so sánh regression. Không có thao tác DB/server trong bước freeze.

## Nguồn runtime và anchor kiểm chứng

- Route/policy allowlist: `app/Core/Router.php`; bootstrap: `config/bootstrap.php`. Router áp policy theo route; route POST/API cần giữ server authorization và CSRF.
- Quyền và CSRF: `app/Core/PolicyMiddleware.php`, `tests/SecurityBoundariesTest.php`, `tests/CsrfAndXssTest.php`.
- Hợp đồng order/payment/tồn kho: `app/Services/CheckoutOrderService.php`, `app/Services/PaymentConfirmationService.php`, `tests/OrderPaymentInvariantsTest.php`, `tests/PaymentAndInventoryTest.php`, `tests/GuestCheckoutTest.php`.
- Schema/data: `data/migrations/004_green_storefront.sql`, `005_guest_checkout.sql`, `006_newsletter_subscriptions.sql`, `20261221_admin_log_indexes.sql`; migration và data contract cần đối chiếu source hiện hành khi thay đổi.
- Assets/consumer: `public/assets/css/`, `public/assets/js/`, `app/View/`; kiểm tra trực tiếp consumer/version khi đổi asset. Regression anchors gồm `tests/RetiredRoutesTest.php` (96 assertion), `tests/ArchitectureBoundariesTest.php`, `tests/ProductionQualityTest.php`.
- Baseline sản phẩm: storefront một thương hiệu; guest COD đã qua QA; VNPay gateway thật chưa được nghiệm thu. LocalQA không chứng minh production readiness.

## Lệnh QA và kết quả được báo cáo

Theo `.agents/REFACTOR_PLAN.md`, QA Full đã chạy trên DB QA cô lập `muabandocu_guest_qa`:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\start-env.ps1 -DbName muabandocu_guest_qa -KeepAlive
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\run-qa.ps1 -Mode Full -LedgerTarget LocalQA -DbName muabandocu_guest_qa
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\stop-env.ps1
```

Kết quả được báo cáo: Full 18/18 suite, 737 PASS, gồm `RetiredRoutesTest` 96 PASS; static checks: 135 PHP files và 17 JS files passed; Composer có 0 advisories. Log guest Full được ghi tại `$env:TEMP/wmb-guest-full.log` (tạm thời, ngoài repo; không được đóng gói trong snapshot). Đây là LocalQA, không dùng production data và không gọi gateway thật.

## Browser journeys và giới hạn

Ảnh Chrome và `chrome.json` nằm ngoài repo tại `D:\website\backups\WMB-WP00-1797943961717\` (31 PNG). Chế độ reduced-motion, viewport 390×880 và 1440px; admin ở 1440px. Khi chặn external requests: không có lỗi local HTTP/JS; promotions tràn ngang mobile 24px; checkout rỗng chuyển về cart. Khi mạng bình thường, sáu `live*.png` tại cùng thư mục xác nhận overflow 0px ở 390px và 1440px, thêm sản phẩm #348/#75, bỏ chọn tất cả, chọn #348, tăng quantity lên 2, xóa #75 và checkout hiển thị 472.000 đ. Không gửi thanh toán thật. Overflow 24px chỉ quan sát được khi external requests bị chặn; cần PM quyết định xử lý/triage. VNPay callback và giao dịch gateway thật vẫn pending trước production.

## Regression và kế hoạch

Dùng archive này làm mốc khi tái sử dụng hoặc so sánh finding; chỉ gỡ regression entry khi điều kiện xóa của entry đã được chứng minh. Kế hoạch chính: [../../plans/MASTER_PLAN.md](../../plans/MASTER_PLAN.md), WP-00 lines 41–48.



## Ghi nhận xác minh bổ sung

- Archive an toàn `D:\website\WebMuaBan-source-freeze-safe-20261222\source.zip`: SHA-256 `C1DD04A3F434DDFD50C4454A95E015C184B166993934EE4F39E93C3316DFEC6C`. Thư mục browser evidence có 31 ảnh PNG.
- Lịch sử blocker: thao tác dọn bản snapshot tạm cũ từng bị automatic policy review chặn; không có lần thử xóa tiếp theo. Xác minh mới nhất do PM thực hiện bằng `Test-Path -LiteralPath D:/website/WebMuaBan-source-freeze-20261222` trả `False`, nên bản sao không còn tồn tại và blocker đã được gỡ. Không cần cleanup thêm.

## Kết quả WP-00 hiện tại

- Trạng thái: **passed**. PM xác minh bản sao tạm cũ vắng mặt.
- Archive an toàn: SHA-256 C1DD04A3F434DDFD50C4454A95E015C184B166993934EE4F39E93C3316DFEC6C; manifest khớp đủ 336/336 file.
- QA: 18/18 suite, 737 PASS; browser evidence: 31 PNG.
- Chưa có phép đo hiệu năng baseline; thực hiện theo protocol đo của WP-05.

