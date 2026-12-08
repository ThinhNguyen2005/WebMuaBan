<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../Controllers/auth_helper.php';
require_once __DIR__ . '/../../Models/user/Auth.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

requirePostAndCsrf(false);

$wasLoggedIn = isset($_SESSION['user_id']);
if ($wasLoggedIn) {
    $auth = new Auth($pdo);
    $result = $auth->logout();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!empty($result['success'])) {
        $_SESSION['logout_message'] = $result['message'];
        $_SESSION['logout_toast'] = 'Bạn đã đăng xuất thành công. Hẹn gặp lại!';
    }
}

$redirectUrl = sanitizeLocalRedirect(isset($_POST['redirect']) ? (string) $_POST['redirect'] : null, BASE_URL . 'login');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Location: ' . $redirectUrl . (strpos($redirectUrl, '?') === false ? '?' : '&') . 'logout=success');
exit();
