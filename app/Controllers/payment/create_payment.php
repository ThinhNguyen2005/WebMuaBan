<?php
ob_start();
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../Services/CheckoutOrderService.php';

$isFormRedirect = !empty($_POST['redirect']);
requirePostAndCsrf(!$isFormRedirect);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$buyerId = $userId > 0 ? $userId : null;

try {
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

    $fullName = trim((string) ($_POST['shipping_name'] ?? $_POST['txt_billing_fullname'] ?? ''));
    $mobile = trim((string) ($_POST['shipping_phone'] ?? $_POST['txt_billing_mobile'] ?? $_POST['txt_billing_phone'] ?? ''));
    $specificAddress = trim((string) ($_POST['specific_address'] ?? $_POST['shipping_address'] ?? ''));
    $billAddress = trim((string) ($_POST['txt_inv_addr1'] ?? ''));
    $billCity = trim((string) ($_POST['shipping_province'] ?? $_POST['txt_bill_city'] ?? ''));
    $shippingWard = trim((string) ($_POST['shipping_ward'] ?? ''));
    $addressParts = array_values(array_unique(array_filter([$specificAddress, $shippingWard, $billCity])));
    if (!$addressParts && $billAddress !== '') $addressParts = [$billAddress];
    $shippingAddressFull = implode(', ', $addressParts);
    if ($fullName === '' || $mobile === '' || $specificAddress === '' || preg_match('/^[,\s]+$/', $shippingAddressFull)) {
        throw new InvalidArgumentException('Vui lòng nhập họ tên, số điện thoại và địa chỉ cụ thể nhận hàng.');
    }

    if ($userId > 0 && isset($_POST['save_info']) && $_POST['save_info'] == '1' && $fullName !== '') {
        $updateUserStmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, address = ? WHERE id = ?");
        $updateUserStmt->execute([$fullName, $mobile, $specificAddress !== '' ? $specificAddress : $shippingAddressFull, $userId]);
    }

    $orderDesc = trim((string) ($_POST['order_desc'] ?? 'Thanh toan don hang'));
    $customerOrderNotes = trim((string) ($_POST['order_notes'] ?? ''));
    $orderNotesForDb = '';
    if ($customerOrderNotes !== '') {
        $orderNotesForDb .= "\nGhi chú khách hàng: " . $customerOrderNotes;
    }

    $appliedCouponCode = (string) ($_SESSION['applied_coupon']['code'] ?? ($_POST['coupon_code'] ?? ''));
    $paymentMethod = strtolower(trim((string) ($_POST['payment_method'] ?? 'vnpay')));
    if (!in_array($paymentMethod, ['vnpay', 'cod'], true)) {
        throw new InvalidArgumentException('Phương thức thanh toán không hợp lệ.');
    }

    $checkoutSvc = new CheckoutOrderService($pdo);
    $orderSummary = $checkoutSvc->createOrder($buyerId, $orderItemsInput, [
        'payment_method' => $paymentMethod,
        'coupon_code' => $appliedCouponCode,
        'shipping_address' => $shippingAddressFull !== '' ? $shippingAddressFull : $specificAddress,
        'shipping_phone' => $mobile,
        'shipping_name' => $fullName,
        'notes' => $orderNotesForDb,
        'guest_token' => $buyerId === null ? (string) ($_SESSION['guest_token'] ?? '') : '',
    ]);

    if ($buyerId === null) $_SESSION['guest_last_order_number'] = $orderSummary['order_number'];

    unset($_SESSION['applied_coupon'], $_SESSION['checkout_selected_ids']);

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

    $nameParts = $fullName !== '' ? explode(' ', $fullName) : [];
    $firstName = !empty($nameParts) ? (string) array_shift($nameParts) : '';
    $lastName = !empty($nameParts) ? (string) array_pop($nameParts) : '';

    $paymentUrl = $checkoutSvc->buildVnpayUrl(
        $orderSummary,
        [
            'tmn_code' => $vnp_TmnCode,
            'hash_secret' => $vnp_HashSecret,
            'url' => $vnp_Url,
            'return_url' => $vnp_Returnurl,
        ],
        [
            'ip_addr' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            'language' => (string) ($_POST['language'] ?? 'vn'),
            'order_desc' => $orderDesc,
            'order_type' => (string) ($_POST['order_type'] ?? 'billpayment'),
            'vnp_ExpireDate' => (string) ($_POST['txtexpire'] ?? ''),
            'vnp_BankCode' => (string) ($_POST['bank_code'] ?? ''),
            'vnp_Bill_Mobile' => $mobile,
            'vnp_Bill_Email' => (string) ($_POST['txt_billing_email'] ?? ''),
            'vnp_Bill_FirstName' => $firstName,
            'vnp_Bill_LastName' => $lastName,
            'vnp_Bill_Address' => $billAddress,
            'vnp_Bill_City' => $billCity,
            'vnp_Bill_Country' => (string) ($_POST['txt_bill_country'] ?? ''),
            'vnp_Bill_State' => (string) ($_POST['txt_bill_state'] ?? ''),
        ]
    );

    if ($isFormRedirect) {
        header('Location: ' . $paymentUrl);
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['code' => '00', 'message' => 'success', 'data' => $paymentUrl, 'order_number' => $orderSummary['order_number']], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Throwable $e) {
    error_log("Create payment error for user {$userId}: " . $e->getMessage());
    if ($isFormRedirect) {
        $_SESSION['checkout_error_message'] = $e->getMessage();
        header('Location: ' . BASE_URL . 'checkout');
        exit;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(400);
    echo json_encode(['code' => '99', 'message' => $e->getMessage(), 'data' => null], JSON_UNESCAPED_UNICODE);
    exit;
}
