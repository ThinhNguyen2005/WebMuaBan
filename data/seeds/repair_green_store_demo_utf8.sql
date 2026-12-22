-- Repair only the local demo's catalog/content rows after a PowerShell pipe mangled UTF-8.
-- Import this file as bytes with docker cp, then mysql --default-character-set=utf8mb4.
DELIMITER $$
DROP PROCEDURE IF EXISTS repair_green_demo_utf8$$
CREATE PROCEDURE repair_green_demo_utf8()
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
  IF DATABASE() <> 'muabandocu_staging' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Wrong database; UTF-8 repair refused'; END IF;
  START TRANSACTION;
  UPDATE categories SET
    name=CASE id WHEN 101 THEN 'Nhà bếp bền vững' WHEN 102 THEN 'Lưu trữ & sắp xếp' WHEN 103 THEN 'Chăm sóc cây xanh' WHEN 104 THEN 'Đồ dùng hằng ngày' ELSE name END,
    description=CASE id WHEN 101 THEN 'Đồ dùng bếp có thể tái sử dụng và chăm sóc lâu dài.' WHEN 102 THEN 'Giải pháp gọn gàng từ vật liệu tự nhiên.' WHEN 103 THEN 'Chậu và phụ kiện cho góc xanh trong nhà.' WHEN 104 THEN 'Vật dụng chọn lọc cho nhịp sống giản dị.' ELSE description END
  WHERE id BETWEEN 101 AND 104;
  UPDATE products SET
    title=CASE id WHEN 101 THEN 'Giỏ mây đan An Nhiên' WHEN 102 THEN 'Bình giữ nhiệt thép Mộc' WHEN 103 THEN 'Khăn bếp cotton dệt mộc' WHEN 104 THEN 'Bộ bát gốm Bếp Xanh' WHEN 105 THEN 'Thớt và dụng cụ bếp Lành' WHEN 106 THEN 'Chậu gốm men rêu' WHEN 107 THEN 'Đèn bàn Nắng Sớm' WHEN 108 THEN 'Túi đi chợ canvas Mỗi Ngày' WHEN 109 THEN 'Cốc gốm men cát' WHEN 110 THEN 'Khăn ăn linen mộc' ELSE title END,
    description=CASE id
      WHEN 101 THEN 'Giỏ đan thủ công, quai chắc tay; dùng đựng khăn, đồ chơi hoặc vật dụng nhỏ trong nhà.'
      WHEN 102 THEN 'Bình thép không gỉ dung tích 500 ml, nắp kín và dễ mang theo mỗi ngày.'
      WHEN 103 THEN 'Khăn cotton dệt thoáng, thấm hút tốt; bộ 2 chiếc màu tự nhiên.'
      WHEN 104 THEN 'Bộ bát gốm men mộc cho bữa ăn hằng ngày; rửa nhẹ bằng miếng mềm.'
      WHEN 105 THEN 'Bộ thớt và dụng cụ bếp bằng gỗ; rửa nhanh, lau khô sau khi dùng.'
      WHEN 106 THEN 'Chậu gốm nhỏ men xanh rêu, có lỗ thoát nước; hợp cây để bàn.'
      WHEN 107 THEN 'Đèn bàn chụp vải tạo ánh sáng dịu; dùng bóng đui E27 (không kèm bóng).'
      WHEN 108 THEN 'Túi vải canvas quai dài, gấp gọn khi không dùng; giặt nhẹ và phơi nơi thoáng.'
      WHEN 109 THEN 'Cốc gốm men cát dung tích 300 ml, dáng cầm thoải mái; mỗi chiếc có sắc men riêng.'
      WHEN 110 THEN 'Khăn ăn linen màu tự nhiên, gấp gọn và dễ phối cùng đồ gốm.' ELSE description END,
    location='TP. Hồ Chí Minh'
  WHERE id BETWEEN 101 AND 110 AND user_id=9001;
  UPDATE order_items SET product_title=CASE product_id
    WHEN 101 THEN 'Giỏ mây đan An Nhiên' WHEN 103 THEN 'Khăn bếp cotton dệt mộc' WHEN 104 THEN 'Bộ bát gốm Bếp Xanh'
    WHEN 105 THEN 'Thớt và dụng cụ bếp Lành' WHEN 108 THEN 'Túi đi chợ canvas Mỗi Ngày' WHEN 109 THEN 'Cốc gốm men cát' ELSE product_title END
    WHERE order_id IN (9101,9102,9103);
  UPDATE orders SET notes=CASE id
    WHEN 9101 THEN 'Đơn mẫu đã giao thành công.' WHEN 9102 THEN 'Đơn mẫu chờ xác nhận.'
    WHEN 9103 THEN 'Đơn mẫu đã hủy; không tính vào doanh thu.' ELSE notes END,
    shipping_address='12 Nguyễn Huệ, Quận 1, TP. Hồ Chí Minh'
    WHERE id IN (9101,9102,9103);
  UPDATE editorial_articles SET
    title=CASE id WHEN 7 THEN 'Chọn vật dụng bếp dùng lâu' WHEN 8 THEN 'Tạo một góc xanh nhỏ trong nhà' ELSE title END,
    excerpt=CASE id WHEN 7 THEN 'Một vài tiêu chí dễ áp dụng khi chọn đồ bếp cho nhịp sống hằng ngày.' WHEN 8 THEN 'Bắt đầu từ một chậu cây hợp ánh sáng và góc đặt.' ELSE excerpt END,
    body=CASE id WHEN 7 THEN 'Ưu tiên món dễ vệ sinh, vừa với thói quen nấu nướng và có thể thay thế từng phần khi cần. Chất liệu phù hợp cùng cách bảo quản đơn giản giúp món đồ ở lại lâu hơn.' WHEN 8 THEN 'Quan sát ánh sáng trong ngày, chọn cây phù hợp và đặt chậu ở nơi dễ chăm sóc. Tưới vừa đủ theo đặc tính của cây; một góc nhỏ được chăm đều sẽ làm căn phòng dịu lại.' ELSE body END
    WHERE id IN (7,8);
  COMMIT;
END$$
CALL repair_green_demo_utf8()$$
DROP PROCEDURE repair_green_demo_utf8$$
DELIMITER ;
