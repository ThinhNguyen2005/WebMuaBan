<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/auth_helper.php';

header('Content-Type: application/json; charset=utf-8');
requirePostAndCsrf(true);

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Nhập địa chỉ email hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = $pdo->prepare("INSERT INTO newsletter_subscribers (email, status, consented_at) VALUES (?, 'subscribed', NOW()) ON DUPLICATE KEY UPDATE status = 'subscribed', consented_at = NOW()");
    $stmt->execute([$email]);
    echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Newsletter subscription failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Không thể lưu đăng ký lúc này. Hãy thử lại sau.'], JSON_UNESCAPED_UNICODE);
}
