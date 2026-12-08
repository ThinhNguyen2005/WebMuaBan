<?php
require_once('../../../config/config.php');
require_once('../auth_helper.php');

if (!isLoggedIn() || empty($_SESSION['user_id'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Bạn cần đăng nhập']);
    exit;
}

requirePostAndCsrf(true);

$user_id = (int) $_SESSION['user_id'];
$content = trim((string) ($_POST['content'] ?? ''));
if ($content === '') {
    http_response_code(400);
    echo "Nội dung không được để trống";
    exit;
}

// Verify role from DB rather than trusting client $_POST['role']
$isAdmin = false;
try {
    $stmtRole = $pdo->prepare("SELECT role, status FROM users WHERE id = ?");
    $stmtRole->execute([$user_id]);
    $u = $stmtRole->fetch(PDO::FETCH_ASSOC);
    $isAdmin = $u && $u['role'] === 'admin' && $u['status'] === 'active';
} catch (PDOException $e) {
    error_log("SendMessage auth check error: " . $e->getMessage());
    http_response_code(500);
    exit("Lỗi hệ thống");
}

$requestedRole = $_POST['role'] ?? 'user';
if ($requestedRole !== 'user' && !$isAdmin) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Không có quyền gửi tin nhắn quản trị'], JSON_UNESCAPED_UNICODE);
    exit;
}
$sendAsAdmin = $isAdmin && ($requestedRole !== 'user');

if (!$sendAsAdmin) {
    try {
        $stmt = $pdo->prepare("SELECT id FROM box_chat WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $stmt = $pdo->prepare("INSERT INTO box_chat (user_id) VALUES (?)");
            $stmt->execute([$user_id]);
            $box_chat_id = (int) $pdo->lastInsertId();
        } else {
            $stmt = $pdo->prepare("UPDATE box_chat SET is_read = 0 WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $box_chat_id = (int) $row['id'];
        }

        $stmt = $pdo->prepare("INSERT INTO messages (box_chat_id, role, content, sent_at) VALUES (?, 'user', ?, NOW())");
        $stmt->execute([$box_chat_id, $content]);

        echo "success";
    } catch (PDOException $e) {
        error_log("SendMessage user error: " . $e->getMessage());
        http_response_code(500);
        exit("Không thể gửi tin nhắn");
    }
    exit;
}

$targetUserId = (int) ($_POST['box_chat_id'] ?? 0);
if ($targetUserId <= 0) {
    http_response_code(400);
    exit("Thiếu người nhận");
}

try {
    $stmt = $pdo->prepare("SELECT id FROM box_chat WHERE user_id = ?");
    $stmt->execute([$targetUserId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $boxChatId = (int) $row['id'];
    } else {
        $stmt = $pdo->prepare("INSERT INTO box_chat (user_id) VALUES (?)");
        $stmt->execute([$targetUserId]);
        $boxChatId = (int) $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare("INSERT INTO messages (box_chat_id, role, content, sent_at) VALUES (?, 'admin', ?, NOW())");
    $stmt->execute([$boxChatId, $content]);

    $stmt = $pdo->prepare("UPDATE box_chat SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$targetUserId]);

    echo "success";
} catch (PDOException $e) {
    error_log("SendMessage admin error: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể gửi tin nhắn");
}
?>