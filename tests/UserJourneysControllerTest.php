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
        $csrf = $t->fetchCsrfToken($jar, 'login-admin');
        return $t->httpRequest('POST', 'login-admin', [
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
    $t->assertEquals(302, $loginResp['status'], 'RA-04.1 Buyer logs in via HTTP');

    // Add item to cart so /cart and /checkout render full interactive states
    $addCartRes = $t->postWithCsrf('app/Controllers/cart/CartController.php', [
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

    // Re-add item so /cart & /checkout remain populated
    $t->postWithCsrf('app/Controllers/cart/CartController.php', [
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
        'orders' => 'orders',
        'order_details' => 'order-details?id=' . $orderId,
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

    $ordersHtml = $t->httpRequest('GET', 'orders', null, $buyerJar)['body'];
    $orderDetailHtml = $t->httpRequest('GET', 'order-details?id=' . $orderId, null, $buyerJar)['body'];
    $t->assertNotContains('../../../public/', $ordersHtml, 'RA-04.2 /orders uses valid footer.css path');
    $t->assertNotContains('../../../public/', $orderDetailHtml, 'RA-04.2 /order-details uses valid footer.css path');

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

    // 3. RA-04.3: /order-details missing or invalid ID redirects to /orders (never order_history.php)
    $odMissing = $t->httpRequest('GET', 'order-details', null, $buyerJar);
    $t->assertEquals(302, $odMissing['status'], 'RA-04.3 /order-details without id returns HTTP 302');
    $t->assertNotContains('order_history.php', $odMissing['headers'], 'RA-04.3 /order-details missing id does not redirect to nonexistent order_history.php');
    $t->assertContains('/orders', $odMissing['headers'], 'RA-04.3 /order-details missing id redirects cleanly to /orders');

    $odNotOwned = $t->httpRequest('GET', 'order-details?id=9999999', null, $buyerJar);
    $t->assertEquals(302, $odNotOwned['status'], 'RA-04.3 /order-details invalid id returns HTTP 302');
    $t->assertContains('/orders', $odNotOwned['headers'], 'RA-04.3 /order-details invalid id redirects cleanly to /orders');

    // 4. RA-04.4: Price <= 0 validation, page <= 0 clamping, soft-delete ordered product
    $sellerJar = $t->newCookieJar('wp10_seller');
    $sellerLogin = $t->loginViaHttp($seller['email'], $seller['password'], $sellerJar);
    $t->assertEquals(302, $sellerLogin['status'], 'RA-04.4 Seller logs in via HTTP');

    $badEditZero = $t->postWithCsrf('api/my-products?action=edit_ajax&id=' . $prodA, [
        'action' => 'edit_ajax',
        'id' => $prodA,
        'category_id' => 1,
        'title' => 'Valid Title Still Active',
        'description' => 'Valid description text',
        'price' => 0,
        'condition_status' => 'good',
        'location' => 'HCM',
    ], $sellerJar, [], 'products');
    $t->assertEquals(400, $badEditZero['status'], 'RA-04.4 ProductUserController rejects price=0 on edit_ajax (400)');
    $priceAfterBadEdit = (float) $pdo->query("SELECT price FROM products WHERE id = {$prodA}")->fetchColumn();
    $t->assertEquals(180000.0, $priceAfterBadEdit, 'RA-04.4 Rejected price=0 edit leaves product price unchanged');

    $badSellZero = $t->postWithCsrf('api/sell/create', [
        'title' => 'Zero Price Listing',
        'category_id' => 1,
        'description' => 'Should be rejected when price <= 0',
        'price' => 0,
        'condition_status' => 'good',
        'location' => 'HCM',
    ], $sellerJar, [], 'sell');
    $t->assertEquals(400, $badSellZero['status'], 'RA-04.4 SellController rejects price=0 on create (400)');

    $pgZeroResp = $t->httpRequest('GET', 'app/View/product/Product.php?page=0', null, $sellerJar);
    $t->assertEquals(200, $pgZeroResp['status'], 'RA-04.4 Seller My Products ?page=0 clamps safely without SQL error');
    $t->assertNotContains('Fatal error', $pgZeroResp['body'], 'RA-04.4 Seller My Products ?page=0 emits zero Fatal error');

    $pubNegPage = $t->httpRequest('GET', 'products?p=-3');
    $t->assertEquals(200, $pubNegPage['status'], 'RA-04.4 Public /products?p=-3 clamps cleanly (200)');

    // Soft-delete ordered product P via seller delete_ajax AND verify order_items preservation
    $delOrderedRes = $t->postWithCsrf('api/my-products', [
        'action' => 'delete_ajax',
        'id' => $prodA,
    ], $sellerJar, [], 'products');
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
    $t->postWithCsrf('app/Controllers/cart/CartController.php', [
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

    // 5. RA-04.5: Admin Notification explicit target validation + QuanLyTaiKhoanController self-block protection
    $notifMissingTarget = $t->postWithCsrf('app/Controllers/admin/NotificationController.php?action=send', [
        'title' => 'Accidental broadcast guard test',
        'message' => 'Should fail without explicit user_id=all',
    ], $adminJar, [], 'public/admin/index.php');
    $t->assertEquals(400, $notifMissingTarget['status'], 'RA-04.5 NotificationController rejects missing target without accidental broadcast (400)');

    $notifBadTarget = $t->postWithCsrf('app/Controllers/admin/NotificationController.php?action=send', [
        'user_id' => 'invalid_user',
        'title' => 'Invalid target test',
        'message' => 'Should return 400',
    ], $adminJar, [], 'public/admin/index.php');
    $t->assertEquals(400, $notifBadTarget['status'], 'RA-04.5 NotificationController rejects non-numeric/non-all user_id (400)');

    $notifAllTarget = $t->postWithCsrf('app/Controllers/admin/NotificationController.php?action=send', [
        'user_id' => 'all',
        'title' => 'Explicit Broadcast ' . bin2hex(random_bytes(2)),
        'message' => 'Explicit all target allowed',
    ], $adminJar, [], 'public/admin/index.php');
    $notifAllJson = json_decode($notifAllTarget['body'], true);
    $t->assertEquals(200, $notifAllTarget['status'], 'RA-04.5 NotificationController accepts explicit user_id=all (200)');
    $t->assertTrue(($notifAllJson['success'] ?? false) === true, 'RA-04.5 NotificationController explicit user_id=all returns success=true');

    $selfBlockResp = $t->postWithCsrf('app/Controllers/admin/QuanLyTaiKhoanController.php', [
        'action' => 'block',
        'user_id' => $admin['id'],
    ], $adminJar, [], 'public/admin/index.php');
    $t->assertEquals(400, $selfBlockResp['status'], 'RA-04.5 QuanLyTaiKhoanController prevents admin self-block (400)');
    $t->assertEquals('active', (string) $pdo->query("SELECT status FROM users WHERE id = {$admin['id']}")->fetchColumn(), 'RA-04.5 Admin status remains active after self-block attempt');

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
