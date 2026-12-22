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
DELETE FROM cart_items; DELETE FROM carts; DELETE FROM order_items; DELETE FROM orders;
DELETE FROM review_products; DELETE FROM product_images; DELETE FROM product_status_logs;
DELETE FROM admin_action_logs; DELETE FROM notifications; DELETE FROM notification_reads;
DELETE FROM notification_queue; DELETE FROM messages; DELETE FROM box_chat; DELETE FROM user_logs;
DELETE FROM remember_tokens; DELETE FROM password_resets; DELETE FROM system_notifications;
DELETE FROM admin_banner_images; DELETE FROM coupons; DELETE FROM products; DELETE FROM users;
DELETE FROM admin_theme_events; DELETE FROM rate_limits; DELETE FROM categories;
DELETE FROM editorial_articles;
  SET FOREIGN_KEY_CHECKS=1;

INSERT INTO users (id,username,email,password,full_name,phone,address,role,status,created_at,updated_at)
VALUES (9001,'webmuaban_demo_admin','admin@webmuaban.local','$2y$10$ZdeBUlRB2Qhabyvv4xfK4OeXTs1bmrPy92ZFwMTM5r9hiXmeLv86C','WebMuaBan Demo Admin','0900000901','TP. Hồ Chí Minh','admin','active',NOW(),NOW()),
       (9002,'webmuaban_demo','customer@webmuaban.local','$2y$10$ZdeBUlRB2Qhabyvv4xfK4OeXTs1bmrPy92ZFwMTM5r9hiXmeLv86C','WebMuaBan Demo Customer','0900000902','TP. Hồ Chí Minh','user','active',NOW(),NOW());

INSERT INTO categories (id,name,slug,description,status,created_at) VALUES
(101,'Nhà bếp bền vững','nha-bep-ben-vung','Đồ dùng bếp có thể tái sử dụng và chăm sóc lâu dài.','active',NOW()),
(102,'Lưu trữ & sắp xếp','luu-tru-sap-xep','Giải pháp gọn gàng từ vật liệu tự nhiên.','active',NOW()),
(103,'Chăm sóc cây xanh','cham-soc-cay-xanh','Chậu và phụ kiện cho góc xanh trong nhà.','active',NOW()),
(104,'Đồ dùng hằng ngày','do-dung-hang-ngay','Vật dụng chọn lọc cho nhịp sống giản dị.','active',NOW());

INSERT INTO products (id,user_id,category_id,title,slug,description,price,condition_status,status,location,views,featured,stock_quantity,created_at,updated_at) VALUES
(101,9001,102,'Giỏ mây đan An Nhiên','gio-may-dan-an-nhien','Giỏ đan thủ công, quai chắc tay; dùng đựng khăn, đồ chơi hoặc vật dụng nhỏ trong nhà.',289000,'new','active','TP. Hồ Chí Minh',126,1,18,NOW(),NOW()),
(102,9001,104,'Bình giữ nhiệt thép Mộc','binh-giu-nhiet-thep-moc','Bình thép không gỉ dung tích 500 ml, nắp kín và dễ mang theo mỗi ngày.',349000,'new','active','TP. Hồ Chí Minh',98,1,24,NOW(),NOW()),
(103,9001,101,'Khăn bếp cotton dệt mộc','khan-bep-cotton-det-moc','Khăn cotton dệt thoáng, thấm hút tốt; bộ 2 chiếc màu tự nhiên.',159000,'new','active','TP. Hồ Chí Minh',77,0,32,NOW(),NOW()),
(104,9001,101,'Bộ bát gốm Bếp Xanh','bo-bat-gom-bep-xanh','Bộ bát gốm men mộc cho bữa ăn hằng ngày; rửa nhẹ bằng miếng mềm.',429000,'new','active','TP. Hồ Chí Minh',143,1,16,NOW(),NOW()),
(105,9001,101,'Thớt và dụng cụ bếp Lành','thot-va-dung-cu-bep-lanh','Bộ thớt và dụng cụ bếp bằng gỗ; rửa nhanh, lau khô sau khi dùng.',239000,'new','active','TP. Hồ Chí Minh',61,0,20,NOW(),NOW()),
(106,9001,103,'Chậu gốm men rêu','chau-gom-men-reu','Chậu gốm nhỏ men xanh rêu, có lỗ thoát nước; hợp cây để bàn.',319000,'new','active','TP. Hồ Chí Minh',114,1,12,NOW(),NOW()),
(107,9001,103,'Đèn bàn Nắng Sớm','den-ban-nang-som','Đèn bàn chụp vải tạo ánh sáng dịu; dùng bóng đui E27 (không kèm bóng).',690000,'new','active','TP. Hồ Chí Minh',88,0,9,NOW(),NOW()),
(108,9001,104,'Túi đi chợ canvas Mỗi Ngày','tui-di-cho-canvas-moi-ngay','Túi vải canvas quai dài, gấp gọn khi không dùng; giặt nhẹ và phơi nơi thoáng.',189000,'new','active','TP. Hồ Chí Minh',205,1,30,NOW(),NOW()),
(109,9001,101,'Cốc gốm men cát','coc-gom-men-cat','Cốc gốm men cát dung tích 300 ml, dáng cầm thoải mái; mỗi chiếc có sắc men riêng.',219000,'new','active','TP. Hồ Chí Minh',69,0,14,NOW(),NOW()),
(110,9001,102,'Khăn ăn linen mộc','khan-an-linen-moc','Khăn ăn linen màu tự nhiên, gấp gọn và dễ phối cùng đồ gốm.',199000,'new','active','TP. Hồ Chí Minh',53,0,22,NOW(),NOW());

-- Unsplash free photos, each mapped to the product named in the source record.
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

INSERT INTO coupons (code,discount_type,discount_value,max_discount_amount,min_order_value,start_date,end_date,usage_limit,used_count,status)
VALUES ('XANHMOI10','percent',10.00,50000.00,200000.00,NOW(),DATE_ADD(NOW(),INTERVAL 90 DAY),500,0,1);

INSERT INTO orders (id,order_number,buyer_id,subtotal_amount,coupon_id,coupon_consumed,coupon_code,discount_amount,shipping_address,shipping_phone,total_amount,status,payment_method,payment_status,inventory_state,notes,created_at,updated_at) VALUES
(9101,'WMB-DEMO-PAID-9101',9002,667000,NULL,0,NULL,0,'12 Nguyễn Huệ, Quận 1, TP. Hồ Chí Minh','0900000902',667000,'success','cod','paid','committed','Đơn mẫu đã giao thành công.',DATE_SUB(NOW(),INTERVAL 5 DAY),DATE_SUB(NOW(),INTERVAL 4 DAY)),
(9102,'WMB-DEMO-PENDING-9102',9002,618000,NULL,0,NULL,0,'12 Nguyễn Huệ, Quận 1, TP. Hồ Chí Minh','0900000902',618000,'pending','cod','pending','reserved','Đơn mẫu chờ xác nhận.',DATE_SUB(NOW(),INTERVAL 1 DAY),DATE_SUB(NOW(),INTERVAL 1 DAY)),
(9103,'WMB-DEMO-CANCEL-9103',9002,239000,NULL,0,NULL,0,'12 Nguyễn Huệ, Quận 1, TP. Hồ Chí Minh','0900000902',239000,'cancelled','cod','pending','released','Đơn mẫu đã hủy; không tính vào doanh thu.',DATE_SUB(NOW(),INTERVAL 2 DAY),DATE_SUB(NOW(),INTERVAL 1 DAY));
INSERT INTO order_items (order_id,product_id,product_title,product_price,quantity,subtotal,created_at) VALUES
(9101,101,'Giỏ mây đan An Nhiên',289000,1,289000,DATE_SUB(NOW(),INTERVAL 5 DAY)),(9101,103,'Khăn bếp cotton dệt mộc',159000,1,159000,DATE_SUB(NOW(),INTERVAL 5 DAY)),(9101,109,'Cốc gốm men cát',219000,1,219000,DATE_SUB(NOW(),INTERVAL 5 DAY)),
(9102,104,'Bộ bát gốm Bếp Xanh',429000,1,429000,DATE_SUB(NOW(),INTERVAL 1 DAY)),(9102,108,'Túi đi chợ canvas Mỗi Ngày',189000,1,189000,DATE_SUB(NOW(),INTERVAL 1 DAY)),
(9103,105,'Thớt và dụng cụ bếp Lành',239000,1,239000,DATE_SUB(NOW(),INTERVAL 2 DAY));

INSERT INTO editorial_articles (title,slug,excerpt,body,image_path,status,published_at) VALUES
('Chọn vật dụng bếp dùng lâu','chon-vat-dung-bep-dung-lau','Một vài tiêu chí dễ áp dụng khi chọn đồ bếp cho nhịp sống hằng ngày.','Ưu tiên món dễ vệ sinh, vừa với thói quen nấu nướng và có thể thay thế từng phần khi cần. Chất liệu phù hợp cùng cách bảo quản đơn giản giúp món đồ ở lại lâu hơn.','assets/images/green-home/story.webp','published',NOW()),
('Tạo một góc xanh nhỏ trong nhà','tao-goc-xanh-nho-trong-nha','Bắt đầu từ một chậu cây hợp ánh sáng và góc đặt.','Quan sát ánh sáng trong ngày, chọn cây phù hợp và đặt chậu ở nơi dễ chăm sóc. Tưới vừa đủ theo đặc tính của cây; một góc nhỏ được chăm đều sẽ làm căn phòng dịu lại.','assets/images/green-home/story.webp','published',NOW());

  COMMIT;
END$$
CALL install_green_store_demo()$$
DROP PROCEDURE install_green_store_demo$$
DELIMITER ;

