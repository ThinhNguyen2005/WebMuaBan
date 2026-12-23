<?php
/**
 * View hiển thị giỏ hàng - Amazon Style
 */
require_once '../../../config/config.php';
include_once __DIR__ . '/../../Components/header/GreenHeader.php';
include_once __DIR__ . '/../../Components/footer/Footer.php';

if (!isset($pdo)) {
    die("Lỗi kết nối cơ sở dữ liệu.");
}

$cartController = new CartController($pdo);
$user_id = $cartController->getCurrentUserId();
$is_guest = !$user_id;

$cartItems = [];
$cartTotal = 0;
$cartItemCount = 0;

try {
    $cartItems = $is_guest ? $cartController->getGuestCartItems() : $cartController->getCartItems();
    $cartTotal = array_reduce($cartItems, static fn($total, $item) => $total + ((int) $item['quantity'] * (float) ($item['current_price'] ?? $item['added_price'] ?? 0)), 0);
    $cartItemCount = array_reduce($cartItems, static fn($count, $item) => $count + (int) $item['quantity'], 0);
} catch (Exception $e) {
    error_log("Cart error: " . $e->getMessage());
    $cartItems = [];
}

// Lấy sản phẩm gợi ý (Real products)
require_once __DIR__ . '/../../Models/product/ProductModel.php';
$productModel = new ProductModel();
$suggestions = $productModel->getProducts(4); // Lấy 4 sản phẩm mới nhất/nổi bật

// Xử lý mã giảm giá từ session
// Không áp dụng mã giảm giá ở trang giỏ hàng (chỉ áp dụng ở checkout)
$finalTotal = $cartTotal;
$discountAmount = 0;
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="<?php echo htmlspecialchars(assetUrl('assets/images/favicon.svg'), ENT_QUOTES, 'UTF-8'); ?>">
    <title>Giỏ hàng - WebMuaBan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/cart.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/green-shop.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/mobile-cart-checkout.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/legacy-customer-green.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/storefront-type.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/cart-editorial.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">

    <style>
        /* Hiệu ứng Zoom ảnh */
        .product-img-container {
            overflow: hidden;
            border-radius: 8px;
            display: block;
        }

        .product-img-container img {
            transition: transform 0.3s ease;
            transform-origin: center center;
        }

        .product-img-container:hover img {
            transform: scale(1.15);
            cursor: pointer;
        }

        /* Sidebar styling */
        .order-summary-container .fs-4 {
            font-size: 1.5rem !important;
        }
    </style>
</head>

<body class="green-shop">
    <a class="visually-hidden-focusable position-fixed top-0 start-0 m-2 px-3 py-2 bg-dark text-white text-decoration-none rounded" style="z-index:2000;" href="#main-content">Bỏ qua điều hướng</a>
    <?php renderGreenHeader(); ?>

    <main id="main-content" class="container-fluid py-4 shopping-cart-container" style="max-width: 1500px;">

        <?php if (empty($cartItems)): ?>
            <div class="cart-container bg-white p-5 rounded text-center shadow-sm">
                <h1 class="mb-3">Giỏ hàng của bạn đang trống</h1>
                <p><a href="<?php echo BASE_URL; ?>products" class="amazon-link">Tiếp tục mua sắm</a></p>
            </div>
        <?php else: ?>

            <div class="row">
                <div class="col-lg-9 col-md-12 mb-4 cart-items-section">
                    <div class="bg-white p-4 rounded shadow-sm">
                        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                            <h1 class="h3 fw-normal mb-0">Giỏ hàng</h1>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="select-all-checkbox" checked>
                                <label class="form-check-label user-select-none" for="select-all-checkbox">
                                    Chọn tất cả
                                </label>
                            </div>
                        </div>

                        <?php foreach ($cartItems as $item): ?>
                            <div class="cart-item py-3 border-bottom" data-product-id="<?= $item['product_id'] ?>">
                                <div class="row">
                                    <div
                                        class="col-md-2 col-3 text-center d-flex align-items-center justify-content-center gap-3">
                                        <div class="form-check m-0">
                                            <input class="form-check-input item-checkbox" type="checkbox"
                                                aria-label="Chọn <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>"
                                                value="<?= $item['product_id'] ?>"
                                                data-price="<?= $item['added_price'] * $item['quantity'] ?>"
                                                data-unit-price="<?= $item['added_price'] ?>"
                                                checked>
                                        </div>
                                        <?php if (!empty($item['image_path'])): ?>
                                            <a href="<?= BASE_URL ?>product?id=<?= (int) $item['product_id'] ?>" class="product-img-container">
                                                <img src="<?php echo BASE_URL; ?>public/<?= htmlspecialchars($item['image_path']) ?>"
                                                    class="img-fluid" alt="<?= htmlspecialchars($item['product_title']) ?>"
                                                    style="max-height: 150px; object-fit: contain;">
                                            </a>
                                        <?php else: ?>
                                            <div class="bg-light d-flex align-items-center justify-content-center rounded"
                                                style="height: 100px;">
                                                <i class="fas fa-image text-muted" aria-hidden="true"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="col-md-8 col-9">
                                        <div class="d-flex justify-content-between">
                                            <div>
                                                <h2 class="fs-5 mb-1">
                                                    <a href="<?= BASE_URL ?>product?id=<?= (int) $item['product_id'] ?>" class="amazon-link-dark text-decoration-none fw-bold">
                                                        <?= htmlspecialchars($item['product_title']) ?>
                                                    </a>
                                                </h2>


                                                <?php if ($item['stock_quantity'] > 0): ?>
                                                    <?php if ($item['stock_quantity'] <= 5): ?>
                                                        <div class="text-danger small mb-1">
                                                            Chỉ còn <?= $item['stock_quantity'] ?> sản phẩm - Đặt hàng ngay.
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="small mb-1" style="color:#245b3a">
                                                            Còn hàng (Kho: <?= $item['stock_quantity'] ?>)
                                                        </div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <div class="text-danger small mb-1 fw-bold">Tạm thời hết hàng</div>
                                                <?php endif; ?>
                                                <div class="d-flex align-items-center flex-wrap gap-2 mt-2">
                                                    <div
                                                        class="amazon-qty-select d-flex align-items-center bg-light border rounded px-2 py-1 shadow-sm">
                                                        <span class="small me-2">SL:</span>
                                                        <button type="button" class="quantity-control quantity-decrease px-1" aria-label="Giảm số lượng <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>">-</button>
                                                        <input type="text"
                                                            class="qty-input quantity-input border-0 bg-transparent text-center mx-1"
                                                            aria-label="Số lượng <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>"
                                                            style="width: 30px; outline: none;" value="<?= $item['quantity'] ?>"
                                                            readonly>
                                                        <button type="button" class="quantity-control quantity-increase px-1" aria-label="Tăng số lượng <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?>">+</button>
                                                    </div>

                                                    <div class="vr mx-2 text-secondary"></div>

                                                    <button
                                                        class="btn btn-link amazon-link p-0 text-decoration-none small btn-remove remove-item"
                                                        data-product-id="<?= $item['product_id'] ?>" title="Xóa <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?> khỏi giỏ hàng" aria-label="Xóa <?= htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8') ?> khỏi giỏ hàng">
                                                        <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                                    </button>

                                                    <div class="vr mx-2 text-secondary"></div>
                                                </div>
                                            </div>

                                            <div class="d-md-none fw-bold fs-5">
                                                <span class="text-secondary fs-6 fw-normal">Giá:</span>
                                                <?= number_format((float) $item['current_price'], 0, ',', '.') ?> ₫
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-2 d-none d-md-block text-end">
                                        <span class="fw-bold fs-5"><?= number_format((float) $item['current_price'], 0, ',', '.') ?> ₫</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-lg-3 col-md-12 cart-summary-section">

                    <div class="bg-white p-3 rounded shadow-sm mb-3 order-summary-container border">
                        <div class="mb-3 small" style="color:#245b3a">
                            <i class="fas fa-check-circle" aria-hidden="true"></i> <strong>Miễn phí vận chuyển</strong> cho mọi đơn hàng.
                        </div>

                        <div class="fs-5 mb-3 d-flex align-items-center gap-2 border-top pt-2">
                            <span>Tổng cộng:</span>
                            <span class="fw-bold text-danger fs-4"><?= number_format((float) $finalTotal, 0, ',', '.') ?> ₫</span>
                        </div>

                            <form action="<?php echo BASE_URL; ?>checkout" method="POST" id="cart-checkout-form">
                                <input type="hidden" name="selected_products" id="selected-products-input">
                                <button type="submit" class="btn btn-amazon-primary w-100 shadow-sm rounded-3 py-2 fw-bold"
                                    id="btn-checkout">
                                    Tiến hành thanh toán (<span id="selected-count"><?= $cartItemCount ?></span> món)
                                </button>
                            </form>
                    </div>


                    <div class="bg-white p-3 rounded shadow-sm border">
                        <h2 class="fw-bold mb-3" style="font-size: 16px;">Có thể bạn thích</h2>

                        <?php $noImageUrl = htmlspecialchars(assetUrl('assets/images/no-image.svg'), ENT_QUOTES, 'UTF-8'); ?>
                        <?php if (!empty($suggestions)): ?>
                            <?php foreach ($suggestions as $suggestion): ?>
                                <div class="d-flex gap-2 mb-3 border-bottom pb-3">
                                    <div class="product-img-container rounded bg-light d-flex align-items-center justify-content-center overflow-hidden"
                                        style="width: 60px; height: 60px; min-width: 60px;">
                                        <?php if (!empty($suggestion['image_path'])): ?>
                                            <img src="<?php echo BASE_URL; ?>public/<?= htmlspecialchars($suggestion['image_path']) ?>"
                                                alt="<?= htmlspecialchars($suggestion['title'], ENT_QUOTES, 'UTF-8') ?>"
                                                class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;"
                                                onerror="this.onerror=null;this.src='<?php echo $noImageUrl; ?>'">
                                        <?php else: ?>
                                            <i class="fas fa-image text-muted" aria-hidden="true"></i>
                                        <?php endif; ?>
                                    </div>

                                    <div class="flex-grow-1">
                                        <a href="<?php echo BASE_URL; ?>product?id=<?= $suggestion['id'] ?>"
                                            class="amazon-link-dark text-decoration-none small fw-bold d-block mb-1 text-truncate"
                                            style="line-height: 1.2; max-width: 160px;">
                                            <?= htmlspecialchars($suggestion['title']) ?>
                                        </a>
                                        <div class="d-flex justify-content-between align-items-center mt-1">
                                            <span
                                                class="text-danger fw-bold small"><?= number_format((float) $suggestion['price'], 0, ',', '.') ?> ₫</span>
                                            <button
                                                class="btn btn-primary text-white rounded-circle p-0 d-flex align-items-center justify-content-center shadow-sm"
                                                style="width: 36px; height: 36px; min-width: 36px; min-height: 36px; border-radius: 50% !important;"
                                                onclick="addToCart(<?= $suggestion['id'] ?>)" title="Thêm <?= htmlspecialchars($suggestion['title'], ENT_QUOTES, 'UTF-8') ?> vào giỏ hàng" aria-label="Thêm <?= htmlspecialchars($suggestion['title'], ENT_QUOTES, 'UTF-8') ?> vào giỏ hàng">
                                                <i class="fas fa-cart-plus" style="font-size: 14px;" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted small">Chưa có gợi ý phù hợp.</p>
                        <?php endif; ?>

                        <div class="text-end">
                            <a href="<?php echo BASE_URL; ?>products" class="amazon-link small">Xem thêm
                                gợi ý <i class="fas fa-angle-double-right" aria-hidden="true"></i></a>
                        </div>

                        <script>
                        function addToCart(productId) {
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                            fetch('<?php echo BASE_URL; ?>api/cart', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded',
                                    ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
                                },
                                body: `action=add&product_id=${encodeURIComponent(productId)}&quantity=1`
                            })
                                .then(res => res.json())
                                .then(data => {
                                    if (data.success) {
                                        location.reload();
                                    } else {
                                        alert(data.message);
                                    }
                                });
                        }

                        </script>

                        </div>
                    </div>
                </div>

                <!-- Mobile Bottom Sticky Bar -->
                <div class="mobile-sticky-footer d-md-none bg-white border-top shadow-lg p-3 fixed-bottom"
                    style="z-index: 1000; padding-bottom: calc(0.75rem + env(safe-area-inset-bottom));">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="cart-total-label small fw-bold">Tổng cộng:</span>
                        <span class="fw-bold text-danger fs-4 total-amount-mobile"><?= number_format((float) $finalTotal, 0, ',', '.') ?> ₫</span>
                    </div>
                    <div class="d-flex gap-2">
                                <button type="button" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm"
                                    style="background-color: #ffd814; border-color: #fcd200; color: #111;" id="btn-checkout-mobile"
                                    onclick="document.getElementById('cart-checkout-form').submit()">
                                    Tiến hành thanh toán (<span class="selected-count-mobile"><?= $cartItemCount ?></span>)
                                </button>
                    </div>
                </div>
                <!-- Spacer for mobile footer -->
                <div class="d-md-none" style="height: 120px;"></div>

        <?php endif; ?>
    </main>

    <?php include_once __DIR__ . '/../../Components/dialog/DeleteConfirmModal.php'; ?>

    <?php footer(); ?>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js" integrity="sha384-vtXRMe3mGCbOeY7l30aIg8H9p3GdeSe4IFlP6G8JMa7o7lXvnz3GFKzPxzJdPfGK" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
    <script src="<?php echo htmlspecialchars(assetUrl('assets/js/main.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="<?php echo htmlspecialchars(assetUrl('assets/js/cart.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
</body>

</html>
