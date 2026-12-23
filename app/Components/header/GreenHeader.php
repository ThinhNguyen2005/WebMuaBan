<?php
/** Shared storefront navigation for green pages. */
if (!function_exists('renderGreenHeader')) {
    function renderGreenHeader($categories = [], $cart_count = null, $unread_notifications = null)
    {
        $base = defined('BASE_URL') ? BASE_URL : '/';
        $url = static fn(string $path): string => $base . ltrim($path, '/');
        $esc = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $loggedIn = !empty($_SESSION['user_id']);
        $username = $_SESSION['username'] ?? 'Tài khoản';
        $isAdmin = ($_SESSION['user_role'] ?? '') === 'admin';
        if ($cart_count === null && $loggedIn) {
            try {
                require_once __DIR__ . '/../../Models/order/OrderModel.php';
                $orders = new OrderModel();
                $cart_count = $orders->getCartItemCount((int) $_SESSION['user_id']);
            } catch (Throwable $e) { error_log('Green header user data unavailable: ' . $e->getMessage()); }
        }
        if (!$loggedIn) {
            $cart_count = 0;
            require_once __DIR__ . '/../../Services/GuestCartTokenService.php';
            $guestTokenHash = GuestCartTokenService::readHashedToken();
            if ($guestTokenHash !== null && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
                try {
                    require_once __DIR__ . '/../../Models/cart/CartModel.php';
                    $guestItems = (new CartModel($GLOBALS['pdo']))->getGuestItems($guestTokenHash);
                    $cart_count = array_sum(array_map(static fn ($item) => (int) ($item['quantity'] ?? 0), $guestItems));
                } catch (Throwable $e) { error_log('Green header guest cart unavailable: ' . $e->getMessage()); }
            }
        }
        $cartCount = max(0, (int) $cart_count);
        $csrfToken = function_exists('generateCSRF') ? generateCSRF() : '';
        $searchValue = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
        if (!$categories) { try { require_once __DIR__ . '/../../Models/product/CategoryModel.php'; $categories = (new CategoryModel())->getAllActive(); } catch (Throwable $e) { $categories = []; } }
        $menuProducts = [];
        try {
            require_once __DIR__ . '/../../Models/product/ProductModel.php';
            $menuProducts = (new ProductModel())->getProducts(18);
        } catch (Throwable $e) { error_log('Green header product menu unavailable: ' . $e->getMessage()); }
        $menuProductsByCategory = [];
        foreach ((array) $menuProducts as $menuProduct) {
            $menuProductsByCategory[(int) ($menuProduct['category_id'] ?? 0)][] = $menuProduct;
        }
        $greenPromotions = [];
        try {
            if (!class_exists('GreenContentModel')) require_once __DIR__ . '/../../Models/GreenContentModel.php';
            $greenPdo = $GLOBALS['pdo'] ?? (class_exists('Database') ? Database::getInstance()->getConnection() : null);
            if ($greenPdo instanceof PDO) $greenPromotions = (new GreenContentModel($greenPdo))->promotions();
        } catch (Throwable $e) { error_log('Green header promotions unavailable: ' . $e->getMessage()); }
        ?>
        <link rel="stylesheet" href="<?= $esc(function_exists('assetUrl') ? assetUrl('assets/css/green-shell.css') : $url('public/assets/css/green-shell.css')) ?>">
        <link rel="stylesheet" href="<?= $esc(function_exists('assetUrl') ? assetUrl('assets/css/footer.css') : $url('public/assets/css/footer.css')) ?>">
        <header class="green-header" id="greenHeader" data-suggestions-url="<?= $esc($url('api/search?action=search_suggestions&limit=8')) ?>" data-product-url="<?= $esc($url('product')) ?>">
            <div class="green-header__announcement">Giao hàng miễn phí toàn quốc · Thanh toán khi nhận hàng · Mua sắm không cần tài khoản</div>
            <div class="green-header__bar">
                <button class="green-header__mobile-toggle" type="button" data-green-open="products" aria-controls="greenHeaderPanel" aria-expanded="false" aria-label="Mở danh mục"><i class="fas fa-bars" aria-hidden="true"></i><span class="green-header__mobile-toggle-label">Menu</span></button>
                <nav class="green-header__primary" aria-label="Khám phá">
                    <button type="button" data-green-open="products" aria-controls="greenHeaderPanel" aria-expanded="false">Sản phẩm</button>
                    <button type="button" data-green-open="promotions" aria-controls="greenHeaderPanel" aria-expanded="false">Khuyến mãi</button>
                    <a href="<?= $esc($url('articles')) ?>">Bài viết</a>
                </nav>
                <a class="green-header__brand" href="<?= $esc($url('')) ?>">
                    <span class="green-header__wordmark">WebMuaBan</span>
                </a>
                <div class="green-header__actions">
                    <button class="green-header__search-toggle" type="button" data-green-open="search" aria-controls="greenHeaderPanel" aria-expanded="false" aria-label="Tìm kiếm"><i class="fas fa-search" aria-hidden="true"></i></button>
                    <a class="green-header__cart" href="<?= $esc($url('cart')) ?>" aria-label="Giỏ hàng (<?= $cartCount ?>)" aria-controls="greenMiniCart" aria-expanded="false"><i class="green-header__cart-icon fas fa-shopping-cart" aria-hidden="true"></i><span class="green-header__cart-label">Giỏ hàng (</span><span role="status" aria-live="polite" aria-atomic="true" class="green-header__cart-count cart-count"><?= $cartCount ?></span><span class="green-header__cart-close" aria-hidden="true">)</span></a>
                    <?php if ($loggedIn): ?>
                        <div class="green-header__account-wrap"><button class="green-header__account" type="button" aria-expanded="false" aria-controls="greenAccountMenu" data-green-account-toggle><span class="green-header__avatar" aria-hidden="true"><?= $esc(mb_strtoupper(mb_substr((string) $username, 0, 1, 'UTF-8'), 'UTF-8')) ?></span><span class="green-header__account-name"><?= $esc($username) ?></span></button>
                            <div class="green-header__account-menu" id="greenAccountMenu" hidden><?php if ($isAdmin): ?><a href="<?= $esc($url('admin')) ?>">Quản trị</a><?php endif; ?><form method="post" action="<?= $esc($url('logout')) ?>"><input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>"><button type="submit">Đăng xuất</button></form></div>
                        </div>
                    <?php else: ?><a class="green-header__login" href="<?= $esc($url('order-lookup')) ?>">Tra cứu đơn</a><?php endif; ?>
                </div>
            </div>
            <div class="green-header__backdrop" data-green-backdrop hidden></div>
            <section class="green-header__panel" id="greenHeaderPanel" data-green-panel hidden aria-label="Điều hướng và tìm kiếm" role="dialog" aria-modal="true" inert>
                <button class="green-header__panel-close" type="button" data-green-close>Đóng</button>
                <nav class="green-header__mobile-nav" aria-label="Điều hướng">
                    <a href="<?= $esc($url('products')) ?>">Sản phẩm</a><a href="<?= $esc($url('promotions')) ?>">Khuyến mãi</a><a href="<?= $esc($url('articles')) ?>">Bài viết</a>
                    <?php if ($loggedIn): ?>
                        <?php if ($isAdmin): ?><a href="<?= $esc($url('admin')) ?>">Quản trị</a><?php endif; ?>
                        <form method="post" action="<?= $esc($url('logout')) ?>"><input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>"><button type="submit">Đăng xuất</button></form>
                    <?php else: ?><a href="<?= $esc($url('order-lookup')) ?>">Tra cứu đơn hàng</a><?php endif; ?>
                </nav>
                <div class="green-header__panel-section" data-panel-section="products"><div class="green-header__mega-heading"><h2>Khám phá sản phẩm</h2><a class="green-header__view-all" href="<?= $esc($url('products')) ?>">Tất cả sản phẩm</a></div><div class="green-header__mega-grid"><nav class="green-header__category-list" aria-label="Danh mục sản phẩm">
                    <?php foreach ((array) $categories as $category): if (!is_array($category) || empty($category['id']) || empty($category['name'])) continue; $categoryId = (int) $category['id']; ?>
                        <a href="<?= $esc($url('products?category=' . $categoryId)) ?>" data-mega-category="<?= $categoryId ?>"><?= $esc($category['name']) ?></a>
                    <?php endforeach; ?>
                </nav><div class="green-header__mega-products" aria-live="polite" aria-label="Sản phẩm trong danh mục">
                    <section data-mega-products="featured"><h3>Sản phẩm mới</h3>
                        <?php foreach (array_slice((array) $menuProducts, 0, 3) as $product): $productUrl = $url('product?id=' . (int) $product['id']); $imageUrl = !empty($product['image_path']) ? $url('public/' . ltrim((string) $product['image_path'], '/')) : ''; $menuDescription = trim(strip_tags((string) ($product['description'] ?? ''))); $menuDescription = function_exists('mb_substr') ? mb_substr($menuDescription, 0, 74, 'UTF-8') : substr($menuDescription, 0, 74); ?>
                            <a class="green-header__product-preview" href="<?= $esc($productUrl) ?>">
                                <?php if ($imageUrl): ?><img src="<?= $esc($imageUrl) ?>" alt="" loading="lazy"><?php else: ?><span class="green-header__product-placeholder" aria-hidden="true">WM</span><?php endif; ?>
                                <span class="green-header__product-copy"><strong><?= $esc($product['title'] ?? 'Sản phẩm') ?></strong><?php if ($menuDescription !== ''): ?><small><?= $esc($menuDescription) ?></small><?php endif; ?><b><?= number_format((float) ($product['price'] ?? 0), 0, ',', '.') ?> đ</b></span>
                            </a>
                        <?php endforeach; ?>
                        <?php if (empty($menuProducts)): ?><p>Chưa có sản phẩm đang bán.</p><?php endif; ?>
                    </section>
                    <?php foreach ((array) $categories as $category): if (!is_array($category) || empty($category['id']) || empty($category['name'])) continue; $categoryId = (int) $category['id']; $categoryProducts = array_slice($menuProductsByCategory[$categoryId] ?? [], 0, 3); ?>
                        <section data-mega-products="<?= $categoryId ?>" hidden><h3><?= $esc($category['name']) ?></h3>
                            <?php if ($categoryProducts): foreach ($categoryProducts as $product): $productUrl = $url('product?id=' . (int) $product['id']); $imageUrl = !empty($product['image_path']) ? $url('public/' . ltrim((string) $product['image_path'], '/')) : ''; $menuDescription = trim(strip_tags((string) ($product['description'] ?? ''))); $menuDescription = function_exists('mb_substr') ? mb_substr($menuDescription, 0, 74, 'UTF-8') : substr($menuDescription, 0, 74); ?>
                                <a class="green-header__product-preview" href="<?= $esc($productUrl) ?>">
                                    <?php if ($imageUrl): ?><img src="<?= $esc($imageUrl) ?>" alt="" loading="lazy"><?php else: ?><span class="green-header__product-placeholder" aria-hidden="true">WM</span><?php endif; ?>
                                    <span class="green-header__product-copy"><strong><?= $esc($product['title'] ?? 'Sản phẩm') ?></strong><?php if ($menuDescription !== ''): ?><small><?= $esc($menuDescription) ?></small><?php endif; ?><b><?= number_format((float) ($product['price'] ?? 0), 0, ',', '.') ?> đ</b></span>
                                </a>
                            <?php endforeach; else: ?><p>Chưa có sản phẩm đang bán trong danh mục này.</p><?php endif; ?>
                        </section>
                    <?php endforeach; ?>
                </div></div></div>
                <div class="green-header__panel-section" data-panel-section="promotions"><h2>Ưu đãi đang có</h2><p>Mã giảm giá còn hiệu lực và điều kiện sử dụng.</p>
                    <?php foreach (array_slice($greenPromotions, 0, 4) as $promo): ?><a class="green-header__panel-feature" href="<?= $esc($url('promotions#promo-' . rawurlencode((string) $promo['code']))) ?>"><span><?= $esc($promo['code']) ?> · <?= $promo['discount_type'] === 'percent' ? $esc(rtrim(rtrim(number_format((float) $promo['discount_value'], 2), '0'), '.') . '%') : number_format((float) $promo['discount_value']) . 'đ' ?></span></a><?php endforeach; ?>
                    <?php if (!$greenPromotions): ?><p>Hiện chưa có mã ưu đãi khả dụng.</p><?php endif; ?><a class="green-header__view-all" href="<?= $esc($url('promotions')) ?>">Xem tất cả khuyến mãi</a></div>
                <div class="green-header__panel-section" data-panel-section="search"><h2>Tìm món đồ bạn cần</h2><form class="green-header__search" method="get" action="<?= $esc($url('products')) ?>" role="search"><label class="visually-hidden" for="greenHeaderSearch">Tìm sản phẩm</label><input id="greenHeaderSearch" name="search" type="search" placeholder="Tìm sản phẩm" value="<?= $esc($searchValue) ?>" autocomplete="off"><button type="submit">Tìm kiếm</button></form><div class="green-header__suggestions" data-green-suggestions><span>Gợi ý tìm kiếm</span><div data-green-results><a href="<?= $esc($url('products')) ?>">Xem tất cả sản phẩm</a></div></div></div>
            </section>
        </header>
        <script src="<?= $esc(function_exists('assetUrl') ? assetUrl('assets/js/green-shell.js') : $url('public/assets/js/green-shell.js')) ?>" defer></script>
        <?php
        $greenCartFile = __DIR__ . '/GreenCart.php';
        if (is_file($greenCartFile)) require $greenCartFile;
    }
}
