<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../Services/FirebaseAuthService.php';
require_once __DIR__ . '/../../../vendor/autoload.php';

use Kreait\Firebase\Factory;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;

header('Content-Type: application/json; charset=utf-8');
requirePostAndCsrf(true);

$data = json_decode((string) file_get_contents('php://input'), true);
$idTokenString = is_array($data) ? trim((string) ($data['idToken'] ?? '')) : '';
$explicitLink = is_array($data) && !empty($data['link_account']);

if ($idTokenString === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Token không được để trống.'], JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    $serviceAccount = null;
    $serviceAccountJson = function_exists('getConfig')
        ? getConfig('FIREBASE_SERVICE_ACCOUNT_JSON')
        : (getenv('FIREBASE_SERVICE_ACCOUNT_JSON') ?: null);

    if (!empty($serviceAccountJson)) {
        $decoded = json_decode($serviceAccountJson, true);
        if (!is_array($decoded)) {
            $b64Decoded = base64_decode($serviceAccountJson, true);
            if ($b64Decoded !== false) {
                $decoded = json_decode($b64Decoded, true);
            }
        }
        if (is_array($decoded)) {
            $serviceAccount = $decoded;
        }
    }

    if ($serviceAccount === null) {
        $credentialsPath = function_exists('getConfig')
            ? getConfig('FIREBASE_CREDENTIALS')
            : (getenv('FIREBASE_CREDENTIALS') ?: null);
        if (!empty($credentialsPath) && is_readable($credentialsPath)) {
            $serviceAccount = $credentialsPath;
        }
    }

    if ($serviceAccount === null) {
        $localCredentialsPath = __DIR__ . '/../../../config/firebase_admin_sdk.json';
        if (is_readable($localCredentialsPath)) {
            $serviceAccount = $localCredentialsPath;
        }
    }

    if ($serviceAccount === null) {
        error_log('Firebase Auth configuration missing: set FIREBASE_SERVICE_ACCOUNT_JSON, FIREBASE_CREDENTIALS, or config/firebase_admin_sdk.json');
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Đăng nhập Google chưa được cấu hình trên máy chủ.'], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $factory = (new Factory)->withServiceAccount($serviceAccount);
    $authFirebase = $factory->createAuth();
    $verifiedIdToken = $authFirebase->verifyIdToken($idTokenString);

    $claimsObj = $verifiedIdToken->claims();
    $firebaseClaim = $claimsObj->get('firebase');
    $signInProvider = is_array($firebaseClaim) ? (string) ($firebaseClaim['sign_in_provider'] ?? '') : '';

    $claims = [
        'sub' => (string) ($claimsObj->get('sub') ?? ''),
        'email' => (string) ($claimsObj->get('email') ?? ''),
        'email_verified' => ($claimsObj->get('email_verified') === true),
        'name' => (string) ($claimsObj->get('name') ?? ''),
        'sign_in_provider' => $signInProvider,
    ];

    $activeSessionUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $fbService = new FirebaseAuthService($pdo);
    $result = $fbService->authenticateClaims($claims, $activeSessionUserId, $explicitLink);

    if (empty($result['success']) || empty($result['user'])) {
        http_response_code((int) ($result['http_code'] ?? 403));
        echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Xác thực Google thất bại.'], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $user = $result['user'];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['last_regeneration'] = time();
    $_SESSION['success_toast'] = $result['message'];

    $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([(int) $user['id']]);
    echo json_encode(['success' => true, 'message' => $result['message']], JSON_UNESCAPED_UNICODE);
} catch (FailedToVerifyToken $e) {
    error_log('Firebase verifyIdToken failed: ' . $e->getMessage());
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Token xác thực Google không hợp lệ hoặc đã hết hạn.'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('FirebaseAuthController system error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống xác thực. Vui lòng thử lại sau.'], JSON_UNESCAPED_UNICODE);
}
