<?php
/**
 * HomeController - Handle home page logic
 */

require_once __DIR__ . '/../Models/product/ProductModel.php';
require_once __DIR__ . '/../Models/product/CategoryModel.php';
require_once __DIR__ . '/../Models/order/OrderModel.php';
require_once __DIR__ . '/../Models/GreenContentModel.php';

class HomeController
{
    private $productModel;
    private $categoryModel;
    private $orderModel;

    public function __construct()
    {
        $this->productModel = new ProductModel();
        $this->categoryModel = new CategoryModel();
        $this->orderModel = new OrderModel();
    }

    public function index()
    {
        // Debug connection (legacy, can be removed if sure)
        global $pdo;
        if (!isset($pdo)) {
             // Re-initialize if needed or rely on Models which use Database singleton
             $db = Database::getInstance();
             $pdo = $db->getConnection();
        }

        // Debug trace check
        // file_put_contents($logFile, "HomeController::index() START\n");

        try {
            $greenContent = new GreenContentModel($pdo);
            $articles = $greenContent->articles();
            $promotions = $greenContent->promotions();
        } catch (Throwable $e) {
            error_log('Green home content unavailable: ' . $e->getMessage());
            $articles = [];
            $promotions = [];
        }

        try {
            // Get Featured Products (18 items)
            $featured_products = $this->productModel->getProducts(18, 0, true);

            // Get Regular Products (24 items)
            $regular_products = $this->productModel->getProducts(24, 0, false);

            // Load one alternate image per product in a single query for the home rail.
            $productIds = array_values(array_filter(array_map(
                static fn($product) => (int) ($product['id'] ?? 0),
                array_merge($featured_products, $regular_products),
            )));
            if ($productIds) {
                $placeholders = implode(',', array_fill(0, count($productIds), '?'));
                $images = $pdo->prepare("SELECT product_id, image_path FROM product_images WHERE product_id IN ($placeholders) ORDER BY product_id, is_primary DESC, id ASC");
                $images->execute($productIds);
                $seen = [];
                foreach ($images->fetchAll(PDO::FETCH_ASSOC) as $image) {
                    $id = (int) $image['product_id'];
                    if (!isset($seen[$id])) {
                        $seen[$id] = true;
                        continue;
                    }
                    foreach (['featured_products', 'regular_products'] as $listName) {
                        foreach ($$listName as &$product) {
                            if ((int) ($product['id'] ?? 0) === $id) {
                                $product['alternate_image_path'] = $image['image_path'];
                            }
                        }
                        unset($product);
                    }
                }
            }

            // Get Categories
            $categories = $this->categoryModel->getAllActive();

            // var_dump($categories[0] ?? 'Null cat');

        } catch (Exception $e) {
            error_log("Error in HomeController: " . $e->getMessage());
            // echo "Error: " . $e->getMessage() . "<br>";
            $featured_products = [];
            $regular_products = [];
            $categories = [];
        }

        // Get User Specific Data
        $cart_count = 0;

        if (isset($_SESSION['user_id'])) {
            try {
                $userId = $_SESSION['user_id'];
                $cart_count = $this->orderModel->getCartItemCount($userId);
                // echo "User Data Loaded<br>";
            } catch (Exception $e) {
                error_log("Error getting user data in HomeController: " . $e->getMessage());
            }
        }

        // Include View and pass variables
        // echo "Loading View...<br>";
        require __DIR__ . '/../View/Home.php';
    }
}
