<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../Models/admin/CouponModel.php';

// Handle Actions
if (isset($_GET['action'])) {
    error_reporting(0);
    ini_set('display_errors', 0);

    if (ob_get_length())
        ob_clean();

    header('Content-Type: application/json; charset=utf-8');

    // Check admin permission via DB
    requireAdminJson();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        requirePostAndCsrf(true);
    }

    $action = $_GET['action'];

    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = [
            'code' => strtoupper(trim($_POST['code'] ?? '')),
            'discount_type' => $_POST['discount_type'] ?? 'percent',
            'discount_value' => $_POST['discount_value'] ?? 0,
            'max_discount_amount' => $_POST['max_discount_amount'] ?? null,
            'min_order_value' => $_POST['min_order_value'] ?? 0,
            'start_date' => !empty($_POST['start_date']) ? $_POST['start_date'] : null,
            'end_date' => !empty($_POST['end_date']) ? $_POST['end_date'] : null,
            'usage_limit' => $_POST['usage_limit'] ?? 0,
            'status' => isset($_POST['status']) ? 1 : 0
        ];

        try {
            if (createCoupon($pdo, $data)) {
                echo json_encode(['success' => true, 'message' => 'Tạo mã giảm giá thành công!']);
            }
        } catch (\Throwable $e) {
            error_log('CouponController create error: ' . $e->getMessage());
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Không thể tạo mã giảm giá. Vui lòng kiểm tra dữ liệu hoặc mã đã tồn tại.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = [
            'code' => strtoupper(trim($_POST['code'] ?? '')),
            'discount_type' => $_POST['discount_type'] ?? 'percent',
            'discount_value' => $_POST['discount_value'] ?? 0,
            'max_discount_amount' => $_POST['max_discount_amount'] ?? null,
            'min_order_value' => $_POST['min_order_value'] ?? 0,
            'start_date' => !empty($_POST['start_date']) ? $_POST['start_date'] : null,
            'end_date' => !empty($_POST['end_date']) ? $_POST['end_date'] : null,
            'usage_limit' => $_POST['usage_limit'] ?? 0,
            'status' => isset($_POST['status']) ? 1 : 0,
        ];
        try {
            if (updateCoupon($pdo, filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT), $data)) {
                echo json_encode(['success' => true, 'message' => 'Cập nhật mã giảm giá thành công!']);
            } else {
                throw new RuntimeException('Coupon not found');
            }
        } catch (\Throwable $e) {
            error_log('CouponController update error: ' . $e->getMessage());
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Không thể cập nhật mã giảm giá. Vui lòng kiểm tra dữ liệu hoặc mã đã tồn tại.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'delete' && isset($_POST['id'])) {
        if (deleteCoupon($pdo, $_POST['id'])) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lỗi khi xóa.']);
        }
        exit;
    }

    if ($action === 'toggle_status' && isset($_POST['id'])) {
        if (toggleCouponStatus($pdo, $_POST['id'])) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lỗi cập nhật trạng thái.']);
        }
        exit;
    }
}
