<?php
// Enhanced Get Products with Pagination & Filtering
function getUserProducts($pdo, $user_id, $status = null, $sort = 'newest', $page = 1, $limit = 6)
{
    $page = max(1, (int) $page);
    $limit = max(1, min(100, (int) $limit));
    $offset = ($page - 1) * $limit;

    // Base SQL
    $sql = "SELECT p.*, pi.image_path 
            FROM products p 
            LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1
            WHERE p.user_id = ?";
    $params = [$user_id];

    // Filter by Status (never expose soft-deleted products in seller listings by default)
    if ($status && $status !== 'all') {
        $sql .= " AND p.status = ?";
        $params[] = $status;
    } else {
        $sql .= " AND p.status != 'deleted'";
    }

    // Sorting
    switch ($sort) {
        case 'oldest':
            $sql .= " ORDER BY p.created_at ASC";
            break;
        case 'price_asc':
            $sql .= " ORDER BY p.price ASC";
            break;
        case 'price_desc':
            $sql .= " ORDER BY p.price DESC";
            break;
        default:
            $sql .= " ORDER BY p.created_at DESC"; // newest
    }

    // Pagination
    $sql .= " LIMIT ?, ?";

    $stmt = $pdo->prepare($sql);
    $idx = 1;
    foreach ($params as $val) {
        $stmt->bindValue($idx++, $val);
    }
    $stmt->bindValue($idx++, $offset, PDO::PARAM_INT);
    $stmt->bindValue($idx, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function countUserProducts($pdo, $user_id, $status = null)
{
    $sql = "SELECT COUNT(*) FROM products WHERE user_id = ?";
    $params = [$user_id];

    if ($status && $status !== 'all') {
        $sql .= " AND status = ?";
        $params[] = $status;
    } else {
        $sql .= " AND status != 'deleted'";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function getProductById($pdo, $user_id, $product_id)
{
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND user_id = ? AND status != 'deleted'");
    $stmt->execute([$product_id, $user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function updateProduct($pdo, $user_id, $product_id, $data)
{
    $price = is_numeric($data['price'] ?? null) ? (float) $data['price'] : 0.0;
    if ($price <= 0) {
        throw new InvalidArgumentException('Giá sản phẩm phải lớn hơn 0.');
    }
    $stockQuantity = filter_var($data['stock_quantity'] ?? null, FILTER_VALIDATE_INT);
    if ($stockQuantity === false || $stockQuantity === null || $stockQuantity < 0) {
        throw new InvalidArgumentException('Tồn kho phải là số nguyên không âm.');
    }
    $stmt = $pdo->prepare("UPDATE products SET category_id=?, title=?, description=?, price=?, condition_status=?, location=?, stock_quantity=?, status='active', updated_at=NOW() WHERE id=? AND user_id=? AND status != 'deleted'");
    $ok = $stmt->execute([
        (int) $data['category_id'],
        trim((string) $data['title']),
        trim((string) $data['description']),
        $price,
        (string) $data['condition_status'],
        trim((string) ($data['location'] ?? '')),
        $stockQuantity,
        (int) $product_id,
        (int) $user_id
    ]);
    if ($ok && class_exists('Database')) {
        try {
            Database::getInstance()->clearCache();
        } catch (Throwable $e) {
        }
    }
    return $ok;
}

function getProductDetails($pdo, $user_id, $product_id)
{
    // 1. Get Product
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND user_id = ? AND status != 'deleted'");
    $stmt->execute([$product_id, $user_id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product)
        return null;

    // 2. Get Images
    $stmtImg = $pdo->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, id ASC");
    $stmtImg->execute([$product_id]);
    $product['images'] = $stmtImg->fetchAll(PDO::FETCH_ASSOC);

    return $product;
}

function deleteUserProduct($pdo, $user_id, $product_id)
{
    require_once __DIR__ . '/../../helpers.php';
    $res = deleteOrArchiveProduct($pdo, (int) $product_id, (int) $user_id);
    return !empty($res['deleted']);
}

function handleProductUserApi(PDO $pdo): void
{
    require_once __DIR__ . '/../auth_helper.php';
    header('Content-Type: application/json; charset=utf-8');
    requireAdminJson();

    $user_id = (int) ($_SESSION['user_id'] ?? 0);
    if ($user_id <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Bạn cần đăng nhập để thực hiện thao tác này.'], JSON_UNESCAPED_UNICODE);
        return;
    }

    $action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
    $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);

    if ($action === 'get_details_ajax') {
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Thiếu mã sản phẩm'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $product = getProductDetails($pdo, $user_id, $id);
        if ($product) {
            echo json_encode(['success' => true, 'data' => $product], JSON_UNESCAPED_UNICODE);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy sản phẩm'], JSON_UNESCAPED_UNICODE);
        }
        return;
    }

    if ($action === 'edit_ajax') {
        requirePostAndCsrf(true);
        if ($id <= 0 || !getProductById($pdo, $user_id, $id)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy sản phẩm'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $rawPrice = str_replace('.', '', (string) ($_POST['price'] ?? ''));
        $priceVal = is_numeric($rawPrice) ? (float) $rawPrice : -1.0;
        if ($priceVal <= 0 || trim((string) ($_POST['title'] ?? '')) === '' || (int) ($_POST['category_id'] ?? 0) <= 0 || filter_var($_POST['stock_quantity'] ?? null, FILTER_VALIDATE_INT) === false || (int) ($_POST['stock_quantity'] ?? -1) < 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Thông tin sản phẩm hoặc giá bán (> 0đ) không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $payload = $_POST;
        $payload['price'] = $priceVal;
        updateProduct($pdo, $user_id, $id, $payload);
        $product = getProductById($pdo, $user_id, $id);
        echo json_encode([
            'success' => true,
            'status' => $product['status'] ?? 'pending',
        ], JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($action === 'delete_ajax') {
        requirePostAndCsrf(true);
        if ($id <= 0 || !getProductById($pdo, $user_id, $id)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy sản phẩm'], JSON_UNESCAPED_UNICODE);
            return;
        }
        deleteUserProduct($pdo, $user_id, $id);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        return;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Hành động không hợp lệ'], JSON_UNESCAPED_UNICODE);
}
?>
