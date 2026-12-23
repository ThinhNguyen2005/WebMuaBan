<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$pdo = $t->pdo;
$root = $t->rootDir();
$createdIds = ['users' => [], 'products' => [], 'orders' => [], 'carts' => [], 'notifications' => []];

try {
    $makeUser = static function (string $role = 'user', string $password = 'QaPass!123') use ($t, &$createdIds): array {
        $u = $t->createTestUser($role, 'active', $password);
        $createdIds['users'][] = $u['id'];
        return $u;
    };

    $makeProduct = static function (int $sellerId, float $price = 150000.0, int $stock = 2, string $status = 'active') use ($pdo, &$createdIds): int {
        $catId = (int) $pdo->query("SELECT id FROM categories LIMIT 1")->fetchColumn();
        if ($catId <= 0) {
            $pdo->exec("INSERT INTO categories (name, slug) VALUES ('QA Cat', 'qa-cat')");
            $catId = (int) $pdo->lastInsertId();
        }
        $suffix = bin2hex(random_bytes(4));
        $stmt = $pdo->prepare(
            "INSERT INTO products (user_id, category_id, title, slug, description, price, stock_quantity, condition_status, status, location, created_at)
             VALUES (?, ?, ?, ?, 'QA Journey Test Description', ?, ?, 'good', ?, 'Ho Chi Minh', NOW())"
        );
        $stmt->execute([$sellerId, $catId, "QA Item {$suffix}", "qa-item-{$suffix}", $price, $stock, $status]);
        $pid = (int) $pdo->lastInsertId();
        $createdIds['products'][] = $pid;
        return $pid;
    };

    $loginAdminViaHttp = static function (string $email, string $password, string $jar) use ($t): array {
        $csrf = $t->fetchCsrfToken($jar, 'admin/login');
        return $t->httpRequest('POST', 'admin/login', [
            'email' => $email,
            'password' => $password,
            'csrf_token' => $csrf,
        ], $jar, $csrf !== '' ? ['X-CSRF-Token: ' . $csrf] : [], false);
    };

    $extractInlineScripts = static function (string $html): array {
        $scripts = [];
        if (preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>(.*?)<\/script>/is', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $attrs = $m[1];
                if (preg_match('/type\s*=\s*["\']application\/ld\+json["\']/i', $attrs)) {
                    continue;
                }
                $trimmed = trim($m[2]);
                if ($trimmed !== '') {
                    $scripts[] = $trimmed;
                }
            }
        }
        return $scripts;
    };

    $nodeAvailable = false;
    @exec('node --version 2>&1', $nodeVerOut, $nodeVerExit);
    if ($nodeVerExit === 0) {
        $nodeAvailable = true;
    }

    $buyer = $makeUser('user');
    $seller = $makeUser('user');
    $admin = $makeUser('admin');
    $prodA = $makeProduct($seller['id'], 180000.0, 3, 'active');

    $buyerJar = $t->newCookieJar('wp10_buyer');
    $loginResp = $t->loginViaHttp($buyer['email'], $buyer['password'], $buyerJar);
    $t->assertEquals(200, $loginResp['status'], 'RA-04.1 Buyer receives test-only authenticated session (customer login is retired)');

    // Add item to cart so /cart and /checkout render full interactive states
    $addCartRes = $t->postWithCsrf('api/cart', [
        'action' => 'add',
        'product_id' => $prodA,
        'quantity' => 1,
    ], $buyerJar, [], 'cart');
    $addCartJson = json_decode($addCartRes['body'], true);
    $t->assertTrue(($addCartJson['success'] ?? false) === true, 'RA-04.1 Buyer adds active item to cart', $addCartRes['body']);

    // Create a COD order for /order-details tests & soft-delete test
    require_once $root . '/app/Services/CheckoutOrderService.php';
    $checkoutSvc = new CheckoutOrderService($pdo);
    $orderRes = $checkoutSvc->createOrder($buyer['id'], [['product_id' => $prodA, 'quantity' => 1]], [
        'payment_method' => 'cod',
        'shipping_address' => '123 Test Street, Ward 1, HCM',
        'shipping_phone' => '0901234567',
    ]);
    $orderId = (int) ($orderRes['order_id'] ?? 0);
    $createdIds['orders'][] = $orderId;
    $t->assertTrue($orderId > 0, 'RA-04.3 Seeded COD order created for buyer');
    $codSuccessHtml = $t->httpRequest('GET', 'payment/success?payment_successful=1&app_order_id=' . rawurlencode((string) $orderRes['order_number']), null, $buyerJar)['body'];
    $t->assertContains('Đặt hàng thành công', $codSuccessHtml, 'RA-04.3 COD redirect shows order placed, not payment completed');
    $t->assertContains(number_format((float) $orderRes['total_amount'], 0, ',', '.') . ' ₫', $codSuccessHtml, 'RA-04.3 COD confirmation shows the buyer-owned order total');
    $t->assertContains('Tra cứu đơn hàng', $codSuccessHtml, 'RA-04.3 COD confirmation links to order lookup (retired /orders returns 404)');
    $t->assertContains('order-lookup', $codSuccessHtml, 'RA-04.3 COD confirmation link points to canonical /order-lookup');
    $t->assertNotContains('Thanh toán thành công</h2>', $codSuccessHtml, 'RA-04.3 URL payment_successful flag alone does not mark pending COD as paid');
    $guestCodSuccessHtml = $t->httpRequest('GET', 'payment/success?payment_successful=1&app_order_id=' . rawurlencode((string) $orderRes['order_number']))['body'];
    $t->assertNotContains(number_format((float) $orderRes['total_amount'], 0, ',', '.') . ' ₫', $guestCodSuccessHtml, 'RA-04.3 Guest cannot read buyer-owned order total');

    // Re-add item so /cart & /checkout remain populated
    $t->postWithCsrf('api/cart', [
        'action' => 'add',
        'product_id' => $prodA,
        'quantity' => 1,
    ], $buyerJar, [], 'cart');

    // 1. RA-04.1: All rendered HTML pages have 0 inline <script> syntax errors
    $pagesToCheck = [
        'home' => '',
        'products' => 'products',
        'product_detail' => 'product?id=' . $prodA,
        'cart' => 'cart',
        'checkout' => 'checkout',
    ];
    foreach ($pagesToCheck as $label => $path) {
        $resp = $t->httpRequest('GET', $path, null, $buyerJar);
        $t->assertEquals(200, $resp['status'], "RA-04.1 Route /{$path} returns HTTP 200");
        if ($nodeAvailable) {
            $scripts = $extractInlineScripts($resp['body']);
            $allOk = true;
            $errMsg = '';
            foreach ($scripts as $idx => $code) {
                $tmpJs = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "wmb_inline_{$label}_{$idx}.js";
                file_put_contents($tmpJs, $code);
                $chkOut = [];
                $chkExit = 1;
                exec('node --check ' . escapeshellarg($tmpJs) . ' 2>&1', $chkOut, $chkExit);
                @unlink($tmpJs);
                if ($chkExit !== 0) {
                    $allOk = false;
                    $errMsg = "script#{$idx}: " . implode(' | ', $chkOut);
                    break;
                }
            }
            $t->assertTrue($allOk, "RA-04.1 Inline <script> blocks on /{$path} pass node --check", $errMsg);
        }
    }

    $cartSrc = (string) file_get_contents($root . '/app/View/cart/index.php');
    $t->assertContains('X-CSRF-Token', $cartSrc, 'RA-04.1 cart/index.php sends X-CSRF-Token on fetch requests');
    $checkoutJsSrc = (string) file_get_contents($root . '/public/assets/js/checkout.js');
    $t->assertContains('X-CSRF-Token', $checkoutJsSrc, 'RA-04.1 checkout.js sends X-CSRF-Token on coupon AJAX requests');
    $t->assertNotContains("document.getElementById('district').value", $checkoutJsSrc, 'RA-04.1 checkout.js handles absent/optional #district safely');

    // 2. RA-04.2: /checkout COD flag sync, local asset URLs return 200, Header .cart-count always present
    $checkoutResp = $t->httpRequest('GET', 'checkout', null, $buyerJar);
    $checkoutHtml = $checkoutResp['body'];
    $t->assertTrue(
        preg_match('/<input[^>]+id=["\']cod["\'][^>]*disabled/i', $checkoutHtml) !== 1,
        'RA-04.2 /checkout keeps COD radio enabled when PAYMENT_ENABLE_COD=true'
    );
    $t->assertNotContains('../../../public/', $checkoutHtml, 'RA-04.2 /checkout uses BASE_URL instead of broken ../../../public/ relative CSS paths');
    $t->assertNotContains('../../Controllers/payment/create_payment.php', $checkoutHtml, 'RA-04.2 /checkout form action uses canonical BASE_URL route');
    $t->assertNotContains('sandbox.vnpayment.vn/paymentv2/Images/brands/logo-vnpay.png', $checkoutHtml, 'RA-04.2 /checkout removes broken external VNPay logo URL');


    foreach (['/public/assets/css/checkout.css', '/public/assets/css/footer.css', '/public/assets/css/mobile-checkout-page.css'] as $cssPath) {
        $cssResp = $t->httpRequest('GET', ltrim($cssPath, '/'));
        $t->assertEquals(200, $cssResp['status'], "RA-04.2 Local stylesheet {$cssPath} resolves HTTP 200");
    }

    // Header always emits .cart-count in DOM even when cart count is 0
    $emptyBuyer = $makeUser('user');
    $emptyJar = $t->newCookieJar('wp10_empty_hdr');
    $t->loginViaHttp($emptyBuyer['email'], $emptyBuyer['password'], $emptyJar);
    $homeEmptyCartHtml = $t->httpRequest('GET', '', null, $emptyJar)['body'];
    $t->assertTrue(preg_match('/<span[^>]*class=["\'][^"\']*\bcart-count\b/i', $homeEmptyCartHtml) === 1, 'RA-04.2 HeaderFull renders .cart-count DOM node even when cart count is 0');
    $productsEmptyCartHtml = $t->httpRequest('GET', 'products', null, $emptyJar)['body'];
    $t->assertTrue(preg_match('/<span[^>]*class=["\'][^"\']*\bcart-count\b/i', $productsEmptyCartHtml) === 1, 'RA-04.2 HeaderSimple renders .cart-count DOM node even when cart count is 0');

    // Customer order history/detail pages are retired; guest lookup is covered by GuestCheckoutTest.
    $t->assertEquals(404, $t->httpRequest('GET', 'orders', null, $buyerJar)['status'], 'RA-04.3 Retired /orders returns 404');
    $t->assertEquals(404, $t->httpRequest('GET', 'order-details?id=' . $orderId, null, $buyerJar)['status'], 'RA-04.3 Retired /order-details returns 404');

    // 4. RA-04.4: Admin-only catalog editing, price validation and soft-delete ordered product
    $sellerJar = $t->newCookieJar('wp10_seller');
    $sellerLogin = $t->loginViaHttp($seller['email'], $seller['password'], $sellerJar);
    $t->assertEquals(200, $sellerLogin['status'], 'RA-04.4 Seller receives test-only authenticated session (customer login is retired)');
    $adminJar = $t->newCookieJar('wp10_admin_catalog');
    $t->loginViaHttp($admin['email'], $admin['password'], $adminJar);

    $badEditZero = $t->postWithCsrf('api/admin/products/update', [
        'product_id' => $prodA,
        'category_id' => 1,
        'title' => 'Valid Title Still Active',
        'description' => 'Valid description text',
        'price' => 0,
        'condition_status' => 'good',
        'stock_quantity' => 2,
    ], $adminJar);
    $t->assertEquals(400, $badEditZero['status'], 'RA-04.4 Admin catalog edit rejects price=0 (400)');
    $priceAfterBadEdit = (float) $pdo->query("SELECT price FROM products WHERE id = {$prodA}")->fetchColumn();
    $t->assertEquals(180000.0, $priceAfterBadEdit, 'RA-04.4 Rejected price=0 edit leaves product price unchanged');

    $badSellZero = $t->postWithCsrf('api/sell/create', [
        'title' => 'Zero Price Listing',
        'category_id' => 1,
        'description' => 'Should be rejected when price <= 0',
        'price' => 0,
        'condition_status' => 'good',
        'location' => 'HCM',
    ], $adminJar, [], 'sell');
    $t->assertEquals(400, $badSellZero['status'], 'RA-04.4 SellController rejects price=0 on create (400)');

    $sellerBlocked = $t->httpRequest('GET', 'my-products?page=0', null, $sellerJar);
    $t->assertEquals(404, $sellerBlocked['status'], 'RA-04.4 Retired customer My Products page returns 404');
    $adminLegacyProducts = $t->httpRequest('GET', 'app/View/product/Product.php?page=0', null, $adminJar);
    $t->assertEquals(404, $adminLegacyProducts['status'], 'RA-04.4 Retired direct My Products view returns 404');

    $pubNegPage = $t->httpRequest('GET', 'products?p=-3');
    $t->assertEquals(200, $pubNegPage['status'], 'RA-04.4 Public /products?p=-3 clamps cleanly (200)');

    // Soft-delete ordered product through admin catalog management and verify history preservation
    $delOrderedRes = $t->postWithCsrf('api/admin/products/moderate', [
        'action' => 'delete',
        'id' => $prodA,
    ], $adminJar);
    $delOrderedJson = json_decode($delOrderedRes['body'], true);
    $t->assertTrue(($delOrderedJson['success'] ?? false) === true, 'RA-04.4 Deleting ordered product via ProductUserController returns success');

    $orderedProdRow = $pdo->query("SELECT id, status, stock_quantity, featured FROM products WHERE id = {$prodA}")->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue(is_array($orderedProdRow), 'RA-04.4 Ordered product row is preserved via soft-delete rather than purged');
    $t->assertEquals('deleted', (string) ($orderedProdRow['status'] ?? ''), 'RA-04.4 Ordered product status transitions to deleted');
    $t->assertEquals(0, (int) ($orderedProdRow['stock_quantity'] ?? -1), 'RA-04.4 Soft-deleted product sets stock_quantity=0');

    $orderItemPid = (int) $pdo->query("SELECT product_id FROM order_items WHERE order_id = {$orderId} LIMIT 1")->fetchColumn();
    $t->assertEquals($prodA, $orderItemPid, 'RA-04.4 Historical order_items.product_id stays intact (not NULL)');

    // Admin delete on ordered product also soft-deletes & unordered product hard-deletes
    $prodOrderedAdmin = $makeProduct($seller['id'], 220000.0, 2, 'active');
    $t->postWithCsrf('api/cart', [
        'action' => 'add',
        'product_id' => $prodOrderedAdmin,
        'quantity' => 1,
    ], $buyerJar, [], 'cart');
    $ord2 = $checkoutSvc->createOrder($buyer['id'], [['product_id' => $prodOrderedAdmin, 'quantity' => 1]], [
        'payment_method' => 'cod',
        'shipping_address' => '456 Test St',
        'shipping_phone' => '0901234567',
    ]);
    $createdIds['orders'][] = (int) $ord2['order_id'];

    $adminJar = $t->newCookieJar('wp10_admin');
    $adminLogin = $loginAdminViaHttp($admin['email'], $admin['password'], $adminJar);
    $t->assertEquals(302, $adminLogin['status'], 'RA-04.5 Admin logs in via HTTP');

    $adminDelOrdered = $t->postWithCsrf('api/admin/products/moderate', [
        'action' => 'delete',
        'id' => $prodOrderedAdmin,
    ], $adminJar, [], 'public/admin/index.php');
    $t->assertTrue((json_decode($adminDelOrdered['body'], true)['success'] ?? false) === true, 'RA-04.4 Admin delete on ordered product succeeds');
    $t->assertEquals(
        'deleted',
        (string) $pdo->query("SELECT status FROM products WHERE id = {$prodOrderedAdmin}")->fetchColumn(),
        'RA-04.4 Admin delete on ordered product preserves row as status=deleted'
    );

    $prodUnordered = $makeProduct($seller['id'], 99000.0, 1, 'active');
    $adminDelUnordered = $t->postWithCsrf('api/admin/products/moderate', [
        'action' => 'delete',
        'id' => $prodUnordered,
    ], $adminJar, [], 'public/admin/index.php');
    $t->assertTrue((json_decode($adminDelUnordered['body'], true)['success'] ?? false) === true, 'RA-04.4 Admin delete on unordered product succeeds');
    $t->assertEquals(0, (int) $pdo->query("SELECT COUNT(*) FROM products WHERE id = {$prodUnordered}")->fetchColumn(), 'RA-04.4 Unordered product is hard-deleted cleanly');

    // 5. RA-04.5: Removed admin notification broadcast endpoint + account status protection
    $removedAdminNotifications = $t->httpRequest('POST', 'app/Controllers/admin/NotificationController.php?action=send', [], $adminJar);
    $t->assertEquals(404, $removedAdminNotifications['status'], 'RA-04.5 Admin broadcast endpoint is removed');

    $adminHome = $t->httpRequest('GET', 'public/admin/index.php?page=dashboard', null, $adminJar);
    $t->assertEquals(200, $adminHome['status'], 'RA-04.5 Admin authentication and dashboard access remain available');
    $removedUsersPage = $t->httpRequest('GET', 'public/admin/index.php?page=users', null, $adminJar);
    $t->assertEquals(404, $removedUsersPage['status'], 'RA-04.5 Legacy account management URL returns 404');
    $removedAccountController = $t->httpRequest('POST', 'app/Controllers/admin/QuanLyTaiKhoanController.php', [], $adminJar);
    $t->assertEquals(404, $removedAccountController['status'], 'RA-04.5 Legacy account action endpoint returns 404');

    // 6. RA-04.6: Parameterized PDO::PARAM_INT LIMIT/OFFSET execution under ATTR_EMULATE_PREPARES=false
    require_once $root . '/app/Models/extra/Search.php';
    $searchRows = SearchModel::searchProducts($pdo, '', 0, '', 0, 0, 'newest', true, 5, 0);
    $t->assertTrue(is_array($searchRows), 'RA-04.6 SearchModel::searchProducts executes with native prepares');

    $searchSrc = (string) file_get_contents($root . '/app/Models/extra/Search.php');
    $t->assertContains('PDO::PARAM_INT', $searchSrc, 'RA-04.6 Search.php binds LIMIT/OFFSET using PDO::PARAM_INT');

    $dashSrc = (string) file_get_contents($root . '/app/Controllers/admin/DashboardController.php');
    $t->assertContains('PDO::PARAM_INT', $dashSrc, 'RA-04.6 DashboardController.php binds LIMIT using PDO::PARAM_INT');

    // Test Dashboard query functions inside isolated HTTP call / CLI helper guard? Note DashboardController exits at top level, so inspect & call via HTTP metrics/get_stats!
    $statsResp = $t->httpRequest('GET', 'app/Controllers/admin/DashboardController.php?action=get_stats&period=month&year=' . date('Y') . '&status=all', null, $adminJar);
    $statsJson = json_decode($statsResp['body'], true);
    $t->assertEquals(200, $statsResp['status'], 'RA-04.6 DashboardController get_stats returns HTTP 200');
    $t->assertTrue(($statsJson['success'] ?? false) === true, 'RA-04.6 DashboardController get_stats executes LIMIT queries cleanly with native prepares', $statsResp['body']);
    $eligiblePaidSql = "payment_status = 'paid' AND status NOT IN ('cancelled','canceled','failed','expired','refunded','refund','reconciliation_required')";
    $sumEligiblePaid = static function (string $start, string $end) use ($pdo, $eligiblePaidSql): array {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS orders_count, COALESCE(SUM(total_amount), 0) AS revenue FROM orders WHERE created_at BETWEEN ? AND ? AND $eligiblePaidSql");
        $stmt->execute([$start, $end]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $count = (int) ($row['orders_count'] ?? 0);
        $revenue = (float) ($row['revenue'] ?? 0);
        return ['count' => $count, 'revenue' => $revenue, 'aov' => $count > 0 ? $revenue / $count : 0.0];
    };
    $monthStart = date('Y-m-01 00:00:00');
    $monthEnd = date('Y-m-t 23:59:59');
    $monthExpected = $sumEligiblePaid($monthStart, $monthEnd);
    $t->assertEquals($monthExpected['count'], (int) ($statsJson['data']['paid_orders_count'] ?? -1), 'RA-04.6 Dashboard paid order count matches independent eligible-paid SQL');
    $t->assertTrue(abs($monthExpected['revenue'] - (float) ($statsJson['data']['revenue'] ?? -1)) < 0.01, 'RA-04.6 Dashboard monthly revenue matches independent eligible-paid SQL');
    $t->assertTrue(abs($monthExpected['aov'] - (float) ($statsJson['data']['aov'] ?? -1)) < 0.01, 'RA-04.6 Dashboard monthly AOV matches independent eligible-paid SQL');

    $sevenDaysResp = $t->httpRequest('GET', 'app/Controllers/admin/DashboardController.php?action=get_stats&period=7days&year=' . date('Y') . '&status=all', null, $adminJar);
    $sevenDaysJson = json_decode($sevenDaysResp['body'], true);
    $t->assertEquals(200, $sevenDaysResp['status'], 'RA-04.6 Dashboard seven-day metrics return HTTP 200');
    $sevenDaysExpected = $sumEligiblePaid(date('Y-m-d 00:00:00', strtotime('-6 days')), date('Y-m-d 23:59:59'));
    $t->assertTrue(abs($sevenDaysExpected['revenue'] - (float) ($sevenDaysJson['data']['revenue'] ?? -1)) < 0.01, 'RA-04.6 Dashboard seven-day revenue matches independent eligible-paid SQL');
    $previousSevenDaysExpected = $sumEligiblePaid(date('Y-m-d 00:00:00', strtotime('-13 days')), date('Y-m-d 23:59:59', strtotime('-7 days')));
    $t->assertTrue(abs($previousSevenDaysExpected['revenue'] - (float) ($sevenDaysJson['data']['previous_revenue'] ?? -1)) < 0.01, 'RA-04.6 Dashboard previous seven-day revenue matches independent eligible-paid SQL');

    // 7. RA-04.7: Authenticated admin orders, revenue, inventory pages execute under strict SQL mode.
    $qaOrderNumber = (string) $pdo->query('SELECT order_number FROM orders WHERE id = ' . (int) $ord2['order_id'])->fetchColumn();
    $ordersResp = $t->httpRequest('GET', 'admin/?page=orders&q=' . rawurlencode($qaOrderNumber), null, $adminJar);
    $t->assertEquals(200, $ordersResp['status'], 'RA-04.7 Orders page returns HTTP 200');
    $t->assertContains($qaOrderNumber, $ordersResp['body'], 'RA-04.7 Orders search returns matching authenticated fixture');
    $t->assertNotContains('Không tải được dữ liệu', $ordersResp['body'], 'RA-04.7 Orders page renders without query error');

    $paymentsResp = $t->httpRequest('GET', 'admin/?page=payments', null, $adminJar);
    $t->assertEquals(200, $paymentsResp['status'], 'RA-04.7 Payments page returns HTTP 200');
    $t->assertNotContains('Không tải được dữ liệu', $paymentsResp['body'], 'RA-04.7 Payments page renders without query error');

    $stockResp = $t->httpRequest('GET', 'admin/?page=stock', null, $adminJar);
    $t->assertEquals(200, $stockResp['status'], 'RA-04.7 Stock page returns HTTP 200');
    $t->assertNotContains('Không tải được dữ liệu', $stockResp['body'], 'RA-04.7 Stock page renders without query error');
} finally {
    if (!empty($createdIds['orders'])) {
        $in = implode(',', array_map('intval', $createdIds['orders']));
        $pdo->exec("DELETE FROM order_items WHERE order_id IN ({$in})");
        $pdo->exec("DELETE FROM orders WHERE id IN ({$in})");
    }
    if (!empty($createdIds['products'])) {
        $in = implode(',', array_map('intval', $createdIds['products']));
        $pdo->exec("DELETE FROM cart_items WHERE product_id IN ({$in})");
        $pdo->exec("DELETE FROM product_images WHERE product_id IN ({$in})");
        $pdo->exec("DELETE FROM products WHERE id IN ({$in})");
    }
    if (!empty($createdIds['users'])) {
        $in = implode(',', array_map('intval', $createdIds['users']));
        $pdo->exec("DELETE FROM notifications WHERE user_id IN ({$in}) OR title LIKE 'Explicit Broadcast %'");
        $pdo->exec("DELETE FROM carts WHERE user_id IN ({$in})");
        $pdo->exec("DELETE FROM user_logs WHERE user_id IN ({$in})");
        $pdo->exec("DELETE FROM admin_action_logs WHERE admin_id IN ({$in})");
        $pdo->exec("DELETE FROM users WHERE id IN ({$in})");
    }
}

exit($t->summary('UserJourneysControllerTest'));
