<?php

/**
 * Atomic order cancellation, stale VNPay reservation expiration, and reorder service.
 */
final class OrderLifecycleService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Expire overdue unpaid VNPay orders and release their reserved stock and coupons atomically.
     *
     * @param int[]|null $productIds Optional filter to expire orders touching specific products first.
     */
    public function expireStaleReservations(?array $productIds = null, int $batchLimit = 50): int
    {
        if ($this->pdo->inTransaction()) {
            return 0;
        }

        $batchLimit = max(1, min(200, $batchLimit));
        $params = [];
        $sql = "SELECT o.id
                FROM orders o
                WHERE o.payment_method = 'vnpay'
                  AND o.status = 'pending'
                  AND o.payment_status = 'pending'
                  AND o.reservation_expires_at IS NOT NULL
                  AND o.reservation_expires_at <= NOW()";

        if (!empty($productIds)) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn($id) => $id > 0)));
            if (!empty($cleanIds)) {
                $ph = implode(',', array_fill(0, count($cleanIds), '?'));
                $sql .= " AND EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.product_id IN ({$ph}))";
                $params = array_merge($params, $cleanIds);
            }
        }

        $sql .= ' ORDER BY o.id ASC LIMIT ' . $batchLimit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $candidateIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (empty($candidateIds)) {
            return 0;
        }

        $expiredCount = 0;
        foreach ($candidateIds as $rawId) {
            $orderId = (int) $rawId;
            if ($orderId <= 0) {
                continue;
            }

            try {
                $this->pdo->beginTransaction();

                $lockStmt = $this->pdo->prepare(
                    "SELECT * FROM orders
                     WHERE id = ?
                       AND payment_method = 'vnpay'
                       AND status = 'pending'
                       AND payment_status = 'pending'
                       AND reservation_expires_at IS NOT NULL
                       AND reservation_expires_at <= NOW()
                     LIMIT 1 FOR UPDATE"
                );
                $lockStmt->execute([$orderId]);
                $order = $lockStmt->fetch(PDO::FETCH_ASSOC);

                if (!$order) {
                    $this->pdo->commit();
                    continue;
                }

                $invState = (string) ($order['inventory_state'] ?? 'none');
                $newInvState = $invState;
                if ($invState === 'reserved') {
                    $this->restoreOrderItemsStock($orderId);
                    $newInvState = 'released';
                }

                $couponConsumed = (int) ($order['coupon_consumed'] ?? 0);
                if (!empty($order['coupon_id']) && $couponConsumed === 1) {
                    $couponStmt = $this->pdo->prepare('UPDATE coupons SET used_count = GREATEST(0, used_count - 1) WHERE id = ?');
                    $couponStmt->execute([(int) $order['coupon_id']]);
                    $couponConsumed = 0;
                }

                $updateStmt = $this->pdo->prepare(
                    "UPDATE orders
                     SET status = 'expired',
                         inventory_state = ?,
                         coupon_consumed = ?,
                         notes = CONCAT(COALESCE(notes, ''), '\nHệ thống tự hủy giữ chỗ do quá hạn thanh toán VNPay.'),
                         updated_at = NOW()
                     WHERE id = ?"
                );
                $updateStmt->execute([$newInvState, $couponConsumed, $orderId]);

                $this->pdo->commit();
                $expiredCount++;

                if (function_exists('log_user_action') && !empty($order['buyer_id'])) {
                    log_user_action($this->pdo, (int) $order['buyer_id'], 'expire_order', "Hết hạn giữ chỗ đơn hàng #{$order['order_number']}", [
                        'order_id' => $orderId,
                        'order_number' => $order['order_number'],
                    ]);
                }
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                error_log('OrderLifecycleService::expireStaleReservations error for order ' . $orderId . ': ' . $e->getMessage());
            }
        }

        return $expiredCount;
    }

    public function cancelOrder(int $orderId, int $buyerId, string $reason = ''): array
    {
        if ($orderId <= 0 || $buyerId <= 0) {
            return ['success' => false, 'message' => 'Thông tin đơn hàng không hợp lệ.'];
        }

        $reason = trim($reason) !== '' ? trim($reason) : 'Khách hàng hủy đơn';
        $startedTx = false;
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE id = ? AND buyer_id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$orderId, $buyerId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                if ($startedTx) {
                    $this->pdo->rollBack();
                }
                return ['success' => false, 'message' => 'Không tìm thấy đơn hàng hoặc bạn không có quyền hủy.'];
            }

            $status = (string) ($order['status'] ?? '');
            $payStatus = (string) ($order['payment_status'] ?? '');
            $totalAmount = (int) ($order['total_amount'] ?? 0);
            $canCancelStatus = in_array($status, ['pending', 'confirmed'], true);
            $canCancelPayment = ($payStatus !== 'paid' || $totalAmount === 0);

            if (!$canCancelStatus || !$canCancelPayment) {
                if ($startedTx) {
                    $this->pdo->rollBack();
                }
                return ['success' => false, 'message' => 'Đơn hàng hiện không thể hủy ở trạng thái này.'];
            }

            $invState = (string) ($order['inventory_state'] ?? 'none');
            $newInvState = $invState;
            $shouldRestoreStock = in_array($invState, ['reserved', 'committed'], true)
                || ($invState === 'none' && (string) ($order['payment_method'] ?? '') === 'cod');
            if ($shouldRestoreStock) {
                $this->restoreOrderItemsStock($orderId);
                $newInvState = 'released';
            }

            $couponConsumed = (int) ($order['coupon_consumed'] ?? 0);
            if (!empty($order['coupon_id']) && $couponConsumed === 1) {
                $couponStmt = $this->pdo->prepare('UPDATE coupons SET used_count = GREATEST(0, used_count - 1) WHERE id = ?');
                $couponStmt->execute([(int) $order['coupon_id']]);
                $couponConsumed = 0;
            }

            $updateStmt = $this->pdo->prepare(
                "UPDATE orders
                 SET status = 'cancelled',
                     inventory_state = ?,
                     coupon_consumed = ?,
                     reservation_expires_at = NULL,
                     notes = CONCAT(COALESCE(notes, ''), '\nLý do hủy: ', ?),
                     updated_at = NOW()
                 WHERE id = ? AND buyer_id = ?"
            );
            $updateStmt->execute([$newInvState, $couponConsumed, $reason, $orderId, $buyerId]);

            if ($startedTx) {
                $this->pdo->commit();
            }

            if (function_exists('log_user_action')) {
                log_user_action($this->pdo, $buyerId, 'cancel_order', "Hủy đơn hàng #{$order['order_number']}", [
                    'order_id' => $orderId,
                    'order_number' => $order['order_number'],
                    'reason' => $reason,
                ]);
            }

            return ['success' => true, 'message' => 'Đơn hàng đã được hủy thành công.'];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('OrderLifecycleService::cancelOrder error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi xảy ra khi hủy đơn hàng.'];
        }
    }

    public function reorder(int $orderId, int $buyerId): array
    {
        if ($orderId <= 0 || $buyerId <= 0) {
            return ['success' => false, 'message' => 'ID đơn hàng không hợp lệ.'];
        }

        $stmt = $this->pdo->prepare(
            "SELECT oi.product_id, oi.quantity, oi.product_title,
                    p.user_id AS seller_id, p.title AS current_title, p.status AS product_status, p.stock_quantity
             FROM orders o
             JOIN order_items oi ON o.id = oi.order_id
             LEFT JOIN products p ON oi.product_id = p.id
             WHERE o.id = ? AND o.buyer_id = ?"
        );
        $stmt->execute([$orderId, $buyerId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            return ['success' => false, 'message' => 'Không tìm thấy đơn hàng hoặc bạn không có quyền truy cập.'];
        }

        require_once __DIR__ . '/../Models/cart/CartModel.php';
        require_once __DIR__ . '/../Controllers/cart/CartController.php';

        $cartModel = new CartModel($this->pdo);
        $cartController = new CartController($this->pdo);
        $cartId = $cartModel->getOrCreateCartId($buyerId);

        $addedItems = 0;
        $unavailableItems = [];

        foreach ($rows as $row) {
            $pid = (int) ($row['product_id'] ?? 0);
            $title = (string) ($row['current_title'] ?: $row['product_title'] ?: ('SP #' . $pid));
            if ($pid <= 0 || ($row['product_status'] ?? '') !== 'active' || (int) ($row['seller_id'] ?? 0) === $buyerId) {
                $unavailableItems[] = "{$title} (không còn khả dụng)";
                continue;
            }

            $stock = (int) ($row['stock_quantity'] ?? 0);
            $existing = $cartModel->findCartItem($cartId, $pid);
            $inCartQty = $existing ? (int) $existing['quantity'] : 0;
            $remainingCanAdd = max(0, $stock - $inCartQty);

            if ($remainingCanAdd <= 0) {
                $unavailableItems[] = "{$title} (đã hết hàng hoặc đạt tối đa trong giỏ)";
                continue;
            }

            $qtyToAdd = min((int) $row['quantity'], $remainingCanAdd);
            if ($qtyToAdd < (int) $row['quantity']) {
                $unavailableItems[] = "{$title} (chỉ thêm được {$qtyToAdd} sản phẩm do giới hạn tồn kho)";
            }

            if ($cartController->addToCart($pid, $qtyToAdd)) {
                $addedItems++;
            }
        }

        $cartCount = $cartController->getCartItemCount();
        if ($addedItems > 0) {
            $msg = "Đã thêm {$addedItems} sản phẩm vào giỏ hàng.";
            if (!empty($unavailableItems)) {
                $msg .= ' Lưu ý: ' . implode(', ', $unavailableItems);
            }
            return [
                'success' => true,
                'message' => $msg,
                'cart_count' => $cartCount,
                'cartItemCount' => $cartCount,
                'added_items' => $addedItems,
                'unavailable_items' => $unavailableItems,
            ];
        }

        return [
            'success' => false,
            'message' => 'Không thể thêm sản phẩm nào vào giỏ hàng.' . (!empty($unavailableItems) ? ' Lý do: ' . implode(', ', $unavailableItems) : ''),
            'cart_count' => $cartCount,
            'unavailable_items' => $unavailableItems,
        ];
    }

    private function restoreOrderItemsStock(int $orderId): void
    {
        $itemsStmt = $this->pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? ORDER BY product_id ASC');
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

        $restockStmt = $this->pdo->prepare(
            "UPDATE products
             SET stock_quantity = stock_quantity + ?,
                 status = CASE WHEN status = 'sold' AND stock_quantity + ? > 0 THEN 'active' ELSE status END
             WHERE id = ?"
        );
        foreach ($items as $item) {
            $pid = (int) ($item['product_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? 0);
            if ($pid > 0 && $qty > 0) {
                $restockStmt->execute([$qty, $qty, $pid]);
            }
        }
    }
}
