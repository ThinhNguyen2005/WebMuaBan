# Nghiệm thu bảng điều khiển quản trị

## Phạm vi hiện tại

Giao diện quản trị có bảy mục điều hướng: Tổng quan, Doanh thu, Sản phẩm, Tồn kho, Đơn hàng, Mã giảm giá và Lịch sử quản trị. Đăng nhập quản trị vẫn được giữ. Mục quản lý người dùng đã được gỡ khỏi giao diện quản trị. Các ghi chú và số liệu cũ bên dưới được giữ làm lịch sử nghiệm thu, không mô tả trạng thái menu hiện tại.

Đã kiểm tra thủ công trên Chrome tại `http://127.0.0.1:18080/`, desktop 1280, 1366 và 1920 px. Những lượt kiểm tra này tập trung vào bố cục desktop, thao tác quản trị, dashboard và dữ liệu sau khi lưu. Bộ kiểm thử Full trên LocalQA đã chạy thành công cả 15 nhóm, gồm kiểm tra đơn COD của khách vãng lai trên Tổng quan. Kết quả này không đại diện cho mọi thiết bị, trình duyệt hay biến thể dữ liệu.

## Bằng chứng QA mới nhất

Các bản ghi trong phần này là dữ liệu QA được tạo hoặc thay đổi để kiểm tra luồng. Chúng không phải dữ liệu giao dịch thật và không có tuyên bố rằng mọi dữ liệu thủ công cũ đã được xóa.

- Tạo sản phẩm QA mã `348` với ảnh JPG, thay ảnh và cập nhật giá từ `215.000` lên `236.000 ₫`; lưu tồn kho `12` và đọc lại giá trị đã lưu.
- Tạo đơn COD khách vãng lai `#183`, mã `ORD-20261222135130-166C2BE1BB`. Kiểm tra chuyển trạng thái `pending` → `confirmed` → `shipping` → `delivered`, sau đó ghi nhận `paid`. SQL xác nhận tồn kho giảm từ `12` còn `11` và tổng doanh thu tăng từ `14.299.000` lên `14.535.000 ₫`.
- Đơn khách vãng lai xuất hiện trong danh sách đơn gần đây của dashboard với tên người nhận và liên kết mở danh sách đơn theo mã. Đã kiểm tra đích liên kết trên Chrome.
- Tạo coupon QA, sửa mức giảm từ `15%` lên `18%`, bật/tắt trạng thái và xác nhận kết quả sau khi lưu.
- Lọc lịch sử quản trị theo sản phẩm `348` và xác nhận các sự kiện tương ứng.

Luồng COD được kiểm tra trong cơ sở dữ liệu QA. Không gọi cổng thanh toán hay ngân hàng thật. Mọi tổng tiền và tồn kho nêu trên là bằng chứng của môi trường QA, không phải báo cáo doanh thu production.

## Trạng thái và giới hạn

- Dashboard hiển thị các đơn gần đây, gồm đơn khách chưa có tài khoản; trường tên khách dùng tên người nhận khi đơn không liên kết tài khoản.
- Mục quản lý người dùng đã gỡ khỏi điều hướng hiện tại; đăng nhập admin vẫn hoạt động.
- Các thao tác tạo sản phẩm, đơn COD và coupon nêu trên là fixture QA. Tài liệu không khẳng định toàn bộ dữ liệu thủ công hoặc lịch sử QA khác đã bị xóa.
- Các mục và số liệu trong phần lịch sử bên dưới phản ánh lần nghiệm thu trước. Không dùng chúng thay cho trạng thái menu hoặc kết quả QA hiện tại.
- Chưa chạy load test trong lượt nghiệm thu này.

## Ghi nhận lịch sử từ lần nghiệm thu trước

Các số liệu dưới đây được giữ để tra cứu lịch sử và có thể thuộc fixture, thời điểm hoặc cấu hình khác. Chúng không mô tả bộ dữ liệu của lần QA mới nhất.

- Lần trước đã ghi nhận một sản phẩm QA giá `349.000`, sau đó sửa thành `369.000`, tồn kho từ `4` thành `7`; đơn COD `369.000` được theo dõi qua các trạng thái và SQL ghi doanh thu từ `14.799.000` thành `15.168.000`.
- Một lần đối chiếu biểu đồ trước ghi doanh thu demo `667.000` cho ngày `16/12/2026`. Đây là số liệu lịch sử, không phải giá sản phẩm hoặc tổng doanh thu hiện tại.
- Bản tài liệu cũ mô tả 12 mục điều hướng, gồm Quản lý tài khoản, Thông báo quản trị, Thống kê hành vi và Lịch sử người dùng. Mô tả đó đã lỗi thời; các mục không nằm trong bảy mục hiện tại. Dữ liệu lịch sử trong CSDL không được xem là đã xóa chỉ vì trang tương ứng không còn trong menu.
- Kết quả kiểm thử Full trên LocalQA nêu ở phần phạm vi hiện tại là kết quả mới nhất. Các con số test chi tiết trong tài liệu cũ, nếu còn ở bản lưu trước, thuộc lần chạy lịch sử đó.

## Nguyên tắc kiểm tra

- Đối chiếu phản hồi giao diện với dữ liệu đã lưu trong CSDL QA.
- Giữ trạng thái niêm yết độc lập với tồn kho; thay đổi số lượng không tự duyệt hoặc mở lại sản phẩm.
- Phân biệt đơn đã giao với tiền đã thu. COD chỉ được tính vào doanh thu sau bước xác nhận thanh toán.
- Dùng dữ liệu có dấu nhận dạng QA và không gửi thanh toán tới gateway thật.
- Khi xác nhận đơn khách vãng lai, kiểm tra cả danh sách dashboard và liên kết tới kết quả đơn hàng.
