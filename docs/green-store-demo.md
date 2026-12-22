# Local green-store demo

The staging database reset is an explicit manual operation. It is never wired into Docker initialization or normal migrations. It replaces demo business rows in the selected database, including users, catalog, carts, reviews, orders, notifications, promotions, and editorial content. It preserves database settings and geography tables. Product uploads are not deleted.

## Install or reset

Make a full `mysqldump` backup first. From the repository root, run the reviewed seed only after selecting the intended disposable database:

```powershell
docker cp data/seeds/green_storefront_demo.sql wmb_green-db-1:/tmp/green_storefront_demo.sql
docker exec wmb_green-db-1 sh -lc 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" muabandocu_staging < /tmp/green_storefront_demo.sql && rm /tmp/green_storefront_demo.sql'
```

The SQL includes a database-name guard for `muabandocu_staging` and aborts on any other database. Never remove that guard for a live reset. Copying the UTF-8 SQL file into the database container avoids PowerShell native-pipe transcoding. Rebuild the local app image after pulling the product image files so the web container serves them.

If an earlier PowerShell pipe left mojibake in the existing demo, use the targeted text-only repair (keeps testers, carts, and orders intact):

```powershell
docker cp data/seeds/repair_green_store_demo_utf8.sql wmb_green-db-1:/tmp/repair_green_store_demo_utf8.sql
docker exec wmb_green-db-1 sh -lc 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" muabandocu_staging < /tmp/repair_green_store_demo_utf8.sql && rm /tmp/repair_green_store_demo_utf8.sql'
```

After a reset, invalidate the PHP session files inside the local app container so old cookies cannot be applied to new accounts. The reset assigns new account IDs (9001 and 9002), separate from prior demo IDs.

## Local demo accounts

The login details are stored outside the repository in `D:\website\backups\wmb-green-demo-credentials.txt`.

## Catalog and photos

Ten single-brand home and lifestyle products are seeded with one distinct local photo each in `public/assets/images/green-home/products/`. Photo attribution and source URLs are in `docs/green-store-photo-sources.md`. The home hero is `public/assets/images/green-home/hero-lifestyle.jpg`.

The demo includes one paid, one pending, and one cancelled order. Paid order value is 667,000 VND; the cancelled order is excluded from revenue. Coupon `XANHMOI10` is active for 90 days from install.

## Motion design và QA trang chủ

Trang chủ dùng bố cục cửa hàng xanh với hero, dải sản phẩm ngang có snap, ảnh sản phẩm đổi khi rê chuột hoặc focus bàn phím, cùng các chuyển động giảm theo `prefers-reduced-motion`. Khi sản phẩm không có ảnh phụ, ảnh chính được phóng nhẹ để tạo góc nhìn chi tiết. Phần preview sản phẩm dùng đường dẫn `/product?id=101`.

Các selector chính để kiểm tra: `.gh-hero` và `[data-hero-slide]` cho hero; `.gh-products`, `#products-rail`, `.gh-product`, `.gh-product-image-front`, `.gh-product-image-back` cho dải sản phẩm; `.gh-cart-add` cho thao tác thêm giỏ. Rail có nhãn truy cập và nhận focus bằng bàn phím.

Đã kiểm tra trên Chrome ở viewport 1440px và 390px: header sticky giữ `rect.top = 0` tại `scrollY = 2300`; khi hover/focus, opacity hai ảnh đổi từ `[1, 0]` sang `[0, 1]`; nút tiếp theo cuộn đúng một bước 265px. Quick-add đã lưu một sản phẩm QA vào cơ sở dữ liệu rồi dọn dữ liệu thử sau kiểm tra.

Giữ nội dung demo trung thực: không tự thêm cam kết giao hàng hoặc chứng nhận. Tài nguyên giao diện có CDN fallback; cần kiểm tra trang khi CDN không khả dụng.
