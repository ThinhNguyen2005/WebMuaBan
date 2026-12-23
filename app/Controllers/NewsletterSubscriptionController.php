<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/auth_helper.php';

header('Content-Type: application/json; charset=utf-8');
requirePostAndCsrf(true);

$ip = resolveLogClientIp($_SERVER, getenv('TRUSTED_PROXY_IPS') ?: null) ?? (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
try {
    $limitStmt = $pdo->prepare("SELECT COUNT(*) FROM rate_limits WHERE action = 'newsletter_subscribe' AND ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
    $limitStmt->execute([$ip]);
    if ((int) $limitStmt->fetchColumn() >= 5) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Bạn đã thử quá nhiều lần. Vui lòng thử lại sau ít phút.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $logStmt = $pdo->prepare("INSERT INTO rate_limits (action, identifier, ip_address, created_at) VALUES ('newsletter_subscribe', ?, ?, NOW())");
    $logStmt->execute([hash('sha256', $ip), $ip]);
} catch (Throwable $e) {
    error_log('Newsletter rate limit failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Tạm thời không thể xử lý yêu cầu. Vui lòng thử lại sau.'], JSON_UNESCAPED_UNICODE);
    exit;
}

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
