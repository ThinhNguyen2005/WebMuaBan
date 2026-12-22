<?php
// Sử dụng bootstrap để tăng hiệu suất tải trang
require_once __DIR__ . '/../../../config/bootstrap.php';

// Include required components
require_once __DIR__ . '/../../Components/header/Header.php';
require_once __DIR__ . '/../../Components/header/GreenHeader.php';
require_once __DIR__ . '/../../Components/footer/Footer.php';

// Lấy ID sản phẩm từ URL
$product_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$product_id) {
    http_response_code(404);
    require APP_PATH . '/View/errors/not-found.php';
    exit;
}

// Sử dụng ProductModel để lấy dữ liệu (với cache)
$productModel = new ProductModel();
$product = $productModel->getProductById($product_id);

if (!$product) {
    http_response_code(404);
    require APP_PATH . '/View/errors/not-found.php';
    exit;
}

// Lấy hình ảnh sản phẩm
$product_images = $productModel->getProductImages($product_id);
$detailImagePath = ltrim((string) ($product_images[0]['image_path'] ?? ''), '/');
$detailCutoutPath = __DIR__ . '/../../../public/assets/images/green-home/products/canvas-bag-cutout.png';
$useDetailCutout = strtolower(basename($detailImagePath)) === 'canvas-bag.jpg' && is_file($detailCutoutPath);
$detailImageUrl = $useDetailCutout
    ? assetUrl('assets/images/green-home/products/canvas-bag-cutout.png')
    : BASE_URL . 'public/' . $detailImagePath;

// Lấy sản phẩm liên quan (cùng danh mục)
$related_products = $productModel->getRelatedProducts($product['category_id'], $product_id);

// Log user action: view product
if (function_exists('log_user_action')) {
    $userId = $_SESSION['user_id'] ?? null;
    log_user_action($pdo, $userId, 'view_product', "Xem chi tiết sản phẩm: " . htmlspecialchars($product['title']), [
        'product_id' => $product_id,
        'product_title' => $product['title'],
        'category_id' => $product['category_id'],
        'price' => $product['price'],
        'seller_id' => $product['user_id'] ?? null
    ]);
}

// Đếm số sản phẩm trong giỏ hàng
$cart_count = 0;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("
        SELECT SUM(ci.quantity) as total_quantity
        FROM carts c 
        JOIN cart_items ci ON c.id = ci.cart_id 
        WHERE c.user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $cart_count = $result['total_quantity'] ?? 0;
}

// Các helper functions đã được đưa vào app/helpers.php
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['title']); ?> - WebMuaBan</title>

    <!-- Meta SEO, OpenGraph & JSON-LD -->
    <?php
    $productTitleText = (string) ($product['title'] ?? 'Sản phẩm');
    $productDescText = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ($product['description'] ?? $productTitleText))));
    if (function_exists('mb_substr') && mb_strlen($productDescText, 'UTF-8') > 160) {
        $productDescText = mb_substr($productDescText, 0, 157, 'UTF-8') . '...';
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $basePrefix = rtrim(BASE_URL, '/');
    $canonicalUrl = $scheme . '://' . $host . ($basePrefix === '/' ? '' : $basePrefix) . '/product?id=' . (int) $product['id'];
    $firstImageRel = !empty($product_images[0]['image_path']) ? ltrim((string) $product_images[0]['image_path'], '/') : '';
    $ogImageUrl = $firstImageRel !== '' ? ($scheme . '://' . $host . ($basePrefix === '/' ? '' : $basePrefix) . '/public/' . $firstImageRel) : '';
    $isProductActive = (($product['status'] ?? '') === 'active') && ((int) ($product['stock_quantity'] ?? 1) > 0);
    $productJsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $productTitleText,
        'description' => $productDescText,
        'url' => $canonicalUrl,
        'offers' => [
            '@type' => 'Offer',
            'priceCurrency' => 'VND',
            'price' => (float) ($product['price'] ?? 0),
            'availability' => $isProductActive ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'url' => $canonicalUrl,
        ],
    ];
    if ($ogImageUrl !== '') {
        $productJsonLd['image'] = [$ogImageUrl];
    }
    ?>
    <meta name="description" content="<?php echo htmlspecialchars($productDescText, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if (($product['status'] ?? '') === 'active'): ?>
    <meta name="robots" content="index, follow">
    <?php else: ?>
    <meta name="robots" content="noindex, nofollow">
    <?php endif; ?>
    <link rel="canonical" href="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:type" content="product">
    <meta property="og:title" content="<?php echo htmlspecialchars($productTitleText, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($productDescText, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($ogImageUrl !== ''): ?>
    <meta property="og:image" content="<?php echo htmlspecialchars($ogImageUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endif; ?>
    <script type="application/ld+json"><?php echo json_encode($productJsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/footer.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/green-shop.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/product-detail-green.css'), ENT_QUOTES, 'UTF-8'); ?>">
</head>

<body class="green-shop green-shop-detail">
    <?php renderGreenHeader([], $cart_count); ?>

    <main id="main-content" class="product-detail-container">
        <nav aria-label="breadcrumb" class="green-product-breadcrumb">
            <a href="<?php echo BASE_URL; ?>">Trang chủ</a><span aria-hidden="true">/</span>
            <a href="<?php echo BASE_URL; ?>products?category=<?php echo (int) ($product['category_id'] ?? 0); ?>"><?php echo htmlspecialchars($product['category_name'] ?? 'Sản phẩm', ENT_QUOTES, 'UTF-8'); ?></a><span aria-hidden="true">/</span>
            <span aria-current="page"><?php echo htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8'); ?></span>
        </nav>
        <!-- Breadcrumb
        <nav class="breadcrumb-custom">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="../index.php">Trang chủ</a></li>
                <li class="breadcrumb-item"><a href="categories.php">Danh mục</a></li>
                <li class="breadcrumb-item"><a
                        href="products.php?category=<?php echo $product['category_id']; ?>"><?php echo htmlspecialchars($product['category_name']); ?></a>
                </li>
                <li class="breadcrumb-item active"><?php echo htmlspecialchars($product['title']); ?></li>
            </ol>
        </nav> -->

        <!-- Product Main Info -->
        <div class="product-main">
            <div class="row">
                <div class="col-md-6">
                    <div class="product-images">
                        <?php if (!empty($product_images)): ?>
                            <div class="main-image-wrapper" id="mainImageWrapper">
                                <img src="<?php echo htmlspecialchars($detailImageUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($useDetailCutout ? 'Túi tote canvas màu be, thân vải mềm và hai quai xanh đậm' : trim($product['title']), ENT_QUOTES, 'UTF-8'); ?>" class="main-image<?php echo $useDetailCutout ? ' main-image-cutout' : ''; ?>"
                                    id="mainImage">

                                <!-- Navigation Arrows -->
                                <?php if (count($product_images) > 1): ?>
                                    <div class="image-navigation">
                                        <button type="button" class="nav-arrow" onclick="previousImage()" title="Ảnh trước" aria-label="Ảnh trước">
                                            <i class="fas fa-chevron-left" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="nav-arrow" onclick="nextImage()" title="Ảnh tiếp theo" aria-label="Ảnh tiếp theo">
                                            <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                <?php endif; ?>

                                <!-- Image Counter -->
                                <?php if (count($product_images) > 1): ?>
                                    <div class="image-pagination">
                                        <span id="currentImageIndex">1</span> / <span
                                            id="totalImages"><?php echo count($product_images); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Thumbnails -->
                            <?php if (count($product_images) > 1): ?>
                                <div class="product-variations">
                                    <div class="variations-label"><?php echo count($product_images); ?> ảnh sản phẩm</div>
                                    <div class="image-thumbnails" id="imageThumbnails">
                                        <?php foreach ($product_images as $index => $image): ?>
                                            <img src="<?php echo BASE_URL . 'public/' . htmlspecialchars($image['image_path']); ?>"
                                                alt="<?php echo htmlspecialchars($product['title'] . ', ảnh ' . ($index + 1), ENT_QUOTES, 'UTF-8'); ?>"
                                                class="thumbnail <?php echo $index === 0 ? 'active' : ''; ?>"
                                                data-index="<?php echo $index; ?>"
                                                data-image-path="<?php echo htmlspecialchars($index === 0 && $useDetailCutout ? $detailImageUrl : BASE_URL . 'public/' . $image['image_path'], ENT_QUOTES, 'UTF-8'); ?>"
                                                onclick="selectImage(this, <?php echo $index; ?>)">
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="main-image-wrapper d-flex align-items-center justify-content-center bg-light">
                                <i class="fas fa-image fa-3x text-muted"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="product-info-section">
                        <div class="product-info">
                            <h1><?php echo htmlspecialchars($product['title']); ?></h1>

                            <div class="price-section">
                                <div class="d-flex flex-column gap-1">
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="price"><?php echo formatPrice($product['price']); ?></span>
                                    </div>
                                </div>
                                <button type="button" class="wishlist-btn" id="wishlistBtn"
                                    onclick="toggleWishlist(<?php echo $product['id']; ?>)" title="Yêu thích sản phẩm" aria-label="Thêm <?php echo htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8'); ?> vào yêu thích" aria-pressed="false">
                                    <i class="far fa-heart" aria-hidden="true"></i>
                                </button>
                            </div>

                            <div class="product-meta">
                                <div class="meta-item">
                                    <i class="fas fa-info-circle" aria-hidden="true"></i>
                                    <span><?php echo getConditionText($product['condition_status']); ?></span>
                                </div>

                                <div class="meta-item">
                                    <i class="fas fa-boxes" aria-hidden="true"></i>
                                    <span><?php echo $product['stock_quantity']; ?> sản phẩm còn lại</span>
                                </div>
                            </div>

                            <!-- Shipping Info -->
                            <!-- <div class="shipping-info">
                                <div class="shipping-info-item">
                                    <i class="fas fa-truck"></i>
                                    <div>
                                        <div>Giao hàng <strong>2-3 ngày</strong></div>
                                        <div class="shipping-free">
                                        <i class="fas fa-check-circle" aria-hidden="true">
                                            
                                            </i> Miễn phí vận chuyển</div>
                                    </div>
                                </div>
                                <div class="shipping-info-item">
                                    <i class="fas fa-gift"></i>
                                    <div class="shipping-voucher">Tặng voucher 15.000₫ nếu giao trễ</div>
                                </div>
                            </div> -->

                            <?php if ($product['stock_quantity'] > 0): ?>
                                <fieldset class="quantity-selector" aria-label="Chọn số lượng">
                                    <legend>Số lượng</legend>
                                    <div class="qty-controls">
                                        <button type="button" class="qty-btn" onclick="decreaseQty()" title="Giảm số lượng" aria-label="Giảm số lượng">−</button>
                                        <label class="visually-hidden" for="quantity">Số lượng sản phẩm</label>
                                        <input type="number" class="qty-input" id="quantity" value="1" min="1"
                                            max="<?php echo $product['stock_quantity']; ?>" readonly>
                                        <button type="button" class="qty-btn" onclick="increaseQty()" title="Tăng số lượng" aria-label="Tăng số lượng">+</button>
                                    </div>
                                </fieldset>

                                <div class="action-buttons">
                                    <button type="button" class="btn-add-cart" onclick="addToCart(<?php echo $product['id']; ?>)">
                                        <i class="fas fa-cart-shopping" aria-hidden="true"></i> Thêm vào giỏ
                                    </button>
                                    <button type="button" class="btn-buy-now" onclick="buyNow(<?php echo $product['id']; ?>)">
                                        Mua ngay
                                    </button>
                                </div>
                            <?php else: ?>
                                <div class="action-buttons">
                                    <button type="button" class="btn-add-cart" disabled>
                                        <i class="fas fa-ban" aria-hidden="true"></i> Hết hàng
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- Product description -->
        <?php if (!empty($product['description'])): ?>
            <section class="product-description-section" aria-labelledby="productDescriptionTitle">
                <div class="product-description-content">
                    <div class="description-layout">
                        <div class="description-text">
                            <h2 id="productDescriptionTitle">Mô tả sản phẩm</h2>
                            <div class="content">
                                <?php echo nl2br(htmlspecialchars(trim($product['description']), ENT_QUOTES, 'UTF-8')); ?>
                            </div>

                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

            <!-- Related Products -->
            <?php if (!empty($related_products)): ?>
                <section class="related-products" aria-labelledby="relatedProductsTitle">
                    <h2 id="relatedProductsTitle">Sản phẩm liên quan</h2>
                    <div class="related-grid">
                        <?php foreach ($related_products as $related): ?>
                            <?php $relatedImagePath = ltrim((string) ($related['image_path'] ?? ''), '/'); $relatedCutout = strtolower(basename($relatedImagePath)) === 'canvas-bag.jpg' && is_file($detailCutoutPath); ?>
                            <a class="related-item" href="<?php echo htmlspecialchars(BASE_URL . 'product?id=' . (int) $related['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php if ($related['image_path']): ?>
                                    <img src="<?php echo htmlspecialchars($relatedCutout ? assetUrl('assets/images/green-home/products/canvas-bag-cutout.png') : BASE_URL . 'public/' . $relatedImagePath, ENT_QUOTES, 'UTF-8'); ?>"
                                        alt="<?php echo htmlspecialchars($relatedCutout ? 'Túi tote canvas màu be, thân vải mềm và hai quai xanh đậm' : (str_contains(strtolower(basename($relatedImagePath)), 'bottle') ? 'Bình giữ nhiệt bằng thép không gỉ màu xanh lá' : trim($related['title'])), ENT_QUOTES, 'UTF-8'); ?>" class="related-image<?php echo $relatedCutout ? ' related-image-cutout' : ''; ?>">
                                <?php else: ?>
                                    <div class="related-image d-flex align-items-center justify-content-center bg-light">
                                        <i class="fas fa-image fa-2x text-muted" aria-hidden="true"></i>
                                    </div>
                                <?php endif; ?>
                                <div class="related-content">
                                    <h6><?php echo htmlspecialchars($related['title']); ?></h6>

                                    <div class="related-price"><?php echo formatPrice($related['price']); ?></div>
                                    <div class="text-muted small">Tình trạng:
                                        <?php echo getConditionText($related['condition_status']); ?>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </main>
        <!-- End product-detail-container -->

        <div id="productActionStatus" class="visually-hidden" role="status" aria-live="polite" aria-atomic="true"></div>
        <script>window.baseUrl = <?php echo json_encode(BASE_URL, JSON_UNESCAPED_SLASHES); ?>; let product_id = <?php echo $product_id; ?>;</script>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            // Image Gallery Management
            let currentImageIndex = 0;
            let totalImages = document.querySelectorAll('.thumbnail').length || 1;
            const hasDetailCutout = <?php echo $useDetailCutout ? 'true' : 'false'; ?>;

            function updateImage(index) {
                const thumbnails = document.querySelectorAll('.thumbnail');
                if (thumbnails.length === 0) return;

                // Ensure index is within bounds
                if (index < 0) index = thumbnails.length - 1;
                if (index >= thumbnails.length) index = 0;

                currentImageIndex = index;

                // Update main image
                const imagePath = thumbnails[index].getAttribute('data-image-path');
                const mainImage = document.getElementById('mainImage');
                mainImage.src = imagePath;
                mainImage.alt = thumbnails[index].alt;
                mainImage.classList.toggle('main-image-cutout', hasDetailCutout && index === 0);

                // Update active thumbnail
                document.querySelectorAll('.thumbnail').forEach(t => t.classList.remove('active'));
                thumbnails[index].classList.add('active');

                // Update pagination
                const pageIndex = document.getElementById('currentImageIndex');
                if (pageIndex) {
                    pageIndex.textContent = index + 1;
                }
            }

            function nextImage() {
                updateImage(currentImageIndex + 1);
            }

            function previousImage() {
                updateImage(currentImageIndex - 1);
            }

            function selectImage(thumbnail, index) {
                updateImage(index);
            }

            // Keyboard navigation for gallery
            document.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowRight') nextImage();
                if (e.key === 'ArrowLeft') previousImage();
            });

            // Legacy function for backward compatibility
            function changeMainImage(imagePath, thumbnail, index) {
                document.getElementById('mainImage').src = imagePath;
                document.querySelectorAll('.thumbnail').forEach(t => t.classList.remove('active'));
                if (thumbnail) {
                    thumbnail.classList.add('active');
                }
                if (index && document.getElementById('currentImageIndex')) {
                    document.getElementById('currentImageIndex').textContent = index;
                }
            }

            function increaseQty() {
                const qtyInput = document.getElementById('quantity');
                const currentQty = parseInt(qtyInput.value);
                const maxQty = parseInt(qtyInput.max);
                if (currentQty < maxQty) {
                    qtyInput.value = currentQty + 1;
                    announceProductStatus('Số lượng: ' + qtyInput.value);
                }
            }

            function decreaseQty() {
                const qtyInput = document.getElementById('quantity');
                const currentQty = parseInt(qtyInput.value);
                if (currentQty > 1) {
                    qtyInput.value = currentQty - 1;
                    announceProductStatus('Số lượng: ' + qtyInput.value);
                }
            }

            // Wishlist functionality
            function toggleWishlist(productId) {
                const btn = document.getElementById('wishlistBtn');
                const isActive = btn.classList.contains('active');

                if (isActive) {
                    btn.classList.remove('active');
                    btn.innerHTML = '<i class="far fa-heart" aria-hidden="true"></i>';
                    btn.setAttribute('aria-pressed', 'false');
                    btn.setAttribute('aria-label', 'Thêm sản phẩm vào yêu thích');
                    localStorage.removeItem(`wishlist_${productId}`);
                    showToast('info', 'Đã xóa', 'Sản phẩm đã được xóa khỏi yêu thích');
                    announceProductStatus('Đã xóa sản phẩm khỏi yêu thích');
                } else {
                    btn.classList.add('active');
                    btn.innerHTML = '<i class="fas fa-heart" aria-hidden="true"></i>';
                    btn.setAttribute('aria-pressed', 'true');
                    btn.setAttribute('aria-label', 'Xóa sản phẩm khỏi yêu thích');
                    localStorage.setItem(`wishlist_${productId}`, 'true');
                    showToast('success', 'Thành công', 'Đã thêm vào yêu thích');
                    announceProductStatus('Đã thêm sản phẩm vào yêu thích');
                }
            }

            function announceProductStatus(message) {
                const status = document.getElementById('productActionStatus');
                if (status) status.textContent = message;
            }

            document.addEventListener('DOMContentLoaded', () => {
                const productId = <?php echo $product_id; ?>;
                if (localStorage.getItem(`wishlist_${productId}`)) {
                    const btn = document.getElementById('wishlistBtn');
                    btn.classList.add('active');
                    btn.innerHTML = '<i class="fas fa-heart" aria-hidden="true"></i>';
                    btn.setAttribute('aria-pressed', 'true');
                    btn.setAttribute('aria-label', 'Xóa sản phẩm khỏi yêu thích');
                }

            });

            function addToCart(productId) {
                const quantity = parseInt(document.getElementById('quantity').value) || 1;



                // Optimistic UI update
                const cartCountElements = document.querySelectorAll('.cart-count');
                if (cartCountElements.length > 0) {
                    cartCountElements.forEach(element => {
                        const currentCount = parseInt(element.textContent) || 0;
                        element.textContent = currentCount + quantity;

                        if (currentCount === 0) {
                            element.style.display = 'flex';
                        }
                    });
                }

                // AJAX call to add to cart
                const cartUrl = '<?php echo BASE_URL; ?>api/cart';
                $.ajax({
                    url: cartUrl,
                    method: 'POST',
                    data: {
                        action: 'add',
                        product_id: productId,
                        quantity: quantity
                    },
                    dataType: 'json',
                    success: function (response) {

                        console.log('Response:', response); // Debug log
                                        if (response && response.success) {
                            // Hiển thị thông báo thành công
                            showToast('success', 'Thành công', response.message || 'Đã thêm sản phẩm vào giỏ hàng');
                            announceProductStatus(response.message || 'Đã thêm sản phẩm vào giỏ hàng');

                            // Cập nhật lại số lượng chính xác từ server
                            if (response.cart_count !== undefined) {
                                cartCountElements.forEach(element => {
                                    element.textContent = response.cart_count;
                                    element.style.display = response.cart_count > 0 ? 'flex' : 'none';
                                });
                            }

                            // Trigger cart updated event for real-time system
                            document.dispatchEvent(new CustomEvent('cart:item-added'));
                        } else {
                            showToast('error', 'Lỗi', response?.message || 'Có lỗi xảy ra');
                            announceProductStatus(response?.message || 'Không thể thêm sản phẩm vào giỏ hàng');
                            // Rollback optimistic update
                            cartCountElements.forEach(element => {
                                const currentCount = parseInt(element.textContent) || 0;
                                element.textContent = Math.max(0, currentCount - quantity);
                            });
                        }
                    },
                    error: function (xhr, status, error) {


                        // Try to parse response to get error message from server
                        let errorMessage = 'Không thể kết nối đến server';
                        let isValidationError = false;

                        try {
                            const response = JSON.parse(xhr.responseText);
                            if (response && response.message) {
                                errorMessage = response.message;
                                // 422 là validation error, không phải lỗi kết nối
                                if (xhr.status === 422 || response.error_type === 'stock_error') {
                                    isValidationError = true;
                                }
                            }
                        } catch (e) {
                            // If response is not JSON, it's likely a connection error
                            if (xhr.status === 0 || xhr.status >= 500) {
                                console.error('Connection Error:', status, error);
                            }
                        }

                        // Chỉ log error cho lỗi kết nối thực sự, không log cho validation errors
                        if (!isValidationError) {
                            console.error('AJAX Error:', status, error);
                            console.error('Response Text:', xhr.responseText);
                            showToast('error', 'Lỗi', errorMessage);
                        } else {
                            // Log validation errors ở mức info thay vì error
                            console.log('Validation Error:', errorMessage);
                            // Hiển thị validation errors dưới dạng warning thay vì error
                            showToast('warning', 'Thông báo', errorMessage);
                        }
                        // Rollback optimistic update
                        cartCountElements.forEach(element => {
                            const currentCount = parseInt(element.textContent) || 0;
                            element.textContent = Math.max(0, currentCount - quantity);
                        });
                    }
                });
            }

            function buyNow(productId) {
                const quantity = parseInt(document.getElementById('quantity').value) || 1;



                // Add to cart first, then redirect to checkout
                $.ajax({
                    url: '<?php echo BASE_URL; ?>api/cart',
                    method: 'POST',
                    data: {
                        action: 'add',
                        product_id: productId,
                        quantity: quantity
                    },
                    dataType: 'json',
                    success: function (response) {
                        if (response && response.success) {
                            // Redirect to checkout
                            window.location.href = '<?php echo BASE_URL; ?>checkout';
                        } else {
                            showToast('error', 'Lỗi', response?.message || 'Có lỗi xảy ra');
                        }
                    },
                    error: function () {
                        showToast('error', 'Lỗi', 'Không thể kết nối đến server');
                    }
                });
            }


        </script>
        <script src="<?php echo BASE_URL; ?>public/assets/js/product_detail.js"></script>
        <script>userId = <?php echo isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 'null'; ?></script>


        <!-- Footer -->
        <?php footer(); ?>


</body>

</html>
