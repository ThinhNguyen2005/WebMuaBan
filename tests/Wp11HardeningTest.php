<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$pdo = $t->pdo;
$root = $t->rootDir();
$createdAdminId = null;
$createdEmails = [];
$guestJar = $t->newCookieJar('wp11_guest');
$adminJar = $t->newCookieJar('wp11_admin');
$newsletterJar = $t->newCookieJar('wp11_newsletter');
$activeProductId = (int) ($pdo->query("SELECT id FROM products WHERE status = 'active' AND stock_quantity > 0 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);

try {
    // 1. Checkout page hardening, COD-only form, SRI, WCAG, no external placeholders
    $t->assertTrue($activeProductId > 0, 'WP-11 Active in-stock product exists for checkout test');
    if ($activeProductId > 0) {
        $addCart = $t->postWithCsrf('api/cart', [
            'action' => 'add',
            'product_id' => $activeProductId,
            'quantity' => 1,
        ], $guestJar);
        $t->assertEquals(200, $addCart['status'], 'WP-11 Seeded guest cart item for checkout');
    }

    $checkoutResp = $t->httpRequest('GET', 'checkout', null, $guestJar);
    $t->assertEquals(200, $checkoutResp['status'], 'WP-11 GET /checkout returns HTTP 200');
    $checkoutBody = $checkoutResp['body'];
    $t->assertTrue(preg_match('/action=["\'][^"\']*\/payment\/create["\']/i', $checkoutBody) === 1, 'WP-11 Checkout form posts to /payment/create');
    $t->assertNotContains('payment/vnpay/create', $checkoutBody, 'WP-11 Checkout form removes payment/vnpay/create');
    $t->assertTrue(preg_match('/type=["\']radio["\'][^>]*value=["\']vnpay["\']/i', $checkoutBody) !== 1, 'WP-11 Checkout removes vnpay radio option');
    $t->assertTrue(preg_match('/font-awesome\/6\.4\.0\/css\/all\.min\.css[^>]*integrity=["\']sha384-/i', $checkoutBody) === 1, 'WP-11 Checkout loads FontAwesome CSS with SRI');
    $t->assertNotContains('font-awesome/6.4.0/js/all.min.js', $checkoutBody, 'WP-11 Checkout drops 1.47MB FontAwesome JS bundle');
    $t->assertContains('noindex', $checkoutBody, 'WP-11 Checkout emits noindex meta');
    $t->assertContains('<main id="main-content"', $checkoutBody, 'WP-11 Checkout exposes main landmark');
    $t->assertTrue(preg_match('/<button[^>]*data-coupon-empty/i', $checkoutBody) === 1, 'WP-11 Empty coupon trigger is a semantic button');
    $t->assertContains('for="manual-coupon-code"', $checkoutBody, 'WP-11 Manual coupon input has associated label');
    $t->assertContains('aria-label="Đóng"', $checkoutBody, 'WP-11 Voucher modal close button has Vietnamese aria-label');
    $t->assertTrue(preg_match('/class=["\']toast-container["\'][^>]*role=["\']status["\']/i', $checkoutBody) === 1, 'WP-11 Toast container announces status updates');
    $t->assertNotContains('placehold.co', $checkoutBody, 'WP-11 Checkout removes external placehold.co URL');
    $t->assertNotContains('#ee4d2d', $checkoutBody, 'WP-11 Checkout removes legacy orange voucher styling');
    $t->assertTrue(stripos($checkoutResp['headers'], 'Cache-Control: no-store') !== false, 'WP-11 GET /checkout sends Cache-Control: no-store');

    preg_match('/name="checkout_key"\s+value="([a-f0-9]{64})"/', $checkoutBody, $keyMatch);
    $checkoutKey = (string) ($keyMatch[1] ?? '');

    // 2. Both /payment/create and /payment/vnpay/create reject payment_method=vnpay
    foreach (['payment/create', 'payment/vnpay/create'] as $endpoint) {
        $reject = $t->postWithCsrf($endpoint, [
            'payment_method' => 'vnpay',
            'checkout_key' => $checkoutKey,
            'shipping_name' => 'WP11 Reject Test',
            'shipping_phone' => '0900000111',
            'specific_address' => '123 QA Street',
        ], $guestJar, ['X-Requested-With: XMLHttpRequest']);
        $rejectJson = json_decode($reject['body'], true) ?: [];
        $t->assertEquals(400, $reject['status'], "WP-11 POST /{$endpoint} rejects vnpay with HTTP 400");
        $t->assertEquals('99', $rejectJson['code'] ?? null, "WP-11 POST /{$endpoint} returns code=99 for vnpay");
    }

    // Remove guest cart item cleanly
    if ($activeProductId > 0) {
        $t->postWithCsrf('api/cart', ['action' => 'remove', 'product_id' => $activeProductId], $guestJar);
    }

    // 3. Admin legacy VNPay query.php & refund.php disabled (403, no form, no VNPAY DEMO, no curl_init)
    $admin = $t->createTestUser('admin', 'active');
    $createdAdminId = (int) $admin['id'];
    $loginResp = $t->loginViaHttp($admin['email'], $admin['password'], $adminJar);
    $t->assertTrue($loginResp['status'] === 302 || $loginResp['status'] === 200, 'WP-11 Admin login succeeds for legacy tool check');

    foreach (['app/Controllers/payment/query.php', 'app/Controllers/payment/refund.php'] as $toolPath) {
        $getTool = $t->httpRequest('GET', $toolPath, null, $adminJar);
        $t->assertEquals(403, $getTool['status'], "WP-11 Admin GET {$toolPath} returns 403");
        $t->assertNotContains('<form', strtolower($getTool['body']), "WP-11 Admin GET {$toolPath} renders no form");
        $t->assertNotContains('VNPAY DEMO', $getTool['body'], "WP-11 Admin GET {$toolPath} removes VNPAY DEMO");

        $postTool = $t->postWithCsrf($toolPath, ['orderid' => 'ORD1', 'paymentdate' => '20260101', 'amount' => '10000'], $adminJar, [], 'public/admin/index.php?page=dashboard');
        $t->assertEquals(403, $postTool['status'], "WP-11 Admin CSRF POST {$toolPath} returns 403");
        $t->assertNotContains('<form', strtolower($postTool['body']), "WP-11 Admin CSRF POST {$toolPath} renders no form");
        $t->assertNotContains('VNPAY DEMO', $postTool['body'], "WP-11 Admin CSRF POST {$toolPath} removes VNPAY DEMO");

        $toolSrc = (string) file_get_contents($root . '/' . $toolPath);
        $t->assertNotContains('curl_init', $toolSrc, "WP-11 {$toolPath} contains no outbound curl_init");
    }

    // 4. Production boot succeeds with empty VNPAY_TMN_CODE / VNPAY_HASH_SECRET
    $phpExe = PHP_BINARY;
    $phpIni = php_ini_loaded_file();
    $iniArg = ($phpIni !== false && is_file($phpIni)) ? (' -c ' . escapeshellarg($phpIni)) : '';
    $nFlag = ($phpIni !== false && is_string($phpIni) && basename($phpIni) === 'php-qa.ini') ? ' -n' : '';
    $env = array_merge(getenv() ?: [], $_ENV, [
        'APP_SKIP_DOTENV' => '1',
        'APP_ENV' => 'production',
        'APP_URL' => 'https://shop.example.com/',
        'DB_HOST' => (string) (getenv('DB_HOST') ?: '127.0.0.1'),
        'DB_PORT' => (string) (getenv('DB_PORT') ?: '13307'),
        'DB_NAME' => (string) (getenv('DB_NAME') ?: 'muabandocu_qa'),
        'DB_USER' => (string) (getenv('DB_USER') ?: 'root'),
        'DB_PASS' => 'wp11_dummy_prod_pass',
        'CRON_SECRET_KEY' => 'wp11_prod_cron_secret_ok',
        'VNPAY_TMN_CODE' => '',
        'VNPAY_HASH_SECRET' => '',
    ]);
    foreach ($env as $k => $v) {
        if (!is_string($k) || is_array($v)) {
            unset($env[$k]);
        } else {
            $env[$k] = (string) $v;
        }
    }
    $tmp = tempnam(sys_get_temp_dir(), 'wp11prod_');
    file_put_contents($tmp, "<?php\ndefine('HEALTHCHECK_RETURN_ON_DB_ERROR', true);\nrequire 'config/config.php'; echo 'PROD_BOOT_OK';\n");
    $cmd = escapeshellarg($phpExe) . $nFlag . $iniArg . ' ' . escapeshellarg($tmp);
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
    $prodOut = '';
    $prodErr = '';
    $prodExit = 1;
    if (is_resource($proc)) {
        fclose($pipes[0]);
        $prodOut = stream_get_contents($pipes[1]) ?: '';
        $prodErr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $prodExit = proc_close($proc);
    }
    @unlink($tmp);
    $t->assertEquals(0, $prodExit, 'WP-11 Production boot exits 0 without VNPay credentials', $prodErr);
    $t->assertContains('PROD_BOOT_OK', $prodOut, 'WP-11 Production boot reaches application code');
    $t->assertNotContains('Service configuration error', $prodOut . $prodErr, 'WP-11 Production boot has no config error');

    // 5. Newsletter subscription rate limiting (5 allowed, 6th returns 429)
    $pdo->exec("DELETE FROM rate_limits WHERE action = 'newsletter_subscribe'");
    $csrfNl = $t->fetchCsrfToken($newsletterJar, 'public/index.php');
    for ($i = 1; $i <= 6; $i++) {
        $em = "wp11-rl-{$i}-" . bin2hex(random_bytes(4)) . '@example.test';
        $createdEmails[] = $em;
        $nlResp = $t->httpRequest('POST', 'api/newsletter/subscribe', ['email' => $em], $newsletterJar, ['X-CSRF-Token: ' . $csrfNl]);
        if ($i <= 5) {
            $t->assertEquals(200, $nlResp['status'], "WP-11 Newsletter attempt {$i}/5 allowed");
        } else {
            $t->assertEquals(429, $nlResp['status'], 'WP-11 Newsletter attempt 6/5 blocked with HTTP 429');
        }
    }

    // 6. robots.txt rules
    $robots = $t->httpRequest('GET', 'robots.txt');
    $t->assertEquals(200, $robots['status'], 'WP-11 GET /robots.txt returns 200');
    foreach (['/admin', '/api/', '/cart', '/checkout', '/order-lookup', '/payment/', '/cron/', '/webhooks/'] as $disallowed) {
        $t->assertContains("Disallow: {$disallowed}", $robots['body'], "WP-11 robots.txt disallows {$disallowed}");
    }

    // 7. sitemap.xml validity, nosniff, canonical content routes, no retired routes
    $sitemap = $t->httpRequest('GET', 'sitemap.xml');
    $t->assertEquals(200, $sitemap['status'], 'WP-11 GET /sitemap.xml returns 200');
    $t->assertTrue(stripos($sitemap['headers'], 'X-Content-Type-Options: nosniff') !== false, 'WP-11 sitemap.xml sends nosniff header');
    $prevErrors = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($sitemap['body']);
    libxml_clear_errors();
    libxml_use_internal_errors($prevErrors);
    $t->assertTrue($xml !== false, 'WP-11 sitemap.xml is valid XML');
    foreach (['/articles', '/promotions', '/products', '/categories'] as $expectedLoc) {
        $t->assertContains($expectedLoc, $sitemap['body'], "WP-11 sitemap.xml includes {$expectedLoc}");
    }
    foreach (['/orders', '/login', '/register', '/wishlist', '/profile'] as $retiredLoc) {
        $t->assertNotContains($retiredLoc . '</loc>', $sitemap['body'], "WP-11 sitemap.xml excludes retired {$retiredLoc}");
    }

    // 8. Product detail rejects poisoned Host header
    if ($activeProductId > 0) {
        $poisonedProd = $t->httpRequest('GET', "product?id={$activeProductId}", null, null, ['Host: evil.example.com']);
        $t->assertEquals(200, $poisonedProd['status'], 'WP-11 Product detail responds 200 with untrusted Host');
        $t->assertNotContains('evil.example.com', $poisonedProd['body'], 'WP-11 Product detail canonical/OG/JSON-LD ignores untrusted Host');
    }

    // 9. Security headers on / and Cache-Control: no-store on private routes
    $homeResp = $t->httpRequest('GET', '');
    $t->assertEquals(200, $homeResp['status'], 'WP-11 GET / returns 200');
    $homeHeaders = strtolower($homeResp['headers']);
    foreach ([
        'x-content-type-options: nosniff',
        'x-frame-options: sameorigin',
        'referrer-policy:',
        'permissions-policy:',
        'content-security-policy:',
    ] as $hdr) {
        $t->assertTrue(strpos($homeHeaders, $hdr) !== false, "WP-11 GET / sends header {$hdr}");
    }
    foreach (['cart', 'checkout', 'order-lookup', 'admin/login'] as $privPath) {
        $privResp = $t->httpRequest('GET', $privPath);
        $t->assertTrue(stripos($privResp['headers'], 'Cache-Control: no-store') !== false, "WP-11 GET /{$privPath} sends Cache-Control: no-store");
    }

    // 10. SRI on / and /products CDN tags + ALLOWED_IMAGE_TYPES includes image/webp
    $productsResp = $t->httpRequest('GET', 'products');
    $t->assertEquals(200, $productsResp['status'], 'WP-11 GET /products returns 200');
    foreach (['/' => $homeResp['body'], '/products' => $productsResp['body']] as $label => $html) {
        $t->assertTrue(preg_match('/bootstrap@5\.3\.0\/dist\/css\/bootstrap\.min\.css[^>]*integrity=["\']sha384-/i', $html) === 1, "WP-11 {$label} has SRI on Bootstrap CSS");
        $t->assertTrue(preg_match('/bootstrap@5\.3\.0\/dist\/js\/bootstrap\.bundle\.min\.js[^>]*integrity=["\']sha384-/i', $html) === 1, "WP-11 {$label} has SRI on Bootstrap JS");
        $t->assertTrue(preg_match('/font-awesome\/6\.4\.0\/css\/all\.min\.css[^>]*integrity=["\']sha384-/i', $html) === 1, "WP-11 {$label} has SRI on FontAwesome CSS");
    }
    $t->assertTrue(defined('ALLOWED_IMAGE_TYPES') && in_array('image/webp', ALLOWED_IMAGE_TYPES, true), 'WP-11 ALLOWED_IMAGE_TYPES includes image/webp');
} finally {
    $pdo->exec("DELETE FROM rate_limits WHERE action = 'newsletter_subscribe'");
    if (!empty($createdEmails)) {
        $placeholders = implode(',', array_fill(0, count($createdEmails), '?'));
        $delNl = $pdo->prepare("DELETE FROM newsletter_subscribers WHERE email IN ({$placeholders})");
        $delNl->execute($createdEmails);
    }
    if ($createdAdminId !== null) {
        $pdo->prepare('DELETE FROM rate_limits WHERE identifier = ?')->execute([(string) $createdAdminId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$createdAdminId]);
    }
}

exit($t->summary('Wp11HardeningTest'));
