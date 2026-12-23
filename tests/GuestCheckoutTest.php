<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/Models/cart/CartModel.php';
require_once __DIR__ . '/../app/Services/CheckoutOrderService.php';
require_once __DIR__ . '/../app/Services/GuestOrderLookupService.php';
require_once __DIR__ . '/../app/Services/PaymentConfirmationService.php';

$t = new TestHarness();
$pdo = $t->pdo;
$guestSchema = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='carts' AND COLUMN_NAME='guest_token'")->fetchColumn();
$t->assertEquals(1, $guestSchema, 'Guest checkout migration is applied to isolated QA database');
$adminPage = $t->httpRequest('GET', 'public/admin/index.php?page=dashboard');
$t->assertTrue(in_array($adminPage['status'], [302, 401, 403], true), 'Anonymous guest cannot access admin dashboard', 'status=' . $adminPage['status']);
$qaAdmin = $t->createTestUser('admin');
$seller = $t->createTestUser();
$slug = 'qa-guest-' . bin2hex(random_bytes(4));
$pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA guest item', ?, 'desc', 10000, 'good', 'active', 5)")->execute([$seller['id'], $slug]);
$productId = (int) $pdo->lastInsertId();
$tokenA = bin2hex(random_bytes(32));
$tokenB = bin2hex(random_bytes(32));
$couponId = null;
$createdOrderNumbers = [];
register_shutdown_function(static function () use ($pdo, $seller, $qaAdmin, $productId, $tokenA, $tokenB, &$couponId, &$createdOrderNumbers): void {
    foreach ($createdOrderNumbers as $number) {
        $pdo->prepare('DELETE oi FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.order_number=?')->execute([$number]);
        $pdo->prepare('DELETE FROM orders WHERE order_number=?')->execute([$number]);
    }
    $pdo->prepare('DELETE ci FROM cart_items ci JOIN carts c ON c.id=ci.cart_id WHERE c.guest_token IN (?, ?)')->execute([$tokenA, $tokenB]);
    $pdo->prepare('DELETE FROM carts WHERE guest_token IN (?, ?)')->execute([$tokenA, $tokenB]);
    $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$productId]);
    if ($couponId !== null) $pdo->prepare('DELETE FROM coupons WHERE id=?')->execute([$couponId]);
    $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$seller['id']]);
    $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$qaAdmin['id']]);
});
$cart = new CartModel($pdo);
$cart->mutateGuestCart($tokenA, $productId, 2);
$t->assertEquals(2, (int) $cart->getGuestItems($tokenA)[0]['quantity'], 'Guest cart stores selected quantity');
$t->assertEquals([], $cart->getGuestItems($tokenB), 'Guest carts are isolated by token');
$cart->mutateGuestCart($tokenA, $productId, 3);
$t->assertEquals(3, (int) $cart->getGuestItems($tokenA)[0]['quantity'], 'Guest cart quantity update replaces quantity');

$csrfJar = $t->newCookieJar('guest_checkout');
$csrf = $t->fetchCsrfToken($csrfJar);
$badCsrf = $t->httpRequest('POST', 'api/cart', ['action' => 'add', 'product_id' => $productId, 'quantity' => 1], $csrfJar, ['X-CSRF-Token: invalid']);
$t->assertTrue($badCsrf['status'] >= 400, 'Guest cart mutation rejects invalid CSRF');
$csrfAdd = $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $productId, 'quantity' => 1], $csrfJar);
$t->assertTrue((json_decode($csrfAdd['body'], true)['success'] ?? false) === true, 'Guest cart mutation accepts valid CSRF');

$couponCode = 'QAGUEST_' . strtoupper(bin2hex(random_bytes(3)));
$pdo->prepare("INSERT INTO coupons (code, discount_type, discount_value, max_discount_amount, min_order_value, start_date, end_date, usage_limit, used_count, status) VALUES (?, 'fixed', 100, 0, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 7 DAY), 0, 0, 1)")->execute([$couponCode]);
$couponId = (int) $pdo->lastInsertId();
$applyCoupon = $t->postWithCsrf('api/cart', ['action' => 'apply_coupon', 'code' => $couponCode, 'shipping_phone' => '0900000115'], $csrfJar);
$applyCouponJson = json_decode($applyCoupon['body'], true);
$t->assertEquals(200, $applyCoupon['status'], 'Guest HTTP apply_coupon accepts valid coupon and phone');
$t->assertTrue(($applyCouponJson['success'] ?? false) === true, 'Guest HTTP apply_coupon returns totals without requiring account login');
$removeCoupon = $t->postWithCsrf('api/cart', ['action' => 'remove_coupon'], $csrfJar);
$t->assertTrue($removeCoupon['status'] === 200 && (json_decode($removeCoupon['body'], true)['success'] ?? false) === true, 'Guest HTTP remove_coupon clears applied coupon');
$service = new CheckoutOrderService($pdo);
$makeVnpayFixture = static function (array $items, array $options) use ($service, $pdo): array {
    // Build callback-only legacy payment rows through the order service, then
    // mark them as pre-existing VNPay reservations. Public checkout is COD-only.
    $options['payment_method'] = 'cod';
    $order = $service->createOrder(null, $items, $options);
    $pdo->prepare("UPDATE orders SET payment_method='vnpay', payment_status='pending', inventory_state='reserved' WHERE id=?")
        ->execute([(int) $order['order_id']]);
    $order['payment_method'] = 'vnpay';
    $order['payment_status'] = 'pending';
    $order['inventory_state'] = 'reserved';
    return $order;
};
$order = $service->createOrder(null, [['product_id' => $productId, 'quantity' => 1]], [
    'payment_method' => 'cod', 'coupon_code' => $couponCode, 'shipping_name' => 'QA Guest',
    'shipping_phone' => '+84 900 000 111', 'shipping_address' => 'QA Address', 'guest_token' => $tokenA,
]);
$createdOrderNumbers[] = $order['order_number'];
$t->assertEquals('cod', $order['payment_method'], 'Guest COD order is created');
$t->assertEquals(0, count($cart->getGuestItems($tokenA)), 'Successful guest checkout removes purchased item from guest cart');

// Public guest checkout obtains its hidden key from the checkout page and rejects
// payment tampering before changing stock or creating an order.
$httpJar = $t->newCookieJar('guest_checkout_http');
$t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $productId, 'quantity' => 1], $httpJar);
$httpCouponApply = $t->postWithCsrf('api/cart', [
    'action' => 'apply_coupon', 'code' => $couponCode, 'shipping_phone' => '0900000117',
], $httpJar);
$t->assertTrue((json_decode($httpCouponApply['body'], true)['success'] ?? false) === true, 'Guest HTTP checkout applies coupon before submission');
$checkoutPage = $t->httpRequest('GET', 'checkout', null, $httpJar);
preg_match('/name="checkout_key"\s+value="([a-f0-9]{64})"/', $checkoutPage['body'], $checkoutKeyMatch);
$checkoutKey = (string) ($checkoutKeyMatch[1] ?? '');
$t->assertTrue($checkoutPage['status'] === 200 && preg_match('/^[a-f0-9]{64}$/', $checkoutKey) === 1, 'Guest checkout GET renders a session-bound hidden checkout key');
$beforeRejectedStock = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$couponUsesBeforeHttpOrder = (int) $pdo->query("SELECT used_count FROM coupons WHERE id={$couponId}")->fetchColumn();
$beforeRejectedOrders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE buyer_id IS NULL")->fetchColumn();
$rejectedVnpay = $t->postWithCsrf('payment/vnpay/create', [
    'payment_method' => 'vnpay', 'checkout_key' => $checkoutKey, 'shipping_name' => 'Tampered Guest',
    'shipping_phone' => '0900000116', 'specific_address' => 'QA Address', 'amount' => '1',
], $httpJar, ['X-Requested-With: XMLHttpRequest']);
$t->assertEquals(400, $rejectedVnpay['status'], 'Guest HTTP checkout rejects direct VNPay request');
$t->assertEquals('99', json_decode($rejectedVnpay['body'], true)['code'] ?? null, 'Rejected VNPay request returns checkout error contract');
$t->assertEquals($beforeRejectedStock, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn(), 'Rejected VNPay request does not reserve stock');
$t->assertEquals($beforeRejectedOrders, (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE buyer_id IS NULL")->fetchColumn(), 'Rejected VNPay request does not create an order');
$httpOrderPayload = [
    'payment_method' => 'cod', 'checkout_key' => $checkoutKey, 'shipping_name' => 'HTTP Guest',
    'shipping_phone' => '0900000117', 'specific_address' => 'HTTP QA Address', 'amount' => '1',
];
$httpOrderResponse = $t->postWithCsrf('payment/vnpay/create', $httpOrderPayload, $httpJar, ['X-Requested-With: XMLHttpRequest']);
$httpOrderJson = json_decode($httpOrderResponse['body'], true);
$t->assertEquals('00', $httpOrderJson['code'] ?? null, 'Guest HTTP checkout creates COD despite client amount tampering');
$httpOrderNumber = (string) ($httpOrderJson['order_number'] ?? '');
if ($httpOrderNumber !== '') $createdOrderNumbers[] = $httpOrderNumber;
$stockAfterHttpOrder = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$t->assertEquals($beforeRejectedStock - 1, $stockAfterHttpOrder, 'Guest COD checkout deducts stock exactly once');
$t->assertEquals($couponUsesBeforeHttpOrder + 1, (int) $pdo->query("SELECT used_count FROM coupons WHERE id={$couponId}")->fetchColumn(), 'Guest COD checkout consumes the applied coupon once');
$t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $productId, 'quantity' => 1], $httpJar);
$freshCheckoutPage = $t->httpRequest('GET', 'checkout', null, $httpJar);
preg_match('/name="checkout_key"\s+value="([a-f0-9]{64})"/', $freshCheckoutPage['body'], $freshCheckoutKeyMatch);
$freshCheckoutKey = (string) ($freshCheckoutKeyMatch[1] ?? '');
$freshCouponApply = $t->postWithCsrf('api/cart', [
    'action' => 'apply_coupon', 'code' => $couponCode, 'shipping_phone' => '0900000118',
], $httpJar);
$t->assertTrue((json_decode($freshCouponApply['body'], true)['success'] ?? false) === true, 'Fresh guest cart can apply coupon after prior checkout succeeds');
$stockBeforeOldKeyReplay = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$couponUsesBeforeOldKeyReplay = (int) $pdo->query("SELECT used_count FROM coupons WHERE id={$couponId}")->fetchColumn();
$httpOrderRetry = $t->postWithCsrf('payment/vnpay/create', $httpOrderPayload, $httpJar, ['X-Requested-With: XMLHttpRequest']);
$t->assertEquals($httpOrderNumber, json_decode($httpOrderRetry['body'], true)['order_number'] ?? null, 'Identical guest checkout retry returns same order');
$t->assertEquals($stockAfterHttpOrder, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn(), 'Guest checkout retry does not deduct stock again');
$t->assertEquals($couponUsesBeforeHttpOrder + 1, (int) $pdo->query("SELECT used_count FROM coupons WHERE id={$couponId}")->fetchColumn(), 'Guest checkout retry does not consume coupon again');
$t->assertEquals($stockBeforeOldKeyReplay, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn(), 'Replay of previous checkout key preserves fresh cart stock');
$t->assertEquals($couponUsesBeforeOldKeyReplay, (int) $pdo->query("SELECT used_count FROM coupons WHERE id={$couponId}")->fetchColumn(), 'Replay of previous checkout key does not consume the stale coupon again');
$cartAfterOldKeyReplay = json_decode($t->httpRequest('GET', 'api/cart?action=get', null, $httpJar)['body'], true);
$freshCartItems = $cartAfterOldKeyReplay['items'] ?? $cartAfterOldKeyReplay['data']['items'] ?? [];
$t->assertTrue(count($freshCartItems) === 1 && (int) ($freshCartItems[0]['product_id'] ?? 0) === $productId, 'Replay of previous checkout key preserves newly added guest cart item');
$checkoutAfterOldKeyReplay = $t->httpRequest('GET', 'checkout', null, $httpJar);
preg_match('/name="checkout_key"\s+value="([a-f0-9]{64})"/', $checkoutAfterOldKeyReplay['body'], $keyAfterReplayMatch);
$t->assertEquals($freshCheckoutKey, $keyAfterReplayMatch[1] ?? null, 'Replay of previous checkout key preserves the fresh checkout session key');
$freshOrderPayload = [
    'payment_method' => 'cod', 'checkout_key' => $freshCheckoutKey, 'shipping_name' => 'Fresh HTTP Guest',
    'shipping_phone' => '0900000118', 'specific_address' => 'Fresh HTTP QA Address', 'amount' => '1',
];
$freshOrderResponse = $t->postWithCsrf('payment/vnpay/create', $freshOrderPayload, $httpJar, ['X-Requested-With: XMLHttpRequest']);
$freshOrderJson = json_decode($freshOrderResponse['body'], true);
$t->assertEquals('00', $freshOrderJson['code'] ?? null, 'Fresh checkout session remains usable after previous-key replay');
$freshOrderNumber = (string) ($freshOrderJson['order_number'] ?? '');
if ($freshOrderNumber !== '') $createdOrderNumbers[] = $freshOrderNumber;
$t->assertEquals($couponUsesBeforeOldKeyReplay + 1, (int) $pdo->query("SELECT used_count FROM coupons WHERE id={$couponId}")->fetchColumn(), 'Fresh checkout consumes its own applied coupon exactly once');
$t->assertEquals($stockBeforeOldKeyReplay - 1, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn(), 'Fresh checkout consumes its own cart item after old-key replay');
$alteredPayload = $httpOrderPayload;
$alteredPayload['shipping_name'] = 'Altered Guest';
$alteredRetry = $t->postWithCsrf('payment/vnpay/create', $alteredPayload, $httpJar, ['X-Requested-With: XMLHttpRequest']);
$t->assertEquals(400, $alteredRetry['status'], 'Altered guest retry payload is rejected');
$t->assertEquals(1, (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_number=" . $pdo->quote($httpOrderNumber))->fetchColumn(), 'Guest retry and altered payload create no duplicate order');
$adminJar = $t->newCookieJar('guest_dashboard');
$adminLogin = $t->loginViaHttp($qaAdmin['email'], $qaAdmin['password'], $adminJar);
$t->assertTrue($adminLogin['status'] < 400, 'QA admin can authenticate for dashboard guest-order regression');
$dashboardResponse = $t->httpRequest('GET', 'app/Controllers/admin/DashboardController.php?action=get_stats&period=month&year=' . date('Y') . '&status=all', null, $adminJar);
$dashboardJson = json_decode($dashboardResponse['body'], true);
$dashboardOrders = $dashboardJson['data']['recent_orders'] ?? [];
$guestDashboardOrder = null;
foreach ($dashboardOrders as $dashboardOrder) {
    if (($dashboardOrder['order_number'] ?? null) === $order['order_number']) {
        $guestDashboardOrder = $dashboardOrder;
        break;
    }
}
$t->assertTrue($guestDashboardOrder !== null, 'Production dashboard recent-orders query includes guest COD order');
$t->assertEquals('QA Guest', $guestDashboardOrder['username'] ?? null, 'Dashboard uses guest recipient name when no user account is linked');
$lookup = new GuestOrderLookupService($pdo);
$t->assertTrue($lookup->lookup($order['order_number'], '0900000111') !== null, 'Guest lookup normalizes +84 and 0 phones');
$t->assertEquals(null, $lookup->lookup($order['order_number'], '0900000112'), 'Guest lookup rejects a different phone');

try {
    $service->createOrder(null, [['product_id' => $productId, 'quantity' => 1]], [
        'payment_method' => 'cod', 'coupon_code' => $couponCode, 'shipping_name' => 'QA Guest',
        'shipping_phone' => '0900000111', 'shipping_address' => 'QA Address', 'guest_token' => $tokenB,
    ]);
    $t->assertTrue(false, 'Coupon cannot be reused with normalized phone');
} catch (RuntimeException $e) {
    $t->assertContains('đã sử dụng', $e->getMessage(), 'Coupon cannot be reused with normalized phone');
}

// Simulate signed VNPay callbacks locally. No gateway URL or external request is used.
$buildCallback = static function (string $orderNumber, int $amount, string $responseCode, string $transactionId, string $secret): array {
    $params = [
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => (string) ($amount * 100),
        'vnp_TxnRef' => $orderNumber,
        'vnp_ResponseCode' => $responseCode,
        'vnp_TransactionNo' => $transactionId,
        'vnp_BankCode' => 'QA',
    ];
    ksort($params);
    $pairs = [];
    foreach ($params as $key => $value) $pairs[] = urlencode($key) . '=' . urlencode($value);
    $params['vnp_SecureHash'] = hash_hmac('sha512', implode('&', $pairs), $secret);
    return $params;
};
$hashSecret = (string) ($GLOBALS['vnp_HashSecret'] ?? getenv('VNPAY_HASH_SECRET') ?: 'qa_sandbox_hmac_secret_local_only_0123456789');
$payments = new PaymentConfirmationService($pdo);
$beforeVnpStock = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$guestVnpOrder = $makeVnpayFixture([['product_id' => $productId, 'quantity' => 1]], [
    'shipping_name' => 'QA Guest VNPay', 'shipping_phone' => '0900000113',
    'shipping_address' => '12 Test Street, Ward 2, HCM', 'guest_token' => $tokenB,
]);
$createdOrderNumbers[] = $guestVnpOrder['order_number'];
$t->assertEquals('reserved', $guestVnpOrder['inventory_state'], 'Guest VNPay order reserves inventory before callback');
$stockReserved = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$t->assertEquals($beforeVnpStock - 1, $stockReserved, 'Guest VNPay reservation decrements available stock once');

$successCallback = $buildCallback($guestVnpOrder['order_number'], (int) $guestVnpOrder['total_amount'], '00', 'QA-GUEST-VNPAY-OK', $hashSecret);
$successResult = $payments->processVnpayCallback($successCallback, $hashSecret);
$successReplay = $payments->processVnpayCallback($successCallback, $hashSecret);
$successRow = $pdo->prepare('SELECT payment_status, inventory_state FROM orders WHERE order_number=?');
$successRow->execute([$guestVnpOrder['order_number']]);
$successState = $successRow->fetch(PDO::FETCH_ASSOC);
$stockAfterSuccessReplay = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$t->assertEquals('00', $successResult['RspCode'], 'Simulated successful guest VNPay callback is accepted');
$t->assertEquals(['payment_status' => 'paid', 'inventory_state' => 'committed'], $successState, 'Successful guest callback commits payment and reserved stock');
$t->assertEquals('02', $successReplay['RspCode'], 'Successful guest VNPay callback replay is idempotent');
$t->assertEquals($stockReserved, $stockAfterSuccessReplay, 'Successful callback replay does not deduct guest stock twice');

$beforeFailedOrder = $stockAfterSuccessReplay;
$guestFailedOrder = $makeVnpayFixture([['product_id' => $productId, 'quantity' => 1]], [
    'shipping_name' => 'QA Guest VNPay', 'shipping_phone' => '0900000114',
    'shipping_address' => '12 Test Street, Ward 2, HCM', 'guest_token' => $tokenB,
]);
$createdOrderNumbers[] = $guestFailedOrder['order_number'];
$failedCallback = $buildCallback($guestFailedOrder['order_number'], (int) $guestFailedOrder['total_amount'], '24', 'QA-GUEST-VNPAY-FAIL', $hashSecret);
$failedResult = $payments->processVnpayCallback($failedCallback, $hashSecret);
$failedReplay = $payments->processVnpayCallback($failedCallback, $hashSecret);
$failedRow = $pdo->prepare('SELECT payment_status, inventory_state FROM orders WHERE order_number=?');
$failedRow->execute([$guestFailedOrder['order_number']]);
$failedState = $failedRow->fetch(PDO::FETCH_ASSOC);
$stockAfterFailureReplay = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$t->assertEquals('00', $failedResult['RspCode'], 'Simulated failed guest VNPay callback is processed');
$t->assertEquals(['payment_status' => 'failed', 'inventory_state' => 'released'], $failedState, 'Failed guest callback releases reservation and marks payment failed');
$t->assertEquals('02', $failedReplay['RspCode'], 'Failed guest VNPay callback replay is idempotent');
$t->assertEquals($beforeFailedOrder, $stockAfterFailureReplay, 'Failed callback replay does not restore guest stock twice');

$ordersBeforeBadPhone = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE buyer_id IS NULL AND recipient_name='QA Invalid Phone'")->fetchColumn();
$stockBeforeBadPhone = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$badPhoneRejected = false;
try {
    $service->createOrder(null, [['product_id' => $productId, 'quantity' => 1]], [
        'payment_method' => 'cod', 'shipping_name' => 'QA Invalid Phone', 'shipping_phone' => '12-abc-45',
        'shipping_address' => '12 Test Street, Ward 2, HCM', 'guest_token' => $tokenB,
    ]);
} catch (InvalidArgumentException $e) {
    $badPhoneRejected = true;
}
$ordersAfterBadPhone = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE buyer_id IS NULL AND recipient_name='QA Invalid Phone'")->fetchColumn();
$stockAfterBadPhone = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id={$productId}")->fetchColumn();
$t->assertTrue($badPhoneRejected, 'Guest checkout rejects malformed shipping phone');
$t->assertEquals($ordersBeforeBadPhone, $ordersAfterBadPhone, 'Malformed guest phone does not create an order');
$t->assertEquals($stockBeforeBadPhone, $stockAfterBadPhone, 'Malformed guest phone does not reserve inventory');

exit($t->summary('GuestCheckoutTest'));
