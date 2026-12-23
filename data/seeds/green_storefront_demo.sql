-- Explicit local demo reset. Review and run manually; never Docker init or app migration.
DELIMITER $$
DROP PROCEDURE IF EXISTS install_green_store_demo$$
CREATE PROCEDURE install_green_store_demo()
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN SET FOREIGN_KEY_CHECKS=1; ROLLBACK; RESIGNAL; END;
  IF DATABASE() <> 'muabandocu_staging' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Wrong database; demo seed refused';
  END IF;
  START TRANSACTION;

  SET FOREIGN_KEY_CHECKS=0;
  DELETE FROM cart_items;
  DELETE FROM carts;
  DELETE FROM order_items;
  DELETE FROM orders;
  DELETE FROM review_products;
  DELETE FROM product_images;
  DELETE FROM product_status_logs;
  DELETE FROM admin_action_logs;
  DELETE FROM notifications;
  DELETE FROM notification_reads;
  DELETE FROM notification_queue;
  DELETE FROM messages;
  DELETE FROM box_chat;
  DELETE FROM user_logs;
  DELETE FROM remember_tokens;
  DELETE FROM password_resets;
  DELETE FROM system_notifications;
  DELETE FROM admin_banner_images;
  DELETE FROM coupons;
  DELETE FROM products;
  DELETE FROM users;
  DELETE FROM admin_theme_events;
  DELETE FROM rate_limits;
  DELETE FROM categories;
  DELETE FROM editorial_articles;
  DELETE FROM newsletter_subscribers;
  SET FOREIGN_KEY_CHECKS=1;

  -- Keep the existing locally documented admin credential hash unchanged.
  INSERT INTO users (id,username,email,password,full_name,phone,address,role,status,created_at,updated_at)
  VALUES (9001,'webmuaban_demo_admin','admin@webmuaban.local','$2y$10$ZdeBUlRB2Qhabyvv4xfK4OeXTs1bmrPy92ZFwMTM5r9hiXmeLv86C','WebMuaBan Demo Admin','0900000901','TP. Hồ Chí Minh','admin','active',NOW(),NOW());

  INSERT INTO categories (id,name,slug,description,status,created_at) VALUES
  (101,'Nhà bếp & bàn ăn','nha-bep-ban-an','Đồ dùng bếp và bàn ăn chọn lọc cho sinh hoạt hằng ngày.','active',NOW()),
  (102,'Lưu trữ & sắp xếp','luu-tru-sap-xep','Giỏ và vật dụng giúp không gian gọn gàng hơn.','active',NOW()),
  (103,'Chăm sóc cây xanh','cham-soc-cay-xanh','Chậu và phụ kiện cho góc cây trong nhà.','active',NOW()),
  (104,'Đồ dùng mang theo','do-dung-mang-theo','Túi và bình dùng được nhiều lần khi ra ngoài.','active',NOW());

  INSERT INTO products (id,user_id,category_id,title,slug,description,price,condition_status,status,location,views,featured,stock_quantity,created_at,updated_at) VALUES
  (101,9001,102,'Giỏ mây Bờ Tre','gio-may-bo-tre','Giỏ mây đan tay với quai bản rộng; hợp cất khăn, đồ chơi hoặc vật dụng nhỏ.',289000,'new','active','TP. Hồ Chí Minh',126,1,18,NOW(),NOW()),
  (102,9001,104,'Bình thép Suối Nguồn','binh-thep-suoi-nguon','Bình thép không gỉ 500 ml, nắp kín và dáng gọn để mang theo mỗi ngày.',349000,'new','active','TP. Hồ Chí Minh',98,1,24,NOW(),NOW()),
  (103,9001,101,'Khăn bếp Sương Mai','khan-bep-suong-mai','Bộ hai khăn cotton dệt thoáng, thấm hút tốt với tông màu tự nhiên.',159000,'new','active','TP. Hồ Chí Minh',77,0,32,NOW(),NOW()),
  (104,9001,101,'Bộ bát gốm Đất Nâu','bo-bat-gom-dat-nau','Bộ bát gốm men mộc cho bữa cơm hằng ngày; rửa nhẹ bằng miếng mềm.',429000,'new','active','TP. Hồ Chí Minh',143,1,16,NOW(),NOW()),
  (105,9001,101,'Thớt tre Rừng Nhỏ','thot-tre-rung-nho','Thớt tre nhẹ, bề mặt phẳng; rửa nhanh và lau khô sau khi sử dụng.',239000,'new','active','TP. Hồ Chí Minh',61,0,20,NOW(),NOW()),
  (106,9001,103,'Chậu gốm Rêu Non','chau-gom-reu-non','Chậu gốm men xanh rêu có lỗ thoát nước, vừa vặn với cây để bàn.',319000,'new','active','TP. Hồ Chí Minh',114,1,2,NOW(),NOW()),
  (107,9001,103,'Đèn vải Nắng Qua Hiên','den-vai-nang-qua-hien','Đèn bàn chụp vải cho ánh sáng dịu; dùng bóng E27, không kèm bóng.',690000,'new','active','TP. Hồ Chí Minh',88,0,9,NOW(),NOW()),
  (108,9001,104,'Túi canvas Lá Bàng','tui-canvas-la-bang','Túi canvas quai dài, gấp gọn khi không dùng; giặt nhẹ và phơi nơi thoáng.',189000,'new','active','TP. Hồ Chí Minh',205,1,30,NOW(),NOW()),
  (109,9001,101,'Cốc gốm Bãi Cát','coc-gom-bai-cat','Cốc gốm men cát dung tích 300 ml, dáng cầm thoải mái; sắc men mỗi chiếc khác nhau.',219000,'new','active','TP. Hồ Chí Minh',69,0,14,NOW(),NOW()),
  (110,9001,101,'Khăn linen Bãi Bồi','khan-linen-bai-boi','Khăn ăn linen tông đất, mềm nhẹ và dễ phối cùng đồ gốm.',199000,'new','sold','TP. Hồ Chí Minh',53,0,0,NOW(),NOW());

  -- Each image path exists locally and maps to the matching catalog item.
  INSERT INTO product_images (product_id,image_path,is_primary,sort_order,created_at) VALUES
  (101,'assets/images/green-home/products/basket.jpg',1,0,NOW()),
  (102,'assets/images/green-home/products/bottle.jpg',1,0,NOW()),
  (103,'assets/images/green-home/products/towel.jpg',1,0,NOW()),
  (104,'assets/images/green-home/products/glass-set.jpg',1,0,NOW()),
  (105,'assets/images/green-home/products/cutting-board.jpg',1,0,NOW()),
  (106,'assets/images/green-home/products/planter.jpg',1,0,NOW()),
  (107,'assets/images/green-home/products/table-lamp.jpg',1,0,NOW()),
  (108,'assets/images/green-home/products/canvas-bag.jpg',1,0,NOW()),
  (109,'assets/images/green-home/products/ceramic-mug.jpg',1,0,NOW()),
  (110,'assets/images/green-home/products/linen.jpg',1,0,NOW());

  INSERT INTO coupons (code,discount_type,discount_value,max_discount_amount,min_order_value,start_date,end_date,usage_limit,used_count,status) VALUES
  ('MOCNHA12','percent',12.00,50000.00,250000.00,NOW(),DATE_ADD(NOW(),INTERVAL 90 DAY),500,0,1),
  ('GOCXANH15','percent',15.00,75000.00,350000.00,NOW(),DATE_ADD(NOW(),INTERVAL 45 DAY),300,0,1);

  -- Synthetic guest COD orders provide paid and pending states for dashboard QA.
  INSERT INTO orders (id,order_number,buyer_id,recipient_name,recipient_phone,recipient_phone_normalized,subtotal_amount,coupon_id,coupon_consumed,coupon_code,discount_amount,shipping_address,shipping_phone,total_amount,status,payment_method,payment_status,inventory_state,notes,created_at,updated_at) VALUES
  (9101,'WMB-DEMO-PAID-9101',NULL,'Minh Anh','0900000911','0900000911',667000,NULL,0,NULL,0,'12 Nguyễn Huệ, Quận 1, TP. Hồ Chí Minh','0900000911',667000,'success','cod','paid','committed','Đơn COD mẫu đã giao thành công.',DATE_SUB(NOW(),INTERVAL 5 DAY),DATE_SUB(NOW(),INTERVAL 4 DAY)),
  (9102,'WMB-DEMO-PAID-9102',NULL,'Quốc Bảo','0900000912','0900000912',618000,NULL,0,NULL,0,'25 Lê Lợi, Quận 1, TP. Hồ Chí Minh','0900000912',618000,'success','cod','paid','committed','Đơn COD mẫu đã hoàn tất.',DATE_SUB(NOW(),INTERVAL 3 DAY),DATE_SUB(NOW(),INTERVAL 2 DAY)),
  (9103,'WMB-DEMO-PENDING-9103',NULL,'Thu Hà','0900000913','0900000913',429000,NULL,0,NULL,0,'8 Phan Xích Long, Phú Nhuận, TP. Hồ Chí Minh','0900000913',429000,'pending','cod','pending','reserved','Đơn COD mẫu chờ xác nhận.',DATE_SUB(NOW(),INTERVAL 1 DAY),DATE_SUB(NOW(),INTERVAL 1 DAY)),
  (9104,'WMB-DEMO-PENDING-9104',NULL,'Gia Hân','0900000914','0900000914',538000,NULL,0,NULL,0,'41 Nguyễn Văn Cừ, Ninh Kiều, Cần Thơ','0900000914',538000,'pending','cod','pending','reserved','Đơn COD mẫu mới tiếp nhận.',NOW(),NOW());
  INSERT INTO order_items (order_id,product_id,product_title,product_price,quantity,subtotal,created_at) VALUES
  (9101,101,'Giỏ mây Bờ Tre',289000,1,289000,DATE_SUB(NOW(),INTERVAL 5 DAY)),
  (9101,103,'Khăn bếp Sương Mai',159000,1,159000,DATE_SUB(NOW(),INTERVAL 5 DAY)),
  (9101,109,'Cốc gốm Bãi Cát',219000,1,219000,DATE_SUB(NOW(),INTERVAL 5 DAY)),
  (9102,104,'Bộ bát gốm Đất Nâu',429000,1,429000,DATE_SUB(NOW(),INTERVAL 3 DAY)),
  (9102,108,'Túi canvas Lá Bàng',189000,1,189000,DATE_SUB(NOW(),INTERVAL 3 DAY)),
  (9103,104,'Bộ bát gốm Đất Nâu',429000,1,429000,DATE_SUB(NOW(),INTERVAL 1 DAY)),
  (9104,106,'Chậu gốm Rêu Non',319000,1,319000,NOW()),
  (9104,109,'Cốc gốm Bãi Cát',219000,1,219000,NOW());

  INSERT INTO editorial_articles (title,slug,excerpt,body,image_path,status,published_at) VALUES
  ('Mây tre trong nếp nhà','may-tre-trong-nep-nha','Chọn giỏ theo món cần cất, quai xách và khoảng trống sẵn có.','Giỏ đan có thể gom khăn, đồ chơi hoặc những vật nhỏ hay thất lạc. Trước khi chọn, hãy đo chỗ đặt và thử xem quai có vừa tay khi giỏ đầy. Dùng khăn khô phủi bụi, giữ giỏ ở nơi thoáng và tránh để vật nặng làm biến dạng thành giỏ.','assets/images/green-home/products/basket.jpg','published',NOW()),
  ('Chăm đồ gốm men mộc','cham-do-gom-men-moc','Cách rửa nhẹ và cất gọn giúp bộ bát tiếp tục đồng hành qua nhiều bữa ăn.','Rửa đồ gốm bằng miếng mềm, tránh va mạnh vào bồn và để khô trước khi xếp chồng. Men thủ công có thể có sắc độ riêng; đó là đặc điểm nhìn thấy của từng món. Khi cất, đặt lớp lót mỏng giữa các chiếc bát nếu ngăn tủ thường rung hoặc chật.','assets/images/green-home/products/glass-set.jpg','published',NOW()),
  ('Tạo góc cây bên hiên','tao-goc-cay-ben-hien','Chọn chậu theo kích thước cây và ánh sáng thực tế trong nhà.','Đặt cây ở vị trí có ánh sáng phù hợp với giống cây và thuận tiện theo dõi đất. Chậu có lỗ thoát nước giúp hạn chế đọng nước; kê khay bên dưới để giữ mặt bàn sạch. Tưới vừa đủ theo nhu cầu của cây thay vì theo một lịch cố định cho mọi loại.','assets/images/green-home/products/planter.jpg','published',NOW());

  COMMIT;
END$$
CALL install_green_store_demo()$$
DROP PROCEDURE install_green_store_demo$$
DELIMITER ;
