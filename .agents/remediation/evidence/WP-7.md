# Bằng chứng xác minh WP-7 (Kiểm thử E2E trình duyệt Desktop + Mobile, Re-Index & Bàn giao)

## 1. Kiểm thử E2E trực tiếp trên trình duyệt (`http://127.0.0.1:18080/`)
Xác minh qua `browser` subagent (kiểm chứng đối chiếu `BROWSER_HOST_FACTS`, `visited_origins: http://127.0.0.1:18080`, `blocked_origins: none`):

- **Desktop (`1280x800`):**
  - `/` (`Home`): HTTP `200`, không tải `admin-style.css`, thẻ `<meta name="viewport">` chuẩn (`width=device-width, initial-scale=1.0`), hero hiển thị nền gradient tối tương phản cao, `0` lỗi tải ảnh `403`, `0` request `401` tới `notification_api` khi chưa đăng nhập.
  - `/robots.txt` & `/sitemap.xml`: HTTP `200`, directive `Sitemap: /sitemap.xml` và XML `<urlset>` hợp lệ.
  - `/products` -> click thẻ sản phẩm mở đúng `/product?id=22` (HTTP `200`): hiển thị tiêu đề, giá `160.000 VNĐ`, tình trạng `Mới`, khu vực đánh giá và JSON-LD `@type: Product` (`priceCurrency: VND`, `price: 160000`).
  - `/checkout` khi chưa đăng nhập chuyển hướng sang `/public/index.php?page=login`; đăng ký mới và đăng nhập thành công; `/checkout` khi giỏ rỗng chuyển hướng gọn về `/cart` (`HTTP 200`); các route người dùng (`/sell`, `/my-products`, `/cart`, `/orders`, `/notifications`) tải `HTTP 200` với giao diện `nav.navbar` chuẩn Bootstrap và chỉ hiển thị duy nhất `HIHand Shop`.
  - `/admin` bằng tài khoản người dùng thường bị chặn với `HTTP 403 Forbidden`.
- **Mobile (`390x844`):**
  - `/`, `/products`, và `/product?id=22` render thanh `HeaderSimple` mobile (`HeaderFull` ẩn), chiều rộng khung nhìn đo được `375.83px <= 390px` (không tràn ngang), nút thông báo có `aria-label="Thông báo"`, nút chat `#chat-trigger` có `aria-label="Mở khung chat hỗ trợ"`.
- **Lỗi Console / Request thất bại sau khi vá:** `0` lỗi JS console chưa bắt, `0` request `>= 400` trên tất cả lượt kiểm tra lại.

## 2. Khắc phục bổ sung từ E2E
- `public/uploads/.htaccess` & `app/Components/frontend/FrontendThemeRenderer.php`: chuyển rule chặn theo `<FilesMatch>` và fallback gradient tối nếu tệp hero trên đĩa không tồn tại (`403` -> `0`).
- `app/View/product/products.php` & `app/View/product/Product_detail.php`: sửa `onclick` thẻ sản phẩm sang `BASE_URL . 'product?id=...'`, thay class Tailwind còn sót bằng Bootstrap trong `products.php`.
- `app/View/checkout/index.php`: sửa chuyển hướng giỏ hàng trống sang `BASE_URL . 'cart'`.
- `public/assets/css/mobile-product-pages.css`: chuyển lưới sản phẩm mobile sang `repeat(2, minmax(0, 1fr))` kèm `min-width: 0`.
- `public/assets/js/notifications.js` & `app/Components/header/HeaderFull.php`: bỏ qua gọi `notification_api` khi chưa có chuông thông báo và gắn `assetUrl()` để hủy cache JS.
- `app/View/extra/notifications.php`, `app/Components/header/HeaderSimple.php`, `app/View/user/ChatView.php`: bổ sung Bootstrap CSS + `preflight: false` cho `/notifications`, gắn `aria-label` đầy đủ.

## 3. Hạng mục chặn ngoài (`F-20.1` — `EXT-01`)
- **`F-20.1` (`blocked_external`):** Không thể tự động xoay vòng secret thật đã từng xuất hiện trong lịch sử Git trước đó hoặc ghi đè lịch sử nhánh public từ phiên làm việc tự trị. Chủ dự án cần xoay vòng thủ công toàn bộ thông tin nhạy cảm ngoài hệ thống (DB, SMTP, VNPay, Firebase) và quyết định việc `git filter-repo` nếu cần.
