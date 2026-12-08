<?php
require_once('../../../config/config.php');
require_once('../auth_helper.php');

requireAdminJson();
requirePostAndCsrf(true);

$action = $_POST['action'] ?? '';
$targetUserId = (int) ($_POST['user_id'] ?? 0);

if ($targetUserId <= 0 || !in_array($action, ['block', 'unlock'], true)) {
    http_response_code(400);
    echo "Yêu cầu không hợp lệ";
    exit;
}

if ($targetUserId === (int) ($_SESSION['user_id'] ?? 0)) {
    http_response_code(400);
    echo "Không thể tự khóa hoặc thay đổi trạng thái chính tài khoản quản trị đang đăng nhập";
    exit;
}

try {
    if ($action === 'block') {
        $stmt = $pdo->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
        $stmt->execute([$targetUserId]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?");
        $stmt->execute([$targetUserId]);
    }

    echo "success";
} catch (PDOException $e) {
    error_log("QuanLyTaiKhoan error: " . $e->getMessage());
    http_response_code(500);
    echo "Lỗi cập nhật tài khoản";
}
?>