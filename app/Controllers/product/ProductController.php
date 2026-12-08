<?php
/**
 * ProductController - Cải thiện để có validation, error handling và hiệu suất tốt hơn
 */

class ProductController 
{
    private $db;
    
    public function __construct($database = null) 
    {
        $this->db = $database ?: Database::getInstance();
    }
    
    /**
     * Lấy danh sách sản phẩm pending với pagination
     */
    public function getPendingProducts($page = 1, $limit = 20) 
    {
        try {
            $page = max(1, (int) $page);
            $limit = max(1, min(100, (int) $limit));
            $offset = ($page - 1) * $limit;
            
            // Chỉ select các cột cần thiết thay vì SELECT *
            $sql = "SELECT 
                        p.id, p.title, p.price, p.condition_status, p.created_at, p.status,
                        u.username, u.full_name
                    FROM products p 
                    JOIN users u ON p.user_id = u.id 
                    WHERE p.status = ? 
                    ORDER BY p.created_at DESC
                    LIMIT ? OFFSET ?";
                    
            $stmt = $this->db->getConnection()->prepare($sql);
            $stmt->bindValue(1, 'pending', PDO::PARAM_STR);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
            $stmt->bindValue(3, $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            // Đếm tổng số records để pagination
            $countSql = "SELECT COUNT(*) as total FROM products WHERE status = ?";
            $countStmt = $this->db->query($countSql, ['pending']);
            $total = $countStmt->fetch()['total'];
            
            return [
                'success' => true,
                'data' => $stmt->fetchAll(),
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => ceil($total / $limit),
                    'total_items' => $total,
                    'items_per_page' => $limit
                ]
            ];
            
        } catch (Exception $e) {
            error_log("Error getting pending products: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Không thể lấy danh sách sản phẩm.'
            ];
        }
    }
    
    /**
     * Cập nhật trạng thái sản phẩm với validation
     */
    public function updateProductStatus($id, $status) 
    {
        // Validate input
        $validation = $this->validateStatusUpdate($id, $status);
        if (!$validation['valid']) {
            return [
                'success' => false,
                'message' => $validation['message']
            ];
        }
        
        try {
            $this->db->beginTransaction();
            
            // Kiểm tra product tồn tại
            $checkSql = "SELECT id, status, user_id FROM products WHERE id = ?";
            $checkStmt = $this->db->query($checkSql, [$id]);
            $product = $checkStmt->fetch();
            
            if (!$product) {
                throw new Exception("Sản phẩm không tồn tại.");
            }
            
            // Cập nhật status
            $updateSql = "UPDATE products SET status = ?, updated_at = NOW() WHERE id = ?";
            $stmt = $this->db->query($updateSql, [$status, $id]);
            
            // Log activity nếu cần
            $this->logProductStatusChange($product['user_id'], $id, $product['status'], $status);
            
            $this->db->commit();
            if (method_exists($this->db, 'clearCache')) {
                $this->db->clearCache();
            }

            return [
                'success' => true,
                'message' => 'Cập nhật trạng thái sản phẩm thành công.'
            ];
            
        } catch (Exception $e) {
            $this->db->rollback();
            error_log("Error updating product status: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Có lỗi xảy ra khi cập nhật trạng thái sản phẩm.'
            ];
        }
    }
    
    /**
     * Xóa sản phẩm với validation
     */
    public function deleteProduct($product_id) 
    {
        // Validate input
        if (!is_numeric($product_id) || $product_id <= 0) {
            return [
                'success' => false,
                'message' => 'ID sản phẩm không hợp lệ.'
            ];
        }
        
        try {
            $this->db->beginTransaction();
            
            // Kiểm tra sản phẩm tồn tại và có thể xóa không
            $checkSql = "SELECT id, user_id, title, status FROM products WHERE id = ?";
            $product = $this->db->queryOne($checkSql, [$product_id], false);
            
            if (!$product) {
                throw new Exception("Sản phẩm không tồn tại.");
            }

            // Nếu đang ở phiên HTTP, chỉ admin hoặc chủ sản phẩm mới được xóa
            if (PHP_SAPI !== 'cli') {
                $actorId = (int) ($_SESSION['user_id'] ?? 0);
                $actorRole = (string) ($_SESSION['user_role'] ?? 'user');
                if ($actorId <= 0 || ($actorRole !== 'admin' && (int) $product['user_id'] !== $actorId)) {
                    throw new Exception("Bạn không có quyền xóa sản phẩm này.");
                }
            }
            
            // Nếu sản phẩm đã có đơn hàng, soft-delete để giữ toàn vẹn lịch sử order_items
            $orderCheckSql = "SELECT COUNT(*) as count FROM order_items WHERE product_id = ?";
            $orderCount = (int) $this->db->queryValue($orderCheckSql, [$product_id], false);
            
            if ($orderCount > 0) {
                $this->db->execute("DELETE FROM cart_items WHERE product_id = ?", [$product_id]);
                $this->db->execute("UPDATE products SET status = 'deleted', stock_quantity = 0, featured = 0, updated_at = NOW() WHERE id = ?", [$product_id]);
                $this->db->commit();
                if (method_exists($this->db, 'clearCache')) {
                    $this->db->clearCache();
                }
                return [
                    'success' => true,
                    'message' => 'Đã ẩn sản phẩm và giữ lại lịch sử đơn hàng.'
                ];
            }
            
            // Xóa product images trước
            $deleteImagesSql = "DELETE FROM product_images WHERE product_id = ?";
            $this->db->execute($deleteImagesSql, [$product_id]);
            
            // Xóa product
            $deleteSql = "DELETE FROM products WHERE id = ?";
            $affected = $this->db->execute($deleteSql, [$product_id]);
            
            if ($affected === 0) {
                throw new Exception("Không thể xóa sản phẩm.");
            }
            
            $this->db->commit();
            if (method_exists($this->db, 'clearCache')) {
                $this->db->clearCache();
            }

            return [
                'success' => true,
                'message' => 'Xóa sản phẩm thành công.'
            ];
            
        } catch (Exception $e) {
            $this->db->rollback();
            error_log("Error deleting product: " . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Lấy thông tin chi tiết sản phẩm
     */
    public function getProductById($id) 
    {
        try {
            $sql = "SELECT 
                        p.*, 
                        u.username, u.full_name,
                        c.name as category_name
                    FROM products p
                    LEFT JOIN users u ON p.user_id = u.id
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.id = ?";
                    
            $stmt = $this->db->query($sql, [$id]);
            $product = $stmt->fetch();
            
            if (!$product) {
                return [
                    'success' => false,
                    'message' => 'Sản phẩm không tồn tại.'
                ];
            }
            
            return [
                'success' => true,
                'data' => $product
            ];
            
        } catch (Exception $e) {
            error_log("Error getting product by ID: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Không thể lấy thông tin sản phẩm.'
            ];
        }
    }
    
    /**
     * Toggle featured status của sản phẩm
     */
    public function toggleFeaturedStatus($id) 
    {
        // Validate input
        if (!is_numeric($id) || $id <= 0) {
            return [
                'success' => false,
                'message' => 'ID sản phẩm không hợp lệ.'
            ];
        }
        
        try {
            $this->db->beginTransaction();
            
            // Kiểm tra product tồn tại
            $checkSql = "SELECT id, featured, status FROM products WHERE id = ?";
            $checkStmt = $this->db->query($checkSql, [$id]);
            $product = $checkStmt->fetch();
            
            if (!$product) {
                throw new Exception("Sản phẩm không tồn tại.");
            }
            
            // Chỉ cho phép toggle featured với sản phẩm active
            if ($product['status'] !== 'active') {
                throw new Exception("Chỉ có thể đặt nổi bật cho sản phẩm đã được duyệt.");
            }
            
            // Toggle featured status
            $newFeatured = $product['featured'] ? 0 : 1;
            $updateSql = "UPDATE products SET featured = ?, updated_at = NOW() WHERE id = ?";
            $stmt = $this->db->query($updateSql, [$newFeatured, $id]);
            
            if ($stmt->rowCount() === 0) {
                throw new Exception("Không thể cập nhật trạng thái nổi bật.");
            }
            
            $this->db->commit();
            
            $statusText = $newFeatured ? 'đã được đặt làm sản phẩm nổi bật' : 'đã được bỏ khỏi danh sách nổi bật';
            
            return [
                'success' => true,
                'message' => "Sản phẩm $statusText thành công.",
                'new_featured_status' => $newFeatured
            ];
            
        } catch (Exception $e) {
            $this->db->rollback();
            error_log("Error toggling featured status: " . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Validate dữ liệu update status
     */
    private function validateStatusUpdate($id, $status) 
    {
        if (!is_numeric($id) || $id <= 0) {
            return [
                'valid' => false,
                'message' => 'ID sản phẩm không hợp lệ.'
            ];
        }
        
        $allowedStatuses = ['pending', 'active', 'rejected', 'sold', 'inactive'];
        if (!in_array($status, $allowedStatuses)) {
            return [
                'valid' => false,
                'message' => 'Trạng thái không hợp lệ.'
            ];
        }
        
        return ['valid' => true];
    }
    
    /**
     * Log thay đổi trạng thái sản phẩm
     */
    private function logProductStatusChange($user_id, $product_id, $old_status, $new_status) 
    {
        try {
            $logSql = "INSERT INTO product_status_logs (user_id, product_id, old_status, new_status, changed_at) 
                       VALUES (?, ?, ?, ?, NOW())";
            $this->db->query($logSql, [$user_id, $product_id, $old_status, $new_status]);
        } catch (Exception $e) {
            // Log error nhưng không throw exception để không làm fail main operation
            error_log("Error logging product status change: " . $e->getMessage());
        }
    }
}

// Legacy function wrappers để backward compatibility
if (!function_exists('getPendingProducts')) {
    function getPendingProducts($pdo) {
        $controller = new ProductController();
        $result = $controller->getPendingProducts();
        return $result['success'] ? $result['data'] : [];
    }
}

if (!function_exists('updateProductStatus')) {
    function updateProductStatus($pdo, $id, $status) {
        $controller = new ProductController();
        $result = $controller->updateProductStatus($id, $status);
        return $result['success'];
    }
}

if (!function_exists('deleteProduct')) {
    function deleteProduct($pdo, $product_id) {
        $controller = new ProductController();
        $result = $controller->deleteProduct($product_id);
        return $result['success'];
    }
}

if (!function_exists('toggleFeaturedStatus')) {
    function toggleFeaturedStatus($pdo, $id) {
        $controller = new ProductController();
        $result = $controller->toggleFeaturedStatus($id);
        return $result['success'];
    }
}
?>