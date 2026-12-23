<?php

final class AdminCatalogController
{
    public static function getProductsPageData(PDO $pdo, array $query): array
    {
        require_once __DIR__ . '/AdminController.php';

        $statusFilter = is_string($query['status'] ?? null) ? $query['status'] : '';
        $keyword = is_string($query['keyword'] ?? null) ? trim($query['keyword']) : '';
        $productId = filter_var($query['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $minPrice = is_numeric($query['min_price'] ?? null) ? (float) $query['min_price'] : null;
        $maxPrice = is_numeric($query['max_price'] ?? null) ? (float) $query['max_price'] : null;
        $sortMap = ['title' => 'p.title', 'price' => 'p.price', 'stock' => 'p.stock_quantity', 'updated' => 'p.updated_at'];
        $sort = is_string($query['sort'] ?? null) && isset($sortMap[$query['sort']]) ? $query['sort'] : 'updated';
        $direction = strtolower((string) ($query['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $where = ["p.status != 'deleted'"];
        $params = [];
        if ($statusFilter !== '') { $where[] = 'p.status = :status'; $params[':status'] = $statusFilter; }
        if ($keyword !== '') { $where[] = 'p.title LIKE :keyword'; $params[':keyword'] = '%' . $keyword . '%'; }
        if ($minPrice !== null) { $where[] = 'p.price >= :min_price'; $params[':min_price'] = $minPrice; }
        if ($maxPrice !== null) { $where[] = 'p.price <= :max_price'; $params[':max_price'] = $maxPrice; }
        if ($productId > 0) { $where[] = 'p.id = :product_id'; $params[':product_id'] = $productId; }
        $whereSql = implode(' AND ', $where);
        $count = $pdo->prepare("SELECT COUNT(*) FROM products p JOIN users u ON p.user_id = u.id WHERE $whereSql");
        $count->execute($params); $totalProducts = (int) $count->fetchColumn();
        $pageSize = 30;
        $pageCount = max(1, (int) ceil($totalProducts / $pageSize));
        $page = min($pageCount, max(1, (int) filter_var($query['p'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]])));
        $limitSql = ' LIMIT ' . $pageSize . ' OFFSET ' . (($page - 1) * $pageSize);
        $stmt = $pdo->prepare("SELECT p.*, u.username, pi.image_path FROM products p JOIN users u ON p.user_id = u.id LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1 WHERE $whereSql ORDER BY {$sortMap[$sort]} $direction, p.id DESC$limitSql");
        $stmt->execute($params);
        $allProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'statusFilter' => $statusFilter,
            'keyword' => $keyword,
            'product_id' => $productId,
            'sort' => $sort,
            'direction' => strtolower($direction),
            'page' => $page,
            'page_size' => $pageSize,
            'total_products' => $totalProducts,
            'total_pages' => $pageCount,
            'all_products' => $allProducts,
        ];
    }

    public static function getStockPageData(PDO $pdo, array $query): array
    {
        $lowStockOnly = is_string($query['low'] ?? null) && $query['low'] === '1';
        $keyword = is_string($query['keyword'] ?? null) ? trim($query['keyword']) : '';
        $sortMap = ['title' => 'p.title', 'price' => 'p.price', 'stock' => 'p.stock_quantity', 'updated' => 'p.updated_at'];
        $sort = is_string($query['sort'] ?? null) && isset($sortMap[$query['sort']]) ? $query['sort'] : 'updated';
        $direction = strtolower((string) ($query['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $where = $lowStockOnly ? ["p.status = 'active'", 'p.stock_quantity < 5'] : ["p.status != 'deleted'"];
        $params = [];
        if ($keyword !== '') { $where[] = 'p.title LIKE :keyword'; $params[':keyword'] = '%' . $keyword . '%'; }
        $whereSql = implode(' AND ', $where);
        $count = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql"); $count->execute($params);
        $totalProducts = (int) $count->fetchColumn();
        $pageSize = 30;
        $pageCount = max(1, (int) ceil($totalProducts / $pageSize));
        $page = min($pageCount, max(1, (int) filter_var($query['p'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]])));
        $limitSql = ' LIMIT ' . $pageSize . ' OFFSET ' . (($page - 1) * $pageSize);
        $stmt = $pdo->prepare("SELECT p.id, p.title, pi.image_path, p.stock_quantity, p.status, p.price FROM products p LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1 WHERE $whereSql ORDER BY {$sortMap[$sort]} $direction, p.id DESC$limitSql");
        $stmt->execute($params); $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $editProduct = null;
        $editId = filter_var($query['edit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $editImagePath = '';
        if ($editId > 0) {
            $editStmt = $pdo->prepare("SELECT id, title, description, price, category_id, condition_status, stock_quantity FROM products WHERE id = ? AND status != 'deleted'");
            $editStmt->execute([$editId]);
            $editProduct = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($editProduct) {
                $imageStmt = $pdo->prepare('SELECT image_path FROM product_images WHERE product_id = ? AND is_primary = 1 LIMIT 1');
                $imageStmt->execute([$editId]);
                $editImagePath = (string) ($imageStmt->fetchColumn() ?: '');
            }
        }

        $categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name")
            ->fetchAll(PDO::FETCH_ASSOC);

        return compact('lowStockOnly', 'keyword', 'sort', 'direction', 'page', 'pageSize', 'totalProducts', 'pageCount', 'products', 'editProduct', 'editImagePath', 'categories');
    }
}
