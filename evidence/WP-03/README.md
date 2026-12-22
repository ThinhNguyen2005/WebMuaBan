# WP-03 — Draft visual system

**Trạng thái:** bản nháp để PO duyệt hướng D1–D4; chưa phải đặc tả runtime. `system.html` là specimen tĩnh chạy offline, không import framework, font hay script ngoài. Không có thay đổi ứng dụng.

## Mục tiêu và quyết định

Một storefront biên tập cho đồ dùng sống xanh: sản phẩm được đặt trong ngữ cảnh sử dụng, ảnh có khoảng thở, chữ dễ đọc tiếng Việt. Hệ thống có hai bề mặt cùng token: cửa hàng dùng ảnh lớn và nhịp kể chuyện; admin dùng nền trung tính, bảng/form gọn, phân cấp tác vụ rõ. Ba hướng hình ảnh được thể hiện bằng thumbnail `a.png`, `b.png`, `c.png` và bộ mockup trong `mockups.html`; đây là lựa chọn art direction, chưa phải ba theme runtime.

- **A · Botanical Editorial:** xanh lá sâu, giấy ngà, serif cho tiêu đề; nhấn vào chất liệu và câu chuyện sản phẩm.
- **B · Organic Minimalism:** nền sáng, màu đất tiết chế, sans gọn; nhấn vào ảnh, khoảng trắng và thao tác mua.
- **C · Modern Lifestyle:** xanh rêu/đá nhạt, sans hiện đại; nhấn vào nhịp sống và phối nhóm sản phẩm.
- **Hướng hệ thống tạm dùng:** Botanical Editorial làm storefront: `#213C2C`, `#87927B`, `#E3E4D7`, `#F8F5EC`; admin dùng bảng màu trung tính và sans. Chờ PO chọn D1–D4 trước khi xem là quyết định cuối.

## Token nền

| Token | Giá trị draft | Dùng cho |
|---|---:|---|
| `ink` | `#213C2C` | tiêu đề, nút chính, chữ mạnh |
| `leaf` | `#87927B` | điểm nhấn diện rộng; chữ link dùng ink hoặc muted |
| `paper` | `#F8F5EC` | nền biên tập |
| `surface` | `#FFFFFF` | form, bảng, thẻ |
| `clay` | `#9A4D2F` | ưu đãi / cảnh báo không chỉ dựa màu |
| `muted` | `#526158` | mô tả và metadata |
| `line` | `#E3E4D7` | đường chia, viền |
| `danger` | `#A12D32` | lỗi / hết hàng kèm nhãn chữ |

**Tương phản đã tính theo WCAG relative luminance (sRGB):** ink/surface **12.02:1**; muted/surface **6.54:1**; clay/surface **6.04:1**; leaf/surface **3.27:1**; ink/paper **11.02:1**; chữ trắng trên ink **12.02:1**. Leaf/surface chỉ đạt 3.27:1 nên không dùng làm chữ thường; các cặp chữ thường còn lại vượt 4.5:1. Kiểm lại trên màu cuối, hover, disabled và ảnh/nền thực tế trước nghiệm thu. Không đặt chữ dài lên ảnh nếu không có lớp nền tương phản.

## Layout, chữ và hình

- **Grid:** khung nội dung tối đa 1200px; lề fluid `clamp(20px, 5vw, 72px)`; grid 12 cột desktop, 6 tablet, 4 mobile, gap 16–24px. Trang nội dung đọc giữ dòng khoảng 60–72 ký tự. Breakpoint hành vi: 720px (stack cột), 1024px (mở rộng lưới), không đổi chỉ để khớp thiết bị cụ thể.
- **Spacing:** bước 4px; `1=4`, `2=8`, `3=12`, `4=16`, `6=24`, `8=32`, `12=48`, `16=64`, `20=80`. Form/control cao ít nhất 44px; vùng chạm tối thiểu 44×44px.
- **Type:** runtime dự kiến dùng Playfair Display/Be Vietnam Pro theo `storefront-type.css`; specimen offline dùng `Segoe UI, Arial, sans-serif` để dấu tiếng Việt render ổn định khi mở bằng `file://` (không cần nạp font/CSS phụ). Admin specimen cũng dùng sans hệ thống, theo phân cấp sans của admin. Scale 12/14/16/20/28/40/56px; body 16px/1.6, label tối thiểu 14px/1.4. Không dùng all-caps trang trí; giá/đơn vị và trạng thái luôn có nhãn rõ.
- **Ảnh:** ưu tiên ảnh sản phẩm thật, cắt theo mục đích thay vì crop đồng loạt; card catalog dùng khung 4:5, hero dùng 3:2. Đặt `object-fit: cover`, `object-position` theo chủ thể; không phóng ảnh mờ. Ảnh demo hiện có: `public/assets/images/green-home/hero-lifestyle.jpg`, `hero.webp`, `story.webp`, `wardrobe.webp`. Nguồn/provenance tham khảo [danh mục ảnh](../../docs/green-store-photo-sources.md); quyền sử dụng hoặc giấy phép của từng ảnh vẫn phải xác nhận trước phát hành.
- **Icon:** dùng SVG cục bộ/inline, nét 1.75–2px, hộp 20–24px; icon trang trí `aria-hidden`, icon đơn độc phải có tên truy cập. Không dùng emoji làm icon thao tác.

## Component và trạng thái

| Component | Quy tắc |
|---|---|
| Header / navigation | Logo trái, tìm kiếm và giỏ trong header; điều hướng trang danh mục. **Không thêm bottom navigation.** Focus ring 2px rõ, không bị che khi sticky. |
| Product card | Ảnh, tên, giá, tình trạng và CTA; không dồn nhiều badge. `Hết hàng` là tồn bằng 0; `Đã bán` chỉ cho item đã bán theo trạng thái sản phẩm, hai nhãn không thay thế nhau. |
| Price / promotion | Giá hiện hành nổi bật; giá cũ gạch có nhãn ngữ nghĩa. Mã giảm có điều kiện/hạn dùng; hành động **Sao chép mã** thông báo kết quả bằng text/aria-live, không chỉ đổi icon. |
| Cart / checkout | Cho đặt COD như khách, hiển thị miễn phí giao hàng. Tóm tắt tiền và phí tách dòng. Lỗi inline cạnh trường + tổng hợp ở đầu form; giữ nhập liệu khi server trả lỗi. |
| Order / payment | Trạng thái **đơn hàng** và **thanh toán** là hai trường riêng; COD không giả thành đã thanh toán. Thành công, đang xử lý, hủy và lỗi có text cùng biểu tượng/màu. Khi hủy/thất bại, giữ nguyên ảnh cũ, không thay bằng ảnh rỗng. |
| Admin data table | Nền trắng, header cột rõ, trạng thái bằng nhãn chữ, thao tác hàng có tên truy cập. Mobile cho cuộn bảng có chủ đích hoặc xếp thành hàng dữ liệu; giữ cột nhận diện và action dùng được. |
| Form / feedback | Có label liên kết, hint/error bằng text, focus hiển thị. Nút disabled phân biệt bằng trạng thái và giải thích khi cần; loading báo `aria-live`, chống gửi lặp. |
| Empty / loading / failure | Empty state nói nguyên nhân khả dĩ và bước kế tiếp; loading không nhấp nháy; lỗi network giữ dữ liệu đã nhập, có retry khi an toàn. |

## Motion

Motion mặc định trả lời một hành động: nút phản hồi trong 120–180ms; panel/dialog 180–240ms với `cubic-bezier(.2,.8,.2,1)`; danh sách chỉ stagger 30–45ms mỗi item, tối đa 5 item đầu. Tránh animation lặp, parallax và trì hoãn nội dung mua. Specimen có preview CSS một lần (fade ngắn), nút replay, trạng thái reduced-motion và fallback tắt chuyển động. Nếu sau này dùng GSAP: entrance 0.35–0.5s, ease `power2.out`, stagger 0.04s; chỉ animate `opacity/transform`, kiểm tra `prefers-reduced-motion` và tắt trên thiết bị yếu/`Save-Data` hoặc `hardwareConcurrency <= 4`. Đây là hướng dẫn, không thêm GSAP dependency.

## Tham chiếu cấu trúc nội dung

Các trang tham khảo chỉ dùng để rút ra cách xếp nội dung và ảnh, không sao chép nhận diện hoặc tính năng: [Cocoon Vietnam](https://cocoonvietnam.com/) đặt danh mục cạnh giáo dục nguyên liệu và câu chuyện thương hiệu; [Finnish Design Shop](https://www.finnishdesignshop.com/en-us/) nối catalogue với Inspiration/Design Stories; [Aesop](https://www.aesop.com/) nhóm quà theo mục đích sử dụng; [MUJI](https://www.muji.us/) gắn Gift Guides với danh mục. Bài học áp dụng cho specimen là dành chỗ cho ảnh + nội dung biên tập quanh catalog, giữ CTA mua rõ; không bổ sung feature dựa trên tham chiếu.

## Mở và nghiệm thu draft

Mở `system.html` trực tiếp trong browser khi offline; preview có nút replay. Tab qua links/buttons, xác nhận focus; bật hệ điều hành reduced motion và kiểm tra preview không chuyển động. Xem ở khoảng 390px và desktop. `mockups.html` và thumbnail A/B/C được liên kết khi agent hình ảnh tạo xong. Trước PO approval cần đối chiếu token với mockup được chọn, kiểm tra ảnh/giấy phép và xác minh tương phản trên state thực tế. Đây chưa phải nghiệm thu runtime.





