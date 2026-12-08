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

// 1. F-07.1 Session fixation: PHPSESSID must regenerate on login
$t->httpRequest('GET', 'public/index.php?page=login', null, $attackerJar);
$preSessId = $t->getCookieValue($attackerJar, 'PHPSESSID');
$t->loginViaHttp($attacker['email'], $attacker['password'], $attackerJar);
$postSessId = $t->getCookieValue($attackerJar, 'PHPSESSID');
$t->assertTrue(
    !empty($preSessId) && !empty($postSessId) && $preSessId !== $postSessId,
    'F-07.1 PHPSESSID rotates on standard login',
    "pre=" . var_export($preSessId, true) . " post=" . var_export($postSessId, true)
);
$firebaseSrc = file_get_contents($root . '/app/Controllers/user/FirebaseAuthController.php');
$t->assertContains('session_regenerate_id(true)', $firebaseSrc, 'F-07.1 FirebaseAuthController calls session_regenerate_id(true)');

// 2. F-01.1 ProfileUserController auth + IDOR
$respAnonProf = $t->httpRequest('POST', 'app/Controllers/user/ProfileUserController.php', [
    'user_id' => $victim['id'],
    'user_name' => 'pwned_anon',
    'user_full_name' => 'Pwned Anon',
    'user_email' => $victim['email'],
], $anonJar);
$victimAfterAnon = $t->pdo->query("SELECT full_name FROM users WHERE id = " . $victim['id'])->fetchColumn();
$t->assertTrue($respAnonProf['status'] === 401 || $respAnonProf['status'] === 403 || $respAnonProf['status'] === 302, 'F-01.1 Anonymous ProfileUserController denied', 'status=' . $respAnonProf['status']);
$t->assertNotEquals('Pwned Anon', $victimAfterAnon, 'F-01.1 Anonymous did not overwrite victim profile');

$t->httpRequest('POST', 'app/Controllers/user/ProfileUserController.php', [
    'user_id' => $victim['id'],
    'user_name' => 'pwned_idor',
    'user_full_name' => 'Pwned IDOR',
    'user_email' => $victim['email'],
], $attackerJar);
$victimAfterIdor = $t->pdo->query("SELECT full_name FROM users WHERE id = " . $victim['id'])->fetchColumn();
$t->assertNotEquals('Pwned IDOR', $victimAfterIdor, 'F-01.1 Authenticated attacker without CSRF cannot IDOR victim profile');

// Boundary-aware IDOR test WITH valid CSRF reaching ProfileUserController directly
$csrfIdorResp = $t->postWithCsrf('app/Controllers/user/ProfileUserController.php', [
    'user_id' => $victim['id'],
    'user_name' => $attacker['username'],
    'user_full_name' => 'Attacker Scoped Name',
    'user_email' => $attacker['email'],
], $attackerJar, [], 'public/index.php?page=profile');
$victimAfterCsrfIdor = $t->pdo->query("SELECT full_name FROM users WHERE id = " . $victim['id'])->fetchColumn();
$attackerAfterCsrfIdor = $t->pdo->query("SELECT full_name FROM users WHERE id = " . $attacker['id'])->fetchColumn();
$t->assertEquals(200, $csrfIdorResp['status'], 'F-01.1 CSRF-authenticated profile update reaches controller cleanly (200)');
$t->assertNotEquals('Attacker Scoped Name', $victimAfterCsrfIdor, 'F-01.1 CSRF-authenticated IDOR attempt leaves victim profile untouched');
$t->assertEquals('Attacker Scoped Name', $attackerAfterCsrfIdor, 'F-01.1 ProfileUserController scopes update strictly to session user_id');

// 3. F-01.2 & F-02.3 ThemeController auth + path traversal (using real action names)
$respThemeCust = $t->httpRequest('POST', 'app/Controllers/admin/ThemeController.php', [
    'action' => 'save_settings',
    'settings' => ['primary_color' => '#000000'],
], $attackerJar);
$t->assertTrue($respThemeCust['status'] === 401 || $respThemeCust['status'] === 403, 'F-01.2 Non-admin blocked from ThemeController save_settings', 'status=' . $respThemeCust['status'] . ' body=' . substr($respThemeCust['body'], 0, 120));

$probeTarget = $root . '/.agents/remediation/.runtime/traversal_probe.txt';
file_put_contents($probeTarget, 'keep-me');
$t->loginViaHttp($admin['email'], $admin['password'], $adminJar);
$respTrav = $t->postWithCsrf('app/Controllers/admin/ThemeController.php?action=remove_website_bg', json_encode([
    'path' => '.agents/remediation/.runtime/traversal_probe.txt',
]), $adminJar, ['Content-Type: application/json'], 'public/admin/index.php');
$t->assertTrue(file_exists($probeTarget), 'F-02.3 Path traversal unlink prevented outside upload dir');
$t->assertEquals(400, $respTrav['status'], 'F-02.3 Path traversal returns 400 rejection');
@unlink($probeTarget);

// 4. F-01.3 QuanLyTaiKhoanController auth
$respAcctCust = $t->httpRequest('POST', 'app/Controllers/admin/QuanLyTaiKhoanController.php', [
    'action' => 'block',
    'user_id' => $victim['id'],
], $attackerJar);
$victimStatus = $t->pdo->query("SELECT status FROM users WHERE id = " . $victim['id'])->fetchColumn();
$t->assertTrue($respAcctCust['status'] === 401 || $respAcctCust['status'] === 403, 'F-01.3 Non-admin blocked from QuanLyTaiKhoanController', 'status=' . $respAcctCust['status']);
$t->assertEquals('active', $victimStatus, 'F-01.3 Victim status remains active');

// 5. F-01.4 query.php & refund.php auth
$respQuery = $t->httpRequest('GET', 'app/Controllers/payment/query.php', null, $attackerJar);
$respRefund = $t->httpRequest('GET', 'app/Controllers/payment/refund.php', null, $attackerJar);
$t->assertTrue($respQuery['status'] === 401 || $respQuery['status'] === 403, 'F-01.4 Customer denied access to payment/query.php', 'status=' . $respQuery['status']);
$t->assertTrue($respRefund['status'] === 401 || $respRefund['status'] === 403, 'F-01.4 Customer denied access to payment/refund.php', 'status=' . $respRefund['status']);

// 6. F-01.5 Message role spoofing + IDOR
$respSpoof = $t->postWithCsrf('app/Controllers/message/SendMessageController.php', [
    'role' => 'admin',
    'box_chat_id' => $victim['id'],
    'content' => 'spoofed admin message',
], $attackerJar);
$spoofRow = $t->pdo->prepare("SELECT m.role FROM messages m JOIN box_chat b ON m.box_chat_id = b.id WHERE b.user_id = ? AND m.content = 'spoofed admin message' LIMIT 1");
$spoofRow->execute([$victim['id']]);
$t->assertTrue($respSpoof['status'] === 403 && $spoofRow->fetchColumn() === false, 'F-01.5 Customer role=admin spoof rejected with 403', 'status=' . $respSpoof['status']);

$respGetMsgAnon = $t->httpRequest('POST', 'app/Controllers/message/GetMessagesController.php', [
    'user_id' => $victim['id'],
], $anonJar);
$t->assertTrue($respGetMsgAnon['status'] === 401 || $respGetMsgAnon['status'] === 403, 'F-01.5 Anonymous cannot read messages via POST user_id', 'status=' . $respGetMsgAnon['status']);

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
$respNotifApi = $t->httpRequest('GET', 'app/Controllers/extra/NotificationAPI.php?action=get_notifications', null, $anonJar);
$notifJson = json_decode($respNotifApi['body'], true);
$t->assertTrue(
    $respNotifApi['status'] === 401 || (is_array($notifJson) && ($notifJson['success'] ?? true) === false),
    'F-01.8 NotificationAPI requires authenticated user',
    'status=' . $respNotifApi['status'] . ' body=' . substr($respNotifApi['body'], 0, 120)
);

// 10. F-02.1 Fake PHP file uploaded disguised as image/jpeg must be rejected
$fakePhpFile = tempnam(sys_get_temp_dir(), 'up_');
file_put_contents($fakePhpFile, "<?php echo 'PWNED_RCE'; ?>");
$curlFake = new CURLFile($fakePhpFile, 'image/jpeg', 'evil.php');
$respUploadFake = $t->postWithCsrf('app/Controllers/user/ProfileUserController.php', [
    'user_id' => $attacker['id'],
    'user_name' => $attacker['username'],
    'user_full_name' => $attacker['username'],
    'user_email' => $attacker['email'],
    'avatar' => $curlFake,
], $attackerJar);
@unlink($fakePhpFile);
$attackerAvatar = $t->pdo->query("SELECT avatar FROM users WHERE id = " . $attacker['id'])->fetchColumn();
$t->assertTrue(
    empty($attackerAvatar) || strpos((string) $attackerAvatar, '.php') === false,
    'F-02.1 Disguised PHP upload rejected by server MIME/re-encode check',
    'avatar=' . var_export($attackerAvatar, true) . ' body=' . substr($respUploadFake['body'], 0, 120)
);

// Positive test: valid PNG upload re-encoded cleanly under randomized filename
$validPng = tempnam(sys_get_temp_dir(), 'okpng_');
$img = imagecreatetruecolor(4, 4);
imagepng($img, $validPng);
imagedestroy($img);
$curlValid = new CURLFile($validPng, 'image/png', 'my_avatar.php.png');
$respUploadOk = $t->postWithCsrf('app/Controllers/user/ProfileUserController.php', [
    'user_name' => $attacker['username'],
    'user_full_name' => $attacker['username'],
    'user_email' => $attacker['email'],
    'avatar' => $curlValid,
], $attackerJar);
@unlink($validPng);
$validAvatarPath = (string) $t->pdo->query("SELECT avatar FROM users WHERE id = " . $attacker['id'])->fetchColumn();
$t->assertEquals('success', trim($respUploadOk['body']), 'F-02.1 Valid PNG upload succeeds cleanly');
$t->assertTrue((bool) preg_match('#/public/assets/uploads/avatars/avatar_\d+_[a-f0-9]{32}\.png$#', $validAvatarPath), 'F-02.1 Uploaded PNG uses safe randomized .png filename', 'avatar=' . $validAvatarPath);
if ($validAvatarPath !== '') {
    $diskAvatar = $root . '/' . ltrim($validAvatarPath, '/');
    @unlink($diskAvatar);
}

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
$respDemoted = $t->httpRequest('POST', 'app/Controllers/admin/QuanLyTaiKhoanController.php', [
    'action' => 'block',
    'user_id' => $victim['id'],
], $adminJar);
$t->assertTrue($respDemoted['status'] === 401 || $respDemoted['status'] === 403, 'F-07.3 Demoted admin session immediately blocked via DB role check', 'status=' . $respDemoted['status']);
$authPhpSrc = file_get_contents($root . '/app/Models/user/Auth.php');
$t->assertContains('u.role', $authPhpSrc, 'F-07.3 Auth::checkRememberMeToken selects u.role');

// 15. F-07.4 RememberMe cookie options check
$t->assertContains("'samesite'", strtolower($authPhpSrc), 'F-07.4 Auth::setRememberMeToken configures SameSite');
$t->assertContains('isHttpsRequest()', $authPhpSrc, 'F-07.4 Auth::setRememberMeToken uses isHttpsRequest()');

// 16. F-14.2 No ini_set('display_errors', 1) leaks in admin/NotificationController & SearchAPI
$notifAdminSrc = file_get_contents($root . '/app/Controllers/admin/NotificationController.php');
$searchApiSrc = file_get_contents($root . '/app/Controllers/extra/SearchAPI.php');
$t->assertNotContains("ini_set('display_errors', 1)", $notifAdminSrc, 'F-14.2 admin/NotificationController disables display_errors=1');
$t->assertNotContains("ini_set('display_errors', 1)", $searchApiSrc, 'F-14.2 SearchAPI disables display_errors=1');

// Cleanup seeded QA users & test product
$t->pdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$attacker['email']]);
$t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?, ?)")->execute([$victim['id'], $attacker['id'], $admin['id'], $seller['id']]);

exit($t->summary('SecurityBoundariesTest'));
