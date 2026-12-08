<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../Models/admin/NotificationModel.php';

// Handle Actions
if (isset($_GET['action'])) {
    ini_set('display_errors', 0);
    if (ob_get_length()) ob_clean();
    
    header('Content-Type: application/json; charset=utf-8');
    requireAdminJson();

    $action = $_GET['action'];
    if (in_array($action, ['send', 'delete'], true)) {
        requirePostAndCsrf(true);
    }

    if ($action === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (!array_key_exists('user_id', $_POST)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Vui lòng chọn người nhận hoặc chọn gửi tất cả ("all").'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $rawTarget = trim((string) $_POST['user_id']);
            if ($rawTarget === 'all') {
                $userId = null;
            } elseif (ctype_digit($rawTarget) && (int) $rawTarget > 0) {
                $userId = (int) $rawTarget;
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Đối tượng nhận thông báo không hợp lệ.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $title = trim($_POST['title'] ?? '');
            $message = trim($_POST['message'] ?? '');
            
            // Validate inputs
            if (empty($title)) {
                echo json_encode(['success' => false, 'message' => 'Tiêu đề không được để trống']);
                exit;
            }
            
            if (empty($message)) {
                echo json_encode(['success' => false, 'message' => 'Nội dung không được để trống']);
                exit;
            }

            $data = [
                'user_id' => $userId,
                'title' => $title,
                'message' => $message,
                'type' => 'admin'
            ];

            $result = createNotification($pdo, $data);
            
            if ($result === true) {
                echo json_encode(['success' => true, 'message' => 'Gửi thông báo thành công!']);
            } else {
                if (is_array($result)) {
                    error_log('NotificationController create failed: ' . json_encode($result));
                }
                echo json_encode(['success' => false, 'message' => 'Lỗi khi gửi thông báo'], JSON_UNESCAPED_UNICODE);
            }
        } catch (Throwable $e) {
            error_log('NotificationController create error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể gửi thông báo lúc này.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'delete' && isset($_POST['id'])) {
        try {
            if (deleteNotification($pdo, $_POST['id'])) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Lỗi khi xóa.']);
            }
        } catch (Throwable $e) {
            error_log('NotificationController delete error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể xóa thông báo lúc này.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
    
    if ($action === 'search_users') {
        try {
            $users = getAllUsers($pdo);
            echo json_encode(['success' => true, 'users' => $users]);
        } catch (Throwable $e) {
            error_log('NotificationController search_users error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể tải danh sách người dùng lúc này.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
