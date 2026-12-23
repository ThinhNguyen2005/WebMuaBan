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
    $adminId = (int) ($_SESSION['user_id'] ?? 0);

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
            $pdo->beginTransaction();
            createCoupon($pdo, $data);
            $couponId = (int) $pdo->lastInsertId();
            log_admin_action($pdo, $adminId, 'coupon_create', null, ['coupon_id' => $couponId], true);
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Tạo mã giảm giá thành công!']);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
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
            $couponId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $old = $pdo->prepare('SELECT code, status FROM coupons WHERE id = ?');
            $old->execute([$couponId]);
            $previous = $old->fetch(PDO::FETCH_ASSOC);
            if (!$previous) throw new RuntimeException('Coupon not found');
            $pdo->beginTransaction();
            updateCoupon($pdo, $couponId, $data);
            log_admin_action($pdo, $adminId, 'coupon_update', null, ['coupon_id' => (int) $couponId], true);
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Cập nhật mã giảm giá thành công!']);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('CouponController update error: ' . $e->getMessage());
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Không thể cập nhật mã giảm giá. Vui lòng kiểm tra dữ liệu hoặc mã đã tồn tại.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'delete' && isset($_POST['id'])) {
        try {
            $couponId = (int) $_POST['id'];
            $stmt = $pdo->prepare('SELECT code FROM coupons WHERE id = ?'); $stmt->execute([$couponId]);
            $code = $stmt->fetchColumn();
            if ($couponId < 1 || $code === false) throw new RuntimeException('Coupon not found');
            $pdo->beginTransaction();
            if (!deleteCoupon($pdo, $couponId)) throw new RuntimeException('Coupon delete failed');
            log_admin_action($pdo, $adminId, 'coupon_delete', null, ['coupon_id' => $couponId], true);
            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); http_response_code(400); echo json_encode(['success' => false, 'message' => 'Lỗi khi xóa.']); }
        exit;
    }

    if ($action === 'toggle_status' && isset($_POST['id'])) {
        try {
            $couponId = (int) $_POST['id'];
            $stmt = $pdo->prepare('SELECT code, status FROM coupons WHERE id = ?'); $stmt->execute([$couponId]);
            $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$coupon) throw new RuntimeException('Coupon not found');
            $pdo->beginTransaction();
            if (!toggleCouponStatus($pdo, $couponId)) throw new RuntimeException('Coupon toggle failed');
            log_admin_action($pdo, $adminId, 'coupon_toggle_status', null, ['coupon_id' => $couponId, 'old_status' => (int) $coupon['status'], 'new_status' => !(bool) $coupon['status']], true);
            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); http_response_code(400); echo json_encode(['success' => false, 'message' => 'Lỗi cập nhật trạng thái.']); }
        exit;
    }
}
