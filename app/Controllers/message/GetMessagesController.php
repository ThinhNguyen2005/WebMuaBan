<?php
require_once('../../../config/config.php');
require_once('../auth_helper.php');

header('Content-Type: application/json; charset=utf-8');
requireLoginJson();

$sessionUserId = (int) $_SESSION['user_id'];
$isAdmin = false;
try {
    $stmtRole = $pdo->prepare("SELECT role, status FROM users WHERE id = ?");
    $stmtRole->execute([$sessionUserId]);
    $u = $stmtRole->fetch(PDO::FETCH_ASSOC);
    $isAdmin = $u && $u['role'] === 'admin' && $u['status'] === 'active';
} catch (PDOException $e) {
    error_log("GetMessages auth check error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Lỗi hệ thống']);
    exit;
}

$requestedUserId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : $sessionUserId;
if (!$isAdmin && $requestedUserId !== $sessionUserId) {
    http_response_code(403);
    echo json_encode(['error' => 'Không có quyền truy cập hộp thoại này']);
    exit;
}
$targetUserId = $isAdmin ? $requestedUserId : $sessionUserId;

try {
    $stmt = $pdo->prepare("SELECT id FROM box_chat WHERE user_id = ?");
    $stmt->execute([$targetUserId]);
    $boxChat = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$boxChat) {
        echo json_encode([]);
        exit;
    }

    $boxChatId = $boxChat['id'];
    $stmt = $pdo->prepare("SELECT id, box_chat_id, role, content, sent_at FROM messages WHERE box_chat_id = ? ORDER BY sent_at ASC");
    $stmt->execute([$boxChatId]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($messages);
} catch (Exception $e) {
    error_log("GetMessages error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Không thể tải tin nhắn']);
}
?>