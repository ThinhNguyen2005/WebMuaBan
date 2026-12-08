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
$rProfNoCsrf = $t->httpRequest('POST', 'app/Controllers/user/ProfileUserController.php', [
    'user_name' => $user['username'],
    'user_full_name' => 'NoCsrfName',
    'user_email' => $user['email'],
], $userJar);
$t->assertEquals(403, $rProfNoCsrf['status'], 'F-04.1 ProfileUserController rejects POST without CSRF (403)');

$rCartNoCsrf = $t->httpRequest('POST', 'app/Controllers/cart/CartController.php', [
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
$t->assertEquals(403, $rReviewNoCsrf['status'], 'F-04.1 SendReviewController rejects POST without CSRF (403)');

$rMsgNoCsrf = $t->httpRequest('POST', 'app/Controllers/message/SendMessageController.php', [
    'role' => 'user',
    'content' => 'Hello no csrf',
], $userJar);
$t->assertEquals(403, $rMsgNoCsrf['status'], 'F-04.1 SendMessageController rejects POST without CSRF (403)');

$rNotifNoCsrf = $t->httpRequest('POST', 'app/Controllers/NotificationController.php?action=mark_all_read', json_encode([]), $userJar, ['Content-Type: application/json']);
$t->assertEquals(403, $rNotifNoCsrf['status'], 'F-04.1 NotificationController rejects POST without CSRF (403)');

$rThemeNoCsrf = $t->httpRequest('POST', 'app/Controllers/admin/ThemeController.php', [
    'action' => 'save_settings',
    'settings' => ['primary_color' => '#2563eb'],
], $adminJar);
$t->assertEquals(403, $rThemeNoCsrf['status'], 'F-04.1 ThemeController rejects POST without CSRF (403)');

$rAcctNoCsrf = $t->httpRequest('POST', 'app/Controllers/admin/QuanLyTaiKhoanController.php', [
    'action' => 'unlock',
    'user_id' => $user['id'],
], $adminJar);
$t->assertEquals(403, $rAcctNoCsrf['status'], 'F-04.1 QuanLyTaiKhoanController rejects POST without CSRF (403)');

$rCouponNoCsrf = $t->httpRequest('POST', 'app/Controllers/admin/CouponController.php?action=toggle_status', [
    'id' => 999999,
], $adminJar);
$t->assertEquals(403, $rCouponNoCsrf['status'], 'F-04.1 CouponController rejects POST without CSRF (403)');

// Positive check with valid CSRF header + F-05.3 special chars preserved
if ($userCsrf !== '') {
    $rCartWithCsrf = $t->httpRequest('POST', 'app/Controllers/cart/CartController.php', [
        'action' => 'add',
        'product_id' => $prodId,
        'quantity' => 1,
    ], $userJar, ['X-CSRF-Token: ' . $userCsrf]);
    $cartJson = json_decode($rCartWithCsrf['body'], true);
    $t->assertTrue($rCartWithCsrf['status'] === 200 && ($cartJson['success'] ?? false) === true, 'F-04.1 CartController succeeds with valid X-CSRF-Token', 'body=' . substr($rCartWithCsrf['body'], 0, 120));

    $specialContent = 'Test &role=admin&price=100% <ok>';
    $rMsgWithCsrf = $t->httpRequest('POST', 'app/Controllers/message/SendMessageController.php', [
        'role' => 'user',
        'content' => $specialContent,
    ], $userJar, ['X-CSRF-Token: ' . $userCsrf]);
    $t->assertTrue($rMsgWithCsrf['status'] === 200 && trim($rMsgWithCsrf['body']) === 'success', 'F-04.1 SendMessageController succeeds with valid X-CSRF-Token', 'body=' . substr($rMsgWithCsrf['body'], 0, 120));

    $savedMsg = $t->pdo->prepare("SELECT m.content FROM messages m JOIN box_chat b ON m.box_chat_id = b.id WHERE b.user_id = ? ORDER BY m.id DESC LIMIT 1");
    $savedMsg->execute([$user['id']]);
    $t->assertEquals($specialContent, (string) $savedMsg->fetchColumn(), 'F-05.3 Chat message round-trips literal &, =, % cleanly');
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
$reviewJs = file_get_contents($root . '/public/assets/js/user_review_system.js');
$notifJs = file_get_contents($root . '/public/assets/js/notifications.js');
$userChatJs = file_get_contents($root . '/public/assets/js/user_chat_system.js');
$adminChatJs = file_get_contents($root . '/public/assets/js/admin_chat_system.js');

$t->assertNotContains('${review.content}', $reviewJs, 'F-05.2 user_review_system.js escapes review.content (no raw template interpolation)');
$t->assertNotContains('${review.username}', $reviewJs, 'F-05.2 user_review_system.js escapes review.username');
$t->assertNotContains('${activity.message}', $notifJs, 'F-05.2 notifications.js escapes activity.message');
$t->assertNotContains('${item.message}', $notifJs, 'F-05.2 notifications.js escapes news item.message');
$t->assertContains('URLSearchParams', $userChatJs, 'F-05.3 user_chat_system.js uses URLSearchParams');
$t->assertContains('URLSearchParams', $adminChatJs, 'F-05.3 admin_chat_system.js uses URLSearchParams');

// Cleanup test data
$t->pdo->prepare("DELETE ci FROM cart_items ci JOIN carts c ON ci.cart_id = c.id WHERE c.user_id = ?")->execute([$user['id']]);
$t->pdo->prepare("DELETE FROM carts WHERE user_id = ?")->execute([$user['id']]);
$t->pdo->prepare("DELETE m FROM messages m JOIN box_chat b ON m.box_chat_id = b.id WHERE b.user_id = ?")->execute([$user['id']]);
$t->pdo->prepare("DELETE FROM box_chat WHERE user_id = ?")->execute([$user['id']]);
$t->pdo->prepare("DELETE FROM notifications WHERE id = ?")->execute([$notifId]);
$t->pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$prodId]);
$t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?)")->execute([$user['id'], $seller['id'], $admin['id']]);

exit($t->summary('CsrfAndXssTest'));
