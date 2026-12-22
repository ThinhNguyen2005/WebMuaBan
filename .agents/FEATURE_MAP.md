# WebMuaBan: sản phẩm, hành trình mua và vận hành

WebMuaBan là cửa hàng một thương hiệu. Khách xem catalog, thêm sản phẩm vào giỏ và đặt hàng không cần tài khoản. Admin quản lý catalog, tồn kho, đơn hàng, coupon, doanh thu và nhật ký từ khu quản trị riêng; catalog thuộc cửa hàng, không có bước duyệt tin đăng cộng đồng.

## Giá trị sản phẩm

- **Người mua:** tìm sản phẩm, kiểm tra giỏ và đặt hàng với thông tin giao hàng; không cần tạo tài khoản.
- **Người quản lý:** thấy công việc cần xử lý trong dashboard rồi đi thẳng tới tồn kho, sản phẩm, đơn hàng, doanh thu, coupon hoặc lịch sử quản trị.
- **Cửa hàng:** cung cấp catalog có danh mục, giá, tồn kho và nội dung thương hiệu nhất quán.

## Hành trình mua hiện tại

```mermaid
flowchart LR
  S[Khám phá storefront] --> C[Tìm và xem sản phẩm]
  C --> G[Giỏ hàng khách]
  G --> O[Thông tin nhận hàng và checkout]
  O --> COD[COD]
  O --> V[VNPay]
  COD --> A[Admin xem và xử lý đơn]
  V --> A
  A --> I[Cập nhật trạng thái và tồn kho]
```

Giỏ khách gắn với `guest_token` trong session. Checkout COD đã được kiểm thử qua luồng tạo đơn và dữ liệu giao hàng; đơn xuất hiện trong vận hành admin. VNPay có tích hợp callback và kiểm tra replay trong QA, nhưng chưa được xác nhận qua cổng VNPay thật; chưa xem đây là phương thức đã được nghiệm thu production.

## Ưu tiên dashboard quản lý

Dashboard cần giúp admin quyết định hành động tiếp theo nhanh chóng:

1. Đơn chờ xử lý và đơn mới, có đường dẫn mở danh sách đơn.
2. Cảnh báo tồn kho thấp và liên kết cập nhật tồn.
3. Doanh thu theo khoảng thời gian, kèm định nghĩa rõ đơn nào được tính.
4. Sản phẩm bán tốt và trạng thái catalog.
5. Coupon sắp hết hạn hoặc cần kiểm tra, cùng lối tắt quản trị.

Giữ 7 mục điều hướng đang có: **Tổng quan, Doanh thu, Sản phẩm, Tồn kho, Đơn hàng, Mã giảm giá, Lịch sử quản trị**. Chi tiết trang và module hiện hữu nằm trong [hướng dẫn kiến trúc](features/architecture.md).

## Hiện tại và đề xuất tiếp theo

| Phạm vi | Hiện tại | Đề xuất mới |
| --- | --- | --- |
| Catalog | Cửa hàng quản lý sản phẩm, danh mục, giá và tồn kho | Hoàn thiện nội dung, phân loại và thông tin vận chuyển/đổi trả theo thương hiệu |
| Checkout | Mua không cần tài khoản; COD đã qua kiểm thử; VNPay callback chưa được nghiệm thu trên cổng thật | Hoàn thiện hướng dẫn phí giao hàng, đổi trả, xác nhận đơn; nghiệm thu VNPay với gateway trước khi bật production |
| Quản trị | Bảy mục menu và các API admin hiện hành | Dashboard ưu tiên công việc theo rủi ro vận hành, dùng chỉ số định nghĩa được và liên kết tới thao tác |
| Nội dung | Theme/storefront renderer và cấu hình hiện có | Chuẩn hóa trang giới thiệu, bảo hành/đổi trả, giao hàng và nội dung sản phẩm theo thương hiệu |

Đây là hướng phát triển đề xuất; không xem các mục này là khả năng đã triển khai.

## Tiêu chí chấp nhận và cổng production

- **Mua không tài khoản:** khách tạo đơn COD từ storefront; đơn lưu đủ tên/số điện thoại/địa chỉ và admin nhìn thấy được. Đo tỷ lệ hoàn tất và lỗi tạo đơn.
- **Tồn kho và payment:** checkout không bán vượt tồn. COD được kiểm thử; VNPay chỉ được bật production sau khi gateway thật chấp nhận callback thành công/thất bại, replay idempotent và đối soát số tiền.
- **Admin:** người dùng thường bị chặn khỏi dashboard/API; admin truy cập đủ bảy mục và cập nhật tồn/đơn. Đo bằng tỷ lệ thao tác thành công và phản hồi API lỗi.
- **Dashboard:** mỗi KPI có khoảng thời gian và quy tắc tính được mô tả; cảnh báo tồn thấp dẫn tới đúng sản phẩm. Đo bằng thời gian từ cảnh báo tới thao tác xử lý.
- **Production gate:** trước khi phát hành thay đổi checkout/catalog, chạy test liên quan trên DB QA cô lập; kiểm thử quyền, CSRF, lỗi thanh toán, replay callback, tồn kho và giao diện viewport chính; kiểm tra log/health và cấu hình secrets/external integration. Không dùng dữ liệu production để QA.

## Tài liệu tiếp theo

- [Storefront và hành trình người mua](features/storefront.md)
- [Vận hành cửa hàng và dashboard](features/operations.md)
- [Kiến trúc và hướng tái sử dụng](features/architecture.md)

## Ánh xạ ID tính năng trong remediation ledger

Các ID `FT-01`–`FT-14` dưới đây là định danh lịch sử được giữ trong `.agents/remediation/findings.jsonl`; chúng không còn tương ứng với các trang feature riêng. Mỗi ID trỏ tới tài liệu hiện hành bao quát phạm vi gần nhất. Ánh xạ này giữ nguyên lịch sử finding, không khẳng định mọi luồng lịch sử vẫn hoạt động; hãy đối chiếu trạng thái runtime trong tài liệu đích.

| ID lịch sử | Phạm vi lịch sử | Tài liệu hiện hành |
| --- | --- | --- |
| FT-01 | Core, front controller, router và Docker | [Kiến trúc](features/architecture.md) |
| FT-02 | Đăng nhập, OAuth và khôi phục mật khẩu | [Kiến trúc](features/architecture.md) |
| FT-03 | Hồ sơ người dùng và tải ảnh đại diện | [Kiến trúc](features/architecture.md) |
| FT-04 | Catalog, trang sản phẩm, shop và tìm kiếm | [Storefront](features/storefront.md) |
| FT-05 | Đăng bán C2C và quản lý sản phẩm người bán | [Storefront](features/storefront.md) |
| FT-06 | Giỏ hàng và số lượng realtime | [Storefront](features/storefront.md) |
| FT-07 | Checkout, địa chỉ giao hàng và mã giảm giá | [Storefront](features/storefront.md) |
| FT-08 | Thanh toán, VNPay callback và hoàn tiền | [Vận hành](features/operations.md) |
| FT-09 | Lịch sử đơn, chi tiết, hủy và đặt lại | [Vận hành](features/operations.md) |
| FT-10 | Đánh giá và huy hiệu người mua xác thực | [Storefront](features/storefront.md) |
| FT-11 | Chat và hộp thư quản trị | [Vận hành](features/operations.md) |
| FT-12 | Thông báo, queue và cron | [Vận hành](features/operations.md) |
| FT-13 | Admin, API moderation và audit log | [Vận hành](features/operations.md) |
| FT-14 | Theme, banner và SEO | [Kiến trúc](features/architecture.md) |
