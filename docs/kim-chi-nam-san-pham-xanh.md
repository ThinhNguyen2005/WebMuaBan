# Cẩm nang sản phẩm xanh cho WebMuaBan

> Định hướng thiết kế và kiến trúc cho cửa hàng WebMuaBan, tập trung vào đồ gia dụng và vật dụng sống xanh.

## 1. Quyết định sản phẩm

WebMuaBan là một cửa hàng thương hiệu duy nhất về đồ gia dụng và phong cách sống xanh. Sản phẩm mới như túi vải, đồ tre, gốm và dệt cotton là trọng tâm. Hệ thống lưu trữ hiện tại có thể giữ các trường kỹ thuật về chủ sở hữu sản phẩm để vận hành; chúng không định nghĩa trải nghiệm khách hàng.

**Định hướng:** giới thiệu sản phẩm gia dụng và lifestyle mới trong một cửa hàng thống nhất. Truyền đạt chất liệu, cách dùng và thông tin sản phẩm chính xác; không tự gắn chứng nhận hay tuyên bố bền vững nếu dữ liệu không hỗ trợ.

## 2. Bằng chứng hiện tại và ranh giới

| Hiện trạng đã đọc | Ý nghĩa cho thiết kế |
| --- | --- |
| `README.md`: PHP 8.3, MySQL, modular monolith, Bootstrap 5.3, điểm vào chung `public/index.php`; SSR và các luồng thương mại hiện hữu | Giữ PHP MVC/SSR, Router, bộ điều khiển, mô hình dữ liệu và mẫu giao diện; tài liệu này không đề xuất viết lại sang Next.js |
| `app/Controllers/product`, `app/View/product`, `app/Services`, `public/assets/css`, `public/assets/js` | Phân lớp đề xuất: dữ liệu/luật trong app; cấu trúc trang trong view; giao diện trong CSS; tương tác trình duyệt trong JS |
| `public/assets/css/index.css` hiện đặt palette indigo/cyan/pink, nền gradient và Inter; nhiều tệp CSS riêng cho trang và mobile | Hệ token xanh sẽ thay thế có kiểm soát, theo từng mẫu trang, tránh đổi biến toàn cục gây lệch quản trị/thanh toán |
| `app/View/user`, `cart`, `thanh toán`, `order`, `payment`, `quản trị`; các controller `sell`, `product`, `cart`, `order`, `payment` | Giữ hành trình đăng bán → khám phá → giỏ → thanh toán → theo dõi đơn; quản trị cần công cụ rà soát tuyên bố xanh |
| `public/assets/js` có mã JavaScript tìm kiếm, giỏ, thanh toán, chi tiết sản phẩm, quản trị; không có dấu hiệu GSAP trong phần đã liệt kê | GSAP chỉ là tùy chọn cho điểm chạm có giá trị, không đưa framework animation vào mặc định |

Sơ đồ kiến trúc của Codebase Memory nhận diện 147 file PHP, 46 CSS, 24 JavaScript, 15 route và các lớp controllers/models/services/core. Đây là ảnh tĩnh phục vụ định hướng, không thay cho kiểm tra runtime. Chưa xác minh mọi selector, luồng quản trị hay breakpoint trên trình duyệt.

**Không sao chép nguyên trạng** mẫu Next.js trong [quy trình clone website, commit `387bed4ade2006f534fedf08a43fdf197b87f3cd`](https://github.com/ThinhNguyen2005/clone-website/tree/387bed4ade2006f534fedf08a43fdf197b87f3cd): đó là Next.js/React/Tailwind/shadcn với `src/app`, `globals.css` và thành phần phía trình duyệt. Chỉ áp dụng quy trình khảo sát giao diện, phân tích bố cục/nội dung/tương tác và nguyên tắc thị giác. Đưa quyết định tương ứng vào PHP views, CSS đang dùng và JavaScript hiện có; không mang router, component tree hoặc dependency Next vào PHP.

## 3. Hướng nghệ thuật

Lấy cảm hứng ở cấp nguyên tắc từ Cocoon Vietnam: ảnh khổ rộng, khoảng thở, kiểu chữ có cá tính, nội dung vật liệu/nguồn gốc rõ. Không sao chép thương hiệu, tài sản hoặc bố cục nguyên xi. Bản sắc riêng: **chợ vật liệu và đời sống có trách nhiệm** — ảnh thật của sản phẩm, chất liệu, người làm và nơi sản xuất; tông lá/rừng làm tín hiệu điều hướng, nền sáng trung tính cho ảnh hàng hóa. Tham khảo quy trình xem trang, ghi nhận bố cục và trạng thái tương tác từ [tài liệu clone-website đã ghim tại commit `387bed4`](https://github.com/ThinhNguyen2005/clone-website/tree/387bed4ade2006f534fedf08a43fdf197b87f3cd), chỉ dùng cho cách khảo sát, không dùng làm kiến trúc đích.

- **Trang chủ:** tiêu đề cụ thể “Chọn món tốt hơn cho nhà mình”, ảnh hero thật có điểm nhìn; hai đường dẫn hàng đã qua sử dụng và hàng mới có tiêu chí xanh. Ngay dưới là nhóm danh mục và sản phẩm mới, không dựng bảng điều khiển số liệu giả.
- **Danh sách:** thanh tìm kiếm và bộ lọc dễ thấy; bộ lọc “Đã qua sử dụng / Hàng mới”, chất liệu, sửa chữa/tái sử dụng, xuất xứ và tiêu chí xác minh chỉ xuất hiện khi có dữ liệu. Lưới hai cột từ 360px; 3 cột từ 768px; 4 cột từ 1200px. Dùng khoảng cách theo bội số 4px: 8px trong nhóm, 16px giữa nội dung liên quan, 24px giữa khối, 32px giữa phần, 48–64px giữa các phần lớn. Ở dưới 360px chuyển 1 cột. Ảnh có tỷ lệ nhất quán, tên và giá không bị cắt.
- **Thẻ sản phẩm:** ảnh, tên, giá, tình trạng hàng, khu vực/người bán; dấu tiêu chí chỉ khi có bằng chứng tương ứng. “Đã qua sử dụng” là trạng thái hàng hóa, không phải chứng nhận môi trường.
- **Chi tiết:** gallery, giá/tồn kho, thông tin người bán, giao hàng, nút mua rõ ràng; một khu vực “Thông tin về sản phẩm” phân tách lời người bán, tài liệu đính kèm và trạng thái kiểm tra. Hàng thiếu dữ liệu vẫn mua được nhưng không nhận huy hiệu.
- **Đăng bán:** hỏi theo loại hàng, cho tải tài liệu và giải thích cách dùng dữ liệu; không yêu cầu người bán tự gắn chứng nhận không có bằng chứng.
- **Giỏ/thanh toán:** ưu tiên tổng tiền, phí giao hàng, địa chỉ và xác nhận; không chen huy hiệu bền vững hoặc hoạt ảnh vào bước trả tiền.
- **Quản trị:** hàng chờ duyệt lời khai về tiêu chí xanh, nguồn chứng cứ, người/ ngày rà soát, lịch sử thay đổi; số liệu bảng điều khiển phải truy được về dữ liệu thật.

## 4. Token màu và typography

Đề xuất bắt đầu bằng các token sau. Tỷ lệ tương phản được tính độc lập theo công thức độ chói tương đối sRGB của WCAG và làm tròn một chữ số; kiểm tra trên trình duyệt vẫn là điều kiện nghiệm thu.

| Token | Giá trị | Dùng cho |
| --- | --- | --- |
| `--eco-forest` | `#185C3A` | nút hành động chính, liên kết và tiêu đề cần nhấn |
| `--eco-forest-hover` | `#12472D` | hover/focus nền tối |
| `--eco-paper` | `#F7F6F0` | nền trang ấm, không dùng làm màu chữ |
| `--eco-surface` | `#FFFFFF` | bề mặt biểu mẫu và sản phẩm |
| `--eco-ink` | `#18221C` | chữ chính |
| `--eco-muted` | `#4D5B52` | chữ phụ |
| `--eco-line` | `#D7DED8` | đường viền; luôn kết hợp nhãn/biểu tượng, không dùng riêng để báo trạng thái |
| `--eco-focus` | `#005FCC` | vòng focus 2px, offset 2px; kiểm tra tương phản trên từng nền |
| `--eco-earth` | `#8A4B16` | nhấn phụ/nhãn vật liệu, không thay màu thành công |
| `--eco-success` | `#176B45` | thành công có biểu tượng và nhãn |
| `--eco-warning` | `#805300` | cảnh báo kèm nội dung |
| `--eco-danger` | `#A52A2A` | lỗi/xóa kèm nội dung |

| Tổ hợp | Tương phản xấp xỉ | Ngưỡng WCAG 2.2 AA |
| --- | ---: | ---: |
| `#18221C` trên trắng | 16.3:1 | 4.5:1 chữ thường |
| `#4D5B52` trên `#F7F6F0` | 6.6:1 | 4.5:1 chữ thường |
| trắng trên `#185C3A` | 8.0:1 | 4.5:1 chữ thường |
| trắng trên `#12472D` | 10.7:1 | 4.5:1 chữ thường |
| trắng trên `#8A4B16` | 6.8:1 | 4.5:1 chữ thường |
| `#805300` trên trắng | 6.7:1 | 4.5:1 chữ thường |
| `#A52A2A` trên trắng | 7.1:1 | 4.5:1 chữ thường |

Không dùng pastel chữ trên nền trắng cho giá/metadata; border mảnh cần kiểm tra 3:1 khi đóng vai trò nhận biết control. Không dựa riêng vào màu để biểu thị “đã xác minh”, tình trạng hàng hoặc lỗi. Đề xuất chữ giao diện `system-ui`/font hệ thống trước để tránh tải thêm font; chỉ thêm display face khi đã có asset/licensing và kiểm tra tiếng Việt. Thang chữ: body 16px/1.55, metadata 14px/1.45, H1 desktop 40–48px (mobile 32–36px), H2 28–32px; giới hạn dòng đọc gần 70–80 ký tự.

## 5. Mẫu nội dung giao diện và lời khai về tiêu chí xanh

Ví dụ thẻ:

```text
[ảnh sản phẩm]
Bình giữ nhiệt thép không gỉ · 650 ml
390.000 ₫
Vật liệu: thép không gỉ (theo người bán)
[Chưa có tài liệu xác minh]
```

Ví dụ lời khai về tiêu chí xanh có chứng cứ:

```text
Nội dung do người bán khai: vỏ ngoài 100% nhựa tái chế
Tài liệu: báo cáo vật liệu, tải ngày 12/04/2026
Trạng thái: đã rà soát tài liệu · rà soát gần nhất 18/04/2026
```

Tránh “100% xanh”, “thân thiện môi trường” hoặc số giảm phát thải nếu không nêu phạm vi, phương pháp, nguồn dữ liệu và ngày áp dụng. “Đã rà soát tài liệu” không có nghĩa là chứng nhận bên thứ ba. Lưu riêng giá trị khai báo, tài liệu, nguồn, phạm vi, trạng thái và người/ngày rà soát; khi thiếu hoặc hết hạn, trở về trung tính và gỡ huy hiệu.

## 6. Responsive, khả năng truy cập và chuyển động

Thiết kế ưu tiên màn hình nhỏ: một cột ở màn hẹp; bộ lọc mở bằng nút có tên rõ và bảng điều khiển bằng bàn phím; giữ thứ tự DOM theo thứ tự đọc; vùng chạm tối thiểu 24×24 CSS px theo WCAG 2.2 AA (mục tiêu nội bộ 44×44 cho điều khiển chính). Zoom 200% không mất nội dung/chức năng, reflow 320 CSS px không cuộn ngang toàn trang. Mọi input có label, lỗi gắn với field, trạng thái focus dễ thấy, ảnh sản phẩm có alt mô tả thông tin hữu ích; nội dung trang vẫn dùng được khi JS tắt.

Chuyển động nhẹ, chỉ khi giải thích thay đổi: xác nhận thêm vào giỏ (opacity/translate 120–180ms), mở bộ lọc hoặc đổi thứ tự (CSS transition; có thể dùng GSAP Flip khi layout thực sự đổi), biểu đồ bảng điều khiển (ScrollTrigger chỉ chạy khi vào vùng nhìn và không che dữ liệu). Không animate từng card khi tải danh sách, không làm chậm thanh toán, không dùng smooth scrolling bắt buộc. Chỉ dùng GSAP nếu đã được đưa vào dự án và có trường hợp tương tác xứng đáng; dọn context/listener khi rời trang. Với `prefers-reduced-chuyển động: reduce`, bỏ dịch chuyển/stagger/scroll animation, giữ trạng thái tức thời và thông báo bằng văn bản. Tooltip có thể truy cập bằng focus; biểu đồ phải có bảng/tóm tắt văn bản tương đương.

## 7. Ưu tiên triển khai theo pha

1. **P0 — nền tảng tin cậy:** thống nhất định nghĩa hai nhánh hàng; cấu trúc dữ liệu và quy trình rà soát lời khai về tiêu chí xanh; token màu trên phạm vi storefront đã chọn; phân biệt dữ liệu xác minh/khai báo/không biết; kiểm tra tương phản và focus.
2. **P1 — hành trình khám phá:** trang chủ, danh mục/tìm kiếm, thẻ và chi tiết; giữ URL/SEO và hành vi SSR hiện hành; bổ sung bộ lọc, nhãn hàng cũ/hàng mới, nội dung thiếu chứng cứ trung tính.
3. **P2 — giao dịch và vận hành:** biểu mẫu đăng bán có trường bằng chứng tùy loại lời khai về tiêu chí xanh; hàng chờ duyệt và lịch sử; đảm bảo cart/thanh toán/order xử lý hai loại hàng mà không đổi bất biến thanh toán/tồn kho.
4. **P3 — cải thiện có dữ liệu:** tối ưu ảnh, đo tìm kiếm/chuyển đổi, tinh chỉnh chuyển động và bảng điều khiển dựa trên hành vi; chỉ khi cần mới bổ sung GSAP plugin.

## 8. Tiêu chí nghiệm thu đề xuất

- Cả hai nhánh hàng có thể tìm, xem chi tiết và mua; đồ cũ không biến mất khỏi cấu trúc danh mục/hành trình hiện có.
- Thiếu chứng cứ không tạo huy hiệu xanh; trạng thái và nguồn tài liệu hiển thị nhất quán ở danh sách, chi tiết và quản trị.
- Mọi cặp màu dùng cho chữ thường đạt ≥4.5:1; control đồ họa/ focus đạt ≥3:1; trạng thái có nhãn/icon ngoài màu.
- Tab/Shift+Tab, Enter/Space, Escape (panel/modal) thao tác được; focus không bị che bởi sticky header; trình đọc màn hình nhận tên trường/nút và lỗi.
- Reflow tại 320px và zoom 200% không mất nội dung hay chức năng; thẻ, bộ lọc, ảnh, thanh toán được kiểm tra ở mobile thật hoặc emulator.
- `prefers-reduced-chuyển động` giảm chuyển động; không có animation cản thao tác hoặc phát sinh liên tục khi cuộn; biểu đồ có tóm tắt/table.
- Checkout vẫn giữ tính đúng đắn về tổng tiền, tồn kho, xác thực và chính sách hiện hành; thay đổi cấu trúc danh mục không làm sai URL/canonical.
- Trước phát hành: kiểm thử mẫu trang cũ/mới, automated contrast/a11y scan và rà soát thủ công WCAG 2.2 AA. Quét tự động là bằng chứng một phần, không thay keyboard/trình đọc màn hình.

## 8.1 Luồng duyệt bằng chứng và bảng điều khiển

Luồng hiện có bắt đầu tại `app/View/product/sell.php` và `public/assets/js/sell.js`, gửi đăng bán đến `app/Controllers/sell/SellController.php`; model sản phẩm hiện tại là `app/Models/product/ProductModel.php`. Luồng quản trị sản phẩm đi qua `app/Controllers/admin/AdminProductApiController.php`, route `/api/admin/products/moderate` khai báo trong `app/Core/Router.php`, rồi hiển thị tại `app/View/admin/products.php` và `app/View/admin/manage_products.php`. Trang chi tiết nằm ở `app/View/product/Product_detail.php`.

**Phần cần xây dựng:** thêm model lưu lời khai, phạm vi, tệp/đường dẫn bằng chứng, trạng thái, người duyệt, ngày duyệt và hạn rà soát; bộ điều khiển đăng bán lưu lời khai ở trạng thái chờ; dịch vụ trong `app/Services/` gom kiểm tra hợp lệ và chuyển trạng thái; trang quản trị trình bày tài liệu và nút duyệt/từ chối có lý do; model chỉ trả lời khai đã duyệt, còn hạn cho trang chi tiết và truy vấn bộ sưu tập xanh. Khi rút hoặc hết hạn, bỏ lời khai khỏi bộ sưu tập và ghi dấu thay đổi. Tệp bằng chứng dùng cơ chế tải lên an toàn hiện có; thao tác quản trị tuân theo chính sách và CSRF tại Router. Cần đối chiếu cấu trúc dữ liệu/migration và cơ chế tải lên trước khi chốt tên bảng hay route mới.

Bảng điều khiển đề xuất: tổng lời khai chờ duyệt, số lời khai quá hạn xử lý, thời gian chờ trung vị/cao nhất, tỷ lệ duyệt/từ chối theo kỳ, lời khai sắp hết hạn, tỷ lệ sản phẩm trong bộ sưu tập xanh có hồ sơ còn hiệu lực. Theo dõi thêm lượt xem, thêm giỏ và mua theo nhánh hàng cũ/hàng mới có tiêu chí. Mỗi chỉ số phải nêu khoảng thời gian và có bảng dữ liệu tương đương biểu đồ.

## 9. Nguồn tham khảo đã dùng

- Quy tắc làm việc: `D:/APP/skill-coder/evidence/rules/routing.md`, `design.md` (platbiểu mẫu split; WCAG 2.2; chuyển động và reduced chuyển động).
- Các bộ hướng dẫn tham khảo tại máy: `D:/website/Bộ công cụ hoạt ảnh GSAP/SKILL.md`; `D:/website/Chọn màu phù hợp cho website/SKILL.md` và `assets/tailwind-colors.css`; `D:/website/Kiểm tra và cải thiện khả năng truy cập web theo hướng dẫn WCAG 2.2_/SKILL.md`, `references/A11Y-PATTERNS.md`, `references/WCAG.md`; `D:/website/Trình tạo Bảng điều khiển Tương tác/SKILL.md`; `D:/website/Triết lý kỹ thuật thiết kế của Emil Kowalski (người sáng tạo ra Sonner và Vaul) về độ trau chuốt UI/SKILL.md`.
- Tài liệu clone: [quy trình sao chép giao diện, commit `387bed4ade2006f534fedf08a43fdf197b87f3cd`](https://github.com/ThinhNguyen2005/clone-website/tree/387bed4ade2006f534fedf08a43fdf197b87f3cd). Chỉ dùng để khảo sát giao diện; mẫu Next.js không phải kiến trúc đích.
- Yêu cầu trong hội thoại: lấy Cocoon Vietnam làm cảm hứng về ảnh và chữ thoáng, giữ PHP MVC/SSR, dùng GSAP có chọn lọc, định hướng chợ sản phẩm xanh.
- Standards: [WCAG 2.2](https://www.w3.org/TR/WCAG22/).

## Giới hạn

Tài liệu mô tả hướng đề xuất, không phải cam kết chứng nhận môi trường hay kiến trúc đã triển khai. Chưa có quyết định chính thức về danh mục/chứng cứ, quyền sửa database, chính sách pháp lý, hay kiểm tra visual trên trình duyệt. Tỷ lệ màu là tính toán lý thuyết; cần xác nhận với rendered states, ảnh, focus và giao diện quản trị trước khi áp dụng.
