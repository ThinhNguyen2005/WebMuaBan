<?php

require_once __DIR__ . '/OrderLifecycleService.php';
require_once __DIR__ . '/GuestOrderLookupService.php';

/**
 * Transactional service for order creation, DB-authoritative pricing,
 * seller self-purchase prevention, atomic coupon claim, and 15-minute inventory reservation.
 */
final class CheckoutOrderService
{
    public const RESERVATION_TTL_SECONDS = 900;

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Create an order inside a serializable InnoDB row-lock transaction.
     *
     * @param int   $buyerId
     * @param array $items   Array of ['product_id' => int, 'quantity' => int]
     * @param array $options Optional ['payment_method', 'coupon_code', 'shipping_address', 'shipping_phone', 'notes']
     * @return array{order_id:int,order_number:string,subtotal_amount:int,discount_amount:int,total_amount:int,coupon_id:?int,coupon_code:?string,payment_method:string,payment_status:string,status:string,inventory_state:string,reservation_expires_at:?string,items:array}
     */
    public function createOrder(?int $buyerId, array $items, array $options = []): array
    {
        if ($buyerId !== null && $buyerId <= 0) {
            $buyerId = null;
        }
        if ($buyerId === null && (trim((string) ($options['shipping_name'] ?? '')) === '' || trim((string) ($options['shipping_phone'] ?? '')) === '' || trim((string) ($options['shipping_address'] ?? '')) === '')) {
            throw new InvalidArgumentException('Vui lòng nhập họ tên, số điện thoại và địa chỉ nhận hàng.');
        }

        $normalized = [];
        foreach ($items as $item) {
            $pid = (int) ($item['product_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? 0);
            if ($pid <= 0 || $qty <= 0) {
                throw new InvalidArgumentException('Sản phẩm hoặc số lượng đặt hàng không hợp lệ.');
            }
            $normalized[$pid] = ($normalized[$pid] ?? 0) + $qty;
        }

        $idempotencyOrderNumber = trim((string) ($options['idempotency_order_number'] ?? ''));
        if ($idempotencyOrderNumber !== '') {
            $existingStmt = $this->pdo->prepare('SELECT id, order_number, subtotal_amount, discount_amount, total_amount, coupon_id, coupon_code, payment_method, payment_status, status, inventory_state, reservation_expires_at FROM orders WHERE order_number = ? AND buyer_id IS NULL LIMIT 1');
            $existingStmt->execute([$idempotencyOrderNumber]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $itemsStmt = $this->pdo->prepare('SELECT product_id, product_title, product_price, quantity, subtotal FROM order_items WHERE order_id = ? ORDER BY id');
                $itemsStmt->execute([(int) $existing['id']]);
                $existing['items'] = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
                $existing['order_id'] = (int) $existing['id'];
                unset($existing['id']);
                return $existing;
            }
        }
        if (empty($normalized)) {
            throw new RuntimeException('Giỏ hàng trống. Không thể tạo đơn hàng.');
        }

        ksort($normalized, SORT_NUMERIC);
        $productIds = array_keys($normalized);

        $paymentMethod = strtolower(trim((string) ($options['payment_method'] ?? 'cod')));
        if (!in_array($paymentMethod, ['vnpay', 'cod'], true)) {
            throw new InvalidArgumentException('Phương thức thanh toán không hợp lệ.');
        }
        if ($paymentMethod === 'cod' && function_exists('isCodPaymentEnabled') && !isCodPaymentEnabled()) {
            throw new RuntimeException('Phương thức thanh toán khi nhận hàng (COD) hiện đang tạm khóa.');
        }

        $couponCode = strtoupper(trim((string) ($options['coupon_code'] ?? '')));
        $shippingAddress = trim((string) ($options['shipping_address'] ?? ''));
        $shippingPhone = trim((string) ($options['shipping_phone'] ?? ''));
        $normalizedShippingPhone = GuestOrderLookupService::normalizeVietnamesePhone($shippingPhone);
        if ($buyerId === null && $normalizedShippingPhone === null) {
            throw new InvalidArgumentException('Vui lòng nhập số điện thoại nhận hàng hợp lệ.');
        }
        $notes = trim((string) ($options['notes'] ?? ''));

        // Server always owns order_number generation; ignore any client-submitted order_number/order_id.
        $orderNumber = $idempotencyOrderNumber !== '' ? $idempotencyOrderNumber : 'ORD-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(5)));

        // Lazily reclaim expired VNPay reservations on targeted items before opening checkout locks
        if (!$this->pdo->inTransaction()) {
            (new OrderLifecycleService($this->pdo))->expireStaleReservations($productIds);
        }

        $startedTx = false;
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($productIds), '?'));
            $stmtLock = $this->pdo->prepare(
                "SELECT id, user_id, title, price, status, stock_quantity
                 FROM products
                 WHERE id IN ($placeholders)
                 ORDER BY id ASC
                 FOR UPDATE"
            );
            $stmtLock->execute($productIds);
            $lockedRows = $stmtLock->fetchAll(PDO::FETCH_ASSOC);

            $productsById = [];
            foreach ($lockedRows as $row) {
                $productsById[(int) $row['id']] = $row;
            }

            $subtotalAmount = 0;
            $preparedItems = [];

            foreach ($normalized as $pid => $qty) {
                if (!isset($productsById[$pid])) {
                    throw new RuntimeException("Sản phẩm ID {$pid} không tồn tại.");
                }
                $product = $productsById[$pid];

                if ($buyerId !== null && (int) $product['user_id'] === $buyerId) {
                    throw new RuntimeException("Bạn không thể tự mua sản phẩm '{$product['title']}' do chính mình đăng bán.");
                }
                if ($product['status'] !== 'active') {
                    throw new RuntimeException("Sản phẩm '{$product['title']}' hiện không còn bán.");
                }
                $availableStock = (int) $product['stock_quantity'];
                if ($availableStock < $qty) {
                    throw new RuntimeException("Sản phẩm '{$product['title']}' không đủ tồn kho (còn {$availableStock}, yêu cầu {$qty}).");
                }

                $unitPrice = (int) round((float) $product['price']);
                $lineSubtotal = $unitPrice * $qty;
                $subtotalAmount += $lineSubtotal;

                $preparedItems[] = [
                    'product_id' => $pid,
                    'product_title' => (string) $product['title'],
                    'product_price' => $unitPrice,
                    'quantity' => $qty,
                    'subtotal' => $lineSubtotal,
                    'seller_id' => (int) $product['user_id'],
                ];
            }

            $couponId = null;
            $appliedCouponCode = null;
            $discountAmount = 0;

            if ($couponCode !== '') {
                $now = date('Y-m-d H:i:s');
                $stmtCoupon = $this->pdo->prepare('SELECT * FROM coupons WHERE code = ? FOR UPDATE');
                $stmtCoupon->execute([$couponCode]);
                $coupon = $stmtCoupon->fetch(PDO::FETCH_ASSOC);

                if (!$coupon || (int) $coupon['status'] !== 1) {
                    throw new RuntimeException('Mã giảm giá không tồn tại hoặc đã bị khóa.');
                }
                if (!empty($coupon['start_date']) && $coupon['start_date'] > $now) {
                    throw new RuntimeException('Mã giảm giá chưa đến thời gian sử dụng.');
                }
                if (!empty($coupon['end_date']) && $coupon['end_date'] < $now) {
                    throw new RuntimeException('Mã giảm giá đã hết hạn.');
                }
                $minOrder = (float) ($coupon['min_order_value'] ?? 0);
                if ($subtotalAmount < $minOrder) {
                    throw new RuntimeException('Đơn hàng chưa đạt giá trị tối thiểu ' . number_format($minOrder) . ' ₫ để áp dụng mã.');
                }

                $usageLimit = (int) ($coupon['usage_limit'] ?? 0);
                if ($usageLimit > 0 && (int) $coupon['used_count'] >= $usageLimit) {
                    throw new RuntimeException('Mã giảm giá đã hết lượt sử dụng.');
                }

                $phone = $normalizedShippingPhone;
                $dupStmt = $this->pdo->prepare(
                    "SELECT buyer_id, recipient_phone_normalized, recipient_phone, shipping_phone FROM orders
                     WHERE coupon_id = ? AND status NOT IN ('cancelled','failed','expired') FOR UPDATE"
                );
                $dupStmt->execute([(int) $coupon['id']]);
                $duplicate = false;
                foreach ($dupStmt->fetchAll(PDO::FETCH_ASSOC) as $priorOrder) {
                    if ($buyerId !== null && (int) ($priorOrder['buyer_id'] ?? 0) === $buyerId) { $duplicate = true; break; }
                    if ($phone !== null) {
                        $priorPhone = GuestOrderLookupService::normalizeVietnamesePhone((string) ($priorOrder['recipient_phone_normalized'] ?: ($priorOrder['recipient_phone'] ?: $priorOrder['shipping_phone'])));
                        if ($priorPhone === $phone) { $duplicate = true; break; }
                    }
                }
                if ($duplicate) {
                    throw new RuntimeException('Bạn đã sử dụng mã giảm giá này trước đó.');
                }

                $claimStmt = $this->pdo->prepare(
                    "UPDATE coupons
                     SET used_count = used_count + 1
                     WHERE id = ? AND status = 1 AND (usage_limit = 0 OR used_count < usage_limit)"
                );
                $claimStmt->execute([(int) $coupon['id']]);
                if ($claimStmt->rowCount() !== 1) {
                    throw new RuntimeException('Mã giảm giá vừa hết lượt sử dụng.');
                }

                $discountVal = (float) $coupon['discount_value'];
                if ($coupon['discount_type'] === 'percent') {
                    $rawDiscount = (int) floor(($subtotalAmount * $discountVal) / 100);
                    $maxCap = (float) ($coupon['max_discount_amount'] ?? 0);
                    if ($maxCap > 0) {
                        $rawDiscount = min($rawDiscount, (int) round($maxCap));
                    }
                } else {
                    $rawDiscount = (int) round($discountVal);
                }

                $discountAmount = max(0, min($subtotalAmount, $rawDiscount));
                $couponId = (int) $coupon['id'];
                $appliedCouponCode = (string) $coupon['code'];
            }

            $totalAmount = max(0, $subtotalAmount - $discountAmount);
            $couponConsumed = $couponId !== null ? 1 : 0;

            if ($totalAmount === 0) {
                $initialStatus = 'confirmed';
                $initialPayStatus = 'paid';
                $inventoryState = 'committed';
                $reservationExpiresAt = null;
            } elseif ($paymentMethod === 'cod') {
                $initialStatus = 'pending';
                $initialPayStatus = 'pending';
                $inventoryState = 'reserved';
                $reservationExpiresAt = null;
            } else {
                $initialStatus = 'pending';
                $initialPayStatus = 'pending';
                $inventoryState = 'reserved';
                $reservationExpiresAt = date('Y-m-d H:i:s', time() + self::RESERVATION_TTL_SECONDS);
            }

            $stmtOrder = $this->pdo->prepare(
                "INSERT INTO orders (
                    order_number, buyer_id, recipient_name, recipient_phone, recipient_phone_normalized, subtotal_amount, coupon_id, coupon_consumed, coupon_code,
                    discount_amount, shipping_address, shipping_phone, total_amount,
                    status, payment_method, payment_status, inventory_state, reservation_expires_at,
                    notes, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
            );
            $stmtOrder->execute([
                $orderNumber,
                $buyerId,
                trim((string) ($options['shipping_name'] ?? '')) ?: null,
                trim((string) ($options['shipping_phone'] ?? '')) ?: null,
                GuestOrderLookupService::normalizeVietnamesePhone((string) ($options['shipping_phone'] ?? '')),
                $subtotalAmount,
                $couponId,
                $couponConsumed,
                $appliedCouponCode,
                $discountAmount,
                $shippingAddress !== '' ? $shippingAddress : null,
                $shippingPhone !== '' ? $shippingPhone : null,
                $totalAmount,
                $initialStatus,
                $paymentMethod,
                $initialPayStatus,
                $inventoryState,
                $reservationExpiresAt,
                $notes,
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            if ($orderId <= 0) {
                throw new RuntimeException('Không thể khởi tạo bản ghi đơn hàng.');
            }

            $stmtItem = $this->pdo->prepare(
                "INSERT INTO order_items (
                    order_id, product_id, product_title, product_price, quantity, subtotal, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())"
            );
            $stockStmt = $this->pdo->prepare(
                "UPDATE products
                 SET status = CASE WHEN stock_quantity <= ? THEN 'sold' ELSE status END,
                     stock_quantity = stock_quantity - ?
                 WHERE id = ? AND status = 'active' AND stock_quantity >= ?"
            );
            $notiStmt = $this->pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Đơn hàng mới', ?, 'order')");

            foreach ($preparedItems as $item) {
                $stmtItem->execute([
                    $orderId,
                    $item['product_id'],
                    $item['product_title'],
                    $item['product_price'],
                    $item['quantity'],
                    $item['subtotal'],
                ]);

                // Reserve or commit inventory atomically for every order type inside transaction
                $stockStmt->execute([
                    $item['quantity'],
                    $item['quantity'],
                    $item['product_id'],
                    $item['quantity'],
                ]);
                if ($stockStmt->rowCount() !== 1) {
                    throw new RuntimeException("Không thể giữ tồn kho cho sản phẩm '{$item['product_title']}'.");
                }

                if ($item['seller_id'] > 0 && ($paymentMethod === 'cod' || $totalAmount === 0)) {
                    $safeTitle = htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8');
                    $notiMsg = $totalAmount === 0
                        ? "Sản phẩm {$safeTitle} vừa được đặt mua (đơn 0đ đã xác nhận)."
                        : "Sản phẩm {$safeTitle} vừa được đặt mua (COD).";
                    $notiStmt->execute([$item['seller_id'], $notiMsg]);
                }
            }

            if ($buyerId !== null) {
                $this->removeBuyerCartItems($buyerId, $productIds);
            } elseif (!empty($options['guest_token']) && preg_match('/^[a-f0-9]{64}$/', (string) $options['guest_token'])) {
                $this->removeGuestCartItems((string) $options['guest_token'], $productIds);
            }

            if ($startedTx) {
                $this->pdo->commit();
            }

            return [
                'order_id' => $orderId,
                'order_number' => $orderNumber,
                'subtotal_amount' => $subtotalAmount,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'coupon_id' => $couponId,
                'coupon_code' => $appliedCouponCode,
                'payment_method' => $paymentMethod,
                'payment_status' => $initialPayStatus,
                'status' => $initialStatus,
                'inventory_state' => $inventoryState,
                'reservation_expires_at' => $reservationExpiresAt,
                'items' => $preparedItems,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function buildVnpayUrl(array $orderSummary, array $vnpConfig, array $billingInput = []): string
    {
        $vnpTmnCode = (string) ($vnpConfig['tmn_code'] ?? '');
        $vnpHashSecret = (string) ($vnpConfig['hash_secret'] ?? '');
        $vnpGatewayUrl = (string) ($vnpConfig['url'] ?? '');
        $vnpReturnUrl = (string) ($vnpConfig['return_url'] ?? '');

        if ($vnpTmnCode === '' || $vnpHashSecret === '' || $vnpGatewayUrl === '') {
            throw new RuntimeException('Cổng thanh toán VNPay chưa được cấu hình.');
        }

        $expireDate = (string) ($billingInput['vnp_ExpireDate'] ?? '');
        if ($expireDate === '') {
            $ts = !empty($orderSummary['reservation_expires_at'])
                ? strtotime((string) $orderSummary['reservation_expires_at'])
                : (time() + self::RESERVATION_TTL_SECONDS);
            $expireDate = date('YmdHis', $ts ?: (time() + self::RESERVATION_TTL_SECONDS));
        }

        $inputData = [
            'vnp_Version' => '2.1.0',
            'vnp_TmnCode' => $vnpTmnCode,
            'vnp_Amount' => (int) round(((float) $orderSummary['total_amount']) * 100),
            'vnp_Command' => 'pay',
            'vnp_CreateDate' => date('YmdHis'),
            'vnp_CurrCode' => 'VND',
            'vnp_IpAddr' => (string) ($billingInput['ip_addr'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')),
            'vnp_Locale' => (string) ($billingInput['language'] ?? 'vn'),
            'vnp_OrderInfo' => (string) ($billingInput['order_desc'] ?? ('Thanh toan don hang ' . $orderSummary['order_number'])),
            'vnp_OrderType' => (string) ($billingInput['order_type'] ?? 'billpayment'),
            'vnp_ReturnUrl' => $vnpReturnUrl,
            'vnp_TxnRef' => (string) $orderSummary['order_number'],
            'vnp_ExpireDate' => $expireDate,
        ];

        foreach (['vnp_BankCode', 'vnp_Bill_Mobile', 'vnp_Bill_Email', 'vnp_Bill_FirstName', 'vnp_Bill_LastName', 'vnp_Bill_Address', 'vnp_Bill_City', 'vnp_Bill_Country', 'vnp_Bill_State'] as $optKey) {
            if (!empty($billingInput[$optKey])) {
                $inputData[$optKey] = (string) $billingInput[$optKey];
            }
        }

        ksort($inputData);
        $hashData = '';
        $query = '';
        $i = 0;
        foreach ($inputData as $key => $value) {
            $encodedKey = urlencode((string) $key);
            $encodedVal = urlencode((string) $value);
            $hashData .= ($i === 1 ? '&' : '') . $encodedKey . '=' . $encodedVal;
            $query .= $encodedKey . '=' . $encodedVal . '&';
            $i = 1;
        }

        $secureHash = hash_hmac('sha512', $hashData, $vnpHashSecret);
        return $vnpGatewayUrl . '?' . $query . 'vnp_SecureHash=' . $secureHash;
    }

    private function removeBuyerCartItems(int $buyerId, array $productIds): void
    {
        if (empty($productIds)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $sql = "DELETE ci FROM cart_items ci
                JOIN carts c ON ci.cart_id = c.id
                WHERE c.user_id = ? AND ci.product_id IN ($placeholders)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$buyerId], $productIds));
    }

    private function removeGuestCartItems(string $token, array $productIds): void
    {
        if (!$productIds) return;
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $stmt = $this->pdo->prepare("DELETE ci FROM cart_items ci JOIN carts c ON ci.cart_id=c.id WHERE c.guest_token=? AND ci.product_id IN ($placeholders)");
        $stmt->execute(array_merge([$token], $productIds));
        $touch = $this->pdo->prepare('UPDATE carts SET updated_at = NOW() WHERE guest_token = ?');
        $touch->execute([$token]);
    }
}
