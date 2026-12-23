<?php

require_once __DIR__ . '/../auth_helper.php';

/**
 * Controller API for admin product details & moderation actions.
 */
final class AdminProductApiController
{
    public static function updateStock(PDO $pdo): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Use POST.']);
            return;
        }
        $id = (int) ($_POST['product_id'] ?? 0);
        $stock = filter_var($_POST['stock_quantity'] ?? null, FILTER_VALIDATE_INT);
        if ($id <= 0 || $stock === false || $stock === null || $stock < 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Sản phẩm hoặc số lượng không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $exists = $pdo->prepare("SELECT id, stock_quantity, status FROM products WHERE id = ? AND status != 'deleted'");
        $exists->execute([$id]);
        $product = $exists->fetch(PDO::FETCH_ASSOC);
        if (!$product) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy sản phẩm.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE products SET status = CASE WHEN status = 'sold' AND ? > 0 THEN 'active' ELSE status END, stock_quantity = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$stock, $stock, $id]);
            if (isset($_SESSION['user_id'])) log_admin_action($pdo, (int) $_SESSION['user_id'], 'product_stock_update', $id, ['old_stock' => (int) $product['stock_quantity'], 'new_stock' => $stock], true);
            $pdo->commit();
            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Admin product stock update failed: ' . $e->getMessage());
            http_response_code(500); echo json_encode(['success' => false, 'message' => 'Không thể cập nhật tồn kho.'], JSON_UNESCAPED_UNICODE);
        }
    }

    public static function updateCatalog(PDO $pdo): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Use POST.']);
            return;
        }
        $id = (int) ($_POST['product_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $price = filter_var(str_replace('.', '', (string) ($_POST['price'] ?? '')), FILTER_VALIDATE_FLOAT);
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $condition = (string) ($_POST['condition_status'] ?? '');
        $stock = filter_var($_POST['stock_quantity'] ?? null, FILTER_VALIDATE_INT);
        if ($id < 1 || $title === '' || $description === '' || $price === false || $price <= 0 || $categoryId < 1 || !in_array($condition, ['new', 'like_new', 'good', 'fair', 'poor'], true) || $stock === false || $stock === null || $stock < 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Kiểm tra lại tên, danh mục, giá, tình trạng và tồn kho.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        try {
            $exists = $pdo->prepare("SELECT id, title, description, price, category_id, condition_status, stock_quantity, status FROM products WHERE id = ? AND status != 'deleted'");
            $exists->execute([$id]);
            $product = $exists->fetch(PDO::FETCH_ASSOC);
            if (!$product) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy sản phẩm.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $stored = null;
            if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                require_once __DIR__ . '/../../helpers.php';
                $stored = saveUploadedImage($_FILES['image'], 'public/uploads/products', ['prefix' => 'prod_']);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE products SET title = ?, description = ?, price = ?, category_id = ?, condition_status = ?, status = CASE WHEN status = 'sold' AND ? > 0 THEN 'active' ELSE status END, stock_quantity = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$title, $description, $price, $categoryId, $condition, $stock, $stock, $id]);
            if ($stored !== null) {
                $path = 'uploads/products/' . $stored['filename'];
                $clear = $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = ?');
                $clear->execute([$id]);
                $image = $pdo->prepare('INSERT INTO product_images (product_id, image_path, is_primary, created_at) VALUES (?, ?, 1, NOW())');
                $image->execute([$id, $path]);
            }
            if (isset($_SESSION['user_id'])) {
                $changedFields = [];
                foreach (['title' => $title, 'description' => $description, 'price' => $price, 'category_id' => $categoryId, 'condition_status' => $condition, 'stock_quantity' => $stock] as $field => $value) {
                    if ((string) $product[$field] !== (string) $value) $changedFields[] = $field;
                }
                if ($stored !== null) $changedFields[] = 'image';
                log_admin_action($pdo, (int) $_SESSION['user_id'], 'product_update', $id, ['changed_fields' => $changedFields], true);
            }
            $pdo->commit();
            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (isset($stored['full_path']) && is_file($stored['full_path'])) @unlink($stored['full_path']);
            error_log('Admin catalog edit failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể lưu sản phẩm.'], JSON_UNESCAPED_UNICODE);
        }
    }

    public static function handleDetail(PDO $pdo): void
    {
        header('Content-Type: application/json; charset=utf-8');
        requireAdminJson();

        $productId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($productId <= 0) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Thiếu mã sản phẩm',
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $stmt = $pdo->prepare("
                SELECT
                    p.id,
                    p.title,
                    p.description,
                    p.price,
                    p.condition_status,
                    p.status,
                    p.featured,
                    p.created_at,
                    u.username AS seller_name,
                    c.name AS category_name
                FROM products p
                LEFT JOIN users u ON p.user_id = u.id
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.id = ?
            ");
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'message' => 'Không tìm thấy sản phẩm',
                ], JSON_UNESCAPED_UNICODE);
                return;
            }

            $imgStmt = $pdo->prepare("
                SELECT image_path
                FROM product_images
                WHERE product_id = ?
                ORDER BY is_primary DESC, id ASC
            ");
            $imgStmt->execute([$productId]);
            $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'product' => [
                    'id' => (int) $product['id'],
                    'title' => $product['title'],
                    'description' => $product['description'],
                    'price' => (float) $product['price'],
                    'condition_status' => $product['condition_status'],
                    'status' => $product['status'],
                    'featured' => (bool) $product['featured'],
                    'seller_name' => $product['seller_name'],
                    'category_name' => $product['category_name'],
                    'created_at' => $product['created_at'],
                    'images' => $images,
                ],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Lỗi tải chi tiết sản phẩm',
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    public static function handleModerate(PDO $pdo): void
    {
        header('Content-Type: application/json; charset=utf-8');
        requireAdminJson();
        requirePostAndCsrf(true);

        $source = array_merge($_GET, $_POST);
        $id = isset($source['id']) ? (int) $source['id'] : 0;
        $action = trim((string) ($source['action'] ?? ''));
        $reason = trim((string) ($source['reason'] ?? ''));

        if ($action === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Thiếu tham số cần thiết',
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            if ($action === 'bulk') {
                self::handleBulk($pdo);
                return;
            }

            if ($id <= 0) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Thiếu mã sản phẩm',
                ], JSON_UNESCAPED_UNICODE);
                return;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT user_id, title, featured, status, condition_status FROM products WHERE id = ?');
            $stmt->execute([$id]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'message' => 'Không tìm thấy sản phẩm',
                ], JSON_UNESCAPED_UNICODE);
                return;
            }

            $sellerId = (int) $product['user_id'];
            $titleEsc = htmlspecialchars((string) $product['title'], ENT_QUOTES, 'UTF-8');
            $oldStatus = $product['status'];
            $result = false;
            $newFeaturedStatus = null;
            $autoUnfeaturedId = null;
            $logDetails = [
                'old_status' => $oldStatus,
                'reason' => $reason !== '' ? $reason : null,
            ];

            switch ($action) {
                case 'toggle_featured':
                    $currentFeatured = (int) $product['featured'];
                    if (!$currentFeatured) {
                        $maxFeatured = 12;
                        $countStmt = $pdo->query('SELECT COUNT(*) FROM products WHERE featured = 1');
                        $featuredCount = (int) $countStmt->fetchColumn();
                        if ($featuredCount >= $maxFeatured) {
                            $oldestStmt = $pdo->query('SELECT id FROM products WHERE featured = 1 ORDER BY created_at ASC LIMIT 1');
                            $oldestId = $oldestStmt->fetchColumn();
                            if ($oldestId) {
                                $pdo->prepare('UPDATE products SET featured = 0 WHERE id = ?')->execute([(int) $oldestId]);
                                $autoUnfeaturedId = (int) $oldestId;
                            }
                        }
                    }

                    $newFeatured = $currentFeatured ? 0 : 1;
                    $stmt = $pdo->prepare('UPDATE products SET featured = ? WHERE id = ?');
                    $result = $stmt->execute([$newFeatured, $id]);
                    $newFeaturedStatus = $newFeatured;
                    $logDetails['old_featured'] = $currentFeatured;
                    $logDetails['new_featured'] = $newFeatured;
                    if ($autoUnfeaturedId !== null) {
                        $logDetails['auto_unfeatured_id'] = $autoUnfeaturedId;
                    }
                    break;

                case 'approve':
                    $stmt = $pdo->prepare('UPDATE products SET status = ? WHERE id = ?');
                    $result = $stmt->execute(['active', $id]);
                    $logDetails['new_status'] = 'active';
                    break;

                case 'reject':
                    $stmt = $pdo->prepare('UPDATE products SET status = ? WHERE id = ?');
                    $result = $stmt->execute(['reject', $id]);
                    $logDetails['new_status'] = 'reject';
                    break;

                case 'delete':
                    require_once __DIR__ . '/../../helpers.php';
                    $delRes = deleteOrArchiveProduct($pdo, (int) $id, null);
                    $result = !empty($delRes['deleted']);
                    $logDetails['new_status'] = $delRes['mode'] === 'soft' ? 'deleted' : 'hard_deleted';
                    break;

                case 'update_field':
                    $field = (string) ($source['field'] ?? '');
                    $value = $source['value'] ?? null;
                    if ($field === '' || $value === null) {
                        throw new RuntimeException('Thiếu tham số field hoặc value');
                    }

                    if ($field === 'status') {
                        $allowedStatuses = ['active', 'sold', 'inactive'];
                        if (!in_array($value, $allowedStatuses, true)) {
                            throw new RuntimeException('Trạng thái không hợp lệ');
                        }
                        $stmt = $pdo->prepare('UPDATE products SET status = ?, updated_at = NOW() WHERE id = ?');
                        $result = $stmt->execute([$value, $id]);
                    } elseif ($field === 'condition_status') {
                        $allowedConditions = ['new', 'like_new', 'good', 'fair', 'poor'];
                        if (!in_array($value, $allowedConditions, true)) {
                            throw new RuntimeException('Tình trạng không hợp lệ');
                        }
                        $stmt = $pdo->prepare('UPDATE products SET condition_status = ?, updated_at = NOW() WHERE id = ?');
                        $result = $stmt->execute([$value, $id]);
                    } else {
                        throw new RuntimeException('Field không được phép cập nhật');
                    }

                    $logDetails['field'] = $field;
                    $logDetails['old_value'] = $product[$field] ?? null;
                    $logDetails['new_value'] = $value;

                    if (isset($_SESSION['user_id'])) {
                        log_admin_action(
                            $pdo,
                            (int) $_SESSION['user_id'],
                            'update_' . $field,
                            $id,
                            [
                                'field' => $field,
                                'old_value' => $product[$field] ?? null,
                                'new_value' => $value,
                                'product_title' => $titleEsc,
                            ],
                            true
                        );
                    }
                    break;

                default:
                    throw new RuntimeException('Hành động không hợp lệ');
            }

            if (!$result) {
                throw new RuntimeException('Không thể thực hiện thao tác');
            }

            $notificationMessage = self::buildNotificationMessage($action, $titleEsc, $newFeaturedStatus, $source);
            if ($notificationMessage !== '' && $sellerId > 0) {
                try {
                    $notifStmt = $pdo->prepare('INSERT INTO notifications (user_id, message, created_at) VALUES (?, ?, NOW())');
                    $notifStmt->execute([$sellerId, $notificationMessage]);
                } catch (Throwable $e) {
                    error_log('Failed to create moderation notification: ' . $e->getMessage());
                }
            }

            if (isset($_SESSION['user_id']) && $action !== 'update_field') {
                log_admin_action($pdo, (int) $_SESSION['user_id'], 'product_' . $action, $id, $logDetails, true);
            }
            $pdo->commit();

            if (class_exists('Database')) {
                try {
                    Database::getInstance()->clearCache();
                } catch (Throwable $e) {
                }
            }

            $response = [
                'success' => true,
                'message' => self::getActionMessage($action),
                'action' => $action,
                'productId' => $id,
            ];
            if ($action === 'toggle_featured' && $newFeaturedStatus !== null) {
                $response['newFeaturedStatus'] = $newFeaturedStatus;
                $response['isFeatured'] = (bool) $newFeaturedStatus;
                if ($autoUnfeaturedId !== null) {
                    $response['autoUnfeaturedId'] = $autoUnfeaturedId;
                }
            }

            echo json_encode($response, JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('AdminProductApiController::handleAction error: ' . $e->getMessage());
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Không thể thực hiện thao tác sản phẩm lúc này.',
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    private static function handleBulk(PDO $pdo): void
    {
        $ids = $_POST['ids'] ?? [];
        $bulkAction = (string) ($_POST['bulk_action'] ?? '');

        if (empty($ids) || !is_array($ids) || $bulkAction === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Thiếu danh sách sản phẩm hoặc hành động',
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $pdo->beginTransaction();
        $successCount = 0;
        $failCount = 0;

        foreach ($ids as $rawId) {
            $pid = (int) $rawId;
            if ($pid <= 0) {
                $failCount++;
                continue;
            }

            try {
                $pdo->exec('SAVEPOINT admin_bulk_item');
                $stmt = $pdo->prepare('SELECT user_id, title, featured, status FROM products WHERE id = ?');
                $stmt->execute([$pid]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$product) {
                    $failCount++;
                    continue;
                }

                $logDetails = [
                    'old_status' => $product['status'],
                    'old_featured' => (int) $product['featured'],
                    'bulk' => true,
                ];

                switch ($bulkAction) {
                    case 'hide':
                        $ok = $pdo->prepare('UPDATE products SET status = ?, updated_at = NOW() WHERE id = ?')->execute(['inactive', $pid]);
                        $logDetails['new_status'] = 'inactive';
                        break;
                    case 'delete':
                        require_once __DIR__ . '/../../helpers.php';
                        $delRes = deleteOrArchiveProduct($pdo, (int) $pid, null);
                        $ok = !empty($delRes['deleted']);
                        $logDetails['new_status'] = $delRes['mode'] === 'soft' ? 'deleted' : 'hard_deleted';
                        break;
                    case 'feature':
                        $ok = $pdo->prepare('UPDATE products SET featured = 1 WHERE id = ?')->execute([$pid]);
                        $logDetails['new_featured'] = 1;
                        break;
                    case 'unfeature':
                        $ok = $pdo->prepare('UPDATE products SET featured = 0 WHERE id = ?')->execute([$pid]);
                        $logDetails['new_featured'] = 0;
                        break;
                    default:
                        $ok = false;
                }

                if (!$ok) {
                    $failCount++;
                    continue;
                }

                if (isset($_SESSION['user_id'])) log_admin_action($pdo, (int) $_SESSION['user_id'], 'product_bulk_' . $bulkAction, $pid, $logDetails, true);
                $pdo->exec('RELEASE SAVEPOINT admin_bulk_item');
                $successCount++;
            } catch (Throwable $inner) {
                $pdo->exec('ROLLBACK TO SAVEPOINT admin_bulk_item');
                $pdo->exec('RELEASE SAVEPOINT admin_bulk_item');
                $failCount++;
            }
        }

        $pdo->commit();

        if (class_exists('Database')) {
            try {
                Database::getInstance()->clearCache();
            } catch (Throwable $e) {
            }
        }

        echo json_encode([
            'success' => true,
            'message' => 'Đã xử lý ' . $successCount . ' sản phẩm. Thất bại: ' . $failCount . '.',
            'action' => 'bulk',
            'bulk_action' => $bulkAction,
            'success_count' => $successCount,
            'fail_count' => $failCount,
        ], JSON_UNESCAPED_UNICODE);
    }

    private static function buildNotificationMessage(string $action, string $titleEsc, ?int $newFeaturedStatus, array $source): string
    {
        switch ($action) {
            case 'toggle_featured':
                $statusText = $newFeaturedStatus ? 'được đặt làm sản phẩm nổi bật' : 'được bỏ khỏi danh sách nổi bật';
                return "Sản phẩm '$titleEsc' của bạn đã $statusText";
            case 'approve':
                return "Sản phẩm '$titleEsc' của bạn đã được duyệt";
            case 'reject':
                return "Sản phẩm '$titleEsc' của bạn đã bị từ chối";
            case 'delete':
                return "Sản phẩm '$titleEsc' của bạn đã bị xóa";
            case 'update_field':
                $field = (string) ($source['field'] ?? '');
                $newValue = (string) ($source['value'] ?? '');
                $fieldLabel = $field === 'status' ? 'trạng thái' : 'tình trạng';
                $valueLabels = [
                    'status' => [
                        'pending' => 'chờ duyệt',
                        'active' => 'đang bán',
                        'inactive' => 'đang ẩn',
                        'sold' => 'đã bán',
                    ],
                    'condition_status' => [
                        'new' => 'mới',
                        'like_new' => 'như mới',
                        'good' => 'tốt',
                        'fair' => 'khá tốt',
                        'poor' => 'cũ',
                    ],
                ];
                $valueLabel = $valueLabels[$field][$newValue] ?? $newValue;
                return "Sản phẩm '$titleEsc' của bạn đã được cập nhật $fieldLabel thành '$valueLabel'";
            default:
                return '';
        }
    }

    private static function getActionMessage(string $action): string
    {
        switch ($action) {
            case 'approve':
                return 'Duyệt sản phẩm thành công';
            case 'reject':
                return 'Từ chối sản phẩm thành công';
            case 'toggle_featured':
                return 'Cập nhật trạng thái nổi bật thành công';
            case 'delete':
                return 'Xóa sản phẩm thành công';
            default:
                return 'Thao tác thành công';
        }
    }
}
