<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Services/GuestCartTokenService.php';

$t = new TestHarness();
$pdo = $t->pdo;

// 1. Single PDO connection reused between config/config.php and Database singleton
$t->assertTrue(
    Database::getInstance()->getConnection() === $GLOBALS['pdo'],
    'Database::getInstance()->getConnection() reuses the single request PDO instance'
);

// 2. Favicon endpoints return HTTP 200 with valid content
$icoResp = $t->httpRequest('GET', 'favicon.ico');
$t->assertEquals(200, $icoResp['status'], '/favicon.ico returns HTTP 200');
$t->assertTrue(
    stripos($icoResp['headers'], 'Content-Type: image/x-icon') !== false
        || stripos($icoResp['headers'], 'Content-Type: image/vnd.microsoft.icon') !== false,
    '/favicon.ico serves ICO content type'
);
$t->assertTrue(
    strlen($icoResp['body']) > 22 && substr($icoResp['body'], 0, 6) === "\x00\x00\x01\x00\x01\x00",
    '/favicon.ico returns valid binary ICO header'
);
$svgResp = $t->httpRequest('GET', 'assets/images/favicon.svg');
$t->assertEquals(200, $svgResp['status'], 'assets/images/favicon.svg returns HTTP 200');
$t->assertContains('<svg', $svgResp['body'], 'assets/images/favicon.svg returns SVG markup');

$homeCheck = $t->httpRequest('GET', '');
$t->assertEquals(200, $homeCheck['status'], 'Passive GET / returns HTTP 200');
$t->assertContains('assets/images/favicon.svg', $homeCheck['body'], 'Home view links SVG favicon');

$productsCheck = $t->httpRequest('GET', 'products');
$t->assertEquals(200, $productsCheck['status'], 'GET /products returns HTTP 200');
$t->assertContains('assets/images/favicon.svg', $productsCheck['body'], 'Products view links SVG favicon');

// Test fixtures with cleanup
$seller = $t->createTestUser('user');
$buyerForCron = $t->createTestUser('user');
$catId = (int) $pdo->query('SELECT id FROM categories ORDER BY id ASC LIMIT 1')->fetchColumn();
$slug = 'qa-gcp-' . bin2hex(random_bytes(4));
$pdo->prepare(
    "INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity)
     VALUES (?, ?, 'QA Guest Cart Prod Item', ?, 'desc', 25000, 'good', 'active', 10)"
)->execute([$seller['id'], $catId, $slug]);
$productId = (int) $pdo->lastInsertId();

$createdCartTokens = [];
$createdCartIds = [];
$createdOrderNumbers = [];

register_shutdown_function(static function () use ($pdo, $seller, $buyerForCron, $productId, &$createdCartTokens, &$createdCartIds, &$createdOrderNumbers): void {
    foreach ($createdOrderNumbers as $number) {
        $pdo->prepare('DELETE oi FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.order_number = ?')->execute([$number]);
        $pdo->prepare('DELETE FROM orders WHERE order_number = ?')->execute([$number]);
    }
    if ($createdCartTokens) {
        $ph = implode(',', array_fill(0, count($createdCartTokens), '?'));
        $pdo->prepare("DELETE ci FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.guest_token IN ({$ph})")->execute($createdCartTokens);
        $pdo->prepare("DELETE FROM carts WHERE guest_token IN ({$ph})")->execute($createdCartTokens);
    }
    if ($createdCartIds) {
        $ph = implode(',', array_fill(0, count($createdCartIds), '?'));
        $pdo->prepare("DELETE FROM cart_items WHERE cart_id IN ({$ph})")->execute($createdCartIds);
        $pdo->prepare("DELETE FROM carts WHERE id IN ({$ph})")->execute($createdCartIds);
    }
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$productId]);
    $pdo->prepare('DELETE FROM users WHERE id IN (?, ?)')->execute([$seller['id'], $buyerForCron['id']]);
});

// 3. Passive GET / does NOT emit guest_cart_token cookie and does NOT create a carts row
$cartsBeforePassive = (int) $pdo->query('SELECT COUNT(*) FROM carts WHERE user_id IS NULL')->fetchColumn();
$passiveJar = $t->newCookieJar('gcp_passive');
$passiveHome = $t->httpRequest('GET', '', null, $passiveJar);
$cartsAfterPassive = (int) $pdo->query('SELECT COUNT(*) FROM carts WHERE user_id IS NULL')->fetchColumn();
$t->assertTrue(
    stripos($passiveHome['headers'], 'Set-Cookie: guest_cart_token=') === false,
    'Passive GET / does not emit guest_cart_token cookie'
);
$t->assertEquals(null, $t->getCookieValue($passiveJar, 'guest_cart_token'), 'Passive jar has no guest_cart_token');
$t->assertEquals($cartsBeforePassive, $cartsAfterPassive, 'Passive GET / does not create any guest cart row in DB');

// 4. Adding an item via /api/cart sets HttpOnly SameSite=Lax cookie & stores SHA-256 hash in DB
$guestJar = $t->newCookieJar('gcp_guest');
$addResp = $t->postWithCsrf('api/cart', ['action' => 'add', 'product_id' => $productId, 'quantity' => 1], $guestJar);
$addJson = json_decode($addResp['body'], true);
$t->assertEquals(200, $addResp['status'], 'Guest POST /api/cart add returns HTTP 200');
$t->assertTrue(($addJson['success'] ?? false) === true, 'Guest POST /api/cart add succeeds');

$setCookieLine = '';
foreach (preg_split('/\r\n|\n|\r/', $addResp['headers']) ?: [] as $line) {
    if (stripos($line, 'Set-Cookie:') === 0 && stripos($line, 'guest_cart_token=') !== false) {
        $setCookieLine = $line;
        break;
    }
}
$t->assertTrue($setCookieLine !== '', 'Adding item emits Set-Cookie for guest_cart_token');
$t->assertTrue(preg_match('/guest_cart_token=([a-f0-9]{64})(?:;|$)/i', $setCookieLine, $tokMatch) === 1, 'guest_cart_token cookie value is 64 lowercase hex chars');
$rawToken = (string) ($tokMatch[1] ?? '');
$t->assertTrue(stripos($setCookieLine, 'HttpOnly') !== false, 'guest_cart_token cookie has HttpOnly attribute');
$t->assertTrue(stripos($setCookieLine, 'SameSite=Lax') !== false, 'guest_cart_token cookie has SameSite=Lax attribute');

$tokenHash = hash('sha256', $rawToken);
$createdCartTokens[] = $rawToken;
$createdCartTokens[] = $tokenHash;

$rawCountStmt = $pdo->prepare('SELECT COUNT(*) FROM carts WHERE guest_token = ?');
$rawCountStmt->execute([$rawToken]);
$t->assertEquals(0, (int) $rawCountStmt->fetchColumn(), 'DB never stores raw guest_cart_token');

$hashCountStmt = $pdo->prepare('SELECT id, updated_at FROM carts WHERE guest_token = ?');
$hashCountStmt->execute([$tokenHash]);
$hashedCartRow = $hashCountStmt->fetch(PDO::FETCH_ASSOC);
$t->assertTrue(is_array($hashedCartRow), 'DB stores SHA-256 hash of guest_cart_token');
$guestCartId = (int) ($hashedCartRow['id'] ?? 0);

// 6. Mutating an item updates carts.updated_at
$pdo->prepare('UPDATE carts SET updated_at = DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE id = ?')->execute([$guestCartId]);
$backdated = (string) $pdo->query("SELECT updated_at FROM carts WHERE id = {$guestCartId}")->fetchColumn();
$updateResp = $t->postWithCsrf('api/cart', ['action' => 'update', 'product_id' => $productId, 'quantity' => 2], $guestJar);
$t->assertEquals(200, $updateResp['status'], 'Guest cart update returns HTTP 200');
$updatedAfter = (string) $pdo->query("SELECT updated_at FROM carts WHERE id = {$guestCartId}")->fetchColumn();
$t->assertTrue(
    strtotime($updatedAfter) > strtotime($backdated),
    'Mutating guest cart item refreshes carts.updated_at',
    "before={$backdated} after={$updatedAfter}"
);

// 5. Drop PHPSESSID completely — keep ONLY guest_cart_token in a brand-new cookie jar
$tokenOnlyJar = $t->newCookieJar('gcp_token_only');
$cookieLine = "127.0.0.1\tFALSE\t/\tFALSE\t" . (time() + 86400) . "\tguest_cart_token\t{$rawToken}\n";
file_put_contents($tokenOnlyJar, "# Netscape HTTP Cookie File\n" . $cookieLine);

$homeAfterSessionReset = $t->httpRequest('GET', '', null, $tokenOnlyJar);
$t->assertEquals(200, $homeAfterSessionReset['status'], 'GET / with guest_cart_token-only jar returns 200');
$t->assertContains(
    'class="green-header__cart-count cart-count">2</span>',
    $homeAfterSessionReset['body'],
    'Header cart badge preserves guest quantity after PHPSESSID is cleared'
);

$cartAfterSessionReset = $t->httpRequest('GET', 'cart', null, $tokenOnlyJar);
$t->assertEquals(200, $cartAfterSessionReset['status'], 'GET /cart with guest_cart_token-only jar returns 200');
$t->assertContains('QA Guest Cart Prod Item', $cartAfterSessionReset['body'], '/cart preserves guest items after PHPSESSID is cleared');

$checkoutPage = $t->httpRequest('GET', 'checkout', null, $tokenOnlyJar);
preg_match('/name="checkout_key"\s+value="([a-f0-9]{64})"/', $checkoutPage['body'], $ckMatch);
$checkoutKey = (string) ($ckMatch[1] ?? '');
$t->assertTrue($checkoutPage['status'] === 200 && strlen($checkoutKey) === 64, 'Checkout page loads with guest_cart_token-only jar');

$pdo->prepare('UPDATE carts SET updated_at = DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE id = ?')->execute([$guestCartId]);
$backdatedBeforeCheckout = (string) $pdo->query("SELECT updated_at FROM carts WHERE id = {$guestCartId}")->fetchColumn();

$orderResp = $t->postWithCsrf('payment/vnpay/create', [
    'payment_method' => 'cod',
    'checkout_key' => $checkoutKey,
    'shipping_name' => 'Token Only Guest',
    'shipping_phone' => '0900000222',
    'specific_address' => '10 QA Lane',
], $tokenOnlyJar, ['X-Requested-With: XMLHttpRequest']);
$orderJson = json_decode($orderResp['body'], true);
$t->assertEquals('00', $orderJson['code'] ?? null, 'Guest COD checkout succeeds with guest_cart_token-only jar after PHPSESSID loss');
$orderNum = (string) ($orderJson['order_number'] ?? '');
if ($orderNum !== '') {
    $createdOrderNumbers[] = $orderNum;
}
$remainingItems = (int) $pdo->query("SELECT COUNT(*) FROM cart_items WHERE cart_id = {$guestCartId}")->fetchColumn();
$t->assertEquals(0, $remainingItems, 'Guest COD checkout removes purchased item from hashed guest cart');
$updatedAfterCheckout = (string) $pdo->query("SELECT updated_at FROM carts WHERE id = {$guestCartId}")->fetchColumn();
$t->assertTrue(
    strtotime($updatedAfterCheckout) > strtotime($backdatedBeforeCheckout),
    'Checkout removing guest cart items refreshes carts.updated_at'
);

// 7. Cron /cron/cleanup-guest-carts auth and retention matrix
$cronMissing = $t->httpRequest('GET', 'cron/cleanup-guest-carts');
$t->assertEquals(403, $cronMissing['status'], 'cleanup-guest-carts rejects missing secret_key (403)');
$cronInvalid = $t->httpRequest('GET', 'cron/cleanup-guest-carts?secret_key=wrong_key');
$t->assertEquals(403, $cronInvalid['status'], 'cleanup-guest-carts rejects invalid secret_key (403)');

$makeCart = static function (?int $userId, int $cartDaysAgo, ?int $itemDaysAgo) use ($pdo, $productId, &$createdCartIds): int {
    $tok = $userId === null ? hash('sha256', bin2hex(random_bytes(32))) : null;
    $stmt = $pdo->prepare('INSERT INTO carts (user_id, guest_token, created_at, updated_at) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL ? DAY), DATE_SUB(NOW(), INTERVAL ? DAY))');
    $stmt->execute([$userId, $tok, $cartDaysAgo, $cartDaysAgo]);
    $cid = (int) $pdo->lastInsertId();
    $createdCartIds[] = $cid;
    if ($itemDaysAgo !== null) {
        $iStmt = $pdo->prepare('INSERT INTO cart_items (cart_id, product_id, quantity, added_price, condition_snapshot, added_at, updated_at) VALUES (?, ?, 1, 25000, \'good\', DATE_SUB(NOW(), INTERVAL ? DAY), DATE_SUB(NOW(), INTERVAL ? DAY))');
        $iStmt->execute([$cid, $productId, $itemDaysAgo, $itemDaysAgo]);
    }
    return $cid;
};

$staleWithItem = $makeCart(null, 35, 35);
$emptyStale = $makeCart(null, 10, null);
$oldCartRecentItem = $makeCart(null, 35, 1);
$recentActive = $makeCart(null, 2, 2);
$userCartStale = $makeCart((int) $buyerForCron['id'], 60, 60);

$cronKey = (string) (getenv('CRON_SECRET_KEY') ?: 'qa_local_cron_secret_only');
$cronOk = $t->httpRequest('GET', 'cron/cleanup-guest-carts?secret_key=' . urlencode($cronKey));
$t->assertEquals(200, $cronOk['status'], 'cleanup-guest-carts succeeds with valid CRON_SECRET_KEY (200)');
$t->assertContains('Cleaned up ', $cronOk['body'], 'cleanup-guest-carts prints summary');

$cartExists = static fn(int $cid): bool => (int) $pdo->query("SELECT COUNT(*) FROM carts WHERE id = {$cid}")->fetchColumn() === 1;
$itemCount = static fn(int $cid): int => (int) $pdo->query("SELECT COUNT(*) FROM cart_items WHERE cart_id = {$cid}")->fetchColumn();

$t->assertEquals(false, $cartExists($staleWithItem), 'Deletes guest cart with items older than 30 days');
$t->assertEquals(0, $itemCount($staleWithItem), 'Deletes items belonging to stale guest cart');
$t->assertEquals(false, $cartExists($emptyStale), 'Deletes empty guest cart older than 7 days');
$t->assertEquals(true, $cartExists($oldCartRecentItem), 'Keeps 35d-old guest cart whose item was updated yesterday');
$t->assertEquals(1, $itemCount($oldCartRecentItem), 'Keeps item inside 35d-old guest cart updated yesterday');
$t->assertEquals(true, $cartExists($recentActive), 'Keeps recent active guest cart');
$t->assertEquals(true, $cartExists($userCartStale), 'Never deletes authenticated user cart regardless of age');
$t->assertEquals(1, $itemCount($userCartStale), 'Never deletes items inside authenticated user cart');

exit($t->summary('GuestCartProductionTest'));
