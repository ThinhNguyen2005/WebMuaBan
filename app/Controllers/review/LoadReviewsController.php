<?php
require_once '../../../config/config.php';

header('Content-Type: application/json');

// Không cần đăng nhập để xem reviews, chỉ cần đăng nhập để gửi review
// Nếu chưa đăng nhập, vẫn trả về reviews nhưng không cho phép gửi review mới

try {
    $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
    
    if ($product_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid product ID']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT r.*,
               EXISTS (
                   SELECT 1
                   FROM orders o
                   INNER JOIN order_items oi ON oi.order_id = o.id
                   WHERE o.buyer_id = r.user_id
                     AND oi.product_id = r.product_id
                     AND (o.payment_status = 'paid' OR o.status IN ('delivered', 'success'))
                     AND o.status NOT IN ('cancelled', 'failed', 'expired', 'reconciliation_required')
               ) AS is_verified_purchase
        FROM review_products r
        WHERE r.product_id = ?
        ORDER BY r.sent_at ASC
    ");
    $stmt->execute([$product_id]);

    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($reviews);

} catch (PDOException $e) {
    error_log("LoadReviewsController error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error loading reviews']);
}

?>