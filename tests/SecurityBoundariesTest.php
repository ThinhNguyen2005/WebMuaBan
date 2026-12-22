<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$root = $t->rootDir();

$victim = $t->createTestUser('user', 'active');
$attacker = $t->createTestUser('user', 'active');
$admin = $t->createTestUser('admin', 'active');
$seller = $t->createTestUser('user', 'active');

$anonJar = $t->newCookieJar('sec_anon');
$attackerJar = $t->newCookieJar('sec_attacker');
$adminJar = $t->newCookieJar('sec_admin');

// Seed an order owned by $victim for F-01.8 check
$stmtProd = $t->pdo->query("SELECT id, title, price FROM products WHERE status = 'active' LIMIT 1");
$prod = $stmtProd->fetch(PDO::FETCH_ASSOC);
if (!$prod) {
    $t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA Security Item', 'qa-sec-item', 'desc', 100000, 'good', 'active', 2)")
        ->execute([$seller['id']]);
    $prod = ['id' => (int) $t->pdo->lastInsertId(), 'title' => 'QA Security Item', 'price' => 100000];
}

// 1. F-07.1 Session fixation: customer login is retired; exercise the live admin login.
$t->httpRequest('GET', 'admin/login', null, $adminJar);
$preSessId = $t->getCookieValue($adminJar, 'PHPSESSID');
$loginResp = $t->loginViaHttp($admin['email'], $admin['password'], $adminJar);
$postSessId = $t->getCookieValue($adminJar, 'PHPSESSID');
$t->assertTrue(
    !empty($preSessId) && !empty($postSessId) && $preSessId !== $postSessId,
    'F-07.1 PHPSESSID rotates on admin login',
    "pre=" . var_export($preSessId, true) . " post=" . var_export($postSessId, true)
);
$t->loginViaHttp($attacker['email'], $attacker['password'], $attackerJar);
$firebaseSrc = file_get_contents($root . '/app/Controllers/user/FirebaseAuthController.php');
$t->assertContains('session_regenerate_id(true)', $firebaseSrc, 'F-07.1 FirebaseAuthController calls session_regenerate_id(true)');

// 2. F-01.1 Retired profile endpoint cannot mutate customer data.
$respRetiredProfile = $t->httpRequest('POST', 'api/profile', ['user_id' => $victim['id'], 'user_full_name' => 'Pwned'], $attackerJar);
$victimAfterRetiredProfile = $t->pdo->query("SELECT full_name FROM users WHERE id = " . $victim['id'])->fetchColumn();
$t->assertEquals(404, $respRetiredProfile['status'], 'F-01.1 Retired profile API returns 404');
$t->assertNotEquals('Pwned', $victimAfterRetiredProfile, 'F-01.1 Retired profile request cannot mutate victim account');

// 3. F-01.2 & F-02.3 ThemeController auth + path traversal (using real action names)
$respThemeCust = $t->httpRequest('POST', 'app/Controllers/admin/ThemeController.php', [
    'action' => 'save_settings',
    'settings' => ['primary_color' => '#000000'],
], $attackerJar);
$t->assertTrue($respThemeCust['status'] === 401 || $respThemeCust['status'] === 403, 'F-01.2 Non-admin blocked from ThemeController save_settings', 'status=' . $respThemeCust['status'] . ' body=' . substr($respThemeCust['body'], 0, 120));

$probeTarget = $root . '/.agents/remediation/.runtime/traversal_probe.txt';
file_put_contents($probeTarget, 'keep-me');
$t->loginViaHttp($admin['email'], $admin['password'], $adminJar);

// Product catalog writes belong to admins; keep legacy seller aliases closed.
$legacyDenied = $t->postWithCsrf('api/sell/create', [
    'title' => 'Blocked customer publish',
    'category_id' => 1,
    'description' => 'must not be created',
    'price' => '125000',
    'condition_status' => 'good',
], $attackerJar);
$t->assertTrue(in_array($legacyDenied['status'], [403], true), 'Customer denied at legacy product publish endpoint', 'status=' . $legacyDenied['status']);
$blockedCount = (int) $t->pdo->query("SELECT COUNT(*) FROM products WHERE title = 'Blocked customer publish'")->fetchColumn();
$t->assertEquals(0, $blockedCount, 'Denied customer publish leaves product table unchanged');

$legacySellerDenied = $t->httpRequest('GET', 'app/Controllers/product/ProductUserController.php?action=get_details_ajax&id=1', null, $attackerJar);
$t->assertEquals(404, $legacySellerDenied['status'], 'Retired direct seller product controller alias returns 404');
$t->assertEquals(403, $t->httpRequest('GET', 'api/my-products?action=get_details_ajax&id=1', null, $attackerJar)['status'], 'Non-admin is denied canonical /api/my-products');
$cartResponse = $t->httpRequest('GET', 'api/cart?action=get', null, $anonJar);
$cartJson = json_decode($cartResponse['body'], true);
$t->assertTrue(
    $cartResponse['status'] === 200
    && ($cartJson['success'] ?? false) === true
    && ($cartJson['items'] ?? null) === []
    && (int) ($cartJson['cart_count'] ?? -1) === 0,
    'Fresh guest cart is empty through canonical /api/cart?action=get',
    'status=' . $cartResponse['status'] . ' body=' . substr($cartResponse['body'], 0, 160)
);

$adminPublish = $t->postWithCsrf('api/sell/create', [
    'title' => 'QA Admin Published Catalog Item',
    'category_id' => 1,
    'description' => 'Deterministic admin publishing policy check',
    'price' => '125000',
    'condition_status' => 'good',
], $adminJar);
$adminPublishJson = json_decode($adminPublish['body'], true) ?: [];
$t->assertTrue($adminPublish['status'] === 200 && ($adminPublishJson['success'] ?? false), 'Admin can publish product through canonical form endpoint', 'status=' . $adminPublish['status']);
$publishedId = (int) ($adminPublishJson['product_id'] ?? 0);
$t->assertTrue($publishedId > 0, 'Admin publish returns a persisted product id', 'body=' . substr($adminPublish['body'], 0, 180));
if ($publishedId > 0) {
    $publishedRow = $t->pdo->query("SELECT status, user_id FROM products WHERE id = {$publishedId}")->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals('active', $publishedRow['status'] ?? null, 'Admin-created catalog item is published immediately');
    $t->pdo->prepare('DELETE FROM product_images WHERE product_id = ?')->execute([$publishedId]);
    $t->pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$publishedId]);
}

$stockProductSlug = 'qa-admin-stock-' . bin2hex(random_bytes(4));
$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA Admin Stock Item', ?, 'stock policy', 50000, 'good', 'active', 2)")
    ->execute([$admin['id'], $stockProductSlug]);
$stockProductId = (int) $t->pdo->lastInsertId();
$stockDenied = $t->postWithCsrf('api/admin/products/stock', ['product_id' => $stockProductId, 'stock_quantity' => 5], $attackerJar);
$t->assertEquals(403, $stockDenied['status'], 'Customer denied admin stock update');
$stockSaved = $t->postWithCsrf('api/admin/products/stock', ['product_id' => $stockProductId, 'stock_quantity' => 5], $adminJar);
$stockSavedJson = json_decode($stockSaved['body'], true) ?: [];
$t->assertTrue($stockSaved['status'] === 200 && ($stockSavedJson['success'] ?? false), 'Admin can update product stock through CMS', 'status=' . $stockSaved['status']);
$stockQuantityNow = (int) $t->pdo->query("SELECT stock_quantity FROM products WHERE id = {$stockProductId}")->fetchColumn();
$t->assertEquals(5, $stockQuantityNow, 'CMS stock update persists inventory quantity');
$t->pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$stockProductId]);

$orderNumber = 'QAADMIN_' . strtoupper(bin2hex(random_bytes(4)));
$t->pdo->prepare("INSERT INTO orders (order_number, buyer_id, subtotal_amount, discount_amount, total_amount, status, payment_method, payment_status, inventory_state, created_at, updated_at) VALUES (?, ?, 125000, 0, 125000, 'pending', 'cod', 'pending', 'reserved', NOW(), NOW())")
    ->execute([$orderNumber, $victim['id']]);
$adminOrderId = (int) $t->pdo->lastInsertId();
$t->pdo->prepare("INSERT INTO order_items (order_id, product_id, product_title, product_price, quantity, subtotal) VALUES (?, ?, 'QA Admin Order Item', 125000, 1, 125000)")
    ->execute([$adminOrderId, (int) $prod['id']]);
$orderDenied = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $adminOrderId, 'status' => 'confirmed'], $attackerJar);
$t->assertEquals(403, $orderDenied['status'], 'Customer denied admin order transition');
foreach (['confirmed', 'shipping', 'delivered', 'mark_cod_paid'] as $transition) {
    $transitionResponse = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $adminOrderId, 'status' => $transition], $adminJar);
    $transitionJson = json_decode($transitionResponse['body'], true) ?: [];
    $t->assertTrue($transitionResponse['status'] === 200 && ($transitionJson['success'] ?? false), 'Admin COD order transition ' . $transition . ' succeeds', 'status=' . $transitionResponse['status']);
}
$orderResult = $t->pdo->query("SELECT status, payment_status, inventory_state FROM orders WHERE id = {$adminOrderId}")->fetch(PDO::FETCH_ASSOC);
$t->assertEquals('delivered', $orderResult['status'] ?? null, 'COD order reaches delivered state');
$t->assertEquals('paid', $orderResult['payment_status'] ?? null, 'Admin payment confirmation records received COD payment');
$t->assertEquals('committed', $orderResult['inventory_state'] ?? null, 'COD payment confirmation commits reserved inventory');
$t->pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$adminOrderId]);
$t->pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$adminOrderId]);

$respTrav = $t->postWithCsrf('app/Controllers/admin/ThemeController.php?action=remove_website_bg', json_encode([
    'path' => '.agents/remediation/.runtime/traversal_probe.txt',
]), $adminJar, ['Content-Type: application/json'], 'public/admin/index.php');
$t->assertTrue(file_exists($probeTarget), 'F-02.3 Path traversal unlink prevented outside upload dir');
$t->assertEquals(400, $respTrav['status'], 'F-02.3 Path traversal returns 400 rejection');
@unlink($probeTarget);

// 4. F-01.3 Account management is removed while admin authentication remains enforced.
$respAcctCust = $t->httpRequest('POST', 'app/Controllers/admin/QuanLyTaiKhoanController.php', [
    'action' => 'block',
    'user_id' => $victim['id'],
], $attackerJar);
$victimStatus = $t->pdo->query("SELECT status FROM users WHERE id = " . $victim['id'])->fetchColumn();
$t->assertEquals(404, $respAcctCust['status'], 'F-01.3 Removed account management endpoint returns 404');
$adminPageAsCustomer = $t->httpRequest('GET', 'public/admin/index.php?page=dashboard', null, $attackerJar);
$t->assertTrue($adminPageAsCustomer['status'] === 401 || $adminPageAsCustomer['status'] === 403, 'F-01.3 Non-admin remains blocked from admin dashboard', 'status=' . $adminPageAsCustomer['status']);
$t->assertEquals('active', $victimStatus, 'F-01.3 User data remains unchanged after removed endpoint request');

// 5. F-01.4 query.php & refund.php auth
$respQuery = $t->httpRequest('GET', 'app/Controllers/payment/query.php', null, $attackerJar);
$respRefund = $t->httpRequest('GET', 'app/Controllers/payment/refund.php', null, $attackerJar);
$t->assertTrue($respQuery['status'] === 401 || $respQuery['status'] === 403, 'F-01.4 Customer denied access to payment/query.php', 'status=' . $respQuery['status']);
$t->assertTrue($respRefund['status'] === 401 || $respRefund['status'] === 403, 'F-01.4 Customer denied access to payment/refund.php', 'status=' . $respRefund['status']);

// 6. F-01.5 Message role spoofing + IDOR
$respSpoof = $t->postWithCsrf('api/chat', [
    'role' => 'admin',
    'box_chat_id' => $victim['id'],
    'content' => 'spoofed admin message',
], $attackerJar);
$spoofRow = $t->pdo->prepare("SELECT m.role FROM messages m JOIN box_chat b ON m.box_chat_id = b.id WHERE b.user_id = ? AND m.content = 'spoofed admin message' LIMIT 1");
$spoofRow->execute([$victim['id']]);
$t->assertTrue($respSpoof['status'] === 404 && $spoofRow->fetchColumn() === false, 'F-01.5 Retired chat API cannot accept role spoofing or write messages', 'status=' . $respSpoof['status']);

$respGetMsgAnon = $t->httpRequest('POST', 'api/chat/messages', [
    'user_id' => $victim['id'],
], $anonJar);
$t->assertEquals(404, $respGetMsgAnon['status'], 'F-01.5 Retired chat messages endpoint returns 404');

// 7. F-01.6 Debug scripts disabled/removed
$respCheckSchema = $t->httpRequest('GET', 'public/check_schema.php', null, $anonJar);
$respTestNotif = $t->httpRequest('GET', 'app/Controllers/admin/TestNotification.php', null, $anonJar);
$t->assertTrue(
    !file_exists($root . '/public/check_schema.php') && strpos($respCheckSchema['body'], 'SHOW TABLES') === false && strpos($respCheckSchema['body'], 'muabandocu') === false,
    'F-01.6 public/check_schema.php removed and leaks no schema',
    'status=' . $respCheckSchema['status']
);
$t->assertTrue(
    !file_exists($root . '/app/Controllers/admin/TestNotification.php') && strpos($respTestNotif['body'], 'TestNotification') === false,
    'F-01.6 TestNotification.php removed and produces no debug output',
    'status=' . $respTestNotif['status']
);

// 8. F-01.7 Cron secret_key validation
$respCron1 = $t->httpRequest('GET', 'app/Cron/check_abandoned_carts_cron.php?secret_key=anything_wrong', null, $anonJar);
$respCron2 = $t->httpRequest('GET', 'app/Cron/send_notifications_cron.php?secret_key=anything_wrong', null, $anonJar);
$t->assertTrue($respCron1['status'] === 403 || strpos($respCron1['body'], 'Access denied') !== false, 'F-01.7 check_abandoned_carts_cron rejects invalid secret_key', 'body=' . $respCron1['body']);
$t->assertTrue($respCron2['status'] === 403 || strpos($respCron2['body'], 'Access denied') !== false, 'F-01.7 send_notifications_cron rejects invalid secret_key', 'body=' . $respCron2['body']);

// 9. F-01.8 NotificationAPI anonymous guard & Cart/Order fallback guard
$respNotifApi = $t->httpRequest('GET', 'api/notifications?action=get_notifications', null, $anonJar);
$t->assertEquals(404, $respNotifApi['status'], 'F-01.8 Retired notification API returns 404');

// 10. F-02.1 Live admin banner upload rejects a PHP payload disguised as an image.
$fakePhpFile = tempnam(sys_get_temp_dir(), 'qa_upload_');
file_put_contents($fakePhpFile, "<?php echo 'PWNED'; ?>");
$fakeBanner = new CURLFile($fakePhpFile, 'image/jpeg', 'qa-banner.php');
$bannerTitle = 'QA rejected upload ' . bin2hex(random_bytes(4));
$beforeFakeUpload = (int) $t->pdo->query('SELECT COUNT(*) FROM admin_banner_images')->fetchColumn();
$fakeUploadResponse = $t->postWithCsrf('app/Controllers/admin/ThemeController.php?action=upload_banner', [
    'title' => $bannerTitle,
    'banner_image' => $fakeBanner,
], $adminJar, [], 'public/admin/index.php');
@unlink($fakePhpFile);
$afterFakeUpload = (int) $t->pdo->query('SELECT COUNT(*) FROM admin_banner_images')->fetchColumn();
$t->assertTrue($fakeUploadResponse['status'] >= 400, 'F-02.1 Admin banner upload rejects PHP disguised as JPEG', 'status=' . $fakeUploadResponse['status']);
$t->assertEquals($beforeFakeUpload, $afterFakeUpload, 'F-02.1 Rejected banner upload creates no database row');

// 11. F-02.2 Apache blocks PHP execution inside upload directories
$rcePaths = [
    $root . '/public/uploads/qa_rce_probe.php',
    $root . '/public/assets/uploads/qa_rce_probe.php',
];
$dockerAppContainer = trim((string) getenv('QA_DOCKER_APP_CONTAINER'));
foreach ($rcePaths as $idx => $rceDiskPath) {
    $dir = dirname($rceDiskPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    file_put_contents($rceDiskPath, "<?php echo 'APACHE_RCE_FAIL'; ?>");
    $rel = str_replace('\\', '/', substr($rceDiskPath, strlen($root) + 1));
    if ($dockerAppContainer !== '') {
        $containerPath = '/var/www/html/' . $rel;
        $seedB64 = base64_encode('file_put_contents(' . var_export($containerPath, true) . ', "<?php echo \'APACHE_RCE_FAIL\'; ?>");');
        exec('docker exec ' . escapeshellarg($dockerAppContainer) . ' php -r ' . escapeshellarg("eval(base64_decode('{$seedB64}'));"));
    }
    $respRce = $t->httpRequest('GET', $rel, null, $anonJar);
    @unlink($rceDiskPath);
    if ($dockerAppContainer !== '') {
        $containerPath = '/var/www/html/' . $rel;
        exec('docker exec ' . escapeshellarg($dockerAppContainer) . ' rm -f ' . escapeshellarg($containerPath));
    }
    $t->assertTrue(
        $respRce['status'] === 403 && strpos($respRce['body'], 'APACHE_RCE_FAIL') === false,
        "F-02.2 Apache denies PHP execution in " . dirname($rel),
        'status=' . $respRce['status'] . ' body=' . substr($respRce['body'], 0, 80)
    );
}

// 12. F-03.1 & F-03.2 & F-03.3 Secret/PII hygiene
$trackedLog = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' ls-files logs/payment_debug.log'));
$t->assertEquals('', $trackedLog, 'F-03.1 logs/payment_debug.log is untracked from git');

$sqlDump = file_get_contents($root . '/data/muabandocu.sql');
$t->assertNotContains('@gmail.com', $sqlDump, 'F-03.2 data/muabandocu.sql has no real gmail PII addresses');

$configPhp = (string) file_get_contents($root . '/config/config.php');
preg_match_all('/\b[A-Z0-9]{8,64}\b/', $configPhp, $cfgTokens);
$cfgTokenHashes = array_map(static fn(string $tok): string => hash('sha256', $tok), $cfgTokens[0] ?? []);
$t->assertTrue(
    !in_array('ea4861916d7f06389b6ba02384d709755f8b659ddeb9e45aa5982fdd5d1f6feb', $cfgTokenHashes, true),
    'F-03.3 config/config.php removes hardcoded VNPAY_HASH_SECRET'
);
$t->assertTrue(
    !in_array('7eb46d0416fac39f064fc551cc4b05fc4fa6e223d0a669b9e4713dfa32cc8320', $cfgTokenHashes, true),
    'F-03.3 config/config.php removes hardcoded VNPAY_TMN_CODE'
);

// 13. F-07.2 Password reset token hashed in DB and never leaked in return array
$auth = new Auth($t->pdo);
$resetRes = $auth->requestPasswordReset($attacker['email']);
$t->assertTrue(empty($resetRes['token']), 'F-07.2 requestPasswordReset does not return plaintext token');
$storedToken = $t->pdo->prepare("SELECT token FROM password_resets WHERE email = ? ORDER BY created_at DESC LIMIT 1");
$storedToken->execute([$attacker['email']]);
$tokRow = (string) $storedToken->fetchColumn();
$t->assertTrue(strlen($tokRow) === 64 && ctype_xdigit($tokRow), 'F-07.2 password_resets stores 64-char hex digest', 'len=' . strlen($tokRow));
$hashValidation = $auth->validateResetToken($tokRow);
$t->assertTrue($hashValidation['success'] === false, 'F-07.2 Stored DB hash itself cannot be redeemed as raw reset token');

// 14. F-07.3 Demoting active admin immediately revokes access on existing session
$t->pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$admin['id']]);
$respDemoted = $t->httpRequest('GET', 'public/admin/index.php?page=dashboard', null, $adminJar);
$t->assertTrue($respDemoted['status'] === 401 || $respDemoted['status'] === 403, 'F-07.3 Demoted admin session immediately blocked via DB role check', 'status=' . $respDemoted['status']);
$authPhpSrc = file_get_contents($root . '/app/Models/user/Auth.php');
$t->assertContains('u.role', $authPhpSrc, 'F-07.3 Auth::checkRememberMeToken selects u.role');

// 15. F-07.4 RememberMe cookie options check
$t->assertContains("'samesite'", strtolower($authPhpSrc), 'F-07.4 Auth::setRememberMeToken configures SameSite');
$t->assertContains('isHttpsRequest()', $authPhpSrc, 'F-07.4 Auth::setRememberMeToken uses isHttpsRequest()');

// 16. Removed admin broadcast endpoint and SearchAPI display error boundary.
$t->assertTrue(!is_file($root . '/app/Controllers/admin/NotificationController.php'), 'Admin broadcast controller is removed');
$searchApiSrc = file_get_contents($root . '/app/Controllers/extra/SearchAPI.php');
$t->assertNotContains("ini_set('display_errors', 1)", $searchApiSrc, 'F-14.2 SearchAPI disables display_errors=1');

// Cleanup seeded QA users & test product
$t->pdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$attacker['email']]);
$t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?, ?)")->execute([$victim['id'], $attacker['id'], $admin['id'], $seller['id']]);

exit($t->summary('SecurityBoundariesTest'));
