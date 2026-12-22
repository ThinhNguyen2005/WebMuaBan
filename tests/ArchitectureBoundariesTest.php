<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$root = $t->rootDir();

$user = $t->createTestUser('user', 'active');
$admin = $t->createTestUser('admin', 'active');

$anonJar = $t->newCookieJar('arch_anon');
$userJar = $t->newCookieJar('arch_user');
$adminJar = $t->newCookieJar('arch_admin');

$t->loginViaHttp($user['email'], $user['password'], $userJar);
$t->loginViaHttp($admin['email'], $admin['password'], $adminJar);

// 1. Public-only DocumentRoot isolates internal source, config, SQL, tests, and logs
$blockedSensitivePaths = [
    'config/config.php',
    '.env',
    'composer.json',
    'data/muabandocu.sql',
    'tests/TestHarness.php',
    'app/Controllers/auth_helper.php',
    'app/helpers.php',
    'app/Models/user/Auth.php',
    'logs/payment_debug.log',
];
foreach ($blockedSensitivePaths as $sensitivePath) {
    $resp = $t->httpRequest('GET', $sensitivePath, null, $anonJar);
    $t->assertTrue(
        in_array($resp['status'], [403, 404], true),
        "Phase1 DocumentRoot blocks direct access to {$sensitivePath}",
        'status=' . $resp['status']
    );
    $t->assertNotContains('VNPAY_HASH_SECRET', $resp['body'], "Phase1 No secret config leakage on {$sensitivePath}");
}

// 2. Both clean and legacy static asset URLs resolve with HTTP 200
$cleanCss = $t->httpRequest('GET', 'assets/css/index.css', null, $anonJar);
$legacyCss = $t->httpRequest('GET', 'public/assets/css/index.css', null, $anonJar);
$t->assertEquals(200, $cleanCss['status'], 'Phase1 Clean /assets/css/index.css returns HTTP 200');
$t->assertEquals(200, $legacyCss['status'], 'Phase1 Legacy /public/assets/css/index.css compatibility returns HTTP 200');

// 3. Healthcheck and clean canonical routes work
$health = $t->httpRequest('GET', 'health.php', null, $anonJar);
$t->assertEquals(200, $health['status'], 'Phase1 /health.php returns HTTP 200');
$t->assertContains('"ok"', $health['body'], 'Phase1 /health.php returns status ok JSON');

$home = $t->httpRequest('GET', '', null, $anonJar);
$t->assertEquals(200, $home['status'], 'Phase1 Root / returns HTTP 200');

$cleanProducts = $t->httpRequest('GET', 'products', null, $anonJar);
$t->assertEquals(200, $cleanProducts['status'], 'Phase1 Clean /products returns HTTP 200');

// 4. Checkout requires authenticated user (redirects 302 instead of rendering checkout shell)
$anonCheckoutClean = $t->httpRequest('GET', 'checkout', null, $anonJar);
$anonCheckoutLegacy = $t->httpRequest('GET', 'app/View/checkout/index.php', null, $anonJar);
$t->assertEquals(302, $anonCheckoutClean['status'], 'F-09.2 Clean /checkout redirects unauthenticated visitor (302)');
$t->assertEquals(404, $anonCheckoutLegacy['status'], 'F-09.2 Retired legacy checkout URL returns 404');

// 5. Admin views enforce DB-verified admin role
$userAdminHit = $t->httpRequest('GET', 'admin/index.php', null, $userJar);
$t->assertEquals(403, $userAdminHit['status'], 'Phase1 Regular user denied access to /admin/index.php (403)');

$adminOk = $t->httpRequest('GET', 'admin/index.php', null, $adminJar);
$t->assertEquals(200, $adminOk['status'], 'Phase1 Verified admin accesses /admin/index.php (200)');

$removedThemeRoute = $t->httpRequest('GET', 'admin/index.php?page=theme_customization', null, $adminJar);
$removedThemeDirect = $t->httpRequest('GET', 'app/View/admin/ThemeCustomizationView.php', null, $adminJar);
$themeControllerIndex = $t->httpRequest('GET', 'app/Controllers/admin/ThemeController.php?action=index', null, $adminJar);
$t->assertEquals(200, $removedThemeRoute['status'], 'Removed theme page falls back to the dashboard');
$t->assertNotContains('page=theme_customization', $removedThemeRoute['body'], 'Removed theme page link is absent from admin navigation');
$t->assertTrue(in_array($removedThemeDirect['status'], [403, 404], true), 'Removed direct theme view path is denied');
$t->assertEquals(302, $themeControllerIndex['status'], 'Theme controller index redirects to admin dashboard');
$t->assertContains('Location:', $themeControllerIndex['headers'], 'Theme controller index sends a redirect location');
$t->assertContains('page=dashboard', $themeControllerIndex['headers'], 'Theme controller index redirects to the dashboard');

foreach (['notifications', 'user_behavior', 'user_logs'] as $removedPage) {
    $response = $t->httpRequest('GET', 'admin/index.php?page=' . $removedPage, null, $adminJar);
    $t->assertEquals(200, $response['status'], "Removed admin page {$removedPage} falls back to dashboard");
    $t->assertNotContains('page=' . $removedPage, $response['body'], "Removed admin page {$removedPage} link is absent");
}

foreach (['messages', 'products_pending'] as $removedPage) {
    $response = $t->httpRequest('GET', 'admin/index.php?page=' . $removedPage, null, $adminJar);
    $t->assertEquals(200, $response['status'], "Removed admin page {$removedPage} falls back to dashboard");
    $t->assertNotContains('Tin nhắn từ người dùng', $response['body'], "Removed admin page {$removedPage} does not render removed content");
}

// Demote admin in DB and ensure immediate revocation on next request
$t->pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$admin['id']]);
$demotedAdminView = $t->httpRequest('GET', 'admin/index.php', null, $adminJar);
$t->assertEquals(403, $demotedAdminView['status'], 'Phase1 Demoted admin immediately denied on /admin/index.php (403)');

// 6. VNPay IPN webhook route bypasses session/CSRF cleanly and rejects invalid HMAC signature
$ipnResp = $t->httpRequest('GET', 'webhooks/vnpay/ipn?vnp_TxnRef=TEST0001&vnp_Amount=10000&vnp_ResponseCode=00&vnp_SecureHash=invalid', null, $anonJar);
$ipnJson = json_decode($ipnResp['body'], true);
$t->assertTrue(
    $ipnResp['status'] === 200 && ($ipnJson['RspCode'] ?? null) === '97',
    'Phase1/2 VNPay IPN webhook route bypasses session/CSRF and fails closed with RspCode 97',
    'status=' . $ipnResp['status'] . ' body=' . substr($ipnResp['body'], 0, 120)
);

// 7. Cron route denies anonymous without secret key
$cronDenied = $t->httpRequest('GET', 'cron/send-notifications?secret_key=wrong', null, $anonJar);
$t->assertEquals(403, $cronDenied['status'], 'Phase1 /cron/send-notifications rejects invalid secret_key (403)');

// 8. F-13.1 Legacy /app/Models/* HTTP endpoints return 403 on GET & POST
$legacyModelPaths = [
    'app/Models/sell/SellModel.php',
    'app/Models/product/ProductUserModel.php',
    'app/Models/order/CancelOrder.php',
    'app/Models/order/ReOrder.php',
    'app/Models/admin/AdminModelAPI.php',
    'app/Models/admin/AdminDashboardAPI.php',
    'app/Models/admin/GetProductDetailAPI.php',
];
foreach ($legacyModelPaths as $modelPath) {
    $getResp = $t->httpRequest('GET', $modelPath, null, $adminJar);
    $postResp = $t->httpRequest('POST', $modelPath, ['action' => 'ping'], $adminJar);
    $t->assertEquals(403, $getResp['status'], "F-13.1 GET {$modelPath} returns 403 Forbidden");
    $t->assertEquals(403, $postResp['status'], "F-13.1 POST {$modelPath} returns 403 Forbidden");
}

// 9. F-13.1 Canonical controller API routes enforce auth/admin/CSRF & succeed end-to-end
$t->pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$admin['id']]);

$anonMyProd = $t->httpRequest('GET', 'api/my-products?action=get_details_ajax&id=1', null, $anonJar);
$t->assertEquals(401, $anonMyProd['status'], 'F-13.1 Anonymous /api/my-products returns 401');

$userAdminDetail = $t->httpRequest('GET', 'api/admin/products/detail?id=1', null, $userJar);
$userAdminMetrics = $t->httpRequest('GET', 'api/admin/dashboard-metrics', null, $userJar);
$t->assertEquals(403, $userAdminDetail['status'], 'F-13.1 Regular user denied /api/admin/products/detail (403)');
$t->assertEquals(403, $userAdminMetrics['status'], 'F-13.1 Regular user denied /api/admin/dashboard-metrics (403)');

$catId = (int) $t->pdo->query("SELECT id FROM categories ORDER BY id ASC LIMIT 1")->fetchColumn();
if ($catId <= 0) {
    $t->pdo->exec("INSERT INTO categories (name, slug, status) VALUES ('QA Cat', 'qa-cat', 'active')");
    $catId = (int) $t->pdo->lastInsertId();
}

$sellNoCsrf = $t->httpRequest('POST', 'api/sell/create', [
    'title' => 'Blocked Sell Without CSRF',
    'category_id' => $catId,
    'description' => 'Testing CSRF',
    'price' => '150000',
    'condition_status' => 'good',
], $adminJar);
$t->assertEquals(403, $sellNoCsrf['status'], 'F-13.1 POST /api/sell/create rejects missing CSRF token (403)');

$sellOk = $t->postWithCsrf('api/sell/create', [
    'title' => 'San pham QA Phase 4 ' . bin2hex(random_bytes(3)),
    'category_id' => $catId,
    'description' => 'Mo ta san pham QA Phase 4 hop le',
    'price' => '250000',
    'condition_status' => 'like_new',
    'location' => 'Ha Noi',
], $adminJar);
$sellJson = json_decode($sellOk['body'], true);
$createdProductId = (int) ($sellJson['product_id'] ?? 0);
$t->assertTrue(
    $sellOk['status'] === 200 && !empty($sellJson['success']) && $createdProductId > 0,
    'F-13.1 Admin POST /api/sell/create succeeds via controller route',
    'status=' . $sellOk['status'] . ' body=' . substr($sellOk['body'], 0, 150)
);

if ($createdProductId > 0) {
    $myDetail = $t->httpRequest('GET', 'api/my-products?action=get_details_ajax&id=' . $createdProductId, null, $adminJar);
    $myDetailJson = json_decode($myDetail['body'], true);
    $t->assertTrue(
        $myDetail['status'] === 200 && !empty($myDetailJson['success']) && (int) ($myDetailJson['data']['id'] ?? 0) === $createdProductId,
        'F-13.1 GET /api/my-products?action=get_details_ajax returns admin catalog product'
    );

    $myEdit = $t->postWithCsrf('api/my-products', [
        'action' => 'edit_ajax',
        'id' => $createdProductId,
        'category_id' => $catId,
        'title' => 'San pham QA Edited',
        'description' => 'Updated desc QA',
        'price' => '260000',
        'condition_status' => 'good',
        'location' => 'TP HCM',
        'stock_quantity' => 4,
    ], $adminJar);
    $myEditJson = json_decode($myEdit['body'], true);
    $t->assertTrue(
        $myEdit['status'] === 200 && !empty($myEditJson['success']),
        'F-13.1 Admin POST /api/my-products edit_ajax succeeds with CSRF'
    );

    $adminDetail = $t->httpRequest('GET', 'api/admin/products/detail?id=' . $createdProductId, null, $adminJar);
    $adminDetailJson = json_decode($adminDetail['body'], true);
    $t->assertTrue(
        $adminDetail['status'] === 200 && !empty($adminDetailJson['success']) && (int) ($adminDetailJson['product']['id'] ?? 0) === $createdProductId,
        'F-13.1 GET /api/admin/products/detail returns product JSON for verified admin'
    );

    $adminApprove = $t->postWithCsrf('api/admin/products/moderate', [
        'action' => 'approve',
        'id' => $createdProductId,
    ], $adminJar);
    $adminApproveJson = json_decode($adminApprove['body'], true);
    $t->assertTrue(
        $adminApprove['status'] === 200 && !empty($adminApproveJson['success']),
        'F-13.1 POST /api/admin/products/moderate approve succeeds with CSRF'
    );

    $adminMetrics = $t->httpRequest('GET', 'api/admin/dashboard-metrics', null, $adminJar);
    $adminMetricsJson = json_decode($adminMetrics['body'], true);
    $t->assertTrue(
        $adminMetrics['status'] === 200 && !empty($adminMetricsJson['success']) && isset($adminMetricsJson['metrics']['total_orders']),
        'F-13.1 GET /api/admin/dashboard-metrics returns dashboard metrics for verified admin'
    );

    $myDelete = $t->postWithCsrf('api/my-products', [
        'action' => 'delete_ajax',
        'id' => $createdProductId,
    ], $adminJar);
    $myDeleteJson = json_decode($myDelete['body'], true);
    $t->assertTrue(
        $myDelete['status'] === 200 && !empty($myDeleteJson['success']),
        'F-13.1 Admin POST /api/my-products delete_ajax deletes catalog product cleanly'
    );

    $t->pdo->prepare('DELETE FROM notifications WHERE user_id = ?')->execute([$user['id']]);
    $t->pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$createdProductId]);
}

// Cleanup
$t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?)")->execute([$user['id'], $admin['id']]);

exit($t->summary('ArchitectureBoundariesTest'));
