<?php
if (!function_exists('getPendingProducts')) {
    function getPendingProducts($pdo) {
        $stmt = $pdo->query("
            SELECT p.*, u.username, pi.image_path
            FROM products p
            JOIN users u ON p.user_id = u.id
            LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1
            WHERE p.status = 'pending'
            ORDER BY p.created_at DESC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('updateProductStatus')) {
    function updateProductStatus($pdo, $id, $status) {
        $stmt = $pdo->prepare("UPDATE products SET status = ? WHERE id = ?");
        return $stmt->execute([$status, $id]);
    }
}

if (!function_exists('deleteProduct')) {
    function deleteProduct($pdo, $product_id) {
        require_once __DIR__ . '/../../helpers.php';
        $res = deleteOrArchiveProduct($pdo, (int) $product_id, null);
        return !empty($res['deleted']);
    }
}

if (!function_exists('getAllProducts')) {
    /**
     * Lấy danh sách sản phẩm với bộ lọc linh hoạt cho trang quản lý sản phẩm
     */
    function getAllProducts($pdo, array $filters = []) {
        $sql = "
            SELECT p.*, u.username, pi.image_path
            FROM products p
            JOIN users u ON p.user_id = u.id
            LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1
            WHERE p.status != 'deleted'
        ";

        $params = [];

        if (!empty($filters['status'])) {
            $sql .= " AND p.status = :status";
            $params[':status'] = $filters['status'];
        }

        if (!empty($filters['condition'])) {
            // Map giá trị tiếng Việt từ form sang giá trị ENUM trong database
            $conditionMap = [
                'Mới' => 'new',
                'Đã qua sử dụng' => ['like_new', 'good', 'fair'], // Có thể là một trong các giá trị này
                'Kém' => 'poor'
            ];
            $dbCondition = $conditionMap[$filters['condition']] ?? $filters['condition'];
            
            // Nếu là mảng, dùng IN clause
            if (is_array($dbCondition)) {
                $placeholders = [];
                foreach ($dbCondition as $idx => $val) {
                    $key = ':condition_' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = $val;
                }
                $sql .= " AND p.condition_status IN (" . implode(',', $placeholders) . ")";
            } else {
                $sql .= " AND p.condition_status = :condition";
                $params[':condition'] = $dbCondition;
            }
        }

        if (!empty($filters['keyword'])) {
            $sql .= " AND p.title LIKE :kw1";
            $keyword = '%' . $filters['keyword'] . '%';
            $params[':kw1'] = $keyword;
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== '' && is_numeric($filters['min_price'])) {
            $sql .= " AND p.price >= :min_price";
            $params[':min_price'] = (float) $filters['min_price'];
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== '' && is_numeric($filters['max_price'])) {
            $sql .= " AND p.price <= :max_price";
            $params[':max_price'] = (float) $filters['max_price'];
        }

        $sql .= " ORDER BY p.featured DESC, p.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
