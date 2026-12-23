<?php


// function get_current_user_id() {
//     return isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
// }

function generateUniqueSlug($pdo, $title) {
    if (function_exists('slugifyVietnamese')) {
        $baseSlug = slugifyVietnamese((string) $title);
    } else {
        $baseSlug = trim((string) strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string) $title)), '-');
        if ($baseSlug === '') {
            $baseSlug = 'san-pham';
        }
    }
    $slug = $baseSlug;
    $i = 1;
    while (true) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = ?");
        $stmt->execute([$slug]);
        if ((int) $stmt->fetchColumn() === 0) {
            break;
        }
        $slug = $baseSlug . '-' . $i;
        $i++;
    }
    return $slug;
}

// Thêm sản phẩm mới
function addProduct($pdo, $user_id, $data, $slug) {
    $stmt = $pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, location, stock_quantity, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, NOW())");
    return $stmt->execute([
        (int) $user_id,
        (int) $data['category_id'],
        trim((string) $data['title']),
        $slug,
        trim((string) $data['description']),
        (float) $data['price'],
        (string) $data['condition_status'],
        trim((string) ($data['location'] ?? '')),
        (int) ($data['stock_quantity'] ?? 1)
    ]);
}

function handleCreateProduct(PDO $pdo): void {
    require_once __DIR__ . '/../../helpers.php';
    require_once __DIR__ . '/../auth_helper.php';

    header('Content-Type: application/json; charset=utf-8');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Phương thức không hợp lệ!'], JSON_UNESCAPED_UNICODE);
        return;
    }

    $user_id = (int) (get_current_user_id() ?? 0);
    if ($user_id <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Bạn cần đăng nhập để đăng bán!'], JSON_UNESCAPED_UNICODE);
        return;
    }

    requireAdminJson();
    requirePostAndCsrf(true);

    $title = trim((string) ($_POST['title'] ?? ''));
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $description = trim((string) ($_POST['description'] ?? ''));
    $rawPrice = str_replace('.', '', (string) ($_POST['price'] ?? ''));
    $price = is_numeric($rawPrice) ? (float) $rawPrice : -1.0;
    $conditionStatus = trim((string) ($_POST['condition_status'] ?? 'new')) ?: 'new';
    $location = trim((string) ($_POST['location'] ?? ''));
    $stockQuantity = filter_var($_POST['stock_quantity'] ?? 1, FILTER_VALIDATE_INT);

    $allowedConditions = ['new', 'like_new', 'good', 'fair', 'poor'];
    if ($title === '' || $categoryId <= 0 || $description === '' || $price <= 0 || $stockQuantity === false || $stockQuantity < 0 || !in_array($conditionStatus, $allowedConditions, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Vui lòng điền đầy đủ thông tin và giá bán lớn hơn 0!'], JSON_UNESCAPED_UNICODE);
        return;
    }

    $data = [
        'title' => $title,
        'category_id' => $categoryId,
        'description' => $description,
        'price' => $price,
        'condition_status' => $conditionStatus,
        'location' => $location,
        'stock_quantity' => $stockQuantity,
    ];
    $slug = generateUniqueSlug($pdo, $title);

    $main_image_path = '';
    $image_paths = [];
    $savedImageFiles = [];
    try {
        if (isset($_FILES['main_image']) && ($_FILES['main_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $storedMain = saveUploadedImage($_FILES['main_image'], 'public/uploads/products', ['prefix' => 'prod_']);
            $main_image_path = 'uploads/products/' . $storedMain['filename'];
            $savedImageFiles[] = $storedMain['full_path'];
        }
        if (!empty($_FILES['images']['name'][0])) {
            $count = count($_FILES['images']['name']);
            if ($count > 3) {
                foreach ($savedImageFiles as $savedFile) if (is_file($savedFile)) @unlink($savedFile);
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Chỉ được phép tải lên tối đa 3 ảnh mô tả!'], JSON_UNESCAPED_UNICODE);
                return;
            }
            foreach ($_FILES['images']['tmp_name'] as $key => $tmp_name) {
                if (($_FILES['images']['error'][$key] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $singleFile = [
                        'name' => $_FILES['images']['name'][$key] ?? '',
                        'type' => $_FILES['images']['type'][$key] ?? '',
                        'tmp_name' => $tmp_name,
                        'error' => $_FILES['images']['error'][$key],
                        'size' => $_FILES['images']['size'][$key] ?? 0,
                    ];
                    $storedExtra = saveUploadedImage($singleFile, 'public/uploads/products', ['prefix' => 'prod_']);
                    $image_paths[] = 'uploads/products/' . $storedExtra['filename'];
                    $savedImageFiles[] = $storedExtra['full_path'];
                }
            }
        }
    } catch (Exception $e) {
        foreach ($savedImageFiles as $savedFile) if (is_file($savedFile)) @unlink($savedFile);
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        return;
    }

    try {
    $pdo->beginTransaction();
    if (addProduct($pdo, $user_id, $data, $slug)) {
        $product_id = (int) $pdo->lastInsertId();
        if ($main_image_path !== '') {
            $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path, is_primary, created_at) VALUES (?, ?, 1, NOW())");
            $stmt->execute([$product_id, $main_image_path]);
        }
        foreach ($image_paths as $path) {
            $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path, is_primary, created_at) VALUES (?, ?, 0, NOW())");
            $stmt->execute([$product_id, $path]);
        }

        log_admin_action($pdo, $user_id, 'sell_product_create', $product_id, ['price' => $data['price'], 'category_id' => $data['category_id']], true);
        $pdo->commit();

        if (class_exists('Database')) {
            try {
                Database::getInstance()->clearCache();
            } catch (Throwable $e) {
            }
        }

        if (function_exists('log_user_action')) {
            log_user_action($pdo, $user_id, 'create_product', "Đăng sản phẩm: {$data['title']}", [
                'product_id' => $product_id,
                'product_title' => $data['title'],
                'price' => $data['price'],
                'category_id' => $data['category_id']
            ]);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Đã xuất bản sản phẩm.',
            'product_id' => $product_id,
        ], JSON_UNESCAPED_UNICODE);
        return;
    }
    $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($savedImageFiles as $savedFile) if (is_file($savedFile)) @unlink($savedFile);
        error_log('Admin sell create failed: ' . $e->getMessage());
    }

    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra, vui lòng thử lại!'], JSON_UNESCAPED_UNICODE);
}
?>
