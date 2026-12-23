<?php
require_once __DIR__ . '/../auth_helper.php';

final class AdminOrderController
{
    public static function updateStatus(PDO $pdo): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Use POST.']);
            return;
        }

        $id = (int) ($_POST['order_id'] ?? 0);
        $next = (string) ($_POST['status'] ?? '');
        $allowed = ['confirmed', 'shipping', 'delivered', 'mark_cod_paid', 'cancelled'];
        if ($id <= 0 || !in_array($next, $allowed, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Trạng thái đơn hàng không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT status, payment_status, payment_method, inventory_state, coupon_id, coupon_consumed FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy đơn hàng.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            if ($next === 'cancelled') {
                $reason = trim((string) ($_POST['reason'] ?? ''));
                if ($reason === '' || mb_strlen($reason) > 500) {
                    $pdo->rollBack(); http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Vui lòng nhập lý do hủy đơn.'], JSON_UNESCAPED_UNICODE); return;
                }
                if (!in_array((string) $order['status'], ['pending', 'confirmed'], true)
                    || (string) $order['payment_method'] !== 'cod'
                    || (string) $order['payment_status'] !== 'pending'
                    || (string) $order['inventory_state'] !== 'reserved') {
                    $pdo->rollBack(); http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Chỉ đơn COD chưa thanh toán ở trạng thái chờ hoặc đã xác nhận mới được hủy.'], JSON_UNESCAPED_UNICODE); return;
                }
                $items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? FOR UPDATE');
                $items->execute([$id]); $rows = $items->fetchAll(PDO::FETCH_ASSOC);
                if (!$rows) { $pdo->rollBack(); http_response_code(409); echo json_encode(['success' => false, 'message' => 'Đơn hàng không có sản phẩm.'], JSON_UNESCAPED_UNICODE); return; }
                $restock = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ?, status = CASE WHEN status = 'sold' THEN 'active' ELSE status END WHERE id = ?");
                foreach ($rows as $item) {
                    $restock->execute([(int) $item['quantity'], (int) $item['product_id']]);
                    if ($restock->rowCount() !== 1) throw new RuntimeException('Order references a missing product.');
                }
                if (!empty($order['coupon_id']) && (int) ($order['coupon_consumed'] ?? 0) === 1) {
                    $coupon = $pdo->prepare('UPDATE coupons SET used_count = GREATEST(0, used_count - 1) WHERE id = ?'); $coupon->execute([(int) $order['coupon_id']]);
                }
                $cancel = $pdo->prepare("UPDATE orders SET status = 'cancelled', inventory_state = 'released', coupon_consumed = 0, reservation_expires_at = NULL, notes = CONCAT(COALESCE(notes, ''), '\\nAdmin hủy đơn: ', ?), updated_at = NOW() WHERE id = ? AND status IN ('pending', 'confirmed') AND payment_status = 'pending'");
                $cancel->execute([$reason, $id]);
                if ($cancel->rowCount() !== 1) throw new RuntimeException('Concurrent order cancellation');
                log_admin_action($pdo, (int) ($_SESSION['user_id'] ?? 0), 'order_cancel', null, ['order_id' => $id], true);
                $pdo->commit(); echo json_encode(['success' => true, 'status' => 'cancelled'], JSON_UNESCAPED_UNICODE); return;
            }
            if (!in_array((string) $order['inventory_state'], ['reserved', 'committed'], true)) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Tồn kho của đơn không còn được giữ an toàn.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $transitions = [
                'pending' => ['confirmed'],
                'confirmed' => ['shipping'],
                'shipping' => ['delivered'],
            ];
            if ($next === 'mark_cod_paid') {
                if ($order['payment_method'] !== 'cod' || $order['payment_status'] !== 'pending' || $order['status'] !== 'delivered') {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Chỉ xác nhận tiền mặt cho đơn COD đã giao.'], JSON_UNESCAPED_UNICODE);
                    return;
                }
                $paid = $pdo->prepare("UPDATE orders SET payment_status = 'paid', inventory_state = 'committed', updated_at = NOW() WHERE id = ?");
                $paid->execute([$id]);
                if (isset($_SESSION['user_id'])) {
                    log_admin_action($pdo, (int) $_SESSION['user_id'], 'order_cod_paid', null, [
                        'order_id' => $id,
                        'old_payment_status' => $order['payment_status'],
                        'new_payment_status' => 'paid',
                        'old_inventory_state' => $order['inventory_state'],
                        'new_inventory_state' => 'committed',
                    ], true);
                }
                $pdo->commit();
                echo json_encode(['success' => true, 'status' => 'paid'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $canFulfill = $order['payment_status'] === 'paid' || ($order['payment_method'] === 'cod' && $order['payment_status'] === 'pending');
            if (!$canFulfill) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Chỉ đơn đã thanh toán hoặc COD mới được xử lý.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            if (!in_array($next, $transitions[(string) $order['status']] ?? [], true)) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Chuyển trạng thái này không hợp lệ.'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $items = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ?');
            $items->execute([$id]);
            if ((int) $items->fetchColumn() < 1) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Đơn hàng không có dòng sản phẩm.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $update = $pdo->prepare('UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?');
            $update->execute([$next, $id]);
            if (isset($_SESSION['user_id'])) {
                log_admin_action($pdo, (int) $_SESSION['user_id'], 'order_fulfillment_status', null, [
                    'order_id' => $id,
                    'old_status' => $order['status'],
                    'new_status' => $next,
                ], true);
            }
            $pdo->commit();
            echo json_encode(['success' => true, 'status' => $next], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Admin order transition failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể cập nhật đơn hàng.'], JSON_UNESCAPED_UNICODE);
        }
    }
}
