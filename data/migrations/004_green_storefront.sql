SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS editorial_articles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(220) NOT NULL,
  slug VARCHAR(240) NOT NULL,
  excerpt VARCHAR(600) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  image_path VARCHAR(255) NOT NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'published',
  published_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_editorial_articles_slug (slug),
  KEY idx_editorial_articles_published (status,published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO editorial_articles (title,slug,excerpt,body,image_path,status,published_at) VALUES
('Một chiếc xe đạp cũ, thêm nhiều vòng đời mới','xe-dap-cu-them-vong-doi','Chọn xe đã qua sử dụng là cách di chuyển nhẹ nhàng và giữ lại giá trị của những món đồ được làm để bền lâu.','Một chiếc xe đạp tốt có thể đưa ta qua nhiều quãng đường và nhiều chủ nhân. Trước khi chọn, hãy nghĩ về đường đi hằng ngày, quãng đường và việc bạn có cần chở đồ hay không. Nhu cầu rõ ràng giúp tránh mua một chiếc xe có tính năng không dùng tới.\n\nKiểm tra khung dưới ánh sáng tự nhiên, đặc biệt ở các mối hàn. Bánh xe nên quay thẳng, phanh ăn đều và xích không trượt khi đạp. Yên, lốp và tay nắm thường dễ thay; khung cùng bộ truyền động cần được xem kỹ hơn. Hỏi người bán về những lần bảo dưỡng trước đó và thử xe nếu có thể.\n\nSau khi chọn được xe, một lần bảo dưỡng cơ bản giúp bạn yên tâm: vệ sinh, tra dầu xích, căn phanh và bơm lốp đúng áp suất. Dùng tiếp một chiếc xe còn tốt giảm nhu cầu tạo ra món đồ mới, đồng thời biến một món đồ cất kho thành phương tiện hữu ích mỗi ngày.','assets/images/green-home/hero.webp','published',NOW()),
('Sắp xếp tủ đồ để mặc lâu hơn','sap-xep-tu-do-dung-lau-hon','Một tủ đồ dễ dùng giúp ta biết mình đã có gì, sửa món cần sửa và mua ít món không cần thiết hơn.','Hãy lấy từng nhóm đồ ra và tự hỏi: món này có vừa vặn, có hợp cuộc sống hiện tại và mình có muốn chăm sóc nó thêm không? Không cần quyết định thật nhanh. Thử mặc lại những món còn phân vân để cảm nhận xem chúng có thực sự thoải mái.\n\nĐồ thường mặc nên đặt ở nơi dễ nhìn. Áo có thể xếp đứng theo nhóm màu; khăn và phụ kiện để trong một ngăn riêng. Món bị bung chỉ, thiếu nút hay cần giặt đúng cách hãy đưa vào giỏ sửa chữa nhỏ, ghi lại việc cần làm rồi xử lý từng món.\n\nVới món không còn dùng, hãy chọn một lối đi tiếp: tặng người thân, trao đổi hoặc đăng bán kèm kích thước và tình trạng rõ ràng. Khi mua đồ đã qua sử dụng, xem chất liệu, đường may và cách chăm sóc. Một tủ đồ ít hơn nhưng được dùng thường xuyên thường dễ chịu hơn một tủ đầy mà khó lựa chọn.','assets/images/green-home/wardrobe.webp','published',NOW()),
('Mua đồ gia dụng cũ có chủ đích','mua-do-gia-dung-cu-co-trach-nhiem','Vài bước kiểm tra giúp chiếc máy ảnh, bộ bát đĩa hay món đồ nhỏ tiếp tục đồng hành lâu dài.','Trước khi tìm kiếm, hãy ghi lại điều bạn cần làm thay vì chỉ tên món đồ. Nếu muốn chụp ảnh gia đình, một máy ảnh cũ có thể đáp ứng tốt khi pin, màn trập, ống kính và khe thẻ hoạt động. Nếu cần thêm bát đĩa, kích thước và khả năng xếp gọn có thể quan trọng hơn việc mua đủ một bộ mới.\n\nHỏi người bán về lịch sử sử dụng, phụ kiện đi kèm và điểm chưa hoàn hảo. Với thiết bị, thử các chức năng chính và kiểm tra cổng kết nối. Với đồ gốm, xem kỹ vết nứt, miệng mẻ và lớp men. Ảnh rõ cùng mô tả trung thực giúp hai bên hiểu đúng món hàng.\n\nƯu tiên món có thể sửa, thay linh kiện hoặc vệ sinh dễ dàng. Sau khi nhận, lau chùi theo hướng dẫn vật liệu và cất giữ đúng cách. Mua có chủ đích, dùng lâu và chuyển tiếp khi không còn cần là một vòng tuần hoàn thiết thực bắt đầu từ lựa chọn hằng ngày.','assets/images/green-home/story.webp','published',NOW())
ON DUPLICATE KEY UPDATE id=id;
