<?php
// app/View/product/products.php
// View chỉ hiển thị dữ liệu được truyền từ FrontendProductController
// Các biến: $products, $total_products, $total_pages, $page, $search, $category, etc.

require_once __DIR__ . '/../../Components/header/GreenHeader.php';
require_once __DIR__ . '/../../Components/footer/Footer.php';

// Catalog data is supplied by FrontendProductController.
if (!isset($products)) {
    http_response_code(404);
    require __DIR__ . '/../errors/not-found.php';
    return;
} else {
    // Initialize default values to prevent undefined variable warnings
    $products = $products ?? [];
    $total_products = $total_products ?? 0;
    $total_pages = $total_pages ?? 1;
    $page = $page ?? 1;
    $search = $search ?? '';
    $category = $category ?? 0;
    $category_name = $category_name ?? '';
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sản phẩm - WebMuaBan</title>
    <meta name="description" content="Khám phá đồ gia dụng và vật dụng sống xanh được tuyển chọn tại WebMuaBan.">
    <?php
    $productsBasePrefix = rtrim((string) BASE_URL, '/');
    $productsCanonical = getCanonicalOrigin() . ($productsBasePrefix === '' ? '' : $productsBasePrefix) . '/products' . ((int) $category > 0 ? ('?category=' . (int) $category) : '');
    ?>
    <link rel="canonical" href="<?= htmlspecialchars($productsCanonical, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(assetUrl('assets/images/favicon.svg'), ENT_QUOTES, 'UTF-8') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <!-- Unified Product Card Styles (Home & Search) -->
    <link rel="stylesheet"
        href="<?php echo htmlspecialchars(assetUrl('assets/css/unified-product-cards.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Home Page Improvements - Hero & Product Cards -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/home-improvements.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Mobile Responsive CSS for Product Pages (Loaded last) -->
    <link rel="stylesheet"
        href="<?php echo htmlspecialchars(assetUrl('assets/css/mobile-product-pages.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/green-shop.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <style>
        .product-badge {
            position: absolute;
            top: 12px;
            left: 12px;
            background: var(--gradient-accent, linear-gradient(135deg, #ec4899, #4f46e5));
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            z-index: 10;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Ensure image doesn't overlap badges */
        .product-image {
            position: relative;
        }

        /* Support for second badge (Modern style) */
        .product-badge.badge-new {
            background: linear-gradient(135deg, #22c55e, #10b981);
            top: 40px;
            /* Offset if both exist */
        }
    </style>
</head>

<body class="green-shop">
    <?php renderGreenHeader(); ?>

    <main id="main-content" class="container py-4" style="max-width: 1280px;">
        <!-- Breadcrumbs -->
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="d-flex flex-wrap list-unstyled p-0 small text-secondary align-items-center gap-1">
                <li class="d-flex align-items-center">
                    <a href="<?php echo BASE_URL; ?>"
                        class="text-decoration-none text-secondary"><i class="fas fa-home me-1"></i> Trang chủ</a>
                    <span class="mx-2 text-muted">›</span>
                </li>
                <?php if ($category): ?>
                    <li class="d-flex align-items-center">
                        <a href="<?php echo BASE_URL; ?>products"
                            class="text-decoration-none text-secondary">Sản phẩm</a>
                        <span class="mx-2 text-muted">›</span>
                    </li>
                    <li class="text-primary fw-semibold"><?php echo htmlspecialchars($category_name ?? ''); ?></li>
                <?php else: ?>
                    <li class="text-primary fw-semibold">Tất cả sản phẩm</li>
                <?php endif; ?>
            </ol>
        </nav>

        <div class="section-header"
            style="margin-top: 20px; border-bottom: 2px solid #f0f0f0; padding-bottom: 15px; margin-bottom: 30px;">
            <div class="text-left">
                <h1 class="section-title">
                    <?php if ($category): ?>
                        <?php echo htmlspecialchars($category_name ?: 'Sản phẩm', ENT_QUOTES, 'UTF-8'); ?>
                    <?php else: ?>
                        Sản phẩm có chọn lọc
                    <?php endif; ?>
                </h1>
                <?php if ($search): ?>
                    <p class="text-gray-600 mt-2">Kết quả tìm kiếm cho:
                        "<strong><?php echo htmlspecialchars($search); ?></strong>"</p>
                <?php endif; ?>
                <p class="green-results-count mt-1">Tìm thấy <span
                        class="font-semibold text-blue-600"><?php echo $total_products; ?></span> sản phẩm</p>
            </div>
        </div>

        <form class="catalog-controls" method="get" action="<?php echo BASE_URL; ?>products" aria-label="Lọc sản phẩm">
            <label>Tìm sản phẩm<input type="search" name="search" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Tên sản phẩm"></label>
            <label>Danh mục<select name="category"><option value="0">Tất cả danh mục</option><?php foreach (($categories ?? []) as $item): ?><option value="<?php echo (int) $item['id']; ?>" <?php echo (int) $category === (int) $item['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></label>
            <label>Giá từ<input type="number" min="0" name="min_price" value="<?php echo $min_price ?: ''; ?>"></label>
            <label>Đến giá<input type="number" min="0" name="max_price" value="<?php echo $max_price ?: ''; ?>"></label>
            <?php if ($condition !== ''): ?><input type="hidden" name="condition" value="<?php echo htmlspecialchars($condition, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
            <label>Sắp xếp<select name="sort"><option value="newest" <?php echo $sort_by === 'newest' ? 'selected' : ''; ?>>Mới nhất</option><option value="price_asc" <?php echo $sort_by === 'price_asc' ? 'selected' : ''; ?>>Giá thấp đến cao</option><option value="price_desc" <?php echo $sort_by === 'price_desc' ? 'selected' : ''; ?>>Giá cao đến thấp</option><option value="popular" <?php echo $sort_by === 'popular' ? 'selected' : ''; ?>>Nổi bật</option></select></label>
            <label class="catalog-stock"><input type="hidden" name="in_stock" value="0"><input type="checkbox" name="in_stock" value="1" <?php echo $in_stock ? 'checked' : ''; ?>> Chỉ xem còn hàng</label>
            <button type="submit">Áp dụng</button>
        </form>

        <p class="catalog-status" id="catalogStatus" role="status" aria-live="polite" aria-atomic="true"></p>
        <?php if (!empty($price_range_error)): ?><div class="catalog-validation" role="alert">Giá từ phải nhỏ hơn hoặc bằng giá đến. Hãy điều chỉnh khoảng giá để xem sản phẩm.</div><?php endif; ?>

        <?php if (empty($products)): ?>
            <div class="w-100 d-flex flex-column align-items-center justify-content-center text-center py-5 px-3 text-secondary">
                <i class="fas fa-box-open fs-1 mb-3 opacity-50"></i>
                <h2 class="h4 fw-semibold mb-2"><?php echo !empty($price_range_error) ? 'Khoảng giá chưa hợp lệ' : 'Không tìm thấy sản phẩm'; ?></h2>
                <p class="text-muted"><?php echo !empty($price_range_error) ? 'Khoảng giá đang được giữ lại trong biểu mẫu bên trên.' : 'Thử bỏ bớt bộ lọc hoặc xem tất cả sản phẩm.'; ?></p>
                <a class="catalog-reset" href="<?php echo BASE_URL; ?>products">Xóa bộ lọc</a>
            </div>
        <?php else: ?>
            <div class="products-grid mb-4">
                <?php foreach ($products as $product): ?>
                    <?php require __DIR__ . '/partials/card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php if ($total_pages > 1): ?>
        <nav class="pagination d-flex justify-content-center gap-2 mt-4 mb-5" aria-label="Phân trang sản phẩm">
            <?php $pageQuery = $_GET; unset($pageQuery['p']); ?>
            <?php if ($page > 1): ?>
                <a href="<?php echo BASE_URL; ?>products?<?php echo htmlspecialchars(http_build_query(array_merge($pageQuery, ['p' => $page - 1])), ENT_QUOTES, 'UTF-8'); ?>"
                    class="btn btn-outline-secondary btn-sm px-3 py-2" aria-label="Trang trước">
                    <i class="fas fa-chevron-left"></i>
                </a>
            <?php endif; ?>

            <?php
            $start = max(1, $page - 2);
            $end = min($total_pages, $page + 2);
            ?>

            <?php if ($start > 1): ?>
                <a href="<?php echo BASE_URL; ?>products?<?php echo htmlspecialchars(http_build_query(array_merge($pageQuery, ['p' => 1])), ENT_QUOTES, 'UTF-8'); ?>"
                    class="btn btn-outline-secondary btn-sm px-3 py-2">1</a>
                <?php if ($start > 2): ?>
                    <span class="px-2 py-2 text-muted">...</span>
                <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $start; $i <= $end; $i++): ?>
                <?php if ($i == $page): ?>
                    <span class="btn btn-primary btn-sm px-3 py-2 fw-medium"><?php echo $i; ?></span>
                <?php else: ?>
                    <a href="<?php echo BASE_URL; ?>products?<?php echo htmlspecialchars(http_build_query(array_merge($pageQuery, ['p' => $i])), ENT_QUOTES, 'UTF-8'); ?>"
                        class="btn btn-outline-secondary btn-sm px-3 py-2">
                        <?php echo $i; ?>
                    </a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($end < $total_pages): ?>
                <?php if ($end < $total_pages - 1): ?>
                    <span class="px-2 py-2 text-muted">...</span>
                <?php endif; ?>
                <a href="<?php echo BASE_URL; ?>products?<?php echo htmlspecialchars(http_build_query(array_merge($pageQuery, ['p' => $total_pages])), ENT_QUOTES, 'UTF-8'); ?>"
                    class="btn btn-outline-secondary btn-sm px-3 py-2"><?php echo $total_pages; ?></a>
            <?php endif; ?>

            <?php if ($page < $total_pages): ?>
                <a href="<?php echo BASE_URL; ?>products?<?php echo htmlspecialchars(http_build_query(array_merge($pageQuery, ['p' => $page + 1])), ENT_QUOTES, 'UTF-8'); ?>"
                    class="btn btn-outline-secondary btn-sm px-3 py-2" aria-label="Trang tiếp">
                    <i class="fas fa-chevron-right"></i>
                </a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
    </main>
    <?php footer(); ?>
    <script src="<?php echo htmlspecialchars(assetUrl('assets/js/green-image-fallback.js'), ENT_QUOTES, 'UTF-8'); ?>" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
    <script>
        // Toast notification function
        function showToast(type, title, message) {
            let toastContainer = document.getElementById('toast-container');
            if (!toastContainer) {
                toastContainer = document.createElement('div');
                toastContainer.id = 'toast-container';
                toastContainer.className = 'toast-container position-fixed top-0 end-0 p-3';
                toastContainer.style.zIndex = '9999';
                document.body.appendChild(toastContainer);
            }

            const toastEl = document.createElement('div');
            toastEl.className = `toast show align-items-center text-white bg-${type === 'success' ? 'success' : 'danger'} border-0`;
            toastEl.setAttribute('role', 'alert');
            toastEl.setAttribute('aria-live', 'assertive');
            toastEl.setAttribute('aria-atomic', 'true');
            toastEl.style.minWidth = '300px';

            toastEl.innerHTML = `
                <div class="d-flex">
                    <div class="toast-body">
                        <strong>${title}</strong> ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            `;

            toastContainer.appendChild(toastEl);

            setTimeout(() => {
                toastEl.classList.remove('show');
                setTimeout(() => toastEl.remove(), 300);
            }, 3000);
        }

        // Add to cart function
        async function addToCartFromList(evt, productId) {
            const button = evt?.currentTarget || evt?.target?.closest('[data-add-to-cart]');
            if (!button || button.disabled) return;
            const originalText = button ? button.innerHTML : '';

            // Show loading state
            if (button) {
                button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Đang thêm...';
                button.disabled = true;
            }

            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const response = await fetch('<?php echo BASE_URL; ?>api/cart', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
                    },
                    body: `action=add&product_id=${encodeURIComponent(productId)}&quantity=1`
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    showToast('success', 'Thành công!', 'Đã thêm sản phẩm vào giỏ hàng');
                    document.querySelector('#catalogStatus').textContent = 'Đã thêm sản phẩm vào giỏ hàng.';
                    document.dispatchEvent(new CustomEvent('cart:item-added'));

                    // Update cart count in header
                    const cartCountElements = document.querySelectorAll('.cart-count');
                    cartCountElements.forEach(element => {
                        const currentCount = parseInt(element.textContent) || 0;
                        const newCount = currentCount + 1;
                        if (newCount <= 9) {
                            element.textContent = newCount;
                        } else {
                            element.textContent = '9+';
                        }
                        element.style.display = 'flex';
                    });
                } else {
                    const message = data.message || 'Không thể thêm sản phẩm vào giỏ hàng';
                    showToast('error', 'Lỗi!', message);
                    document.querySelector('#catalogStatus').textContent = message;
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('error', 'Lỗi!', 'Không thể kết nối đến máy chủ');
                document.querySelector('#catalogStatus').textContent = 'Không thể kết nối đến máy chủ. Hãy thử lại.';
            } finally {
                // Restore button state
                if (button) {
                    button.innerHTML = originalText;
                    button.disabled = false;
                }
            }
        }
        document.querySelectorAll('[data-add-to-cart]').forEach(button => {
            button.addEventListener('click', event => addToCartFromList(event, Number(button.dataset.addToCart)));
        });
        document.querySelector('.catalog-controls')?.addEventListener('submit', event => {
            if (!event.currentTarget.reportValidity()) return;
            const submit = event.currentTarget.querySelector('button[type="submit"]');
            document.querySelector('#catalogStatus').textContent = 'Đang cập nhật danh sách sản phẩm…';
            submit.disabled = true;
            submit.setAttribute('aria-busy', 'true');
        });
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js" integrity="sha384-g4NTh/Iv5PPU4xPyhEWqPcwtNXOvdaDI8LLnyYfyNZOjKJeYQyjzQ9X5275eBjpt" crossorigin="anonymous" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js" integrity="sha384-Z3REaz79l2IaAZqJsSABtTbhjgOUYyV3p90XNnAPCSHg3EMTz1fouunq9WZRtj3d" crossorigin="anonymous" defer></script>
    <script>
      window.addEventListener("DOMContentLoaded", () => {
        const cards = [...document.querySelectorAll(".products-grid .product-card")];
        if (!cards.length || !window.gsap || !window.ScrollTrigger) return;
        gsap.registerPlugin(ScrollTrigger);
        let motion = null;
        const syncMotion = () => {
          if (navigator.connection?.saveData === true) {
            if (motion) {
              motion.revert();
              motion = null;
            }
            return;
          }
          if (motion) return;
          motion = gsap.matchMedia();
          motion.add("(prefers-reduced-motion: no-preference)", () => {
            ScrollTrigger.batch(cards, { start: "top 92%", once: true, onEnter: batch => gsap.fromTo(batch, { opacity: .9, y: 10 }, { opacity: 1, y: 0, duration: .38, stagger: .05, ease: "power2.out", overwrite: true, immediateRender: false, clearProps: "transform,opacity" }) });
          });
        };
        syncMotion();
        navigator.connection?.addEventListener?.("change", syncMotion);
      });
    </script>
</body>

</html>
