<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$root = $t->rootDir();
$vnpHashSecret = (string) (getenv('VNPAY_HASH_SECRET') ?: 'qa_sandbox_hmac_secret_local_only_0123456789');

// 1. Verify Migration 002 Schema & InnoDB Conversions (F-08.1, F-08.2)
$myisamEngines = $t->pdo->query("
    SELECT TABLE_NAME, ENGINE
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('coupons','notification_queue','notification_templates','notification_settings','theme_presets')
")->fetchAll(PDO::FETCH_KEY_PAIR);

foreach (['coupons', 'notification_queue', 'notification_templates', 'notification_settings', 'theme_presets'] as $tbl) {
    $t->assertEquals('InnoDB', $myisamEngines[$tbl] ?? null, "F-08.1 Table {$tbl} uses InnoDB engine");
}

$notifReadsExists = (int) $t->pdo->query("
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notification_reads'
")->fetchColumn();
$t->assertEquals(1, $notifReadsExists, 'F-08.1 notification_reads table exists');

$userLogsDetails = (int) $t->pdo->query("
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_logs' AND COLUMN_NAME = 'details'
")->fetchColumn();
$t->assertEquals(1, $userLogsDetails, 'F-08.1 user_logs.details column exists');

$authHelperSrc = file_get_contents($root . '/app/Controllers/auth_helper.php');
$t->assertNotContains('CREATE TABLE IF NOT EXISTS admin_action_logs', $authHelperSrc, 'F-08.2 log_admin_action removes runtime DDL');
$t->assertNotContains('CREATE TABLE IF NOT EXISTS user_logs', $authHelperSrc, 'F-08.2 log_user_action removes runtime DDL');

// Seed QA users & products
$seller = $t->createTestUser('user', 'active');
$buyer = $t->createTestUser('user', 'active');
$buyer2 = $t->createTestUser('user', 'active');

$sellerJar = $t->newCookieJar('pay_seller');
$buyerJar = $t->newCookieJar('pay_buyer');
$t->loginViaHttp($seller['email'], $seller['password'], $sellerJar);
$t->loginViaHttp($buyer['email'], $buyer['password'], $buyerJar);

$prodSlug1 = 'qa-pay-' . bin2hex(random_bytes(4));
$prodSlug2 = 'qa-pay-' . bin2hex(random_bytes(4));
$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA Test Product A', ?, 'desc', 250000, 'good', 'active', 2)")
    ->execute([$seller['id'], $prodSlug1]);
$prodA = (int) $t->pdo->lastInsertId();

$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA Test Product B', ?, 'desc', 100000, 'good', 'active', 1)")
    ->execute([$seller['id'], $prodSlug2]);
$prodB = (int) $t->pdo->lastInsertId();

// Regression: MySQL evaluates UPDATE assignments left-to-right, so status must
// be decided before the quantity assignment changes stock_quantity.
$prodSlug3 = 'qa-stock-partial-' . bin2hex(random_bytes(4));
$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA Partial Stock Product', ?, 'desc', 100000, 'good', 'active', 3)")
    ->execute([$seller['id'], $prodSlug3]);
$prodPartial = (int) $t->pdo->lastInsertId();
$partialOrder = (new CheckoutOrderService($t->pdo))->createOrder((int) $buyer['id'], [
    ['product_id' => $prodPartial, 'quantity' => 2],
], [
    'payment_method' => 'cod',
    'shipping_name' => 'QA Guest',
    'shipping_phone' => '0900000003',
    'shipping_address' => 'QA stock address',
]);
$partialStock = $t->pdo->query("SELECT stock_quantity, status FROM products WHERE id = {$prodPartial}")->fetch(PDO::FETCH_ASSOC);
$t->assertEquals(1, (int) $partialStock['stock_quantity'], 'Inventory regression: checkout of 2 from 3 leaves exactly 1');
$t->assertEquals('active', $partialStock['status'], 'Inventory regression: partial checkout keeps remaining stock active');

// An admin-hidden product stays hidden when cancellation restores its reservation;
// repeating cancellation cannot restore the same reservation twice.
$t->pdo->prepare("UPDATE products SET status = 'inactive' WHERE id = ?")->execute([$prodPartial]);
$lifecycle = new OrderLifecycleService($t->pdo);
$cancelResult = $lifecycle->cancelOrder((int) $partialOrder['order_id'], (int) $buyer['id']);
$t->assertTrue($cancelResult['success'] ?? false, 'Inventory regression: pending COD order can be cancelled');
$restored = $t->pdo->query("SELECT stock_quantity, status FROM products WHERE id = {$prodPartial}")->fetch(PDO::FETCH_ASSOC);
$t->assertEquals(3, (int) $restored['stock_quantity'], 'Inventory regression: cancellation restores reserved quantity once');
$t->assertEquals('inactive', $restored['status'], 'Inventory regression: cancellation does not unhide an inactive product');
$replayedCancel = $lifecycle->cancelOrder((int) $partialOrder['order_id'], (int) $buyer['id']);
$t->assertTrue(!($replayedCancel['success'] ?? true), 'Inventory regression: cancellation replay is rejected');
$afterCancelReplay = (int) $t->pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodPartial}")->fetchColumn();
$t->assertEquals(3, $afterCancelReplay, 'Inventory regression: cancellation replay does not restock twice');

$couponCode = 'QA1ONCE_' . strtoupper(bin2hex(random_bytes(3)));
$t->pdo->prepare("INSERT INTO coupons (code, discount_type, discount_value, max_discount_amount, min_order_value, start_date, end_date, usage_limit, used_count, status) VALUES (?, 'fixed', 50000, 0, 200000, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 7 DAY), 1, 0, 1)")
    ->execute([$couponCode]);
$couponId = (int) $t->pdo->lastInsertId();

// 2. F-06.4: Cart self-purchase block + stock cap
$selfAdd = $t->postWithCsrf('api/cart', [
    'action' => 'add',
    'product_id' => $prodA,
    'quantity' => 1,
], $sellerJar);
$selfAddJson = json_decode($selfAdd['body'], true);
$t->assertTrue($selfAdd['status'] >= 400 && ($selfAddJson['success'] ?? true) === false, 'F-06.4 Seller blocked from adding own product to cart', 'status=' . $selfAdd['status'] . ' body=' . substr($selfAdd['body'], 0, 120));

$overAdd = $t->postWithCsrf('api/cart', [
    'action' => 'add',
    'product_id' => $prodA,
    'quantity' => 5,
], $buyerJar);
$overAddJson = json_decode($overAdd['body'], true);
$t->assertTrue($overAdd['status'] === 422 && ($overAddJson['success'] ?? true) === false, 'F-06.4 Buyer blocked from adding quantity exceeding stock_quantity', 'status=' . $overAdd['status']);

// Buyer adds valid quantity 1 of Product A & 1 of Product B (at added_price 250000 & 100000)
$okAddA = $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $prodA, 'quantity' => 1], $buyerJar);
$okAddJson = json_decode($okAddA['body'], true);
$t->assertTrue($okAddA['status'] === 200 && ($okAddJson['success'] ?? false) === true, 'F-06.4 Buyer adds active item cleanly to cart');

// Simulate stale lower added_price in cart_items to prove server uses LIVE products.price (250000)
$t->pdo->prepare("UPDATE cart_items SET added_price = 1000 WHERE product_id = ?")->execute([$prodA]);

// 3. F-06.1 & F-06.3: CheckoutOrderService enforces DB price, self-purchase block, stock lock & single-use coupon
$t->assertTrue(class_exists('CheckoutOrderService'), 'F-06.1 CheckoutOrderService class exists');
$t->assertTrue(class_exists('PaymentConfirmationService'), 'F-06.2 PaymentConfirmationService class exists');

if (class_exists('CheckoutOrderService') && class_exists('PaymentConfirmationService')) {
    $checkoutSvc = new CheckoutOrderService($t->pdo);
    $confirmSvc = new PaymentConfirmationService($t->pdo);
    $makeVnpayFixture = static function (int $buyerId, array $items, array $options) use ($checkoutSvc, $t): array {
        // Keep callback coverage on explicitly constructed historical payment rows.
        $options['payment_method'] = 'cod';
        $order = $checkoutSvc->createOrder($buyerId, $items, $options);
        $t->pdo->prepare("UPDATE orders SET payment_method='vnpay', payment_status='pending', inventory_state='reserved' WHERE id=?")
            ->execute([(int) $order['order_id']]);
        return $order;
    };

    // Self-purchase blocked at service level too
    $selfThrown = false;
    try {
        $checkoutSvc->createOrder($seller['id'], [['product_id' => $prodA, 'quantity' => 1]], [
            'payment_method' => 'cod',
            'shipping_address' => '123 QA',
            'shipping_phone' => '0900000001',
        ]);
    } catch (Throwable $e) {
        $selfThrown = true;
    }
    $t->assertTrue($selfThrown, 'F-06.1 CheckoutOrderService rejects seller self-purchase');

    // Buyer places order with prodA qty=2 (subtotal = 500000) + coupon 50000 => total 450000 (ignores any client price)
    $orderResult = $makeVnpayFixture($buyer['id'], [['product_id' => $prodA, 'quantity' => 2]], [
        'coupon_code' => $couponCode,
        'shipping_address' => '456 Buyer St',
        'shipping_phone' => '0900000002',
    ]);
    $t->assertEquals(500000, (int) ($orderResult['subtotal_amount'] ?? 0), 'F-06.1 Checkout computes subtotal from live DB products.price (ignoring tampered cart_items.added_price)');
    $t->assertEquals(50000, (int) ($orderResult['discount_amount'] ?? 0), 'F-06.3 Coupon discount applied cleanly');
    $t->assertEquals(450000, (int) ($orderResult['total_amount'] ?? 0), 'F-06.1 Final order total_amount = subtotal - discount');

    // Coupon usage_limit = 1 must now reject buyer2 attempting to reuse exhausted coupon
    $couponExhausted = false;
    try {
        $checkoutSvc->createOrder($buyer2['id'], [['product_id' => $prodB, 'quantity' => 1]], [
            'payment_method' => 'cod',
            'coupon_code' => $couponCode,
            'shipping_address' => '789 Buyer2 St',
            'shipping_phone' => '0900000003',
        ]);
    } catch (Throwable $e) {
        $couponExhausted = true;
    }
    $t->assertTrue($couponExhausted, 'F-06.3 Exhausted coupon (usage_limit=1) rejected for second concurrent/sequential order');
    $usedCountNow = (int) $t->pdo->query("SELECT used_count FROM coupons WHERE id = {$couponId}")->fetchColumn();
    $t->assertEquals(1, $usedCountNow, 'F-06.3 coupons.used_count stays strictly capped at 1');

    // 4. F-06.2: VNPay IPN HMAC, exact vnp_Amount check, atomic stock/sold & idempotency
    $orderNumber = (string) $orderResult['order_number'];

    $buildSignedParams = static function (array $params) use ($vnpHashSecret): array {
        ksort($params);
        $hashData = '';
        $i = 0;
        foreach ($params as $k => $v) {
            $hashData .= ($i === 1 ? '&' : '') . urlencode((string) $k) . '=' . urlencode((string) $v);
            $i = 1;
        }
        $params['vnp_SecureHash'] = hash_hmac('sha512', $hashData, $vnpHashSecret);
        return $params;
    };

    // Late payment after reservation expiry exercises the payment service's
    // second stock-decrement path against the same 3−2 partial-stock case.
    $prodSlug4 = 'qa-stock-late-pay-' . bin2hex(random_bytes(4));
    $t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA Late Payment Stock Product', ?, 'desc', 100000, 'good', 'active', 3)")
        ->execute([$seller['id'], $prodSlug4]);
    $prodLatePay = (int) $t->pdo->lastInsertId();
    $latePaymentOrder = $makeVnpayFixture((int) $buyer2['id'], [
        ['product_id' => $prodLatePay, 'quantity' => 2],
    ], [
        'shipping_address' => 'QA late payment address',
        'shipping_phone' => '0900000004',
    ]);
    $t->pdo->prepare('UPDATE orders SET reservation_expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?')->execute([(int) $latePaymentOrder['order_id']]);
    $t->assertEquals(1, $lifecycle->expireStaleReservations([$prodLatePay]), 'Inventory regression: expired payment reservation releases once');
    $latePaymentParams = $buildSignedParams([
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => (string) (200000 * 100),
        'vnp_TxnRef' => (string) $latePaymentOrder['order_number'],
        'vnp_ResponseCode' => '00',
        'vnp_TransactionNo' => '14999900',
        'vnp_BankCode' => 'NCB',
    ]);
    $latePaymentResult = $confirmSvc->processVnpayCallback($latePaymentParams, $vnpHashSecret);
    $t->assertEquals('00', $latePaymentResult['RspCode'] ?? null, 'Inventory regression: late VNPay payment can fulfill released stock');
    $latePaymentStock = $t->pdo->query("SELECT stock_quantity, status FROM products WHERE id = {$prodLatePay}")->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals(1, (int) $latePaymentStock['stock_quantity'], 'Inventory regression: late payment checkout of 2 from 3 leaves exactly 1');
    $t->assertEquals('active', $latePaymentStock['status'], 'Inventory regression: late partial payment keeps remaining stock active');

    // 4a. Tampered vnp_Amount (4500 instead of 45000000) with valid HMAC -> RspCode 04
    $tamperedAmtParams = $buildSignedParams([
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => '4500',
        'vnp_TxnRef' => $orderNumber,
        'vnp_ResponseCode' => '00',
        'vnp_TransactionNo' => '14999901',
        'vnp_BankCode' => 'NCB',
    ]);
    $ipnTamperResp = $t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($tamperedAmtParams));
    $ipnTamperJson = json_decode($ipnTamperResp['body'], true);
    $t->assertEquals('04', $ipnTamperJson['RspCode'] ?? null, 'F-06.2 VNPay IPN rejects mismatched vnp_Amount with RspCode 04');
    $orderStatusAfterTamper = (string) $t->pdo->query("SELECT payment_status FROM orders WHERE order_number = " . $t->pdo->quote($orderNumber))->fetchColumn();
    $t->assertEquals('pending', $orderStatusAfterTamper, 'F-06.2 Tampered IPN leaves order payment_status pending');

    // 4b. Invalid signature -> RspCode 97
    $badSigParams = $tamperedAmtParams;
    $badSigParams['vnp_Amount'] = (string) (450000 * 100);
    $badSigParams['vnp_SecureHash'] = str_repeat('0', 128);
    $ipnBadSigResp = $t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($badSigParams));
    $ipnBadSigJson = json_decode($ipnBadSigResp['body'], true);
    $t->assertEquals('97', $ipnBadSigJson['RspCode'] ?? null, 'F-06.2 VNPay IPN rejects invalid HMAC signature with RspCode 97');

    // 4c. Valid IPN -> RspCode 00, payment_status=paid, stock_quantity 2->0, status='sold', cart cleaned
    $validIpnParams = $buildSignedParams([
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => (string) (450000 * 100),
        'vnp_TxnRef' => $orderNumber,
        'vnp_ResponseCode' => '00',
        'vnp_TransactionNo' => '14999902',
        'vnp_BankCode' => 'NCB',
    ]);
    $ipnOkResp = $t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($validIpnParams));
    $ipnOkJson = json_decode($ipnOkResp['body'], true);
    $t->assertEquals('00', $ipnOkJson['RspCode'] ?? null, 'F-06.2 Valid VNPay IPN confirms order with RspCode 00', 'body=' . $ipnOkResp['body']);

    $prodAfter = $t->pdo->query("SELECT stock_quantity, status FROM products WHERE id = {$prodA}")->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals(0, (int) $prodAfter['stock_quantity'], 'F-06.2 Product A stock_quantity decremented atomically 2 -> 0');
    $t->assertEquals('sold', $prodAfter['status'], 'F-06.2 Product A transitions to status=sold when stock reaches 0');

    // 4d. Duplicate IPN replay -> RspCode 02 idempotent, stock stays 0
    $ipnReplayResp = $t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($validIpnParams));
    $ipnReplayJson = json_decode($ipnReplayResp['body'], true);
    $t->assertEquals('02', $ipnReplayJson['RspCode'] ?? null, 'F-06.2 Duplicate VNPay IPN replay returns idempotent RspCode 02');
    $stockAfterReplay = (int) $t->pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodA}")->fetchColumn();
    $t->assertEquals(0, $stockAfterReplay, 'F-06.2 Duplicate IPN does not double-decrement stock');

    // 5. HTTP POST payment/vnpay/create computes total_amount strictly from DB products.price even if client sends tampered amount
    $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $prodB, 'quantity' => 1], $buyerJar);
    $stockBeforeRejectedVnpay = (int) $t->pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodB}")->fetchColumn();
    $httpOrderResp = $t->postWithCsrf('payment/vnpay/create', [
        'order_id' => 'ORDHTTP_' . strtoupper(bin2hex(random_bytes(3))),
        'order_desc' => 'QA HTTP Order',
        'amount' => '1', // Tampered client field
        'payment_method' => 'vnpay',
        'txt_billing_fullname' => 'QA Buyer',
        'txt_billing_mobile' => '0900000002',
        'specific_address' => '100 QA Ave',
        'txt_inv_addr1' => '100 QA Ave',
        'txt_bill_city' => 'HCM',
    ], $buyerJar);
    $httpOrderJson = json_decode($httpOrderResp['body'], true);
    $t->assertEquals(400, $httpOrderResp['status'], 'F-06.1 HTTP POST /payment/vnpay/create rejects public VNPay checkout');
    $t->assertEquals('99', $httpOrderJson['code'] ?? null, 'F-06.1 Rejected VNPay request returns checkout error contract');
    $t->assertEquals($stockBeforeRejectedVnpay, (int) $t->pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodB}")->fetchColumn(), 'Rejected HTTP VNPay does not mutate inventory');
}

// Cleanup
$t->pdo->prepare("DELETE ci FROM cart_items ci JOIN carts c ON ci.cart_id = c.id WHERE c.user_id IN (?, ?, ?)")->execute([$seller['id'], $buyer['id'], $buyer2['id']]);
$t->pdo->prepare("DELETE FROM carts WHERE user_id IN (?, ?, ?)")->execute([$seller['id'], $buyer['id'], $buyer2['id']]);
$t->pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$seller['id']]);
$t->pdo->prepare("DELETE FROM orders WHERE buyer_id IN (?, ?)")->execute([$buyer['id'], $buyer2['id']]);
$t->pdo->prepare("DELETE FROM coupons WHERE id = ?")->execute([$couponId]);
$t->pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([(int) $partialOrder['order_id']]);
$t->pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([(int) $latePaymentOrder['order_id']]);
$t->pdo->prepare("DELETE FROM products WHERE id IN (?, ?, ?, ?)")->execute([$prodA, $prodB, $prodPartial, $prodLatePay]);
$t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?)")->execute([$seller['id'], $buyer['id'], $buyer2['id']]);

exit($t->summary('PaymentAndInventoryTest'));
