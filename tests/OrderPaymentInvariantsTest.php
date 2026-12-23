<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/Services/CheckoutOrderService.php';
require_once __DIR__ . '/../app/Services/PaymentConfirmationService.php';
require_once __DIR__ . '/../app/Services/OrderLifecycleService.php';

$t = new TestHarness();
$pdo = $t->pdo;
$vnpHashSecret = (string) (getenv('VNPAY_HASH_SECRET') ?: 'qa_sandbox_hmac_secret_local_only_0123456789');
$catId = (int) $pdo->query("SELECT id FROM categories ORDER BY id ASC LIMIT 1")->fetchColumn();

$signVnp = static function (array $params) use ($vnpHashSecret): array {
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

$runMultiPost = static function (array $jobs) use ($t): array {
    $mh = curl_multi_init();
    $handles = [];
    foreach ($jobs as $idx => $job) {
        $url = rtrim($t->baseUrl, '/') . '/' . ltrim($job['path'], '/');
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($job['body']));
        curl_setopt($ch, CURLOPT_COOKIEJAR, $job['jar']);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $job['jar']);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['X-CSRF-Token: ' . $job['csrf'], 'X-Requested-With: XMLHttpRequest']);
        curl_multi_add_handle($mh, $ch);
        $handles[$idx] = $ch;
    }
    $running = 0;
    do {
        curl_multi_exec($mh, $running);
        if ($running > 0) {
            curl_multi_select($mh, 0.05);
        }
    } while ($running > 0);
    $results = [];
    foreach ($handles as $idx => $ch) {
        $raw = (string) curl_multi_getcontent($ch);
        $hSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $results[$idx] = [
            'status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'body' => substr($raw, $hSize),
        ];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $results;
};

$runMultiGet = static function (array $urls): array {
    $mh = curl_multi_init();
    $handles = [];
    foreach ($urls as $idx => $url) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_multi_add_handle($mh, $ch);
        $handles[$idx] = $ch;
    }
    $running = 0;
    do {
        curl_multi_exec($mh, $running);
        if ($running > 0) {
            curl_multi_select($mh, 0.05);
        }
    } while ($running > 0);
    $results = [];
    foreach ($handles as $idx => $ch) {
        $results[$idx] = [
            'status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'body' => (string) curl_multi_getcontent($ch),
        ];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $results;
};

$createdUsers = [];
$createdProds = [];
$createdCoupons = [];
$createdOrders = [];

$makeUser = static function (string $role = 'user') use ($t, &$createdUsers): array {
    $u = $t->createTestUser($role, 'active');
    $createdUsers[] = $u['id'];
    return $u;
};

$makeProduct = static function (int $sellerId, int $price, int $stock, string $title) use ($pdo, $catId, &$createdProds): int {
    $slug = 'inv-p-' . bin2hex(random_bytes(4));
    $pdo->prepare(
        "INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity, created_at)
         VALUES (?, ?, ?, ?, 'Invariant test product', ?, 'good', 'active', ?, NOW())"
    )->execute([$sellerId, $catId, $title, $slug, $price, $stock]);
    $id = (int) $pdo->lastInsertId();
    $createdProds[] = $id;
    return $id;
};

$makeCoupon = static function (string $type, float $val, int $limit = 1) use ($pdo, &$createdCoupons): array {
    $code = 'INV' . strtoupper(bin2hex(random_bytes(3)));
    $pdo->prepare(
        "INSERT INTO coupons (code, discount_type, discount_value, max_discount_amount, min_order_value, start_date, end_date, usage_limit, used_count, status)
         VALUES (?, ?, ?, 0, 0, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 1 DAY), ?, 0, 1)"
    )->execute([$code, $type, $val, $limit]);
    $id = (int) $pdo->lastInsertId();
    $createdCoupons[] = $id;
    return ['id' => $id, 'code' => $code];
};

$seller = $makeUser('user');
$admin = $makeUser('admin');
$checkoutSvc = new CheckoutOrderService($pdo);
$lifecycleSvc = new OrderLifecycleService($pdo);

try {
    // 1. RA-01: Zero-total VNPay coupon order settles atomically, cancels safely without stock inflation, rejects duplicate cancel
    $buyer1 = $makeUser();
    $prod1 = $makeProduct($seller['id'], 100000, 1, 'RA01 Zero Total Product');
    $cp1 = $makeCoupon('fixed', 100000, 2);
    $jar1 = $t->newCookieJar('inv_b1');
    $t->loginViaHttp($buyer1['email'], $buyer1['password'], $jar1);
    $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $prod1, 'quantity' => 1], $jar1);

    $r1 = $t->postWithCsrf('payment/vnpay/create', [
        'payment_method' => 'cod',
        'coupon_code' => $cp1['code'],
        'txt_billing_fullname' => 'Buyer One',
        'txt_billing_mobile' => '0900000001',
        'specific_address' => '1 Test St',
        'city_name' => 'HCM',
    ], $jar1, ['X-Requested-With: XMLHttpRequest']);
    $j1 = json_decode($r1['body'], true);
    $t->assertTrue($r1['status'] === 200 && ($j1['code'] ?? '') === '00', 'RA-01 Zero-total VNPay order created HTTP 200');
    $ord1Num = (string) ($j1['order_number'] ?? '');
    $ord1Row = $pdo->query("SELECT * FROM orders WHERE order_number = " . $pdo->quote($ord1Num))->fetch(PDO::FETCH_ASSOC);
    if ($ord1Row) {
        $createdOrders[] = (int) $ord1Row['id'];
    }
    $t->assertEquals('paid', $ord1Row['payment_status'] ?? null, 'RA-01 Zero-total order marks payment_status=paid');
    $t->assertEquals('confirmed', $ord1Row['status'] ?? null, 'RA-01 Zero-total order marks status=confirmed');
    $t->assertEquals('committed', $ord1Row['inventory_state'] ?? null, 'RA-01 Zero-total order marks inventory_state=committed');
    $t->assertEquals(1, (int) ($ord1Row['coupon_consumed'] ?? 0), 'RA-01 Zero-total order marks coupon_consumed=1');
    $stock1AfterCreate = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod1}")->fetchColumn();
    $t->assertEquals(0, $stock1AfterCreate, 'RA-01 Zero-total order deducts stock 1 -> 0 on creation');

    $wrongOwnerCancel = $lifecycleSvc->cancelOrder((int) ($ord1Row['id'] ?? 0), (int) $seller['id']);
    $t->assertTrue(($wrongOwnerCancel['success'] ?? true) === false, 'RA-01 A different buyer cannot cancel the order');
    $c1 = $lifecycleSvc->cancelOrder((int) ($ord1Row['id'] ?? 0), (int) $buyer1['id']);
    $t->assertTrue(($c1['success'] ?? false) === true, 'RA-01 OrderLifecycleService cancels zero-total confirmed order');
    $retiredCancelApi = $t->httpRequest('POST', 'api/orders/cancel', ['order_id' => (int) ($ord1Row['id'] ?? 0)], $jar1);
    $t->assertEquals(404, $retiredCancelApi['status'], 'RA-01 Retired /api/orders/cancel returns 404 to logged-in buyer');
    $ord1AfterCancel = $pdo->query("SELECT status, inventory_state, coupon_consumed FROM orders WHERE id = " . (int) ($ord1Row['id'] ?? 0))->fetch(PDO::FETCH_ASSOC);
    $prod1AfterCancel = $pdo->query("SELECT stock_quantity, status FROM products WHERE id = {$prod1}")->fetch(PDO::FETCH_ASSOC);
    $cp1AfterCancel = (int) $pdo->query("SELECT used_count FROM coupons WHERE id = {$cp1['id']}")->fetchColumn();
    $t->assertEquals('cancelled', $ord1AfterCancel['status'] ?? null, 'RA-01 Cancelled order status=cancelled');
    $t->assertEquals('released', $ord1AfterCancel['inventory_state'] ?? null, 'RA-01 Cancelled order sets inventory_state=released');
    $t->assertEquals(0, (int) ($ord1AfterCancel['coupon_consumed'] ?? -1), 'RA-01 Cancelled order sets coupon_consumed=0');
    $t->assertEquals(1, (int) ($prod1AfterCancel['stock_quantity'] ?? -1), 'RA-01 Cancel restores stock strictly 0 -> 1 (never 2)');
    $t->assertEquals('active', $prod1AfterCancel['status'] ?? null, 'RA-01 Cancel restores product status sold -> active');
    $t->assertEquals(0, $cp1AfterCancel, 'RA-01 Cancel releases coupon used_count 1 -> 0');

    $wrongOwnerReorder = $lifecycleSvc->reorder((int) ($ord1Row['id'] ?? 0), (int) $seller['id']);
    $t->assertTrue(($wrongOwnerReorder['success'] ?? true) === false, 'RA-01 A different buyer cannot reorder the order');
    if (session_status() === PHP_SESSION_NONE) session_start();
    $previousSessionUserId = $_SESSION['user_id'] ?? null;
    $_SESSION['user_id'] = (int) $buyer1['id'];
    try {
        $reorderResult = $lifecycleSvc->reorder((int) ($ord1Row['id'] ?? 0), (int) $buyer1['id']);
    } finally {
        if ($previousSessionUserId === null) unset($_SESSION['user_id']);
        else $_SESSION['user_id'] = $previousSessionUserId;
    }
    $t->assertTrue(($reorderResult['success'] ?? false) === true, 'RA-01 OrderLifecycleService reorders available stock to buyer cart');
    $retiredReorderApi = $t->httpRequest('POST', 'api/orders/reorder', ['order_id' => (int) ($ord1Row['id'] ?? 0)], $jar1);
    $t->assertEquals(404, $retiredReorderApi['status'], 'RA-01 Retired /api/orders/reorder returns 404 to logged-in buyer');

    // Duplicate cancel rejected & stock remains 1
    $c1Dup = $lifecycleSvc->cancelOrder((int) ($ord1Row['id'] ?? 0), (int) $buyer1['id']);
    $stock1AfterDup = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod1}")->fetchColumn();
    $t->assertTrue(($c1Dup['success'] ?? true) === false, 'Duplicate cancel is rejected by OrderLifecycleService');
    $t->assertEquals(1, $stock1AfterDup, 'Duplicate cancel does not double-restore stock');

    // 2. RA-02 Client order_id injection rejected & hard 15-min VNPay reservation blocks second buyer on last unit
    $buyer2a = $makeUser();
    $buyer2b = $makeUser();
    $prod2 = $makeProduct($seller['id'], 220000, 1, 'RA02 Reserved Last Unit');
    $jar2a = $t->newCookieJar('inv_b2a');
    $jar2b = $t->newCookieJar('inv_b2b');
    $t->loginViaHttp($buyer2a['email'], $buyer2a['password'], $jar2a);
    $t->loginViaHttp($buyer2b['email'], $buyer2b['password'], $jar2b);
    $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $prod2, 'quantity' => 1], $jar2a);
    $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $prod2, 'quantity' => 1], $jar2b);

    $r2a = $t->postWithCsrf('payment/vnpay/create', [
        'payment_method' => 'cod',
        'order_id' => 'SPOOFED_CLIENT_ID_999',
        'txt_billing_fullname' => 'Buyer 2A',
        'txt_billing_mobile' => '0900000002',
        'specific_address' => '2 Test St',
        'city_name' => 'HCM',
    ], $jar2a, ['X-Requested-With: XMLHttpRequest']);
    $j2a = json_decode($r2a['body'], true);
    $ord2aNum = (string) ($j2a['order_number'] ?? '');
    $t->assertTrue($r2a['status'] === 200 && $ord2aNum !== '' && $ord2aNum !== 'SPOOFED_CLIENT_ID_999', 'RA-02 Server ignores client order_id and generates server order_number', 'ord=' . $ord2aNum);
    $ord2aRow = $pdo->query("SELECT * FROM orders WHERE order_number = " . $pdo->quote($ord2aNum))->fetch(PDO::FETCH_ASSOC);
    if ($ord2aRow) {
        $createdOrders[] = (int) $ord2aRow['id'];
    }
    $t->assertEquals('reserved', $ord2aRow['inventory_state'] ?? null, 'RA-02 COD order reserves stock for fulfillment');
    $t->assertEquals(0, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod2}")->fetchColumn(), 'RA-02 COD order commits stock 1 -> 0');

    // Second buyer attempts COD checkout while unit is reserved -> must fail 400
    $r2b = $t->postWithCsrf('payment/vnpay/create', [
        'payment_method' => 'cod',
        'txt_billing_fullname' => 'Buyer 2B',
        'txt_billing_mobile' => '0900000003',
        'specific_address' => '3 Test St',
        'city_name' => 'HCM',
    ], $jar2b, ['X-Requested-With: XMLHttpRequest']);
    $t->assertEquals(400, $r2b['status'], 'RA-02 Second buyer blocked after COD consumed the final unit');

    // 3. Payment failure (vnp_ResponseCode=24) releases reserved stock & coupon cleanly, replay returns 02
    $cp3 = $makeCoupon('fixed', 20000, 1);
    $prod3 = $makeProduct($seller['id'], 120000, 1, 'Failed IPN Release Product');
    $ord3 = $checkoutSvc->createOrder($buyer2a['id'], [['product_id' => $prod3, 'quantity' => 1]], [
        'payment_method' => 'vnpay',
        'coupon_code' => $cp3['code'],
        'shipping_address' => '3 Test St',
        'shipping_phone' => '0900000003',
    ]);
    $createdOrders[] = (int) $ord3['order_id'];
    $failIpn = $signVnp([
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => (string) (100000 * 100),
        'vnp_TxnRef' => $ord3['order_number'],
        'vnp_ResponseCode' => '24',
        'vnp_TransactionNo' => '77000001',
    ]);
    $failResp = $t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($failIpn));
    $failJson = json_decode($failResp['body'], true);
    $t->assertEquals('00', $failJson['RspCode'] ?? null, 'Failed VNPay IPN returns ACK RspCode 00');
    $ord3After = $pdo->query("SELECT status, payment_status, inventory_state, coupon_consumed FROM orders WHERE id = {$ord3['order_id']}")->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals('failed', $ord3After['status'] ?? null, 'Failed IPN marks order status=failed');
    $t->assertEquals('released', $ord3After['inventory_state'] ?? null, 'Failed IPN marks inventory_state=released');
    $t->assertEquals(0, (int) ($ord3After['coupon_consumed'] ?? -1), 'Failed IPN marks coupon_consumed=0');
    $t->assertEquals(1, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod3}")->fetchColumn(), 'Failed IPN restores stock 0 -> 1');
    $t->assertEquals('active', (string) $pdo->query("SELECT status FROM products WHERE id = {$prod3}")->fetchColumn(), 'Failed IPN restores product active');
    $t->assertEquals(0, (int) $pdo->query("SELECT used_count FROM coupons WHERE id = {$cp3['id']}")->fetchColumn(), 'Failed IPN releases coupon used_count 1 -> 0');

    // Replay of failed IPN returns 02 without extra mutations
    $failReplay = json_decode($t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($failIpn))['body'], true);
    $t->assertEquals('02', $failReplay['RspCode'] ?? null, 'Replay of failed IPN returns RspCode 02');
    $t->assertEquals(1, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod3}")->fetchColumn(), 'Failed IPN replay does not alter stock');

    // Keep callback and expiration invariants on an actual historical VNPay service fixture.
    $prod2Vnpay = $makeProduct($seller['id'], 220000, 1, 'Historical VNPay Expiry Product');
    $ord2Vnpay = $checkoutSvc->createOrder($buyer2a['id'], [['product_id' => $prod2Vnpay, 'quantity' => 1]], [
        'payment_method' => 'vnpay', 'shipping_address' => 'Historical VNPay St', 'shipping_phone' => '0900000098',
    ]);
    $createdOrders[] = (int) $ord2Vnpay['order_id'];

    // 4. Amount mismatch on active VNPay order -> RspCode 04 & state remains pending/reserved
    $tamperIpn = $signVnp([
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => '100',
        'vnp_TxnRef' => $ord2Vnpay['order_number'],
        'vnp_ResponseCode' => '00',
        'vnp_TransactionNo' => '77000002',
    ]);
    $tamperJson = json_decode($t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($tamperIpn))['body'], true);
    $t->assertEquals('04', $tamperJson['RspCode'] ?? null, 'Tampered vnp_Amount returns RspCode 04');
    $ord2aState = $pdo->query("SELECT payment_status, inventory_state FROM orders WHERE order_number = " . $pdo->quote($ord2Vnpay['order_number']))->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals('pending', $ord2aState['payment_status'] ?? null, 'Tampered amount keeps payment_status=pending');
    $t->assertEquals('reserved', $ord2aState['inventory_state'] ?? null, 'Tampered amount keeps inventory_state=reserved');

    // 5. Reservation expiration + Late successful payment when stock IS available
    $pdo->prepare("UPDATE orders SET reservation_expires_at = DATE_SUB(NOW(), INTERVAL 20 MINUTE) WHERE id = ?")->execute([$ord2Vnpay['order_id']]);
    $expiredCount = method_exists($lifecycleSvc, 'expireStaleReservations') ? $lifecycleSvc->expireStaleReservations([$prod2Vnpay]) : 0;
    $t->assertTrue($expiredCount >= 1, 'Reservation expiration marks stale VNPay order expired');
    $ord2aExp = $pdo->query("SELECT status, inventory_state FROM orders WHERE id = {$ord2Vnpay['order_id']}")->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals('expired', $ord2aExp['status'] ?? null, 'Expired order status=expired');
    $t->assertEquals('released', $ord2aExp['inventory_state'] ?? null, 'Expired order inventory_state=released');
    $t->assertEquals(1, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod2Vnpay}")->fetchColumn(), 'Expired VNPay fixture releases stock 0 -> 1');

    // Late valid paid IPN arrives while stock IS available -> fulfills & commits stock again
    $lateOkIpn = $signVnp([
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => (string) (220000 * 100),
        'vnp_TxnRef' => $ord2Vnpay['order_number'],
        'vnp_ResponseCode' => '00',
        'vnp_TransactionNo' => '77000003',
    ]);
    $lateOkJson = json_decode($t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($lateOkIpn))['body'], true);
    $t->assertEquals('00', $lateOkJson['RspCode'] ?? null, 'Late paid IPN when stock available returns RspCode 00');
    $ord2aLate = $pdo->query("SELECT status, payment_status, inventory_state FROM orders WHERE id = {$ord2Vnpay['order_id']}")->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals('paid', $ord2aLate['payment_status'] ?? null, 'Late available IPN sets payment_status=paid');
    $t->assertEquals('success', $ord2aLate['status'] ?? null, 'Late available IPN sets status=success');
    $t->assertEquals('committed', $ord2aLate['inventory_state'] ?? null, 'Late available IPN sets inventory_state=committed');
    $t->assertEquals(0, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod2Vnpay}")->fetchColumn(), 'Late available IPN re-deducts stock 1 -> 0');

    // 6. Late successful payment when inventory can NO LONGER be fulfilled -> paid + reconciliation_required + never negative stock
    $prod6 = $makeProduct($seller['id'], 180000, 1, 'Late Oversell Reconciliation');
    $ord6a = $checkoutSvc->createOrder($buyer2a['id'], [['product_id' => $prod6, 'quantity' => 1]], [
        'payment_method' => 'vnpay',
        'shipping_address' => '6A St',
        'shipping_phone' => '0900000006',
    ]);
    $createdOrders[] = (int) $ord6a['order_id'];
    $pdo->prepare("UPDATE orders SET reservation_expires_at = DATE_SUB(NOW(), INTERVAL 20 MINUTE) WHERE id = ?")->execute([$ord6a['order_id']]);
    // Buyer B checks out via lazy expiration recovery and purchases last unit via COD
    $ord6b = $checkoutSvc->createOrder($buyer2b['id'], [['product_id' => $prod6, 'quantity' => 1]], [
        'payment_method' => 'cod',
        'shipping_address' => '6B St',
        'shipping_phone' => '0900000007',
    ]);
    $createdOrders[] = (int) $ord6b['order_id'];

    // Buyer A's late valid VNPay IPN 00 arrives when stock is 0
    $lateUnavailIpn = $signVnp([
        'vnp_TmnCode' => 'QA_SANDBOX_TMN',
        'vnp_Amount' => (string) (180000 * 100),
        'vnp_TxnRef' => $ord6a['order_number'],
        'vnp_ResponseCode' => '00',
        'vnp_TransactionNo' => '77000004',
    ]);
    $lateUnavailJson = json_decode($t->httpRequest('GET', 'webhooks/vnpay/ipn?' . http_build_query($lateUnavailIpn))['body'], true);
    $t->assertEquals('00', $lateUnavailJson['RspCode'] ?? null, 'Late unfulfillable paid IPN returns RspCode 00 (never 99)');
    $ord6aAfter = $pdo->query("SELECT status, payment_status, inventory_state FROM orders WHERE id = {$ord6a['order_id']}")->fetch(PDO::FETCH_ASSOC);
    $stock6After = (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prod6}")->fetchColumn();
    $t->assertEquals('paid', $ord6aAfter['payment_status'] ?? null, 'Late unfulfillable paid IPN records payment_status=paid');
    $t->assertEquals('reconciliation_required', $ord6aAfter['status'] ?? null, 'Late unfulfillable paid IPN sets status=reconciliation_required');
    $t->assertEquals('released', $ord6aAfter['inventory_state'] ?? null, 'Late unfulfillable paid IPN keeps inventory_state=released');
    $t->assertEquals(0, $stock6After, 'Late unfulfillable paid IPN keeps stock_quantity >= 0 (never negative)');

    // 7. Parallel checkout (8 simultaneous VNPay sessions on stock=1)
    $prodPar = $makeProduct($seller['id'], 150000, 1, 'Parallel VNPay Race');
    $jobsPar = [];
    for ($i = 0; $i < 8; $i++) {
        $u = $makeUser();
        $jar = $t->newCookieJar("par_vnp_{$i}");
        $t->loginViaHttp($u['email'], $u['password'], $jar);
        $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $prodPar, 'quantity' => 1], $jar);
        $jobsPar[] = [
            'path' => 'payment/vnpay/create',
            'jar' => $jar,
            'csrf' => $t->fetchCsrfToken($jar, 'checkout'),
            'body' => [
                'payment_method' => 'cod',
                'txt_billing_fullname' => "Par Buyer {$i}",
                'txt_billing_mobile' => '090000001' . $i,
                'specific_address' => '7 Par St',
                'city_name' => 'HCM',
            ],
        ];
    }
    $parResults = $runMultiPost($jobsPar);
    $parWins = 0;
    $winOrdNum = '';
    foreach ($parResults as $pr) {
        $pj = json_decode($pr['body'], true);
        if ($pr['status'] === 200 && ($pj['code'] ?? '') === '00') {
            $parWins++;
            $winOrdNum = (string) ($pj['order_number'] ?? '');
            if ($winOrdNum !== '') {
                $oid = (int) $pdo->query("SELECT id FROM orders WHERE order_number = " . $pdo->quote($winOrdNum))->fetchColumn();
                if ($oid > 0) $createdOrders[] = $oid;
            }
        }
    }
    $t->assertEquals(1, $parWins, 'Parallel 8-session COD checkout on stock=1 yields strictly 1 winner');
    $t->assertEquals(0, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodPar}")->fetchColumn(), 'Parallel COD stock stays strictly 0');

    // 8. Concurrent IPN replay still exercises a historical VNPay service fixture.
    $prodIpnPar = $makeProduct($seller['id'], 150000, 1, 'Parallel Historical VNPay Callback');
    $ipnParOrder = $checkoutSvc->createOrder((int) $buyer2a['id'], [['product_id' => $prodIpnPar, 'quantity' => 1]], [
        'payment_method' => 'vnpay', 'shipping_address' => 'Historical IPN St', 'shipping_phone' => '0900000099',
    ]);
    $createdOrders[] = (int) $ipnParOrder['order_id'];
    if ($ipnParOrder['order_number'] !== '') {
        $ipnUrl = rtrim($t->baseUrl, '/') . '/webhooks/vnpay/ipn?' . http_build_query($signVnp([
            'vnp_TmnCode' => 'QA_SANDBOX_TMN',
            'vnp_Amount' => (string) (150000 * 100),
            'vnp_TxnRef' => $ipnParOrder['order_number'],
            'vnp_ResponseCode' => '00',
            'vnp_TransactionNo' => '77000005',
        ]));
        $ipnReplays = $runMultiGet(array_fill(0, 8, $ipnUrl));
        $cnt00 = 0;
        $cnt02 = 0;
        foreach ($ipnReplays as $ir) {
            $ij = json_decode($ir['body'], true);
            if (($ij['RspCode'] ?? '') === '00') $cnt00++;
            if (($ij['RspCode'] ?? '') === '02') $cnt02++;
        }
        $t->assertEquals(1, $cnt00, 'Concurrent 8x IPN replay returns exactly 1 RspCode 00');
        $t->assertEquals(7, $cnt02, 'Concurrent 8x IPN replay returns 7 idempotent RspCode 02');
        $t->assertEquals(0, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodIpnPar}")->fetchColumn(), 'Concurrent IPN replay never double-decrements stock');
    }

    // 9. Transaction rollback on invalid second item in multi-item checkout
    $prodRb = $makeProduct($seller['id'], 100000, 2, 'Rollback Valid Item');
    $cpRb = $makeCoupon('fixed', 10000, 1);
    $rbCaught = false;
    $ordersCountBefore = (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    try {
        $checkoutSvc->createOrder($buyer2a['id'], [
            ['product_id' => $prodRb, 'quantity' => 1],
            ['product_id' => 99999999, 'quantity' => 1],
        ], [
            'payment_method' => 'cod',
            'coupon_code' => $cpRb['code'],
            'shipping_address' => 'RB St',
            'shipping_phone' => '0900000009',
        ]);
    } catch (Throwable $e) {
        $rbCaught = true;
    }
    $t->assertTrue($rbCaught, 'Multi-item invalid order throws and rolls back');
    $t->assertEquals($ordersCountBefore, (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn(), 'Rollback leaves zero orphan orders');
    $t->assertEquals(2, (int) $pdo->query("SELECT stock_quantity FROM products WHERE id = {$prodRb}")->fetchColumn(), 'Rollback keeps stock_quantity=2 unchanged');
    $t->assertEquals(0, (int) $pdo->query("SELECT used_count FROM coupons WHERE id = {$cpRb['id']}")->fetchColumn(), 'Rollback keeps coupon used_count=0 unchanged');

    // 10. Cron /cron/expire-orders enforces CRON_SECRET_KEY & executes cleanly with valid token
    $cronDenied = $t->httpRequest('GET', 'cron/expire-orders?secret_key=invalid');
    $t->assertEquals(403, $cronDenied['status'], 'Cron /cron/expire-orders rejects wrong secret_key (403)');
    $cronKey = (string) (getenv('CRON_SECRET_KEY') ?: 'qa_local_cron_secret_only');
    $cronOk = $t->httpRequest('GET', 'cron/expire-orders?secret_key=' . urlencode($cronKey));
    $t->assertTrue($cronOk['status'] === 200 && strpos($cronOk['body'], 'Expired ') !== false, 'Cron /cron/expire-orders executes with valid secret_key (200)', 'status=' . $cronOk['status'] . ' body=' . substr($cronOk['body'], 0, 100));

    // 11. PAYMENT_ENABLE_COD=false enforces backend COD rejection
    $prevCodEnv = getenv('PAYMENT_ENABLE_COD');
    putenv('PAYMENT_ENABLE_COD=false');
    $_ENV['PAYMENT_ENABLE_COD'] = 'false';
    $codBlocked = false;
    try {
        $checkoutSvc->createOrder($buyer2a['id'], [['product_id' => $prodRb, 'quantity' => 1]], [
            'payment_method' => 'cod',
            'shipping_address' => 'COD Disabled St',
            'shipping_phone' => '0900000009',
        ]);
    } catch (Throwable $e) {
        $codBlocked = true;
    } finally {
        if ($prevCodEnv === false) {
            putenv('PAYMENT_ENABLE_COD');
            unset($_ENV['PAYMENT_ENABLE_COD']);
        } else {
            putenv('PAYMENT_ENABLE_COD=' . $prevCodEnv);
            $_ENV['PAYMENT_ENABLE_COD'] = $prevCodEnv;
        }
    }
    $t->assertTrue($codBlocked, 'PAYMENT_ENABLE_COD=false rejects COD order creation at CheckoutOrderService');
} finally {
    if (!empty($createdUsers)) {
        $inUid = implode(',', array_unique(array_map('intval', $createdUsers)));
        $pdo->exec("DELETE oi FROM order_items oi JOIN orders o ON oi.order_id = o.id WHERE o.buyer_id IN ({$inUid})");
        $pdo->exec("DELETE FROM orders WHERE buyer_id IN ({$inUid})");
    }
    if (!empty($createdOrders)) {
        $inOrd = implode(',', array_unique(array_map('intval', $createdOrders)));
        $pdo->exec("DELETE FROM order_items WHERE order_id IN ({$inOrd})");
        $pdo->exec("DELETE FROM orders WHERE id IN ({$inOrd})");
    }
    if (!empty($createdProds)) {
        $inProd = implode(',', array_unique(array_map('intval', $createdProds)));
        $pdo->exec("DELETE FROM cart_items WHERE product_id IN ({$inProd})");
        $pdo->exec("DELETE FROM product_status_logs WHERE product_id IN ({$inProd})");
        $pdo->exec("DELETE FROM products WHERE id IN ({$inProd})");
    }
    if (!empty($createdCoupons)) {
        $inCp = implode(',', array_unique(array_map('intval', $createdCoupons)));
        $pdo->exec("DELETE FROM coupons WHERE id IN ({$inCp})");
    }
    if (!empty($createdUsers)) {
        $inUid = implode(',', array_unique(array_map('intval', $createdUsers)));
        $pdo->exec("DELETE FROM user_logs WHERE user_id IN ({$inUid})");
        $pdo->exec("DELETE FROM notifications WHERE user_id IN ({$inUid})");
        $pdo->exec("DELETE FROM carts WHERE user_id IN ({$inUid})");
        $pdo->exec("DELETE FROM users WHERE id IN ({$inUid})");
    }
}

exit($t->summary('OrderPaymentInvariantsTest'));
