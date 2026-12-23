<?php
/**
 * CartController - Quản lý chức năng giỏ hàng
 *
 * Điều phối logic nghiệp vụ cho giỏ hàng cho người dùng đã đăng nhập.
 *
 * @category   Controllers
 * @package    WebMuaBanDoCu
 * @author     Developer
 */

require_once __DIR__ . '/../../Services/GuestCartTokenService.php';

/**
 * Exception cho lỗi tồn kho/hết hàng
 */
class StockException extends \Exception
{
    public function __construct($message = "", $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}

class CartController
{
    private $pdo;
    private $cartModel;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
        $this->cartModel = new CartModel($pdo);
    }

    /**
     * Đảm bảo người dùng đã đăng nhập và trả về user_id.
     * Ném Exception nếu chưa đăng nhập.
     */
    private function ensureUserIsLoggedIn(): int
    {
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }
        $user_id = $_SESSION["user_id"] ?? null;
        if (!$user_id) {
            throw new \Exception("Bạn cần đăng nhập để thực hiện chức năng này.");
        }
        return $user_id;
    }



    public function getCurrentUserId(): ?int
    {
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION["user_id"] ?? null;
    }

    public function getGuestCartItems(): array
    {
        $tokenHash = GuestCartTokenService::readHashedToken();
        if ($tokenHash === null) return [];
        return $this->cartModel->getGuestItems($tokenHash);
    }

    public function getSelectedGuestCartItems(array $ids): array
    {
        $tokenHash = GuestCartTokenService::readHashedToken();
        if ($tokenHash === null) return [];
        return $this->cartModel->getGuestItems($tokenHash, array_map('intval', $ids));
    }

    public function addToGuestCart($productId, $quantity = 1): bool { return $this->mutateGuestCart((int)$productId, (int)$quantity, true, true); }
    public function updateGuestCartItemQuantity($productId, $quantity): bool { return $this->mutateGuestCart((int)$productId, (int)$quantity, false, false); }

    public function removeGuestCartItem($productId): bool
    {
        $tokenHash = GuestCartTokenService::readHashedToken();
        if ($tokenHash === null) return true;
        return $this->cartModel->mutateGuestCart($tokenHash, (int)$productId, null);
    }

    public function clearGuestCart(): bool
    {
        $tokenHash = GuestCartTokenService::readHashedToken();
        if ($tokenHash === null) return true;
        return $this->cartModel->clearGuestCart($tokenHash);
    }

    public function buyNowGuest(int $productId, int $quantity = 1): array
    {
        $this->mutateGuestCart($productId, $quantity, false, true);
        return $this->getSelectedGuestCartItems([$productId]);
    }

    private function mutateGuestCart(int $productId, int $quantity, bool $increment, bool $issueToken = false): bool
    {
        if ($productId <= 0 || $quantity <= 0) throw new InvalidArgumentException('Sản phẩm hoặc số lượng không hợp lệ.');
        if (!$this->pdo->inTransaction()) {
            require_once __DIR__ . '/../../Services/OrderLifecycleService.php';
            (new OrderLifecycleService($this->pdo))->expireStaleReservations([$productId]);
        }
        $product = $this->cartModel->findProductById($productId);
        if (!$product || $product['status'] !== 'active') throw new RuntimeException('Sản phẩm không còn được bán.');
        $existingTokenHash = GuestCartTokenService::readHashedToken();
        if (!$issueToken && $existingTokenHash === null) {
            return false;
        }
        $existingCartId = $existingTokenHash !== null ? $this->cartModel->findGuestCartId($existingTokenHash) : null;
        $item = $existingCartId !== null ? $this->cartModel->findCartItem($existingCartId, $productId) : false;
        $target = $increment ? $quantity + (int)($item['quantity'] ?? 0) : $quantity;
        if ($target > (int)$product['stock_quantity']) throw new StockException('Số lượng vượt quá tồn kho.');
        $tokenHash = $issueToken ? GuestCartTokenService::getOrIssueHashedToken() : $existingTokenHash;
        return $this->cartModel->mutateGuestCart($tokenHash, $productId, $target);
    }

    public function addToCart($product_id, $quantity = 1)
    {

        $user_id = $this->ensureUserIsLoggedIn();

        try {
            if (!$this->pdo->inTransaction()) {
                require_once __DIR__ . '/../../Services/OrderLifecycleService.php';
                (new OrderLifecycleService($this->pdo))->expireStaleReservations([(int) $product_id]);
            }
            $product = $this->cartModel->findProductById($product_id);

            if (!$product)
                throw new \Exception("Sản phẩm không tồn tại.");
            if ((int) ($product['user_id'] ?? 0) === (int) $user_id)
                throw new \Exception("Bạn không thể thêm sản phẩm của chính mình vào giỏ hàng.");
            if ($product['status'] != 'active')
                throw new \Exception("Sản phẩm không còn được bán.");

            $cart_id = $this->cartModel->getOrCreateCartId($user_id);
            $existing_item = $this->cartModel->findCartItem($cart_id, $product_id);

            // Calculate available quantity considering existing cart items
            $existing_quantity = $existing_item ? $existing_item['quantity'] : 0;
            $available_quantity = $product['stock_quantity'] - $existing_quantity;

            // Validate requested quantity against available stock
            if ($available_quantity < $quantity) {
                $message = "Không đủ hàng trong kho. ";
                if ($existing_quantity > 0) {
                    $message .= "Bạn đã có {$existing_quantity} sản phẩm trong giỏ. ";
                }
                $message .= "Tồn kho còn lại: {$product['stock_quantity']}. ";
                if ($available_quantity > 0) {
                    $message .= "Bạn chỉ có thể thêm tối đa {$available_quantity} sản phẩm nữa.";
                } else {
                    $message .= "Bạn không thể thêm sản phẩm này nữa.";
                }
                throw new StockException($message);
            }

            if ($existing_item) {
                $new_quantity = $existing_item['quantity'] + $quantity;
                $result = $this->cartModel->updateExistingCartItemQuantity($existing_item['id'], $new_quantity);
            } else {
                $result = $this->cartModel->addNewCartItem($cart_id, $product_id, $quantity, $product['price'], $product['condition_status']);
            }

            // Log user action after successful add
            if (function_exists('log_user_action') && $result) {
                try {
                    log_user_action($this->pdo, $user_id, 'add_to_cart', "Thêm sản phẩm vào giỏ hàng: " . ($product['title'] ?? 'ID ' . $product_id), array(
                        'product_id' => $product_id,
                        'quantity' => $quantity,
                        'product_title' => $product['title'] ?? null,
                        'price' => $product['price'] ?? null
                    ));
                } catch (Exception $e) {
                    error_log('Log add_to_cart error: ' . $e->getMessage());
                }
            }


            return $result;
        } catch (\Exception $e) {

            throw $e;
        }
    }

    public function getCartItems()
    {
        $user_id = $this->ensureUserIsLoggedIn();
        return $this->cartModel->getItemsByUserId($user_id);
    }

    public function getSelectedCartItems(array $product_ids)
    {
        $user_id = $this->ensureUserIsLoggedIn();
        return $this->cartModel->getItemsByUserIdAndProductIds($user_id, $product_ids);
    }

    public function getCartTotal()
    {
        $items = $this->getCurrentUserId() !== null ? $this->getCartItems() : $this->getGuestCartItems();
        return array_reduce($items, fn($total, $item) => $total + (float) ($item['subtotal'] ?? ((int) $item['quantity'] * (float) ($item['current_price'] ?? $item['added_price'] ?? 0))), 0);
    }

    public function getCartItemCount()
    {
        $items = $this->getCurrentUserId() !== null ? $this->getCartItems() : $this->getGuestCartItems();
        return array_reduce($items, fn($count, $item) => $count + (int) $item['quantity'], 0);
    }

    public function getDiscountedTotal()
    {
        $cartTotal = $this->getCartTotal();
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }
        $appliedCoupon = $_SESSION['applied_coupon'] ?? null;

        if (!$appliedCoupon) {
            return $cartTotal;
        }

        $discountAmount = 0;
        if ($appliedCoupon['discount_type'] === 'percent') {
            $discountAmount = ($cartTotal * $appliedCoupon['discount_value']) / 100;
        } else {
            $discountAmount = $appliedCoupon['discount_value'];
        }

        // Ensure max_discount_amount is respected (if it exists in session)
        if (isset($appliedCoupon['max_discount_amount'])) {
            $maxDiscount = (float) $appliedCoupon['max_discount_amount'];
            if ($maxDiscount > 0) {
                $discountAmount = min($discountAmount, $maxDiscount);
            }
        }

        return max(0, $cartTotal - $discountAmount);
    }

    public function updateCartItemQuantity($product_id, $quantity)
    {
        $user_id = $this->ensureUserIsLoggedIn();
        if ($quantity <= 0) {
            return $this->removeCartItem($product_id);
        }
        $product = $this->cartModel->findProductById($product_id);
        if (!$product) {
            throw new \Exception("Sản phẩm không tồn tại.");
        }
        if ((int) ($product['user_id'] ?? 0) === (int) $user_id) {
            throw new \Exception("Bạn không thể mua sản phẩm của chính mình.");
        }
        if ($product['status'] !== 'active') {
            throw new \Exception("Sản phẩm hiện không còn được bán.");
        }

        if ($product['stock_quantity'] < $quantity) {
            $message = "Số lượng cập nhật vượt quá số lượng tồn kho. ";
            $message .= "Tồn kho hiện có: {$product['stock_quantity']}. ";
            $message .= "Bạn chỉ có thể cập nhật tối đa {$product['stock_quantity']} sản phẩm.";
            throw new StockException($message);
        }

        return $this->cartModel->updateItemQuantity($user_id, $product_id, $quantity);
    }

    public function removeCartItem($product_id)
    {
        $user_id = $this->ensureUserIsLoggedIn();
        // Log before removing
        if (function_exists('log_user_action')) {
            try {
                $product = $this->cartModel->findProductById($product_id);
                log_user_action($this->pdo, $user_id, 'remove_from_cart', "Xóa sản phẩm khỏi giỏ hàng: " . ($product['title'] ?? 'ID ' . $product_id), array(
                    'product_id' => $product_id,
                    'product_title' => $product['title'] ?? null
                ));
            } catch (Exception $e) {
                error_log('Log remove_from_cart error: ' . $e->getMessage());
            }
        }
        return $this->cartModel->removeItem($user_id, $product_id);
    }

    public function clearCart()
    {
        $user_id = $this->ensureUserIsLoggedIn();
        return $this->cartModel->clearCart($user_id);
    }

    public function validateCoupon($code, string $shippingPhone = '')
    {
        $user_id = $this->getCurrentUserId();
        unset($_SESSION['applied_coupon']);
        $code = strtoupper(trim($code));

        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("SELECT * FROM coupons WHERE code = ? AND status = 1 AND (start_date IS NULL OR start_date <= ?) AND (end_date IS NULL OR end_date >= ?) AND (usage_limit = 0 OR used_count < usage_limit)");
        $stmt->execute([$code, $now, $now]);
        $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$coupon) {
            throw new \Exception("Mã giảm giá không hợp lệ hoặc đã hết lượt sử dụng.");
        }

        // --- UPDATE: Kiểm tra xem user đang checkout items nào (Selected hay All) ---
        $cartTotal = 0;
        if (isset($_SESSION['checkout_selected_ids']) && !empty($_SESSION['checkout_selected_ids'])) {
            // Trường hợp Selective Checkout
            $selected_ids = array_map('intval', explode(',', $_SESSION['checkout_selected_ids']));
            $selectedItems = $user_id !== null ? $this->cartModel->getItemsByUserIdAndProductIds($user_id, $selected_ids) : $this->getSelectedGuestCartItems($selected_ids);

            // Tính tổng tiền thủ công dựa trên giá live (ưu tiên current_price)
            $cartTotal = array_reduce($selectedItems, function ($sum, $item) {
                $unitPrice = (float) ($item['current_price'] ?? $item['added_price'] ?? 0);
                return $sum + ($item['quantity'] * $unitPrice);
            }, 0);
        } else {
            // Trường hợp Checkout All (Mặc định)
            $allItems = $user_id !== null ? $this->getCartItems() : $this->getGuestCartItems();
            $cartTotal = array_reduce($allItems, function ($sum, $item) {
                $unitPrice = (float) ($item['current_price'] ?? $item['added_price'] ?? 0);
                return $sum + ($item['quantity'] * $unitPrice);
            }, 0);
        }

        if ($user_id === null) {
            require_once __DIR__ . '/../../Services/GuestOrderLookupService.php';
            $phone = GuestOrderLookupService::normalizeVietnamesePhone($shippingPhone);
            if ($phone === null) throw new \Exception('Vui lòng nhập số điện thoại nhận hàng hợp lệ trước khi áp dụng mã.');
            $used = $this->pdo->prepare("SELECT recipient_phone_normalized, recipient_phone, shipping_phone FROM orders WHERE coupon_id = ? AND status NOT IN ('cancelled','failed','expired')");
            $used->execute([(int) $coupon['id']]);
            foreach ($used->fetchAll(PDO::FETCH_ASSOC) as $order) {
                $priorPhone = GuestOrderLookupService::normalizeVietnamesePhone((string) ($order['recipient_phone_normalized'] ?: ($order['recipient_phone'] ?: $order['shipping_phone'])));
                if ($priorPhone === $phone) throw new \Exception('Số điện thoại này đã sử dụng mã giảm giá.');
            }
        }

        if ($cartTotal < $coupon['min_order_value']) {
            throw new \Exception("Đơn hàng phải tối thiểu " . number_format($coupon['min_order_value']) . " đ để áp dụng mã này.");
        }

        // Store in session
        $_SESSION['applied_coupon'] = [
            'code' => $coupon['code'],
            'discount_type' => $coupon['discount_type'],
            'discount_value' => $coupon['discount_value'],
            'max_discount_amount' => $coupon['max_discount_amount'],
            'min_order_value' => $coupon['min_order_value'] // Store this to re-check in View if needed
        ];

        return $coupon;
    }

    public function removeCoupon()
    {
        if (session_status() == PHP_SESSION_NONE)
            session_start();
        unset($_SESSION['applied_coupon']);
        return true;
    }
    public static function handleHttpRequest(PDO $pdo): void
    {
        require_once __DIR__ . '/../../Models/cart/CartModel.php';
        require_once __DIR__ . '/../auth_helper.php';
        header('Content-Type: application/json; charset=utf-8');

        $cartController = new CartController($pdo);
        $action = $_POST['action'] ?? $_GET['action'] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || in_array($action, ['add', 'update', 'remove', 'clear', 'apply_coupon', 'remove_coupon'], true)) {
            requirePostAndCsrf(true);
        }
        $response = ['success' => false, 'message' => 'Hành động không hợp lệ.'];

        try {
            switch ($action) {
                case 'add':
                    $product_id = (int) ($_POST['product_id'] ?? 0);
                    $quantity = (int) ($_POST['quantity'] ?? 1);

                    if ($product_id > 0 && $quantity > 0) {
                        if ($cartController->getCurrentUserId() !== null) $cartController->addToCart($product_id, $quantity);
                        else $cartController->addToGuestCart($product_id, $quantity);
                        $checkout = isset($_POST['checkout']) && $_POST['checkout'] == '1';
                        $items = $cartController->getCurrentUserId() !== null ? $cartController->getCartItems() : $cartController->getGuestCartItems();
                        $response = [
                            'success' => true,
                            'message' => 'Sản phẩm đã được thêm vào giỏ hàng.',
                            'cart_count' => array_reduce($items, static fn($n, $item) => $n + (int)$item['quantity'], 0),
                            'checkout' => $checkout
                        ];
                    } else {
                        throw new \Exception('Thông tin sản phẩm không hợp lệ.');
                    }
                    break;

                case 'update':
                    $product_id = (int) ($_POST['product_id'] ?? 0);
                    $quantity = (int) ($_POST['quantity'] ?? 0);
                    if ($product_id > 0) {
                        if ($cartController->getCurrentUserId() !== null) $cartController->updateCartItemQuantity($product_id, $quantity);
                        elseif ($quantity <= 0) $cartController->removeGuestCartItem($product_id);
                        else $cartController->updateGuestCartItemQuantity($product_id, $quantity);
                        $items = $cartController->getCurrentUserId() !== null ? $cartController->getCartItems() : $cartController->getGuestCartItems();
                        $response = [
                            'success' => true,
                            'message' => 'Giỏ hàng đã được cập nhật.',
                            'cart_count' => array_reduce($items, static fn($n, $item) => $n + (int)$item['quantity'], 0),
                            'total' => array_reduce($items, static fn($n, $item) => $n + (float)$item['subtotal'], 0)
                        ];
                    } else {
                        throw new \Exception('ID sản phẩm không hợp lệ.');
                    }
                    break;

                case 'remove':
                    $product_id = (int) ($_POST['product_id'] ?? 0);
                    if ($product_id > 0) {
                        if ($cartController->getCurrentUserId() !== null) $cartController->removeCartItem($product_id);
                        else $cartController->removeGuestCartItem($product_id);
                        $items = $cartController->getCurrentUserId() !== null ? $cartController->getCartItems() : $cartController->getGuestCartItems();
                        $response = [
                            'success' => true,
                            'message' => 'Sản phẩm đã được xóa khỏi giỏ hàng.',
                            'cart_count' => array_reduce($items, static fn($n, $item) => $n + (int)$item['quantity'], 0),
                            'total' => array_reduce($items, static fn($n, $item) => $n + (float)$item['subtotal'], 0)
                        ];
                    } else {
                        throw new \Exception('ID sản phẩm không hợp lệ.');
                    }
                    break;

                case 'clear':
                    if ($cartController->getCurrentUserId() !== null) $cartController->clearCart();
                    else $cartController->clearGuestCart();
                    $response = ['success' => true, 'message' => 'Giỏ hàng đã được xóa sạch.'];
                    break;

                case 'count':
                    $items = $cartController->getCurrentUserId() !== null ? $cartController->getCartItems() : $cartController->getGuestCartItems();
                    $response = [
                        'success' => true,
                        'count' => array_reduce($items, static fn($n, $item) => $n + (int)$item['quantity'], 0)
                    ];
                    break;

                case 'get':
                    $items = $cartController->getCurrentUserId() !== null ? $cartController->getCartItems() : $cartController->getGuestCartItems();
                    $items = array_map(static fn($item) => [
                        'product_id' => (int) $item['product_id'],
                        'product_title' => (string) $item['product_title'],
                        'quantity' => (int) $item['quantity'],
                        'stock_quantity' => (int) $item['stock_quantity'],
                        'image_path' => $item['image_path'],
                        'subtotal' => (float) $item['subtotal']
                    ], $items);
                    $response = [
                        'success' => true,
                        'items' => $items,
                        'total' => array_reduce($items, static fn($sum, $item) => $sum + (float) $item['subtotal'], 0),
                        'cart_count' => array_reduce($items, static fn($count, $item) => $count + (int) $item['quantity'], 0)
                    ];
                    break;

                case 'apply_coupon':
                    $code = $_POST['code'] ?? '';
                    if (empty($code)) {
                        throw new \Exception("Vui lòng nhập mã giảm giá.");
                    }
                    $coupon = $cartController->validateCoupon($code, (string) ($_POST['shipping_phone'] ?? ''));
                    $response = [
                        'success' => true,
                        'message' => 'Áp dụng mã giảm giá thành công!',
                        'coupon' => $coupon,
                        'cart_total' => $cartController->getCartTotal(),
                        'final_total' => $cartController->getDiscountedTotal()
                    ];
                    break;

                case 'remove_coupon':
                    $cartController->removeCoupon();
                    $response = ['success' => true, 'message' => 'Đã gỡ mã giảm giá.'];
                    break;
            }
        } catch (StockException $e) {
            $response = [
                'success' => false,
                'message' => $e->getMessage(),
                'error_type' => 'stock_error'
            ];
            http_response_code(422);
        } catch (\Exception $e) {
            $response = ['success' => false, 'message' => $e->getMessage()];
            http_response_code(400);
        }

        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/**
 * Xử lý các yêu cầu AJAX trực tiếp
 */
if (!defined('APP_FRONT_CONTROLLER_DISPATCH') && basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    require_once(__DIR__ . '/../../../config/config.php');
    CartController::handleHttpRequest($pdo);
}
