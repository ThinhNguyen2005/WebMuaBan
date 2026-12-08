<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$pdo = $t->pdo;
$root = $t->rootDir();

$createdUserIds = [];
$createdEmails = [];
$createdIp = '127.0.0.1';

$makeUser = static function (string $role = 'user', string $password = 'QaPass!123') use ($t, &$createdUserIds, &$createdEmails): array {
    $u = $t->createTestUser($role, 'active', $password);
    $createdUserIds[] = $u['id'];
    $createdEmails[] = $u['email'];
    return $u;
};

$extractLocation = static function (string $headers): string {
    if (preg_match('/^Location:\s*(.+)$/mi', $headers, $m)) {
        return trim($m[1]);
    }
    return '';
};

$extractCsrf = static function (string $html): string {
    if (preg_match('/<meta\s+name=["\']csrf-token["\']\s+content=["\']([a-f0-9]{64})["\']/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/name=["\']csrf_token["\']\s+value=["\']([a-f0-9]{64})["\']/i', $html, $m2)) {
        return $m2[1];
    }
    return '';
};

try {
    // Clear rate limits from previous runs on loopback
    $pdo->prepare("DELETE FROM rate_limits WHERE ip_address = ?")->execute([$createdIp]);

    // 1. RA-03.1: Open Redirect //evil.com blocked on /login and /login-admin
    $u1 = $makeUser('user');
    $adm1 = $makeUser('admin');
    $jarOpen = $t->newCookieJar('wp9_open');
    $loginGet = $t->httpRequest('GET', 'login', null, $jarOpen);
    $loginCsrf = $extractCsrf($loginGet['body']);
    $openLoginResp = $t->httpRequest('POST', 'login?redirect=' . urlencode('//evil.com'), [
        'email' => $u1['email'],
        'password' => $u1['password'],
        'csrf_token' => $loginCsrf,
    ], $jarOpen);
    $loc1 = $extractLocation($openLoginResp['headers']);
    $t->assertEquals(302, $openLoginResp['status'], 'RA-03.1 Authenticated login with CSRF redirects 302');
    $t->assertTrue($loc1 !== '' && strpos($loc1, '//evil.com') === false && strpos($loc1, 'evil.com') === false, 'RA-03.1 /login blocks protocol-relative //evil.com redirect', 'location=' . $loc1);

    $jarAdmOpen = $t->newCookieJar('wp9_adm_open');
    $admLoginGet = $t->httpRequest('GET', 'login-admin', null, $jarAdmOpen);
    $admLoginCsrf = $extractCsrf($admLoginGet['body']);
    $t->assertTrue($admLoginCsrf !== '', 'RA-03.3 /login-admin emits CSRF token');
    $openAdmResp = $t->httpRequest('POST', 'login-admin?redirect=' . urlencode('https://evil.com/phish'), [
        'email' => $adm1['email'],
        'password' => $adm1['password'],
        'csrf_token' => $admLoginCsrf,
    ], $jarAdmOpen);
    $loc2 = $extractLocation($openAdmResp['headers']);
    $t->assertEquals(302, $openAdmResp['status'], 'RA-03.1 Admin login with CSRF redirects 302');
    $t->assertTrue($loc2 !== '' && strpos($loc2, 'evil.com') === false, 'RA-03.1 /login-admin blocks external redirect', 'location=' . $loc2);

    // 2. RA-03.2: Logout must enforce POST + CSRF; GET /logout -> 405
    $profBefore = $t->httpRequest('GET', 'profile', null, $jarOpen);
    $t->assertEquals(200, $profBefore['status'], 'RA-03.2 Profile accessible while logged in');

    $getLogout = $t->httpRequest('GET', 'logout', null, $jarOpen);
    $t->assertEquals(405, $getLogout['status'], 'RA-03.2 GET /logout rejected with 405 Method Not Allowed');
    $profAfterGetLogout = $t->httpRequest('GET', 'profile', null, $jarOpen);
    $t->assertEquals(200, $profAfterGetLogout['status'], 'RA-03.2 GET /logout leaves session active');

    $postLogoutNoCsrf = $t->httpRequest('POST', 'logout', [], $jarOpen);
    $t->assertEquals(403, $postLogoutNoCsrf['status'], 'RA-03.2 POST /logout without CSRF rejected with 403');
    $profAfterNoCsrf = $t->httpRequest('GET', 'profile', null, $jarOpen);
    $t->assertEquals(200, $profAfterNoCsrf['status'], 'RA-03.2 POST /logout without CSRF keeps session active');

    $postLogoutOk = $t->postWithCsrf('logout', [], $jarOpen);
    $t->assertEquals(302, $postLogoutOk['status'], 'RA-03.2 POST /logout with valid CSRF redirects 302');
    $profAfterLogout = $t->httpRequest('GET', 'profile', null, $jarOpen);
    $t->assertEquals(302, $profAfterLogout['status'], 'RA-03.2 POST /logout with valid CSRF terminates session');

    // 3. RA-03.3: CSRF on login, login-admin role check, register + 8-char policy, forgot/reset, firebase, query/refund
    $jarNoCsrf = $t->newCookieJar('wp9_nocsrf');
    $loginNoCsrf = $t->httpRequest('POST', 'login', [
        'email' => $u1['email'],
        'password' => $u1['password'],
    ], $jarNoCsrf);
    $t->assertNotEquals(302, $loginNoCsrf['status'], 'RA-03.3 POST /login without CSRF does not log in (no 302)');
    $t->assertEquals(302, $t->httpRequest('GET', 'profile', null, $jarNoCsrf)['status'], 'RA-03.3 Session remains unauthenticated after CSRF-less login');

    // login-admin rejects non-admin user even with valid password + CSRF
    $jarNonAdm = $t->newCookieJar('wp9_nonadm');
    $tokNonAdm = $extractCsrf($t->httpRequest('GET', 'login-admin', null, $jarNonAdm)['body']);
    $nonAdmLoginResp = $t->httpRequest('POST', 'login-admin', [
        'email' => $u1['email'],
        'password' => $u1['password'],
        'csrf_token' => $tokNonAdm,
    ], $jarNonAdm);
    $t->assertNotEquals(302, $nonAdmLoginResp['status'], 'RA-03.3 /login-admin refuses non-admin account');

    // register without CSRF rejected, weak 6-char password rejected with CSRF
    $jarRegNoCsrf = $t->newCookieJar('wp9_reg_nocsrf');
    $regSuffix = bin2hex(random_bytes(4));
    $regEmailNoCsrf = "wp9_nocsrf_{$regSuffix}@example.test";
    $createdEmails[] = $regEmailNoCsrf;
    $t->httpRequest('POST', 'register', [
        'username' => "u_nc_{$regSuffix}",
        'email' => $regEmailNoCsrf,
        'password' => 'StrongPass!123',
        'confirm_password' => 'StrongPass!123',
        'full_name' => 'No Csrf User',
    ], $jarRegNoCsrf);
    $cntRegNoCsrf = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email = " . $pdo->quote($regEmailNoCsrf))->fetchColumn();
    $t->assertEquals(0, $cntRegNoCsrf, 'RA-03.3 POST /register without CSRF does not create user');

    $jarReg = $t->newCookieJar('wp9_reg');
    $regCsrf = $extractCsrf($t->httpRequest('GET', 'register', null, $jarReg)['body']);
    $weakRegEmail = "wp9_weak_{$regSuffix}@example.test";
    $createdEmails[] = $weakRegEmail;
    $t->httpRequest('POST', 'register', [
        'username' => "u_wk_{$regSuffix}",
        'email' => $weakRegEmail,
        'password' => 'Abc123',
        'confirm_password' => 'Abc123',
        'full_name' => 'Weak Pass',
        'csrf_token' => $regCsrf,
    ], $jarReg);
    $cntWeakReg = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email = " . $pdo->quote($weakRegEmail))->fetchColumn();
    $t->assertEquals(0, $cntWeakReg, 'RA-03.3 POST /register enforces >=8 character password policy');

    // Firebase route without CSRF -> 403
    $fbNoCsrf = $t->httpRequest('POST', 'api/auth/firebase', json_encode(['idToken' => 'dummy']), $jarNoCsrf, ['Content-Type: application/json']);
    $t->assertEquals(403, $fbNoCsrf['status'], 'RA-03.3 /api/auth/firebase rejects POST without CSRF (403)');

    // Admin payment query.php & refund.php without CSRF -> 403
    $queryNoCsrf = $t->httpRequest('POST', 'app/Controllers/payment/query.php', ['orderid' => 'ORD1', 'paymentdate' => '20260101'], $jarAdmOpen);
    $refundNoCsrf = $t->httpRequest('POST', 'app/Controllers/payment/refund.php', ['orderid' => 'ORD1', 'amount' => '10000'], $jarAdmOpen);
    $t->assertEquals(403, $queryNoCsrf['status'], 'RA-03.3 Admin payment/query.php rejects POST without CSRF (403)');
    $t->assertEquals(403, $refundNoCsrf['status'], 'RA-03.3 Admin payment/refund.php rejects POST without CSRF (403)');

    // 4. RA-03.4: FirebaseAuthService rules (email_verified, firebase_uid no auto-merge, admin denied)
    $fbSvcExists = class_exists('FirebaseAuthService') || file_exists($root . '/app/Services/FirebaseAuthService.php');
    $t->assertTrue($fbSvcExists, 'RA-03.4 FirebaseAuthService class exists');
    if ($fbSvcExists) {
        require_once $root . '/app/Services/FirebaseAuthService.php';
        $fbSvc = new FirebaseAuthService($pdo);

        // 4a. Unverified email rejected
        $unverifiedRes = $fbSvc->authenticateClaims([
            'sub' => 'fb_unv_' . bin2hex(random_bytes(3)),
            'email' => 'unverified_' . bin2hex(random_bytes(3)) . '@example.test',
            'email_verified' => false,
            'name' => 'Unverified',
            'sign_in_provider' => 'password',
        ]);
        $t->assertEquals(403, $unverifiedRes['http_code'] ?? 0, 'RA-03.4 Firebase rejects unverified email claim (403)');

        // 4b. Existing password user with matching email (firebase_uid NULL) -> 409 conflict (no auto-merge!)
        $pwUser = $makeUser('user');
        $mergeUid = 'fb_takeover_' . bin2hex(random_bytes(4));
        $conflictRes = $fbSvc->authenticateClaims([
            'sub' => $mergeUid,
            'email' => $pwUser['email'],
            'email_verified' => true,
            'name' => 'Takeover Attempt',
            'sign_in_provider' => 'google.com',
        ]);
        $t->assertEquals(409, $conflictRes['http_code'] ?? 0, 'RA-03.4 Firebase refuses auto-merge into existing password account by email (409)');
        $pwUserUidInDb = $pdo->query("SELECT firebase_uid FROM users WHERE id = " . (int) $pwUser['id'])->fetchColumn();
        $t->assertTrue(empty($pwUserUidInDb), 'RA-03.4 Existing password user firebase_uid remains NULL after rejected merge');

        // 4c. Admin account denied Firebase login even if firebase_uid was set
        $admFb = $makeUser('admin');
        $admUid = 'fb_adm_' . bin2hex(random_bytes(4));
        $pdo->prepare("UPDATE users SET firebase_uid = ? WHERE id = ?")->execute([$admUid, $admFb['id']]);
        $admRes = $fbSvc->authenticateClaims([
            'sub' => $admUid,
            'email' => $admFb['email'],
            'email_verified' => true,
            'name' => 'Admin',
            'sign_in_provider' => 'google.com',
        ]);
        $t->assertEquals(403, $admRes['http_code'] ?? 0, 'RA-03.4 Admin account strictly forbidden from Firebase auth (403)');

        // 4d. Verified new Google user created with firebase_uid & authenticated cleanly
        $goodUid = 'fb_ok_' . bin2hex(random_bytes(4));
        $goodEmail = 'fb_ok_' . bin2hex(random_bytes(4)) . '@example.test';
        $createdEmails[] = $goodEmail;
        $okRes = $fbSvc->authenticateClaims([
            'sub' => $goodUid,
            'email' => $goodEmail,
            'email_verified' => true,
            'name' => 'Google Valid Buyer',
            'sign_in_provider' => 'google.com',
        ]);
        $t->assertEquals(200, $okRes['http_code'] ?? 0, 'RA-03.4 Verified Google user registers & authenticates cleanly (200)');
        $createdUid = (string) $pdo->query("SELECT firebase_uid FROM users WHERE email = " . $pdo->quote($goodEmail))->fetchColumn();
        $t->assertEquals($goodUid, $createdUid, 'RA-03.4 New user persists verified firebase_uid');

        // 4e. Returning user matches by firebase_uid cleanly
        $retRes = $fbSvc->authenticateClaims([
            'sub' => $goodUid,
            'email' => $goodEmail,
            'email_verified' => true,
            'name' => 'Google Valid Buyer',
            'sign_in_provider' => 'google.com',
        ]);
        $t->assertEquals(200, $retRes['http_code'] ?? 0, 'RA-03.4 Returning user authenticates by firebase_uid (200)');
    }

    // 5. RA-03.5: Forgot password CSRF, anti-enumeration & rate limiting
    $pdo->prepare("DELETE FROM rate_limits WHERE ip_address = ?")->execute([$createdIp]);
    $uReset = $makeUser('user');
    $jarFp = $t->newCookieJar('wp9_fp');
    $fpCsrf = $extractCsrf($t->httpRequest('GET', 'forgot-password', null, $jarFp)['body']);
    $t->assertTrue($fpCsrf !== '', 'RA-03.5 /forgot-password emits CSRF token');

    $fpNoCsrf = $t->httpRequest('POST', 'forgot-password', ['email' => $uReset['email']], $t->newCookieJar('wp9_fp_nocsrf'));
    $t->assertNotContains('Đã gửi email', $fpNoCsrf['body'], 'RA-03.5 POST /forgot-password without CSRF is rejected');

    $fpMissing = $t->httpRequest('POST', 'forgot-password', [
        'email' => 'missing_user_' . bin2hex(random_bytes(3)) . '@example.test',
        'csrf_token' => $fpCsrf,
    ], $jarFp);
    $fpCsrf2 = $extractCsrf($t->httpRequest('GET', 'forgot-password', null, $jarFp)['body']);
    $fpExists = $t->httpRequest('POST', 'forgot-password', [
        'email' => $uReset['email'],
        'csrf_token' => $fpCsrf2,
    ], $jarFp);
    $t->assertNotContains('Email không tồn tại', $fpMissing['body'], 'RA-03.5 /forgot-password omits email enumeration message');
    $t->assertContains('Nếu email', $fpMissing['body'], 'RA-03.5 /forgot-password returns generic message for missing email');
    $t->assertContains('Nếu email', $fpExists['body'], 'RA-03.5 /forgot-password returns identical generic message for existing email');

    // Trigger password_reset rate limit (3 max/hr -> 4th blocked)
    require_once $root . '/app/Controllers/user/PasswordResetController.php';
    $prCtrl = new PasswordResetController($pdo);
    $rlEmail = 'rl_' . bin2hex(random_bytes(3)) . '@example.test';
    $prCtrl->requestReset(['email' => $rlEmail]);
    $prCtrl->requestReset(['email' => $rlEmail]);
    $prCtrl->requestReset(['email' => $rlEmail]);
    $pr4 = $prCtrl->requestReset(['email' => $rlEmail]);
    $t->assertTrue(($pr4['success'] ?? true) === false, 'RA-03.5 PasswordResetController enforces working fail-closed rate_limits on 4th attempt');
    $pdo->prepare("DELETE FROM rate_limits WHERE identifier = ?")->execute([$rlEmail]);

    // Trigger UserController login rate limit (5 max/hr -> 6th blocked)
    require_once $root . '/app/Controllers/user/UserController.php';
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
    }
    $uCtrl = new UserController();
    $rlLoginIp = '198.51.100.' . random_int(10, 200);
    $_SERVER['REMOTE_ADDR'] = $rlLoginIp;
    $rlEmailLogin = 'rl_login_' . bin2hex(random_bytes(3)) . '@example.test';
    $rlCsrf = generateCSRF();
    for ($i = 0; $i < 5; $i++) {
        $uCtrl->login(['email' => $rlEmailLogin, 'password' => 'WrongPass!999', 'csrf_token' => $rlCsrf]);
    }
    $login6 = $uCtrl->login(['email' => $rlEmailLogin, 'password' => 'WrongPass!999', 'csrf_token' => $rlCsrf]);
    $t->assertTrue(
        ($login6['success'] ?? true) === false && mb_stripos((string) ($login6['message'] ?? ''), 'quá nhiều', 0, 'UTF-8') !== false,
        'RA-03.5 UserController::login enforces rate_limits on 6th attempt'
    );
    $pdo->prepare("DELETE FROM rate_limits WHERE ip_address = ?")->execute([$rlLoginIp]);

    // Real HTTP POST /login brute-force rate limit enforcement
    $httpRlUser = $makeUser('user');
    $httpRlEmail = $httpRlUser['email'];
    $jarHttpRl = $t->newCookieJar('wp9_http_rl');
    for ($i = 0; $i < 5; $i++) {
        $rlGet = $t->httpRequest('GET', 'login', null, $jarHttpRl);
        $rlFormTok = $extractCsrf($rlGet['body']);
        $t->httpRequest('POST', 'login', [
            'email' => $httpRlEmail,
            'password' => 'WrongPass!999',
            'csrf_token' => $rlFormTok,
        ], $jarHttpRl);
    }
    $rlGet6 = $t->httpRequest('GET', 'login', null, $jarHttpRl);
    $rlFormTok6 = $extractCsrf($rlGet6['body']);
    $httpLogin6 = $t->httpRequest('POST', 'login', [
        'email' => $httpRlEmail,
        'password' => $httpRlUser['password'],
        'csrf_token' => $rlFormTok6,
    ], $jarHttpRl);
    $t->assertContains(
        'Quá nhiều lần đăng nhập thất bại',
        $httpLogin6['body'],
        'RA-03.5 HTTP POST /login enforces per-email failed-login rate_limits on 6th attempt'
    );
    $pdo->prepare("DELETE FROM rate_limits WHERE identifier = ?")->execute([strtolower($httpRlEmail)]);

    // /reset-password emits Referrer-Policy: no-referrer and hidden POST token field
    $rawResetTok = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO password_resets (email, token, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())")
        ->execute([$uReset['email'], hash('sha256', $rawResetTok)]);
    $resetGet = $t->httpRequest('GET', 'reset-password?token=' . $rawResetTok);
    $t->assertContains('Referrer-Policy: no-referrer', $resetGet['headers'], 'RA-03.5 /reset-password sends Referrer-Policy: no-referrer');
    $t->assertTrue(preg_match('/<input[^>]+type=["\']hidden["\'][^>]+name=["\']token["\']|<input[^>]+name=["\']token["\'][^>]+type=["\']hidden["\']/i', $resetGet['body']) === 1, 'RA-03.5 /reset-password form posts token inside hidden field');

    // 6. RA-03.6: UserController::updateUserStatus requires admin auth & exception messages are sanitized
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
    }
    $unauthStatusUpd = $uCtrl->updateUserStatus($uReset['id'], 'inactive');
    $t->assertTrue(($unauthStatusUpd['success'] ?? true) === false, 'RA-03.6 UserController::updateUserStatus denies non-admin session');

    // Ensure raw exception details are never leaked in Firebase or Admin API error JSON
    $fbBadJson = $t->postWithCsrf('api/auth/firebase', json_encode(['idToken' => 'invalid.jwt.token']), $jarFp, ['Content-Type: application/json'], 'login');
    $t->assertNotContains('Kreait', $fbBadJson['body'], 'RA-03.6 FirebaseAuthController hides internal SDK exception class/details');
    $t->assertNotContains('SQLSTATE', $fbBadJson['body'], 'RA-03.6 FirebaseAuthController hides SQLSTATE');

    // 7. RA-05.1: Admin DOM XSS sink elimination check
    $adminProdJs = (string) file_get_contents($root . '/public/assets/js/admin_Product.js');
    $t->assertNotContains('${productTitle}', $adminProdJs, 'RA-05.1 admin_Product.js removes raw ${productTitle} innerHTML interpolation');
    $t->assertNotContains('${message}', $adminProdJs, 'RA-05.1 admin_Product.js removes raw ${message} innerHTML interpolation');

    $adminChatJs = (string) file_get_contents($root . '/public/assets/js/admin_chat_system.js');
    $t->assertNotContains('${fullName}', $adminChatJs, 'RA-05.1 admin_chat_system.js removes raw ${fullName} innerHTML interpolation');
    $t->assertNotContains('onclick="editMessage', $adminChatJs, 'RA-05.1 admin_chat_system.js avoids inline onclick XSS payload interpolation');

    $loginViewSrc = (string) file_get_contents($root . '/app/View/user/login.php');
    $t->assertNotContains('<?php echo $error_message; ?>', $loginViewSrc, 'RA-05.1 login.php escapes error_message output');

    $dashViewSrc = (string) file_get_contents($root . '/app/View/admin/DashboardView.php');
    $t->assertNotContains('>${product.name}<', $dashViewSrc, 'RA-05.1 DashboardView.php escapes product.name in Top Products');
    $t->assertNotContains('>${customer.username}<', $dashViewSrc, 'RA-05.1 DashboardView.php escapes customer.username in Top Customers');
} finally {
    if (!empty($createdEmails)) {
        $qEmails = implode(',', array_map(static fn($e) => $pdo->quote($e), array_unique($createdEmails)));
        $pdo->exec("DELETE FROM password_resets WHERE email IN ({$qEmails})");
        $pdo->exec("DELETE FROM rate_limits WHERE identifier IN ({$qEmails})");
        $pdo->exec("DELETE FROM users WHERE email IN ({$qEmails})");
    }
    if (!empty($createdUserIds)) {
        $in = implode(',', array_map('intval', array_unique($createdUserIds)));
        $pdo->exec("DELETE FROM user_logs WHERE user_id IN ({$in})");
        $pdo->exec("DELETE FROM notifications WHERE user_id IN ({$in})");
        $pdo->exec("DELETE FROM users WHERE id IN ({$in})");
    }
    $pdo->prepare("DELETE FROM rate_limits WHERE ip_address = ?")->execute([$createdIp]);
}

exit($t->summary('AuthAndAdminXssSecurityTest'));
