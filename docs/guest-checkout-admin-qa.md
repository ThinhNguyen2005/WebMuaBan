# Nghiệm thu đặt hàng không cần tài khoản và quản trị

## Môi trường

QA cô lập dùng HTTP `127.0.0.1:18080` và CSDL `muabandocu_guest_qa` qua MySQL port `13307`. Production không tham gia kiểm tra. Migration `005_guest_checkout.sql` đã chạy hai lần trên QA và dữ liệu được giữ nguyên qua lần chạy lặp.

Trước khi áp dụng migration ở môi trường khác, hãy sao lưu đầy đủ CSDL và xác nhận đúng tên CSDL đích. Không có quy trình hoàn tác tự động. Khi gặp lỗi, không chạy thao tác xóa bảng hoặc dữ liệu. Dừng triển khai, giữ bản sao lưu và phục hồi theo quy trình vận hành của môi trường đó.

## Bằng chứng đặt hàng không cần tài khoản

- Chrome trên máy tính và điện thoại hoàn tất đặt hàng COD thành công. Lần thử đầu trên máy tính phát hiện lỗi địa chỉ. Lỗi đã sửa và được kiểm tra lại thành công trên điện thoại.
- Đơn `ORD-20261222010748-10F71E1947` được đọc lại từ CSDL với số nhà/đường, phường và tỉnh/thành đã lưu đầy đủ.
- Tra cứu đơn chuẩn hóa được cả số điện thoại dạng `0…` và `+84…`. Tra cứu bằng số không khớp bị từ chối.
- Mã giảm giá không thể được dùng lại với cùng số điện thoại sau khi số đã được chuẩn hóa.
- Số điện thoại sai định dạng bị từ chối trước khi tạo đơn hoặc giữ tồn kho.
- Khách áp dụng và gỡ mã giảm giá qua HTTP với phiên CSRF khách hợp lệ.
- Callback VNPay được mô phỏng cục bộ bằng chữ ký QA. Callback thành công ghi nhận thanh toán và chốt tồn kho đã giữ chỗ. Callback thất bại giải phóng tồn kho. Phát lại mỗi callback không lặp lại thay đổi tồn kho.
- Bộ kiểm thử tự động xác nhận giỏ hàng được cô lập theo token, cập nhật số lượng, kiểm tra CSRF, tạo COD và quy tắc tái sử dụng mã giảm giá.

## Bằng chứng trang quản trị và kiểm thử hồi quy

- Chỉnh coupon từ giá trị giảm 100 lên 110. Đọc lại CSDL cho thấy `used_count` vẫn là 1.
- Trên trang admin, mã demo `XANHMOI10` giảm giá sản phẩm từ 289.000 ₫ còn 260.100 ₫. Áp dụng mã thành công và không đặt đơn demo thật.
- Migration dữ liệu demo giữ lại 3 đơn và 10 sản phẩm.
- `tests/run_all.php` trên CSDL QA hoàn tất 15/15 suite với 591/591 lượt kiểm tra đạt. PHP lint đạt 147 tệp và kiểm tra JavaScript đạt 24 tệp. Composer audit không báo vấn đề với Guzzle 7.19.1.
- Tám trang admin trả HTTP 200 và được kiểm tra trong Chrome ở 1440×900 và 390×900. Heading dùng Roboto. Không phát hiện tràn ngang.
- Axe không báo vi phạm trong các ruleset `wcag2a`, `wcag2aa`, `wcag21aa` và `wcag22aa` trên các trang đã kiểm tra. Đây là kết quả cho các trang và kích thước đã thử, không phải chứng nhận WCAG đầy đủ.

## Cách kiểm tra lại

Khởi chạy server QA trên port 18080 và trỏ cấu hình CLI vào CSDL QA. Sau đó chạy lệnh sau.

```powershell
$env:DB_NAME='muabandocu_guest_qa'
$env:DB_PORT='13307'
$env:APP_SKIP_DOTENV='1'
& D:/wamp64/bin/php/php8.3.14/php.exe -n -c .agents/remediation/.runtime/php-qa.ini tests/run_all.php
```

Để kiểm tra thủ công, mở trang đặt hàng trong Chrome trên máy tính và điện thoại rồi đặt đơn COD. Đọc lại thông tin nhận hàng trong CSDL, tra cứu bằng cả hai dạng số điện thoại và thử một số không khớp. Trong trang admin, chỉnh mã giảm giá đã có lượt dùng rồi xác nhận bộ đếm sử dụng không đổi.

## Giới hạn

Không gửi giao dịch VNPay thật hoặc OTP thật. Không thực hiện kiểm tra thủ công bằng trình đọc màn hình. Kết quả axe không phải tuyên bố tuân thủ WCAG toàn diện. Kích thước Chrome đã thử là máy tính và điện thoại trong phiên QA. Kết quả không đại diện cho mọi trình duyệt hoặc thiết bị.

