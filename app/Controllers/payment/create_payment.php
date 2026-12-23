<?php
ob_start();
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../Services/CheckoutOrderService.php';
require_once __DIR__ . '/../../Services/GuestCartTokenService.php';

$isFormRedirect = !empty($_POST['redirect']);
requirePostAndCsrf(!$isFormRedirect);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$buyerId = $userId > 0 ? $userId : null;

try {
    $paymentMethod = strtolower(trim((string) ($_POST['payment_method'] ?? 'cod')));
    if ($paymentMethod !== 'cod') {
        throw new InvalidArgumentException('Hiện chỉ hỗ trợ thanh toán khi nhận hàng (COD).');
    }
    $checkoutKey = (string) ($_SESSION['checkout_key'] ?? '');
    $postedCheckoutKey = (string) ($_POST['checkout_key'] ?? '');
    $sessionCheckoutOrders = $_SESSION['checkout_orders'] ?? [];
    if ($buyerId === null && (!preg_match('/^[a-f0-9]{64}$/', $postedCheckoutKey) || (!hash_equals($checkoutKey, $postedCheckoutKey) && !isset($sessionCheckoutOrders[$postedCheckoutKey])))) {
        throw new InvalidArgumentException('Phiên thanh toán không hợp lệ. Vui lòng tải lại trang thanh toán.');
    }
    $fullName = trim((string) ($_POST['shipping_name'] ?? $_POST['txt_billing_fullname'] ?? ''));
    $mobile = trim((string) ($_POST['shipping_phone'] ?? $_POST['txt_billing_mobile'] ?? $_POST['txt_billing_phone'] ?? ''));
    $specificAddress = trim((string) ($_POST['specific_address'] ?? $_POST['shipping_address'] ?? ''));
    $billCity = trim((string) ($_POST['shipping_province'] ?? $_POST['txt_bill_city'] ?? ''));
    $shippingWard = trim((string) ($_POST['shipping_ward'] ?? ''));
    $addressParts = array_values(array_unique(array_filter([$specificAddress, $shippingWard, $billCity])));
    $shippingAddressFull = implode(', ', $addressParts);
    if ($fullName === '' || mb_strlen($fullName) > 160 || $mobile === '' || mb_strlen($mobile) > 25 || $specificAddress === '' || preg_match('/^[,\\s]+$/', $shippingAddressFull)) {
        throw new InvalidArgumentException('Vui lòng nhập họ tên, số điện thoại và địa chỉ cụ thể nhận hàng.');
    }
    $customerOrderNotes = trim((string) ($_POST['order_notes'] ?? ''));
    $orderNotesForDb = $customerOrderNotes !== '' ? "\nGhi chú khách hàng: " . $customerOrderNotes : '';
    $map = $_SESSION['checkout_orders'] ?? [];
    $appliedCouponCode = array_key_exists('coupon_code', $_POST)
        ? (string) $_POST['coupon_code']
        : (isset($map[$postedCheckoutKey])
            ? (string) ($map[$postedCheckoutKey]['coupon_code'] ?? '')
            : (string) ($_SESSION['applied_coupon']['code'] ?? ''));
    $checkoutDigest = hash('sha256', json_encode([$paymentMethod, $fullName, $mobile, $shippingAddressFull, $orderNotesForDb, strtoupper(trim($appliedCouponCode)), (string) ($_POST['selected_ids'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $idempotencyOrderNumber = '';
    if ($buyerId === null) {
        if (isset($map[$postedCheckoutKey])) {
            $mappedOrderNumber = (string) ($map[$postedCheckoutKey]['order_number'] ?? '');
            if (!hash_equals((string) ($map[$postedCheckoutKey]['digest'] ?? ''), $checkoutDigest)) {
                $existingCheck = $pdo->prepare('SELECT 1 FROM orders WHERE order_number = ? AND buyer_id IS NULL LIMIT 1');
                $existingCheck->execute([$mappedOrderNumber]);
                if ($existingCheck->fetchColumn()) {
                    throw new InvalidArgumentException('Phiên thanh toán đã được dùng với thông tin khác.');
                }
                unset($_SESSION['checkout_orders'][$postedCheckoutKey]);
                $mappedOrderNumber = '';
            }
            $idempotencyOrderNumber = $mappedOrderNumber;
        }
        if ($idempotencyOrderNumber === '') {
            $idempotencyOrderNumber = 'ORD-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(5)));
            $_SESSION['checkout_orders'][$postedCheckoutKey] = ['digest' => $checkoutDigest, 'order_number' => $idempotencyOrderNumber, 'coupon_code' => $appliedCouponCode];
            $_SESSION['checkout_orders'] = array_slice($_SESSION['checkout_orders'], -10, null, true);
        }
    }
    $cartController = new CartController($pdo);
    if (!empty($_SESSION['checkout_selected_ids'])) {
        $selectedIds = array_map('intval', explode(',', (string) $_SESSION['checkout_selected_ids']));
        $cartItems = $buyerId !== null ? $cartController->getSelectedCartItems($selectedIds) : $cartController->getSelectedGuestCartItems($selectedIds);
    } else {
        $cartItems = $buyerId !== null ? $cartController->getCartItems() : $cartController->getGuestCartItems();
    }

    $orderItemsInput = [];
    foreach ($cartItems as $item) {
        $orderItemsInput[] = [
            'product_id' => (int) ($item['product_id'] ?? 0),
            'quantity' => (int) ($item['quantity'] ?? 0),
        ];
    }

    if ($userId > 0 && isset($_POST['save_info']) && $_POST['save_info'] == '1' && $fullName !== '') {
        $updateUserStmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, address = ? WHERE id = ?");
        $updateUserStmt->execute([$fullName, $mobile, $specificAddress !== '' ? $specificAddress : $shippingAddressFull, $userId]);
    }

    $checkoutSvc = new CheckoutOrderService($pdo);
    $guestToken = $buyerId === null ? (GuestCartTokenService::readHashedToken() ?? '') : '';
    if ($buyerId === null) {
        session_write_close();
        session_start();
        $reserved = $_SESSION['checkout_orders'][$postedCheckoutKey] ?? null;
        if (!$reserved || !hash_equals((string) ($reserved['digest'] ?? ''), $checkoutDigest) || !hash_equals((string) ($reserved['order_number'] ?? ''), $idempotencyOrderNumber)) {
            throw new InvalidArgumentException('Phiên thanh toán đã được dùng với thông tin khác.');
        }
    }
    $orderSummary = $checkoutSvc->createOrder($buyerId, $orderItemsInput, [
        'payment_method' => $paymentMethod,
        'coupon_code' => $appliedCouponCode,
        'shipping_address' => $shippingAddressFull !== '' ? $shippingAddressFull : $specificAddress,
        'shipping_phone' => $mobile,
        'shipping_name' => $fullName,
        'notes' => $orderNotesForDb,
        'guest_token' => $guestToken,
        'idempotency_order_number' => $buyerId === null ? $idempotencyOrderNumber : '',
    ]);

    if ($buyerId === null) {
        $_SESSION['guest_last_order_number'] = $orderSummary['order_number'];
    }

    $isCurrentGuestCheckout = $buyerId === null && hash_equals((string) ($_SESSION['checkout_key'] ?? ''), $postedCheckoutKey);
    if ($buyerId !== null || $isCurrentGuestCheckout) {
        unset($_SESSION['applied_coupon'], $_SESSION['checkout_selected_ids']);
    }
    if ($isCurrentGuestCheckout) {
        $_SESSION['checkout_key'] = bin2hex(random_bytes(32));
    }

    if ($userId > 0 && function_exists('log_user_action')) {
        log_user_action($pdo, $userId, 'create_order', "Tạo đơn hàng: {$orderSummary['order_number']}", [
            'order_id' => $orderSummary['order_id'],
            'order_number' => $orderSummary['order_number'],
            'subtotal_amount' => $orderSummary['subtotal_amount'],
            'discount_amount' => $orderSummary['discount_amount'],
            'total_amount' => $orderSummary['total_amount'],
            'payment_method' => $paymentMethod,
            'items_count' => count($orderSummary['items']),
        ]);
    }

    if ($paymentMethod === 'cod' || (int) $orderSummary['total_amount'] === 0) {
        $successRedirect = BASE_URL . 'payment/success?payment_successful=1&app_order_id=' . urlencode($orderSummary['order_number']);
        if ($isFormRedirect) {
            header('Location: ' . $successRedirect);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['code' => '00', 'message' => 'success', 'data' => $successRedirect, 'order_number' => $orderSummary['order_number']], JSON_UNESCAPED_UNICODE);
        exit;
    }

} catch (Throwable $e) {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if ($buyerId === null && isset($postedCheckoutKey, $idempotencyOrderNumber, $checkoutDigest, $pdo)) {
        $existingCheck = $pdo->prepare('SELECT 1 FROM orders WHERE order_number = ? AND buyer_id IS NULL LIMIT 1');
        $existingCheck->execute([$idempotencyOrderNumber]);
        if (!$existingCheck->fetchColumn()) {
            $reserved = $_SESSION['checkout_orders'][$postedCheckoutKey] ?? null;
            if ($reserved && hash_equals((string) ($reserved['order_number'] ?? ''), $idempotencyOrderNumber) && hash_equals((string) ($reserved['digest'] ?? ''), $checkoutDigest)) {
                unset($_SESSION['checkout_orders'][$postedCheckoutKey]);
            }
        }
    }
    error_log('Create payment failed (' . get_class($e) . ')');
    if ($isFormRedirect) {
        $_SESSION['checkout_error_message'] = 'Không thể tạo đơn hàng. Vui lòng kiểm tra thông tin và thử lại.';
        header('Location: ' . BASE_URL . 'checkout');
        exit;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(400);
    echo json_encode(['code' => '99', 'message' => 'Không thể tạo đơn hàng. Vui lòng kiểm tra thông tin và thử lại.', 'data' => null], JSON_UNESCAPED_UNICODE);
    exit;
}
