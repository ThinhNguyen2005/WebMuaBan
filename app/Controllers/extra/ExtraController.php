<?php
// modules/user/search_functions.php
// Hàm tìm kiếm sản phẩm cho user

require_once __DIR__ . '/../../Models/extra/Search.php';
require_once __DIR__ . '/../../Core/Database.php';
require_once __DIR__ . '/../../helpers.php';

class ExtraController
{
    private $pdo;

    public function __construct()
    {
        $this->pdo = Database::getInstance()->getConnection();
    }

    /**
     * Tìm kiếm sản phẩm với nhiều điều kiện
     */
    function searchProducts(PDO $pdo, $keyword = '', $category_id = 0, $condition = '', $min_price = 0, $max_price = 0, $sort_by = 'newest', $in_stock = true, $limit = 20, $offset = 0) {
        $where_conditions = ["p.status = 'active'"];
        $params = [];
        
        // Tìm kiếm theo từ khóa
        if (!empty($keyword)) {
            $where_conditions[] = "(p.title LIKE ? OR p.description LIKE ?)";
            $params[] = "%$keyword%";
            $params[] = "%$keyword%";
        }
        
        // Lọc theo danh mục
        if ($category_id > 0) {
            $where_conditions[] = "p.category_id = ?";
            $params[] = $category_id;
        }
        
        // Lọc theo tình trạng
        if (!empty($condition)) {
            $where_conditions[] = "p.condition_status = ?";
            $params[] = $condition;
        }
        
        // Lọc theo giá
        if ($min_price > 0) {
            $where_conditions[] = "p.price >= ?";
            $params[] = $min_price;
        }
        
        if ($max_price > 0) {
            $where_conditions[] = "p.price <= ?";
            $params[] = $max_price;
        }
        
        // Lọc sản phẩm còn hàng
        if ($in_stock) {
            $where_conditions[] = "p.stock_quantity > 0";
        }
        
        $where_sql = implode(' AND ', $where_conditions);
        
        // Sắp xếp
        $order_by = "p.created_at DESC"; // Default
        switch ($sort_by) {
            case 'price_asc':
                $order_by = "p.price ASC";
                break;
            case 'price_desc':
                $order_by = "p.price DESC";
                break;
            case 'name_asc':
                $order_by = "p.title ASC";
                break;
            case 'name_desc':
                $order_by = "p.title DESC";
                break;
            case 'oldest':
                $order_by = "p.created_at ASC";
                break;
        }
        
        $limitInt = max(1, min(100, (int) $limit));
        $offsetInt = max(0, (int) $offset);

        $sql = "SELECT p.*, c.name as category_name, u.username as seller_name
                FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id
                LEFT JOIN users u ON p.user_id = u.id
                WHERE $where_sql
                ORDER BY $order_by
                LIMIT {$limitInt} OFFSET {$offsetInt}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Đếm số lượng kết quả tìm kiếm
     */
    function countSearchResults(PDO $pdo, $keyword = '', $category_id = 0, $condition = '', $min_price = 0, $max_price = 0, $in_stock = true) {
        $where_conditions = ["p.status = 'active'"];
        $params = [];
        
        // Tìm kiếm theo từ khóa
        if (!empty($keyword)) {
            $where_conditions[] = "(p.title LIKE ? OR p.description LIKE ?)";
            $params[] = "%$keyword%";
            $params[] = "%$keyword%";
        }
        
        // Lọc theo danh mục
        if ($category_id > 0) {
            $where_conditions[] = "p.category_id = ?";
            $params[] = $category_id;
        }
        
        // Lọc theo tình trạng
        if (!empty($condition)) {
            $where_conditions[] = "p.condition_status = ?";
            $params[] = $condition;
        }
        
        // Lọc theo giá
        if ($min_price > 0) {
            $where_conditions[] = "p.price >= ?";
            $params[] = $min_price;
        }
        
        if ($max_price > 0) {
            $where_conditions[] = "p.price <= ?";
            $params[] = $max_price;
        }
        
        // Lọc sản phẩm còn hàng
        if ($in_stock) {
            $where_conditions[] = "p.stock_quantity > 0";
        }
        
        $where_sql = implode(' AND ', $where_conditions);
        
        $sql = "SELECT COUNT(*) FROM products p 
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE $where_sql";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /**
     * Lấy gợi ý tìm kiếm (autocomplete)
     */
    // Trong file xử lý dữ liệu (ví dụ SearchModel hoặc ExtraController)
    public function getSearchSuggestions($pdo, $keyword, $limit = 10) {
        $limitInt = max(1, min(50, (int) $limit));
        $sql = "SELECT p.id, p.title, pi.image_path 
                FROM products p 
                LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1
                WHERE p.title LIKE ? AND p.status = 'active'
                ORDER BY p.created_at DESC
                LIMIT ?";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(1, "%$keyword%", PDO::PARAM_STR);
        $stmt->bindValue(2, $limitInt, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy các từ khóa phổ biến
     */
    function getPopularKeywords(PDO $pdo, $limit = 20) {
        $limitInt = max(1, min(50, (int) $limit));
        $sql = "SELECT p.title, COUNT(*) as count
                FROM products p
                WHERE p.status = 'active' AND p.stock_quantity > 0
                GROUP BY p.title
                ORDER BY count DESC, p.title ASC
                LIMIT ?";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(1, $limitInt, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    

    
}
?>
