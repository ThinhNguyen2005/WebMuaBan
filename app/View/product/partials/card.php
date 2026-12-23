<?php
$productTitle = (string) ($product['title'] ?? 'Sản phẩm');
$productId = (int) ($product['id'] ?? 0);
$productStock = (int) ($product['stock_quantity'] ?? 0);
$productImage = trim((string) ($product['image_path'] ?? ''));
$productImageUrl = $productImage !== '' ? assetUrl('public/' . ltrim($productImage, '/')) : '';
?>
<article class="product-card" aria-labelledby="product-title-<?php echo $productId; ?>">
    <div class="product-image">
        <?php if ($productImageUrl !== ''): ?>
            <a class="product-card__image-link" href="<?php echo BASE_URL; ?>product?id=<?php echo $productId; ?>">
                <img src="<?php echo htmlspecialchars($productImageUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($productTitle, ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" data-image-fallback>
                <span class="product-image-fallback" hidden aria-hidden="true">Ảnh đang cập nhật</span>
            </a>
        <?php else: ?>
            <span class="product-image-fallback" aria-hidden="true">Ảnh đang cập nhật</span>
        <?php endif; ?>
        <?php if (!empty($product['featured'])): ?><span class="product-badge">Nổi bật</span><?php endif; ?>
        <?php if ($productStock <= 0): ?><span class="product-stock-badge">Tạm hết hàng</span><?php endif; ?>
    </div>
    <div class="product-content">
        <h2 class="product-title" id="product-title-<?php echo $productId; ?>"><a href="<?php echo BASE_URL; ?>product?id=<?php echo $productId; ?>"><?php echo htmlspecialchars($productTitle, ENT_QUOTES, 'UTF-8'); ?></a></h2>
        <?php if (!empty($product['category_name'])): ?><p class="product-specs"><?php echo htmlspecialchars((string) $product['category_name'], ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        <div class="product-price-section"><span class="current-price"><?php echo number_format((float) ($product['price'] ?? 0), 0, ',', '.'); ?> ₫</span></div>
        <p class="product-stock" aria-label="Tình trạng kho"><?php echo $productStock > 0 ? 'Còn hàng' : 'Tạm hết hàng'; ?></p>
        <div class="product-footer">
            <?php if (!empty($productCardReadOnly)): ?>
                <span class="product-unavailable"><?php echo $productStock > 0 ? 'Còn hàng' : 'Tạm hết hàng'; ?></span>
            <?php elseif ($productStock > 0): ?>
                <button type="button" class="btn-add-cart-footer" data-add-to-cart="<?php echo $productId; ?>" aria-label="Thêm <?php echo htmlspecialchars($productTitle, ENT_QUOTES, 'UTF-8'); ?> vào giỏ hàng"><i class="fas fa-cart-plus" aria-hidden="true"></i></button>
            <?php else: ?><span class="product-unavailable">Chưa thể thêm vào giỏ</span><?php endif; ?>
        </div>
    </div>
</article>
