<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$root = $t->rootDir();

$user = $t->createTestUser('user', 'active');
$seller = $t->createTestUser('user', 'active');
$admin = $t->createTestUser('admin', 'active');

$userJar = $t->newCookieJar('csrf_user');
$adminJar = $t->newCookieJar('csrf_admin');

$t->loginViaHttp($user['email'], $user['password'], $userJar);
$t->loginViaHttp($admin['email'], $admin['password'], $adminJar);

// Seed an active product owned by $seller
$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA CSRF Product', ?, 'desc', 50000, 'good', 'active', 3)")
    ->execute([$seller['id'], 'qa-csrf-' . bin2hex(random_bytes(4))]);
$prodId = (int) $t->pdo->lastInsertId();

// Seed a notification for user
$t->pdo->prepare("INSERT INTO notifications (user_id, title, message, type, is_read) VALUES (?, 'QA Title', 'QA Body', 'info', 0)")
    ->execute([$user['id']]);
$notifId = (int) $t->pdo->lastInsertId();

// 1. F-04.1: Check CSRF meta tag present on storefront & admin
$homeResp = $t->httpRequest('GET', 'public/index.php', null, $userJar);
$t->assertTrue((bool) preg_match('/<meta\s+name=["\']csrf-token["\']\s+content=["\']([a-f0-9]{64})["\']/i', $homeResp['body'], $mUser), 'F-04.1 Storefront renders 64-char csrf-token meta tag');
$userCsrf = $mUser[1] ?? '';

$adminPageResp = $t->httpRequest('GET', 'public/admin/index.php', null, $adminJar);
$t->assertTrue((bool) preg_match('/<meta\s+name=["\']csrf-token["\']\s+content=["\']([a-f0-9]{64})["\']/i', $adminPageResp['body'], $mAdmin), 'F-04.1 Admin console renders 64-char csrf-token meta tag');
$adminCsrf = $mAdmin[1] ?? '';

// 2. F-04.1: Mutating endpoints MUST reject requests missing CSRF token with 403
$rProfNoCsrf = $t->httpRequest('POST', 'api/profile', [
    'user_name' => $user['username'],
    'user_full_name' => 'NoCsrfName',
    'user_email' => $user['email'],
], $userJar);
$t->assertEquals(404, $rProfNoCsrf['status'], 'F-04.1 Retired profile API is unavailable');

$rCartNoCsrf = $t->httpRequest('POST', 'api/cart', [
    'action' => 'add',
    'product_id' => $prodId,
    'quantity' => 1,
], $userJar);
$t->assertEquals(403, $rCartNoCsrf['status'], 'F-04.1 CartController rejects POST without CSRF (403)');

$rReviewNoCsrf = $t->httpRequest('POST', 'app/Controllers/review/SendReviewController.php', [
    'product_id' => $prodId,
    'content' => 'Good item',
    'rating' => 5,
], $userJar);
$t->assertEquals(404, $rReviewNoCsrf['status'], 'F-04.1 Retired customer review endpoint is unavailable');

$rMsgNoCsrf = $t->httpRequest('POST', 'api/chat', [
    'role' => 'user',
    'content' => 'Hello no csrf',
], $userJar);
$t->assertEquals(404, $rMsgNoCsrf['status'], 'F-04.1 Retired chat API is unavailable');

$rNotifNoCsrf = $t->httpRequest('POST', 'api/notifications?action=mark_all_read', json_encode([]), $userJar, ['Content-Type: application/json']);
$t->assertEquals(404, $rNotifNoCsrf['status'], 'F-04.1 Retired notification API is unavailable');

$rThemeNoCsrf = $t->httpRequest('POST', 'app/Controllers/admin/ThemeController.php', [
    'action' => 'save_settings',
    'settings' => ['primary_color' => '#2563eb'],
], $adminJar);
$t->assertEquals(403, $rThemeNoCsrf['status'], 'F-04.1 ThemeController rejects POST without CSRF (403)');

$rAcctNoCsrf = $t->httpRequest('POST', 'app/Controllers/admin/QuanLyTaiKhoanController.php', [
    'action' => 'unlock',
    'user_id' => $user['id'],
], $adminJar);
$t->assertEquals(404, $rAcctNoCsrf['status'], 'F-04.1 Removed account management endpoint returns 404');

$rCouponNoCsrf = $t->httpRequest('POST', 'app/Controllers/admin/CouponController.php?action=toggle_status', [
    'id' => 999999,
], $adminJar);
$t->assertEquals(403, $rCouponNoCsrf['status'], 'F-04.1 CouponController rejects POST without CSRF (403)');

// Positive check with valid CSRF header + F-05.3 special chars preserved
if ($userCsrf !== '') {
    $rCartWithCsrf = $t->httpRequest('POST', 'api/cart', [
        'action' => 'add',
        'product_id' => $prodId,
        'quantity' => 1,
    ], $userJar, ['X-CSRF-Token: ' . $userCsrf]);
    $cartJson = json_decode($rCartWithCsrf['body'], true);
    $t->assertTrue($rCartWithCsrf['status'] === 200 && ($cartJson['success'] ?? false) === true, 'F-04.1 CartController succeeds with valid X-CSRF-Token', 'body=' . substr($rCartWithCsrf['body'], 0, 120));

    $specialContent = 'Test &role=admin&price=100% <ok>';
    $retiredChatWithCsrf = $t->httpRequest('POST', 'api/chat', ['content' => $specialContent], $userJar, ['X-CSRF-Token: ' . $userCsrf]);
    $t->assertEquals(404, $retiredChatWithCsrf['status'], 'F-04.1 Retired chat stays unavailable even with valid CSRF');
} else {
    $t->assertTrue(false, 'F-04.1 Skipped valid CSRF checks because storefront csrf-token meta tag missing');
}

// 3. F-05.1 FrontendThemeRenderer XSS in CSS settings & banner title
$origPrimary = $t->pdo->query("SELECT setting_value FROM admin_theme_settings WHERE setting_key = 'primary_color'")->fetchColumn();
$t->pdo->prepare("UPDATE admin_theme_settings SET setting_value = ? WHERE setting_key = 'primary_color'")
    ->execute(["#2563eb;}</style><script>alert('xss_css')</script>"]);
$t->pdo->prepare("INSERT INTO admin_banner_images (image_path, title, description, event_type, is_active, sort_order) VALUES ('/public/uploads/banners/test.png', '<script>alert(\"xss_banner\")</script>', '<img src=x onerror=alert(2)>', 'default', 1, 99)")
    ->execute();
$xssBannerId = (int) $t->pdo->lastInsertId();

try {
    $xssHome = $t->httpRequest('GET', 'public/index.php', null, $userJar);
    $t->assertNotContains("<script>alert('xss_css')</script>", $xssHome['body'], 'F-05.1 Theme CSS sanitizes </style><script> breakout');
    $t->assertNotContains('<script>alert("xss_banner")</script>', $xssHome['body'], 'F-05.1 Banner title escapes script tags');
    $t->assertNotContains('<img src=x onerror=alert(2)>', $xssHome['body'], 'F-05.1 Banner description escapes raw img onerror');
} finally {
    if ($origPrimary !== false) {
        $t->pdo->prepare("UPDATE admin_theme_settings SET setting_value = ? WHERE setting_key = 'primary_color'")->execute([$origPrimary]);
    }
    $t->pdo->prepare("DELETE FROM admin_banner_images WHERE id = ?")->execute([$xssBannerId]);
}

// 4. F-05.2 Review & Notification XSS escaping + notifications.js fix
$reviewJsPath = $root . '/public/assets/js/user_review_system.js';
$reviewJs = is_file($reviewJsPath) ? file_get_contents($reviewJsPath) : '';
$notifJsPath = $root . '/public/assets/js/notifications.js';
$userChatJsPath = $root . '/public/assets/js/user_chat_system.js';
$adminChatJsPath = $root . '/public/assets/js/admin_chat_system.js';

$t->assertTrue(!is_file($reviewJsPath), 'F-05.2 Retired customer review client script is absent');
$t->assertTrue(!is_file($notifJsPath) && !is_file($userChatJsPath) && !is_file($adminChatJsPath), 'F-05.2 Retired notification and chat scripts are absent');

// Cleanup test data
$t->pdo->prepare("DELETE ci FROM cart_items ci JOIN carts c ON ci.cart_id = c.id WHERE c.user_id = ?")->execute([$user['id']]);
$t->pdo->prepare("DELETE FROM carts WHERE user_id = ?")->execute([$user['id']]);
$t->pdo->prepare("DELETE FROM notifications WHERE id = ?")->execute([$notifId]);
$t->pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$prodId]);
$t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?)")->execute([$user['id'], $seller['id'], $admin['id']]);

exit($t->summary('CsrfAndXssTest'));
