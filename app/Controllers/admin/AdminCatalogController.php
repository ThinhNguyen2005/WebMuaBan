<?php

final class AdminCatalogController
{
    public static function getProductsPageData(PDO $pdo, array $query): array
    {
        require_once __DIR__ . '/AdminController.php';

        $statusFilter = is_string($query['status'] ?? null) ? $query['status'] : '';
        $keyword = is_string($query['keyword'] ?? null) ? trim($query['keyword']) : '';
        $filters = [
            'status' => $statusFilter,
            'keyword' => $keyword,
            'min_price' => $query['min_price'] ?? '',
            'max_price' => $query['max_price'] ?? '',
        ];
        $allProducts = getAllProducts($pdo, $filters);

        return [
            'statusFilter' => $statusFilter,
            'keyword' => $keyword,
            'all_products' => $allProducts,
        ];
    }

    public static function getStockPageData(PDO $pdo, array $query): array
    {
        $lowStockOnly = is_string($query['low'] ?? null) && $query['low'] === '1';
        $stockWhere = $lowStockOnly
            ? "p.status = 'active' AND p.stock_quantity < 5"
            : "p.status != 'deleted'";
        $products = $pdo->query("SELECT p.id, p.title, pi.image_path, p.stock_quantity, p.status, p.price FROM products p LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1 WHERE $stockWhere ORDER BY p.updated_at DESC")
            ->fetchAll(PDO::FETCH_ASSOC);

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

        return compact('lowStockOnly', 'products', 'editProduct', 'editImagePath', 'categories');
    }
}
