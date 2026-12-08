<?php
// NotificationAPI.php - Xử lý AJAX requests cho notifications
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Bắt đầu output buffering ngay từ đầu
ob_start();

try {
    // Kiểm tra file config tồn tại
    $configPath = __DIR__ . '/../../../config/config.php';
    $databasePath = __DIR__ . '/../../Core/Database.php';
    
    if (!file_exists($configPath)) {
        throw new Exception("Config file not found");
    }
    
    if (!file_exists($databasePath)) {
        throw new Exception("Database file not found");
    }
    
    require_once $configPath;
    require_once $databasePath;
    require_once __DIR__ . '/../auth_helper.php';
    
} catch (Exception $e) {
    error_log("NotificationAPI Init Error: " . $e->getMessage());
    if (ob_get_level()) ob_clean();
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'error' => 'Service initialization error'
    ]);
    exit;
}

class NotificationAPI
{
    private $db;

    public function __construct()
    {
        try {
            // Kiểm tra class Database có tồn tại không
            if (!class_exists('Database')) {
                throw new Exception("Database class not found");
            }
            
            $this->db = Database::getInstance()->getConnection();
            
            if (!$this->db) {
                throw new Exception("Failed to get database connection");
            }
            
            error_log("NotificationAPI initialized successfully");
            
        } catch (Exception $e) {
            error_log("NotificationAPI constructor error: " . $e->getMessage());
            
            // Clear output và trả về lỗi
            if (ob_get_level()) ob_clean();
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => 'Database connection error'
            ]);
            exit;
        }
    }

    public function handleRequest()
    {
        // Clean any previous output
        if (ob_get_level()) {
            ob_clean();
        }
        
        // Start session if not already started
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        header('Content-Type: application/json; charset=utf-8');

        // Xử lý preflight request
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }

        $action = $_GET['action'] ?? $_POST['action'] ?? '';

        try {
            switch ($action) {
                case 'get_notifications':
                    $this->getNotifications();
                    break;
                case 'mark_read':
                    $this->markAsRead();
                    break;
                default:
                    $this->sendError('Invalid action', 400);
            }
        } catch (Exception $e) {
            error_log("NotificationAPI Error: " . $e->getMessage());
            $this->sendError('Server error', 500);
        }
    }

    public function getNotifications()
    {
        try {
            if (!isLoggedIn() || empty($_SESSION['user_id'])) {
                $this->errorResponse('Unauthorized', 401);
                return;
            }

            $user_id = (int) $_SESSION['user_id'];
            
            $service = new NotificationService($this->db);
            $activities = $service->getUserNotifications($user_id, 'all', 20);
            foreach ($activities as &$act) {
                $act['display_type'] = 'activity';
            }
            unset($act);
            error_log("Found " . count($activities) . " activities for user " . $user_id);

            // Lấy tin tức hệ thống
            $news = [
                [
                    'id' => 1,
                    'message' => 'Chào mừng bạn đến với HIHand Shop!',
                    'created_at' => date('Y-m-d H:i:s', strtotime('-1 hour')),
                    'is_read' => 0,
                    'type' => 'news'
                ],
                [
                    'id' => 2,
                    'message' => 'Tính năng chat mới đã ra mắt',
                    'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
                    'is_read' => 0,
                    'type' => 'news'
                ],
                [
                    'id' => 3,
                    'message' => 'Khuyến mãi đặc biệt cuối tuần',
                    'created_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
                    'is_read' => 0,
                    'type' => 'news'
                ]
            ];

            // Đếm thông báo chưa đọc (bao gồm cả broadcast qua notification_reads)
            $unreadCount = $service->countUnread($user_id);
            error_log("Unread count: " . $unreadCount);

            $response_data = [
                'activities' => $activities,
                'news' => $news,
                'unreadCount' => $unreadCount,
                'isLoggedIn' => true
            ];
            
            $this->successResponse($response_data);

        } catch (Exception $e) {
            error_log("Exception in getNotifications: " . $e->getMessage());
            $this->errorResponse('Server error', 500);
        }
    }

    public function markAsRead()
    {
        if (!isLoggedIn() || empty($_SESSION['user_id'])) {
            $this->errorResponse('Unauthorized', 401);
            return;
        }
        requirePostAndCsrf(true);

        try {
            $user_id = (int) $_SESSION['user_id'];
            $notification_id = isset($_POST['notification_id']) ? (int) $_POST['notification_id'] : 0;
            $service = new NotificationService($this->db);

            if ($notification_id > 0) {
                $service->markRead($notification_id, $user_id, true);
            } else {
                $service->markAllRead($user_id);
            }

            $this->successResponse(['message' => 'Notifications marked as read']);

        } catch (Exception $e) {
            error_log("markAsRead error: " . $e->getMessage());
            $this->errorResponse('Server error', 500);
        }
    }

    public function successResponse($data)
    {
        // Xóa bất kỳ output nào trước đó
        if (ob_get_length()) ob_clean();
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'data' => $data
        ]);
        exit;
    }

    public function errorResponse($message, $code = 400)
    {
        // Xóa bất kỳ output nào trước đó
        if (ob_get_length()) ob_clean();
        
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $message
        ]);
        exit;
    }

    public function sendError($message, $code = 400)
    {
        // Xóa bất kỳ output nào trước đó
        if (ob_get_length()) ob_clean();
        
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $message
        ]);
        exit;
    }
}

// Class is now used by ApiRouter - do not execute directly
// For backward compatibility, still allow direct access
if (!defined('APP_FRONT_CONTROLLER_DISPATCH') && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'NotificationAPI.php') {
    try {
        $api = new NotificationAPI();
        $api->handleRequest();
    } catch (Exception $e) {
        error_log("NotificationAPI Error: " . $e->getMessage());
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Server error'
        ]);
    }
}
?>