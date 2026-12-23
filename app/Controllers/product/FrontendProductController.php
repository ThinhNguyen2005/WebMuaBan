<?php
/**
 * FrontendProductController - Handle product listing for frontend
 */

require_once __DIR__ . '/../../Models/product/ProductModel.php';
require_once __DIR__ . '/../../Models/product/CategoryModel.php';
require_once __DIR__ . '/../../Models/extra/Search.php';
require_once __DIR__ . '/../../helpers.php';

class FrontendProductController
{
    private $pdo;
    private $productModel;
    private $categoryModel;

    public function __construct()
    {
        $db = Database::getInstance();
        $this->pdo = $db->getConnection();
        $this->productModel = new ProductModel();
        $this->categoryModel = new CategoryModel();
    }

    public function index()
    {
        $page = max(1, (int) ($_GET['p'] ?? 1));
        $per_page = 8;
        $search = trim((string) ($_GET['search'] ?? $_GET['keyword'] ?? ''));
        $keyword = $search;
        $category = max(0, (int) ($_GET['category'] ?? 0));
        $condition = (string) ($_GET['condition'] ?? '');
        if (!in_array($condition, ['new', 'like_new', 'good', 'fair', 'poor'], true)) $condition = '';
        $min_price = max(0, (int) ($_GET['min_price'] ?? 0));
        $max_price = max(0, (int) ($_GET['max_price'] ?? 0));
        $price_range_error = $max_price > 0 && $min_price > $max_price;
        $sort_by = (string) ($_GET['sort'] ?? 'newest');
        if (!in_array($sort_by, ['newest', 'oldest', 'price_asc', 'price_desc', 'popular'], true)) $sort_by = 'newest';
        $in_stock = !array_key_exists('in_stock', $_GET) || filter_var($_GET['in_stock'], FILTER_VALIDATE_BOOLEAN);
        $category_name = '';
        if ($category) {
            $stmt = $this->pdo->prepare("SELECT name FROM categories WHERE id = ? AND status = 'active'");
            $stmt->execute([$category]);
            $category_name = (string) ($stmt->fetchColumn() ?: '');
            if ($category_name === '') { $category = 0; }
        }
        $categories = $this->pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        $total_products = $price_range_error ? 0 : (int) SearchModel::countSearchResults($this->pdo, $keyword, $category, $condition, $min_price, $max_price, $in_stock);
        $total_pages = (int) ceil($total_products / $per_page);
        $page = min($page, max(1, $total_pages));
        $products = $price_range_error ? [] : SearchModel::searchProducts($this->pdo, $keyword, $category, $condition, $min_price, $max_price, $sort_by, $in_stock, $per_page, ($page - 1) * $per_page);

        // Pass variables to view
        require __DIR__ . '/../../View/product/products.php';
    }

    public function categories()
    {
        // Get list of categories with product count
        $stmt = $this->pdo->prepare("
            SELECT c.*, COUNT(p.id) as product_count 
            FROM categories c 
            LEFT JOIN products p ON c.id = p.category_id AND p.status = 'active'
            GROUP BY c.id 
            ORDER BY c.name
        ");
        $stmt->execute();
        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $category_icons = [
            'dien-thoai-may-tinh-bang' => 'fas fa-mobile-alt',
            'laptop-may-tinh' => 'fas fa-laptop',
            'thoi-trang-phu-kien' => 'fas fa-tshirt',
            'do-gia-dung-noi-that' => 'fas fa-home',
            'xe-co-phuong-tien' => 'fas fa-motorcycle',
            'sach-van-phong-pham' => 'fas fa-book',
            'the-thao-giai-tri' => 'fas fa-gamepad',
            'dien-may-cong-nghe' => 'fas fa-tv',
            'me-va-be' => 'fas fa-baby'
        ];

        require __DIR__ . '/../../View/product/categories.php';
    }
}
