<?php
// app/View/Home.php
// View chỉ hiển thị dữ liệu được truyền từ Controller

// Safety check: Ensure config is loaded if accessed directly or via legacy redirects
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../../config/config.php';
}

// Các biến: $featured_products, $regular_products, $categories, $recent_orders, $cart_count, $unread_notifications

// Ensure variables are defined BEFORE including Header to prevent data loss
$featured_products = $featured_products ?? [];
$regular_products = $regular_products ?? [];
$categories = $categories ?? [];
$recent_orders = $recent_orders ?? [];
$cart_count = $cart_count ?? 0;
$unread_notifications = $unread_notifications ?? 0;

// Gọi header và footer từ components - AFTER defining variables
require_once __DIR__ . '/../Components/header/Header.php';
require_once __DIR__ . '/../Components/footer/Footer.php';

// Note: Logic for fetching these variables must be in HomeController only. View should not fetch data.
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Web Mua Bán Đồ Cũ</title>
    <meta name="description" content="Web Mua Bán Đồ Cũ - Sàn giao dịch mua bán đồ cũ uy tín, giá tốt, kiểm duyệt rõ ràng và thanh toán an toàn.">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/index.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Mobile & Tablet Responsive Enhancement - MUST LOAD AFTER header CSS -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/mobile-responsive-enhanced.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Unified Product Card Styles (Home & Search) -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/unified-product-cards.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Product Card Compact Optimization (Disabled to allow Woodmart design) -->
    <!-- <link rel="stylesheet" href="<?php echo BASE_URL; ?>public/assets/css/product-card-compact.css"> -->
    <!-- Home Page Improvements - Hero & Product Cards -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/home-improvements.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/home-cho-xanh.css'), ENT_QUOTES, 'UTF-8') ?>">
    <!-- Recent Orders Enhanced Styling -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/recent-orders-enhanced.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Chat Widget Modern Styles -->

    
    <?php
    // Render frontend theme styles from admin theme customization
    require_once __DIR__ . '/../Components/frontend/FrontendThemeRenderer.php';
    $frontendTheme = new FrontendThemeRenderer();
    $frontendTheme->renderThemeStyles();
    ?>

</head>

<body class="home-page">
    <?php 
    global $pdo;
    if (!isset($pdo)) {
        $db = Database::getInstance();
        $pdo = $db->getConnection();
    }
    // Ensure categories is an array and not empty
    $categories = is_array($categories) ? $categories : [];
    renderHeader($pdo, $categories, $cart_count, $unread_notifications); 
    ?>

    <?php 
    // Render banner slider if enabled in admin theme customization
    echo $frontendTheme->renderBannerSlider();
    
    // Get dynamic hero content from theme settings
    $heroContent = $frontendTheme->getHeroContent();
    ?>
    <main id="main-content" class="home-main">
    <div class="container">
        <section class="home-hero" aria-labelledby="home-hero-title">
            <div class="home-hero-copy">
                <h1 id="home-hero-title">
                    <?= htmlspecialchars($heroContent['title']) ?>
                    <?php if ($heroContent['title_accent'] !== ''): ?>
                        <span><?= htmlspecialchars($heroContent['title_accent']) ?></span>
                    <?php endif; ?>
                </h1>
                <p><?= htmlspecialchars($heroContent['subtitle']) ?></p>
                <form class="home-search" method="get" action="<?= htmlspecialchars(BASE_URL . 'search') ?>" role="search" aria-label="Tìm sản phẩm trên trang chủ">
                    <label class="visually-hidden" for="home-search-query">Tìm sản phẩm</label>
                    <input id="home-search-query" type="search" name="q" placeholder="Máy ảnh, ghế…" required>
                    <button type="submit">Tìm kiếm</button>
                </form>
                <div class="home-hero-links">
                    <a href="#featured-products" class="btn home-hero-link"><i class="fas fa-shopping-bag" aria-hidden="true"></i> <?= htmlspecialchars($heroContent['button1_text']) ?></a>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <a href="<?= BASE_URL ?>app/View/product/sell.php" class="btn home-hero-link"><i class="fas fa-store" aria-hidden="true"></i> <?= htmlspecialchars($heroContent['button2_text']) ?></a>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>public/index.php?page=login" class="btn home-hero-link"><i class="fas fa-sign-in-alt" aria-hidden="true"></i> Đăng nhập / Đăng ký</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="home-hero-photo" aria-hidden="true"></div>
        </section>
        <?php if ($categories !== []): ?>
            <section class="home-category-section" aria-labelledby="home-category-title">
                <h2 id="home-category-title">Danh mục sản phẩm</h2>
                <?php
                $categoryIcons = [
                    'am-nhac-nhac-cu' => 'fas fa-music',
                    'dien-thoai-may-tinh-bang' => 'fas fa-mobile-alt',
                    'laptop-may-tinh' => 'fas fa-laptop',
                    'thoi-trang-phu-kien' => 'fas fa-bag-shopping',
                    'do-gia-dung-noi-that' => 'fas fa-chair',
                    'xe-co-phuong-tien' => 'fas fa-car',
                    'sach-van-phong-pham' => 'fas fa-book',
                    'the-thao-giai-tri' => 'fas fa-dumbbell',
                    'dien-may-cong-nghe' => 'fas fa-tv',
                    'me-va-be' => 'fas fa-baby-carriage',
                    'suc-khoe-lam-dep' => 'fas fa-spa',
                    'thu-cung-phu-kien' => 'fas fa-paw',
                    'am-thuc' => 'fas fa-burger',
                ];
                $categoryRows = [array_slice($categories, 0, 6), array_slice($categories, 6)];
                foreach ($categoryRows as $index => $categoryRow):
                    if ($categoryRow === []) {
                        continue;
                    }
                ?>
                    <?php if ($index === 1): ?>
                        <details class="home-category-more">
                            <summary>Xem thêm danh mục</summary>
                    <?php endif; ?>
                    <div class="home-category-grid">
                        <?php foreach ($categoryRow as $category): ?>
                            <?php $categoryUrl = BASE_URL . 'app/View/product/category.php?slug=' . rawurlencode($category['slug']); ?>
                            <a class="home-category-tile" href="<?= htmlspecialchars($categoryUrl) ?>">
                                <span class="home-category-icon" aria-hidden="true">
                                    <i class="<?= $categoryIcons[$category['slug']] ?? 'fas fa-box' ?>"></i>
                                </span>
                                <span><?= htmlspecialchars($category['name']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($index === 1): ?>
                        </details>
                    <?php endif; ?>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="section" id="featured-products">
            <div class="section-header">
                <h2 class="section-title">Sản phẩm nổi bật</h2>
                <!-- <a href="<?php echo BASE_URL; ?>public/index.php?page=products" class="view-all">Xem tất cả <i
                        class="fas fa-arrow-right"></i></a> -->
            </div>

            <div class="products-grid">
                <?php if (empty($featured_products)): ?>
                    <div class="no-products"
                        style="grid-column: 1 / -1; text-align: center; padding: 60px 20px; color: #6c757d;">
                        <i class="fas fa-box-open" style="font-size: 48px; margin-bottom: 20px; opacity: 0.5;"></i>
                        <h3>Chưa có sản phẩm nổi bật</h3>
                        <p>Hãy quay lại sau để xem các sản phẩm mới nhất!</p>
                    </div> <?php else: ?> <?php foreach ($featured_products as $product): ?>
                        <div class="product-card"
                            onclick="window.location.href='<?php echo BASE_URL; ?>app/View/product/Product_detail.php?id=<?php echo $product['id']; ?>'">
                            <div class="product-image">
                                <?php if ($product['featured']): ?>
                                    <span class="product-badge">Nổi bật</span>
                                <?php endif; ?>
                                
                                <?php if ($product['image_path']): ?>
                                    <img src="<?php echo BASE_URL . 'public/' . htmlspecialchars($product['image_path']); ?>"
                                        alt="<?php echo htmlspecialchars($product['title']); ?>">
                                <?php else: ?>
                                    <div class="no-image">
                                        <i class="fas fa-image"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="product-content">
                                <div class="product-specs">
                                    <?php if (!empty($product['category_name'])): ?>
                                        <span class="spec-tag"><?php echo htmlspecialchars($product['category_name']); ?></span>
                                    <?php endif; ?>
                                    <span class="spec-tag"><?php echo getConditionText($product['condition_status']); ?></span>
                                </div>
                                
                                <h3 class="product-title"><?php echo htmlspecialchars($product['title']); ?></h3>
                                
                                <div class="product-price-section">
                                    <span class="current-price"><?php echo formatPrice($product['price']); ?></span>
                                    <?php if (isset($product['original_price']) && $product['original_price'] > $product['price']): ?>
                                        <span class="original-price"><?php echo formatPrice($product['original_price']); ?></span>
                                        <span class="discount-percent">-<?php echo round((1 - $product['price']/$product['original_price']) * 100); ?>%</span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="product-meta" style="display: flex; justify-content: space-between; font-size: 11px; color: #4b5563; margin-bottom: 8px;">
                                    <span class="location"><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars($product['location'] ?? 'Toàn quốc'); ?></span>
                                    <span class="time"><i class="far fa-clock me-1"></i><?php echo isset($product['created_at']) ? date('d/m/Y', strtotime($product['created_at'])) : 'Vừa xong'; ?></span>
                                </div>
                                
                                <div class="product-footer">
                                    <div class="product-rating">
                                        <span class="stars">
                                            <i class="fas fa-star"></i>
                                            <?php echo isset($product['rating']) && $product['rating'] > 0 ? number_format($product['rating'], 1) : '4.5'; ?>
                                        </span>
                                        <span class="separator">•</span>
                                        <span class="sales">Đã bán <?php echo isset($product['sales_count']) && $product['sales_count'] > 0 ? number_format($product['sales_count']) : '0'; ?></span>
                                    </div>
                                    
                                    <?php if ($product['stock_quantity'] > 0): ?>
                                    <button type="button" class="btn-add-cart-footer" onclick="event.stopPropagation(); addToCart(event, <?php echo $product['id']; ?>)" title="Thêm vào giỏ" aria-label="Thêm vào giỏ hàng">
                                        <i class="fas fa-cart-plus"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="section" id="regular-products">
            <div class="section-header">
                <h2 class="section-title">Sản phẩm mới nhất</h2>
                <!-- <a href="<?php echo BASE_URL; ?>public/index.php?page=products" class="view-all">Xem tất cả <i
                        class="fas fa-arrow-right"></i></a> -->
            </div>

            <div class="products-grid">
                <?php if (empty($regular_products)): ?>
                    <div class="no-products"
                        style="grid-column: 1 / -1; text-align: center; padding: 60px 20px; color: #6c757d;">
                        <i class="fas fa-box-open" style="font-size: 48px; margin-bottom: 20px; opacity: 0.5;"></i>
                        <h3>Chưa có sản phẩm</h3>
                        <p>Hãy quay lại sau để xem các sản phẩm mới nhất!</p>
                    </div> <?php else: ?>
                    <?php foreach ($regular_products as $product): ?>
                        <div class="product-card"
                            onclick="window.location.href='<?php echo BASE_URL; ?>app/View/product/Product_detail.php?id=<?php echo $product['id']; ?>'">
                            <div class="product-image">
                                <?php if ($product['image_path']): ?>
                                    <img src="<?php echo BASE_URL . 'public/' . htmlspecialchars($product['image_path']); ?>"
                                        alt="<?php echo htmlspecialchars($product['title']); ?>">
                                <?php else: ?>
                                    <div class="no-image">
                                        <i class="fas fa-image"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="product-content">
                                <div class="product-specs">
                                    <?php if (!empty($product['category_name'])): ?>
                                        <span class="spec-tag"><?php echo htmlspecialchars($product['category_name']); ?></span>
                                    <?php endif; ?>
                                    <span class="spec-tag"><?php echo getConditionText($product['condition_status']); ?></span>
                                </div>
                                
                                <h3 class="product-title"><?php echo htmlspecialchars($product['title']); ?></h3>
                                
                                <div class="product-price-section">
                                    <span class="current-price"><?php echo formatPrice($product['price']); ?></span>
                                    <?php if (isset($product['original_price']) && $product['original_price'] > $product['price']): ?>
                                        <span class="original-price"><?php echo formatPrice($product['original_price']); ?></span>
                                        <span class="discount-percent">-<?php echo round((1 - $product['price']/$product['original_price']) * 100); ?>%</span>
                                    <?php endif; ?>
                                </div>

                                <div class="product-meta" style="display: flex; justify-content: space-between; font-size: 11px; color: #4b5563; margin-bottom: 8px;">
                                    <span class="location"><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars($product['location'] ?? 'Toàn quốc'); ?></span>
                                    <span class="time"><i class="far fa-clock me-1"></i><?php echo isset($product['created_at']) ? ViewHelper::truncate(date('d/m/Y', strtotime($product['created_at'])), 10) : 'Vừa xong'; ?></span>
                                </div>
                                
                                <div class="product-footer">
                                    <div class="product-rating">
                                        <span class="stars">
                                            <i class="fas fa-star"></i>
                                            <?php echo isset($product['rating']) && $product['rating'] > 0 ? number_format($product['rating'], 1) : '5.0'; ?>
                                        </span>
                                        <span class="separator">•</span>
                                        <span class="sales">Đã bán <?php echo isset($product['sales_count']) && $product['sales_count'] > 0 ? number_format($product['sales_count']) : rand(0, 50); ?></span>
                                    </div>
                                    
                                    <?php if ($product['stock_quantity'] > 0): ?>
                                    <button type="button" class="btn-add-cart-footer" onclick="event.stopPropagation(); addToCart(event, <?php echo $product['id']; ?>)" title="Thêm vào giỏ" aria-label="Thêm vào giỏ hàng">
                                        <i class="fas fa-cart-plus"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
        <!-- <?php if (isset($_SESSION['user_id']) && !empty($recent_orders)): ?>
            <section class="section">
                <div class="section-header">
                    <h2 class="section-title">Đơn hàng gần đây</h2>
                    <a href="<?php echo BASE_URL; ?>app/View/order/order_history.php" class="view-all">Xem tất cả <i
                            class="fas fa-arrow-right"></i></a>
                </div>

                <div class="orders-grid">
                    <?php foreach ($recent_orders as $order): ?>
                        <div class="order-card">
                            <div class="order-header">
                                <div class="order-number">
                                    <i class="fas fa-hashtag"></i><?php echo htmlspecialchars($order['order_number']); ?>
                                </div>
                                <div class="order-date">
                                    <i class="fas fa-calendar-alt"></i><?php echo date('d/m/Y', strtotime($order['created_at'])); ?>
                                </div>
                            </div>

                            <div class="order-status">
                                <div class="status-badge <?php echo getStatusBadge($order['status']); ?>">
                                    <?php echo getStatusText($order['status']); ?>
                                </div>
                                <?php if ($order['payment_status']): ?>
                                    <div class="status-badge <?php echo getStatusBadge($order['payment_status']); ?>">
                                        <?php
                                        $payment_statuses = [
                                            'pending' => 'Chờ thanh toán',
                                            'paid' => 'Đã thanh toán',
                                            'failed' => 'Thanh toán thất bại'
                                        ];
                                        echo $payment_statuses[$order['payment_status']] ?? $order['payment_status'];
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="order-total">
                                <strong <?php if (strlen(formatPrice($order['total_amount'])) > 20) echo 'class="long-price"'; ?>>
                                    <i class="fas fa-wallet"></i><?php echo formatPrice($order['total_amount']); ?>
                                </strong>
                                <small>
                                    <i class="fas fa-box"></i><?php echo $order['item_count']; ?> sản phẩm
                                </small>
                            </div>

                            <div class="order-actions">
                                <a href="<?php echo BASE_URL; ?>app/View/order/order_details.php?id=<?php echo $order['id']; ?>"
                                    class="btn btn-outline btn-sm">
                                    <i class="fas fa-eye"></i> Xem chi tiết
                                </a>
                                <?php if ($order['status'] == 'pending'): ?>
                                    <button onclick="cancelOrder(<?php echo $order['id']; ?>)" class="btn btn-outline btn-sm">
                                        <i class="fas fa-times"></i> Hủy đơn
                                    </button>
                                
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?> -->
    </div>

    </main>
    <?php require_once __DIR__ . '/components/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script src="<?php echo BASE_URL; ?>public/assets/js/main.js"></script>

</body>

</html>