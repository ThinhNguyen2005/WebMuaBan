<?php
/**
 * Header Component - Unified Loader
 * Tự động chọn giữa HeaderFull (Desktop) và HeaderSimple (Mobile)
 */

require_once __DIR__ . '/HeaderFull.php';
require_once __DIR__ . '/HeaderSimple.php';

/**
 * Render Header
 * 
 * @param PDO $pdo Connection database
 * @param array|null $categories Danh sách danh mục (nếu null sẽ tự load)
 * @param int|null $cart_count Số lượng giỏ hàng (nếu null sẽ tự load)
 * @param int|null $unread_notifications Số lượng thông báo chưa đọc (nếu null sẽ tự load)
 */
function renderHeader($pdo, $categories = null, $cart_count = null, $unread_notifications = null)
{
    if (function_exists('csrfMetaTag')) {
        echo csrfMetaTag();
    }
    // Đảm bảo có kết nối PDO
    if (!$pdo) {
        global $pdo;
    }

    // Tự động load danh mục nếu chưa có
    if ($categories === null || empty($categories)) {
        // Fallback robust logic centralized here
        $modelPath = __DIR__ . '/../../Models/product/CategoryModel.php';
        if (file_exists($modelPath)) {
            require_once $modelPath;
        }

        if (class_exists('CategoryModel')) {
            $cm = new CategoryModel();
            if (method_exists($cm, 'getAllActive')) {
                $categories = $cm->getAllActive();
            } elseif (method_exists($cm, 'getAll')) {
                $categories = $cm->getAll();
            }
        }

        // Nếu Model không lấy được, dùng PDO query dự phòng (SELECT *)
        if (empty($categories) && isset($pdo)) {
            try {
                $stmt = $pdo->query("SELECT * FROM categories ORDER BY name ASC");
                if ($stmt) {
                    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
            } catch (Exception $e) {
                // Silent fail
                $categories = [];
            }
        }
    }

    // Tự động load giỏ hàng nếu chưa có và user đã đăng nhập
    if ($cart_count === null) {
        if (isset($_SESSION['user_id'])) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(ci.quantity), 0)
                     FROM carts c
                     INNER JOIN cart_items ci ON ci.cart_id = c.id
                     WHERE c.user_id = ?
                       AND (ci.status IS NULL OR ci.status = 'active')
                       AND COALESCE(ci.is_hidden, 0) = 0"
                );
                $stmt->execute([(int) $_SESSION['user_id']]);
                $cart_count = (int) $stmt->fetchColumn();
            } catch (Exception $e) {
                $cart_count = 0;
            }
        } else {
            $cart_count = 0;
        }
    }

    // Tự động load thông báo nếu chưa có và user đã đăng nhập (bao gồm broadcast qua notification_reads)
    if ($unread_notifications === null) {
        if (isset($_SESSION['user_id'])) {
            try {
                require_once __DIR__ . '/../../Services/NotificationService.php';
                $unread_notifications = (new NotificationService($pdo))->countUnread((int) $_SESSION['user_id']);
            } catch (Exception $e) {
                $unread_notifications = 0;
            }
        } else {
            $unread_notifications = 0;
        }
    }

    // Render bản Desktop (CSS trong HeaderFull sẽ ẩn/hiện theo breakpoint)
    renderHeaderFull($pdo, $categories, $cart_count, $unread_notifications);

    // Render bản Mobile/Simple
    renderHeaderSimple($pdo, $categories, $cart_count, $unread_notifications);
}
