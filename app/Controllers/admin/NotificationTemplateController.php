<?php
// app/Controllers/admin/NotificationTemplateController.php

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../Models/admin/NotificationTemplateModel.php';

// Check admin permission via DB
requireAdminJson();

$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePostAndCsrf(true);
    if ($action === 'update') {
        $id = $_POST['id'] ?? null;
        $title = $_POST['title'] ?? '';
        $message_template = $_POST['message_template'] ?? '';

        if ($id && $title && $message_template) {
            $result = updateTemplate($pdo, $id, [
                'title' => $title,
                'message_template' => $message_template
            ]);

            echo json_encode(['success' => $result]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Missing required fields']);
        }
    } elseif ($action === 'toggle') {
        $id = $_POST['id'] ?? null;
        if ($id) {
            $result = toggleTemplate($pdo, $id);
            echo json_encode(['success' => $result]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Missing ID']);
        }
    } elseif ($action === 'trigger_cart') {
        require_once __DIR__ . '/../../Services/AbandonedCartService.php';
        try {
            $service = new AbandonedCartService($pdo);
            // Manual trigger: check carts older than 1 minute (test mode)
            $count = $service->checkAbandonedCarts(1);
            echo json_encode(['success' => true, 'message' => "Đã quét và thêm $count thông báo vào hàng đợi (Test Mode: > 1 phút)."]);
        } catch (Throwable $e) {
            error_log('NotificationTemplateController trigger_cart error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể quét giỏ hàng bỏ quên lúc này.'], JSON_UNESCAPED_UNICODE);
        }
    } elseif ($action === 'trigger_send') {
        require_once __DIR__ . '/../../Models/admin/NotificationQueueModel.php';
        require_once __DIR__ . '/../../Models/admin/NotificationModel.php';
        try {
            $service = new NotificationService($pdo);
            $count = $service->dispatchPendingQueue(50);
            echo json_encode(['success' => true, 'message' => "Đã gửi thành công $count thông báo."]);
        } catch (Throwable $e) {
            error_log('NotificationTemplateController trigger_send error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể gửi hàng đợi thông báo lúc này.'], JSON_UNESCAPED_UNICODE);
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'list') {
        $templates = getAllTemplates($pdo);
        echo json_encode(['success' => true, 'data' => $templates]);
    }
}
