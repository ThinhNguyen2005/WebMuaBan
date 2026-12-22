<?php

/**
 * Atomic, idempotent VNPay callback processor shared between IPN webhook and Return handler.
 * Handles reserved stock commitment, late-payment fulfillment, unfulfillable reconciliation flagging,
 * and single-use failed-payment stock/coupon release.
 */
final class PaymentConfirmationService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function verifyVnpaySignature(array $params, string $vnpHashSecret): bool
    {
        $receivedHash = (string) ($params['vnp_SecureHash'] ?? '');
        if ($receivedHash === '' || $vnpHashSecret === '') {
            return false;
        }

        $inputData = [];
        foreach ($params as $key => $value) {
            if (strpos((string) $key, 'vnp_') === 0 && $key !== 'vnp_SecureHash' && $key !== 'vnp_SecureHashType') {
                $inputData[(string) $key] = (string) $value;
            }
        }

        ksort($inputData);
        $hashData = '';
        $i = 0;
        foreach ($inputData as $key => $value) {
            $hashData .= ($i === 1 ? '&' : '') . urlencode($key) . '=' . urlencode($value);
            $i = 1;
        }

        $calculated = hash_hmac('sha512', $hashData, $vnpHashSecret);
        return hash_equals(strtolower($calculated), strtolower($receivedHash));
    }

    /**
     * Confirm VNPay IPN or Return callback atomically.
     *
     * @return array{RspCode:string,Message:string,success:bool,already_confirmed?:bool,reconciliation_required?:bool,order_number?:string,response_code?:string}
     */
    public function processVnpayCallback(array $params, string $vnpHashSecret): array
    {
        if (!$this->verifyVnpaySignature($params, $vnpHashSecret)) {
            return [
                'RspCode' => '97',
                'Message' => 'Invalid signature',
                'success' => false,
            ];
        }

        $orderNumber = trim((string) ($params['vnp_TxnRef'] ?? ''));
        if ($orderNumber === '') {
            return [
                'RspCode' => '01',
                'Message' => 'Order not found',
                'success' => false,
            ];
        }

        $startedTx = false;
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $stmtOrder = $this->pdo->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1 FOR UPDATE');
            $stmtOrder->execute([$orderNumber]);
            $order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                if ($startedTx) {
                    $this->pdo->rollBack();
                }
                return [
                    'RspCode' => '01',
                    'Message' => 'Order not found',
                    'success' => false,
                ];
            }

            $expectedVnpAmount = (int) round(((float) $order['total_amount']) * 100);
            $rawVnpAmount = $params['vnp_Amount'] ?? '';
            $receivedVnpAmount = is_numeric($rawVnpAmount) ? (int) $rawVnpAmount : -1;

            if ($receivedVnpAmount !== $expectedVnpAmount) {
                if ($startedTx) {
                    $this->pdo->rollBack();
                }
                return [
                    'RspCode' => '04',
                    'Message' => 'Invalid amount',
                    'success' => false,
                    'order_number' => $orderNumber,
                ];
            }

            $currentPayStatus = (string) ($order['payment_status'] ?? 'pending');
            if ($currentPayStatus === 'paid' || $currentPayStatus === 'refunded') {
                if ($startedTx) {
                    $this->pdo->commit();
                }
                return [
                    'RspCode' => '02',
                    'Message' => 'Order already confirmed',
                    'success' => true,
                    'already_confirmed' => true,
                    'order_number' => $orderNumber,
                ];
            }

            $vnpResponseCode = (string) ($params['vnp_ResponseCode'] ?? '');
            $vnpTranId = (string) ($params['vnp_TransactionNo'] ?? '');
            $orderId = (int) $order['id'];
            $invState = (string) ($order['inventory_state'] ?? 'none');

            $itemsStmt = $this->pdo->prepare(
                "SELECT oi.product_id, oi.product_title, oi.quantity, p.user_id AS seller_id
                 FROM order_items oi
                 LEFT JOIN products p ON oi.product_id = p.id
                 WHERE oi.order_id = ?
                 ORDER BY oi.product_id ASC"
            );
            $itemsStmt->execute([$orderId]);
            $orderItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

            if ($vnpResponseCode === '00') {
                $notiStmt = $this->pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Thanh toán đơn hàng', ?, 'order')");
                $boughtProductIds = [];
                foreach ($orderItems as $item) {
                    $pid = (int) ($item['product_id'] ?? 0);
                    if ($pid > 0) {
                        $boughtProductIds[] = $pid;
                    }
                }

                // Case A: Stock already reserved upon checkout creation
                if ($invState === 'reserved' || $invState === 'committed') {
                    $this->commitPaidOrder($orderId, $vnpTranId, $invState, (int) ($order['coupon_consumed'] ?? 0));
                    $this->notifySellersPaid($notiStmt, $orderItems);
                    $this->cleanupBuyerCart($order, $boughtProductIds);

                    if ($startedTx) {
                        $this->pdo->commit();
                    }

                    $this->logPaymentSuccess($order, $orderId, $orderNumber, $vnpTranId, (string) ($params['vnp_BankCode'] ?? ''));

                    return [
                        'RspCode' => '00',
                        'Message' => 'Confirm Success',
                        'success' => true,
                        'order_number' => $orderNumber,
                        'response_code' => '00',
                    ];
                }

                // Case B: Late paid callback after reservation expired/released -> verify current inventory
                $canFulfill = !empty($orderItems);
                $lockedProducts = [];
                $uniquePids = array_values(array_unique(array_filter($boughtProductIds, static fn($p) => $p > 0)));
                sort($uniquePids, SORT_NUMERIC);

                if (!empty($uniquePids)) {
                    $ph = implode(',', array_fill(0, count($uniquePids), '?'));
                    $lockProdStmt = $this->pdo->prepare(
                        "SELECT id, status, stock_quantity FROM products WHERE id IN ({$ph}) ORDER BY id ASC FOR UPDATE"
                    );
                    $lockProdStmt->execute($uniquePids);
                    foreach ($lockProdStmt->fetchAll(PDO::FETCH_ASSOC) as $pRow) {
                        $lockedProducts[(int) $pRow['id']] = $pRow;
                    }
                } else {
                    $canFulfill = false;
                }

                foreach ($orderItems as $item) {
                    $pid = (int) ($item['product_id'] ?? 0);
                    $qty = (int) ($item['quantity'] ?? 0);
                    if ($pid <= 0 || $qty <= 0 || !isset($lockedProducts[$pid])) {
                        $canFulfill = false;
                        break;
                    }
                    $prod = $lockedProducts[$pid];
                    if ((string) $prod['status'] !== 'active' || (int) $prod['stock_quantity'] < $qty) {
                        $canFulfill = false;
                        break;
                    }
                }

                if (!empty($order['coupon_id']) && (int) ($order['coupon_consumed'] ?? 0) === 0) {
                    $couponLock = $this->pdo->prepare('SELECT id, status, usage_limit, used_count FROM coupons WHERE id = ? FOR UPDATE');
                    $couponLock->execute([(int) $order['coupon_id']]);
                    $couponRow = $couponLock->fetch(PDO::FETCH_ASSOC);
                    if (!$couponRow || (int) $couponRow['status'] !== 1 || ((int) $couponRow['usage_limit'] > 0 && (int) $couponRow['used_count'] >= (int) $couponRow['usage_limit'])) {
                        $canFulfill = false;
                    } else {
                        $phone = (string) ($order['recipient_phone_normalized'] ?? '');
                        if ($phone !== '') {
                            $usedByPhone = $this->pdo->prepare("SELECT COUNT(*) FROM orders WHERE coupon_id = ? AND id <> ? AND recipient_phone_normalized = ? AND status NOT IN ('cancelled','failed','expired')");
                            $usedByPhone->execute([(int) $order['coupon_id'], $orderId, $phone]);
                            if ((int) $usedByPhone->fetchColumn() > 0) $canFulfill = false;
                        }
                    }
                }

                if ($canFulfill) {
                    $deductStmt = $this->pdo->prepare(
                        "UPDATE products
                         SET status = CASE WHEN stock_quantity <= ? THEN 'sold' ELSE status END,
                             stock_quantity = stock_quantity - ?
                         WHERE id = ? AND status = 'active' AND stock_quantity >= ?"
                    );
                    foreach ($orderItems as $item) {
                        $pid = (int) ($item['product_id'] ?? 0);
                        $qty = (int) ($item['quantity'] ?? 0);
                        $deductStmt->execute([$qty, $qty, $pid, $qty]);
                        if ($deductStmt->rowCount() !== 1) {
                            throw new RuntimeException("Concurrent stock depletion during late fulfillment for product ID {$pid}.");
                        }
                    }

                    $couponConsumed = (int) ($order['coupon_consumed'] ?? 0);
                    if (!empty($order['coupon_id']) && $couponConsumed === 0) {
                        $reclaimStmt = $this->pdo->prepare(
                            "UPDATE coupons SET used_count = used_count + 1
                             WHERE id = ? AND status = 1 AND (usage_limit = 0 OR used_count < usage_limit)"
                        );
                        $reclaimStmt->execute([(int) $order['coupon_id']]);
                        if ($reclaimStmt->rowCount() === 1) {
                            $couponConsumed = 1;
                        }
                    }

                    $this->commitPaidOrder($orderId, $vnpTranId, 'committed', $couponConsumed);
                    $this->notifySellersPaid($notiStmt, $orderItems);
                    $this->cleanupBuyerCart($order, $boughtProductIds);

                    if ($startedTx) {
                        $this->pdo->commit();
                    }

                    $this->logPaymentSuccess($order, $orderId, $orderNumber, $vnpTranId, (string) ($params['vnp_BankCode'] ?? ''));

                    return [
                        'RspCode' => '00',
                        'Message' => 'Confirm Success',
                        'success' => true,
                        'order_number' => $orderNumber,
                        'response_code' => '00',
                    ];
                }

                // Subcase B2: Paid externally after inventory became unavailable -> never discard payment!
                $reconStmt = $this->pdo->prepare(
                    "UPDATE orders
                     SET status = 'reconciliation_required',
                         payment_status = 'paid',
                         inventory_state = 'released',
                         reservation_expires_at = NULL,
                         vnpay_transaction_id = ?,
                         vnpay_response_code = '00',
                         notes = CONCAT(COALESCE(notes, ''), '\n[CẦN ĐỐI SOÁT] Thanh toán VNPay thành công trễ nhưng sản phẩm không còn đủ tồn kho.'),
                         updated_at = NOW()
                     WHERE id = ?"
                );
                $reconStmt->execute([$vnpTranId !== '' ? $vnpTranId : null, $orderId]);

                $this->notifyAdminsReconciliation($orderNumber, (int) $order['total_amount'], $vnpTranId);

                if ($startedTx) {
                    $this->pdo->commit();
                }

                if (function_exists('log_user_action') && !empty($order['buyer_id'])) {
                    log_user_action($this->pdo, (int) $order['buyer_id'], 'payment_reconciliation_required', "Thanh toán trễ cần đối soát cho đơn hàng: {$orderNumber}", [
                        'order_id' => $orderId,
                        'order_number' => $orderNumber,
                        'amount' => (int) $order['total_amount'],
                        'transaction_id' => $vnpTranId,
                    ]);
                }

                return [
                    'RspCode' => '00',
                    'Message' => 'Confirm Success',
                    'success' => true,
                    'reconciliation_required' => true,
                    'order_number' => $orderNumber,
                    'response_code' => '00',
                ];
            }

            // Failed VNPay response code
            if ($currentPayStatus === 'failed') {
                if ($startedTx) {
                    $this->pdo->commit();
                }
                return [
                    'RspCode' => '02',
                    'Message' => 'Order already confirmed',
                    'success' => false,
                    'already_confirmed' => true,
                    'order_number' => $orderNumber,
                ];
            }

            $newInvState = $invState;
            if ($invState === 'reserved') {
                $restockStmt = $this->pdo->prepare(
                    "UPDATE products
                     SET stock_quantity = stock_quantity + ?,
                         status = CASE WHEN status = 'sold' AND stock_quantity + ? > 0 THEN 'active' ELSE status END
                     WHERE id = ?"
                );
                foreach ($orderItems as $item) {
                    $pid = (int) ($item['product_id'] ?? 0);
                    $qty = (int) ($item['quantity'] ?? 0);
                    if ($pid > 0 && $qty > 0) {
                        $restockStmt->execute([$qty, $qty, $pid]);
                    }
                }
                $newInvState = 'released';
            }

            $couponConsumed = (int) ($order['coupon_consumed'] ?? 0);
            if (!empty($order['coupon_id']) && $couponConsumed === 1) {
                $relCouponStmt = $this->pdo->prepare(
                    'UPDATE coupons SET used_count = GREATEST(0, used_count - 1) WHERE id = ?'
                );
                $relCouponStmt->execute([(int) $order['coupon_id']]);
                $couponConsumed = 0;
            }

            $failStmt = $this->pdo->prepare(
                "UPDATE orders
                 SET status = 'failed',
                     payment_status = 'failed',
                     inventory_state = ?,
                     coupon_consumed = ?,
                     reservation_expires_at = NULL,
                     vnpay_transaction_id = ?,
                     vnpay_response_code = ?,
                     updated_at = NOW()
                 WHERE id = ?"
            );
            $failStmt->execute([$newInvState, $couponConsumed, $vnpTranId !== '' ? $vnpTranId : null, $vnpResponseCode, $orderId]);

            if ($startedTx) {
                $this->pdo->commit();
            }

            return [
                'RspCode' => '00',
                'Message' => 'Confirm Success',
                'success' => false,
                'order_number' => $orderNumber,
                'response_code' => $vnpResponseCode,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('PaymentConfirmationService error: ' . $e->getMessage());
            return [
                'RspCode' => '99',
                'Message' => 'Unknown error',
                'success' => false,
                'order_number' => $orderNumber,
            ];
        }
    }

    private function commitPaidOrder(int $orderId, string $vnpTranId, string $invState, int $couponConsumed): void
    {
        $finalInvState = $invState === 'none' ? 'committed' : 'committed';
        $updateOrderStmt = $this->pdo->prepare(
            "UPDATE orders
             SET status = 'success',
                 payment_status = 'paid',
                 inventory_state = ?,
                 coupon_consumed = ?,
                 reservation_expires_at = NULL,
                 vnpay_transaction_id = ?,
                 vnpay_response_code = '00',
                 updated_at = NOW()
             WHERE id = ? AND (payment_status = 'pending' OR payment_status = '')"
        );
        $updateOrderStmt->execute([$finalInvState, $couponConsumed, $vnpTranId !== '' ? $vnpTranId : null, $orderId]);
        if ($updateOrderStmt->rowCount() !== 1) {
            throw new RuntimeException('Order state changed concurrently during confirmation.');
        }
    }

    private function notifySellersPaid(PDOStatement $notiStmt, array $orderItems): void
    {
        foreach ($orderItems as $item) {
            if (!empty($item['seller_id'])) {
                $safeTitle = htmlspecialchars((string) $item['product_title'], ENT_QUOTES, 'UTF-8');
                $notiStmt->execute([
                    (int) $item['seller_id'],
                    "Sản phẩm {$safeTitle} của bạn đã được bán và thanh toán thành công!"
                ]);
            }
        }
    }

    private function cleanupBuyerCart(array $order, array $boughtProductIds): void
    {
        if (!empty($order['buyer_id']) && !empty($boughtProductIds)) {
            $placeholders = implode(',', array_fill(0, count($boughtProductIds), '?'));
            $delCartStmt = $this->pdo->prepare(
                "DELETE ci FROM cart_items ci
                 JOIN carts c ON ci.cart_id = c.id
                 WHERE c.user_id = ? AND ci.product_id IN ({$placeholders})"
            );
            $delCartStmt->execute(array_merge([(int) $order['buyer_id']], $boughtProductIds));
        }
    }

    private function notifyAdminsReconciliation(string $orderNumber, int $amount, string $vnpTranId): void
    {
        $adminIds = $this->pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($adminIds)) {
            return;
        }
        $safeOrd = htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8');
        $safeTran = htmlspecialchars($vnpTranId !== '' ? $vnpTranId : 'N/A', ENT_QUOTES, 'UTF-8');
        $msg = "Đơn #{$safeOrd} (" . number_format($amount) . " đ, mã GD {$safeTran}) thanh toán VNPay thành công trễ nhưng hết tồn kho. Cần đối soát hoặc hoàn tiền thủ công.";
        $stmt = $this->pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Cần đối soát thanh toán VNPay', ?, 'order')");
        foreach ($adminIds as $aid) {
            $stmt->execute([(int) $aid, $msg]);
        }
    }

    private function logPaymentSuccess(array $order, int $orderId, string $orderNumber, string $vnpTranId, string $bankCode): void
    {
        if (function_exists('log_user_action') && !empty($order['buyer_id'])) {
            log_user_action($this->pdo, (int) $order['buyer_id'], 'payment_success', "Thanh toán thành công đơn hàng: {$orderNumber}", [
                'order_id' => $orderId,
                'order_number' => $orderNumber,
                'amount' => (int) $order['total_amount'],
                'transaction_id' => $vnpTranId,
                'bank_code' => $bankCode,
            ]);
        }
    }
}
