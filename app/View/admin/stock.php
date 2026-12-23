<?php
require_once __DIR__ . '/../../../config/config.php';
require_once APP_PATH . '/Controllers/auth_helper.php';
require_once APP_PATH . '/Controllers/admin/AdminCatalogController.php';
requireAdmin();
$currentAdminPage = 'stock';
$pageTitle = 'Tồn kho';
$stockPageData = AdminCatalogController::getStockPageData($pdo, $_GET);
$lowStockOnly = $stockPageData['lowStockOnly'];
$products = $stockPageData['products'];
$keyword = $stockPageData['keyword'];
$sort = $stockPageData['sort'];
$direction = $stockPageData['direction'];
$page = $stockPageData['page'];
$pageCount = $stockPageData['pageCount'];
$totalProducts = $stockPageData['totalProducts'];
$editProduct = $stockPageData['editProduct'];
$editImagePath = $stockPageData['editImagePath'];
$categories = $stockPageData['categories'];
include APP_PATH . '/View/admin/layouts/AdminHeader.php';
?>
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-products.css'), ENT_QUOTES, 'UTF-8') ?>">
<div class="catalog-page catalog-stock" data-stock-url="<?= htmlspecialchars(BASE_URL . 'api/admin/products/stock', ENT_QUOTES, 'UTF-8') ?>" data-update-url="<?= htmlspecialchars(BASE_URL . 'api/admin/products/update', ENT_QUOTES, 'UTF-8') ?>" data-return-url="<?= htmlspecialchars(BASE_URL . 'admin/stock', ENT_QUOTES, 'UTF-8') ?>">
  <header class="catalog-heading">
    <div><h1>Tồn kho</h1><p>Cập nhật số lượng. Sản phẩm hết hàng sẽ tự ẩn khỏi cửa hàng.</p></div>
    <a class="catalog-primary" href="<?= htmlspecialchars(BASE_URL . 'sell', ENT_QUOTES, 'UTF-8') ?>">+ Thêm sản phẩm</a>
  </header>
  <?php if ($editProduct): ?>
    <form id="catalog-edit" class="catalog-panel catalog-edit-form">
      <h2 class="md:col-span-2 text-xl font-bold text-slate-900">Chỉnh sửa sản phẩm</h2>
      <input type="hidden" name="product_id" value="<?= (int) $editProduct['id'] ?>">
      <label class="grid gap-1 text-sm font-medium">Tên sản phẩm<input class="rounded-lg border border-slate-300 px-3 py-2" name="title" required value="<?= htmlspecialchars($editProduct['title'], ENT_QUOTES, 'UTF-8') ?>"></label>
      <label class="grid gap-1 text-sm font-medium">Danh mục<select class="rounded-lg border border-slate-300 px-3 py-2" name="category_id" required><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= (int) $category['id'] === (int) $editProduct['category_id'] ? 'selected' : '' ?>><?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label>
      <label class="grid gap-1 text-sm font-medium">Giá<input class="rounded-lg border border-slate-300 px-3 py-2" type="number" min="1" name="price" required value="<?= (float) $editProduct['price'] ?>"></label>
      <label class="grid gap-1 text-sm font-medium">Tồn kho<input class="rounded-lg border border-slate-300 px-3 py-2" type="number" min="0" name="stock_quantity" required value="<?= (int) $editProduct['stock_quantity'] ?>"></label>
      <input type="hidden" name="condition_status" value="<?= htmlspecialchars($editProduct['condition_status'], ENT_QUOTES, 'UTF-8') ?>">
      <div class="catalog-photo-field md:col-span-2"><label for="product-image">Ảnh chính sản phẩm <span>(không bắt buộc thay)</span></label><p id="product-image-help" class="catalog-photo-help">JPG, PNG, GIF hoặc WEBP · tối đa 5 MB. Ảnh hiện tại vẫn giữ nguyên nếu bạn không chọn ảnh thay thế.</p><input id="product-image" data-photo-preview="product-image-preview" class="rounded-lg border border-slate-300 px-3 py-2" type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="product-image-help product-image-error"><p id="product-image-error" class="catalog-photo-error" role="alert"></p><div id="product-image-preview" class="catalog-photo-preview" aria-live="polite"><?php if ($editImagePath !== ''): ?><?php $catalogImagePath = $editImagePath; include APP_PATH . '/View/admin/partials/catalog_thumbnail.php'; ?><?php else: ?><p class="catalog-photo-empty">Chưa có ảnh chính.</p><?php endif; ?></div></div>
      <label class="grid gap-1 text-sm font-medium md:col-span-2">Mô tả<textarea class="rounded-lg border border-slate-300 px-3 py-2" name="description" rows="4" required><?= htmlspecialchars($editProduct['description'], ENT_QUOTES, 'UTF-8') ?></textarea></label>
      <div class="catalog-edit-actions"><button class="catalog-primary" type="submit">Lưu sản phẩm</button><a class="catalog-secondary" href="<?= htmlspecialchars(BASE_URL . 'admin/stock', ENT_QUOTES, 'UTF-8') ?>">Đóng</a></div>
    </form>
  <?php endif; ?>
  <div class="catalog-panel">
    <div class="catalog-stock-tools"><form method="get" action="<?= htmlspecialchars(BASE_URL . 'public/admin/index.php', ENT_QUOTES, 'UTF-8') ?>" class="catalog-search" role="search"><input type="hidden" name="page" value="stock"><input type="hidden" name="p" value="1"><?php if ($lowStockOnly): ?><input type="hidden" name="low" value="1"><?php endif; ?><label for="stock-search">Tìm sản phẩm</label><div><input id="stock-search" name="keyword" type="search" value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nhập tên sản phẩm" autocomplete="off"><label>Sắp xếp<select name="sort"><?php foreach (['updated'=>'Mới cập nhật','title'=>'Tên sản phẩm','price'=>'Giá','stock'=>'Tồn kho'] as $key=>$label): ?><option value="<?= $key ?>" <?= $sort===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label><label>Thứ tự<select name="dir"><option value="desc" <?= $direction==='desc'?'selected':'' ?>>Giảm dần</option><option value="asc" <?= $direction==='asc'?'selected':'' ?>>Tăng dần</option></select></label><button class="catalog-secondary" type="submit">Tìm / sắp xếp</button></div></form><a class="catalog-secondary" href="<?= htmlspecialchars(BASE_URL . 'admin/stock' . ($lowStockOnly ? '' : '?low=1'), ENT_QUOTES, 'UTF-8') ?>"><?= $lowStockOnly ? 'Hiện tất cả hàng' : 'Tồn kho dưới 5' ?></a></div>
    <p role="status"><?= (int) $totalProducts ?> sản phẩm<?= $keyword !== '' ? ' khớp tìm kiếm' : '' ?></p>
    <p id="stock-unsaved" class="stock-unsaved" role="status" aria-live="polite" hidden>Có thay đổi tồn kho chưa lưu.</p>
    <p id="stock-feedback" class="catalog-feedback" role="status" aria-live="polite" tabindex="-1"></p>
    <p id="stock-no-results" class="catalog-no-results" hidden>Không tìm thấy sản phẩm theo tên này.</p>
    <div class="overflow-x-auto"><table class="w-full text-left text-sm">
      <thead class="bg-emerald-50 text-emerald-950"><tr><th class="px-5 py-3">Sản phẩm</th><th class="px-5 py-3">Giá</th><th class="px-5 py-3">Hiển thị</th><th class="px-5 py-3">Tồn kho</th><th class="px-5 py-3">Hành động</th></tr></thead>
      <tbody class="divide-y divide-slate-100">
      <?php foreach ($products as $product): ?>
        <tr data-product-row="<?= (int) $product['id'] ?>" data-title="<?= htmlspecialchars(mb_strtolower($product['title'], 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>" data-product-name="<?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($product['status'], ENT_QUOTES, 'UTF-8') ?>">
          <td class="px-5 py-4"><div class="catalog-item">
            <?php $catalogImagePath = $product['image_path'] ?? ''; include APP_PATH . '/View/admin/partials/catalog_thumbnail.php'; ?>
            <strong><?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?></strong></div></td>
          <td class="px-5 py-4 whitespace-nowrap"><?= number_format((float) $product['price'], 0, ',', '.') ?> ₫</td>
          <td class="px-5 py-4"><span class="catalog-status"><?php $stockStatus = (string) $product['status']; $stockLabel = ['active'=>'Đang bán','sold'=>'Đã bán','pending'=>'Chờ duyệt','reject'=>'Từ chối','inactive'=>'Ẩn','hidden'=>'Ẩn'][$stockStatus] ?? $stockStatus; if (in_array($stockStatus, ['active', 'sold'], true) && (int) $product['stock_quantity'] <= 0) $stockLabel = 'Hết hàng'; echo htmlspecialchars($stockLabel, ENT_QUOTES, 'UTF-8'); ?></span></td>
          <td class="px-5 py-4"><input aria-label="Tồn kho <?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?>" class="stock-quantity rounded-lg border border-slate-300 px-3 py-2 focus:border-emerald-700 focus:outline-none" type="number" min="0" value="<?= (int) $product['stock_quantity'] ?>" data-original="<?= (int) $product['stock_quantity'] ?>"></td>
          <td class="px-5 py-4"><a class="mr-2 text-xs font-semibold text-emerald-800 underline" href="<?= htmlspecialchars(BASE_URL . 'admin/stock?edit=' . (int) $product['id'], ENT_QUOTES, 'UTF-8') ?>">Chỉnh sửa</a><button type="button" class="stock-save rounded-lg bg-emerald-800 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-900" data-product-id="<?= (int) $product['id'] ?>">Lưu tồn kho</button></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$products): ?><tr><td colspan="5" class="px-5 py-12 text-center text-slate-500"><?= $lowStockOnly ? 'Không có sản phẩm nào tồn kho dưới 5.' : 'Chưa có sản phẩm. ' ?><?php if (!$lowStockOnly): ?><a class="font-semibold text-emerald-800" href="<?= htmlspecialchars(BASE_URL . 'sell', ENT_QUOTES, 'UTF-8') ?>">Thêm sản phẩm đầu tiên</a>.<?php endif; ?></td></tr><?php endif; ?>
      </tbody></table></div>
    <?php if ($pageCount > 1): $stockBase = ['page'=>'stock','keyword'=>$keyword,'low'=>$lowStockOnly ? '1' : null,'sort'=>$sort,'dir'=>$direction]; ?><nav aria-label="Phân trang tồn kho"><span>Trang <?= (int) $page ?> / <?= (int) $pageCount ?></span><?php if ($page > 1): $stockBase['p'] = $page - 1; ?><a href="<?= htmlspecialchars(BASE_URL . 'public/admin/index.php?' . http_build_query($stockBase), ENT_QUOTES, 'UTF-8') ?>">Trước</a><?php endif; ?><?php if ($page < $pageCount): $stockBase['p'] = $page + 1; ?><a href="<?= htmlspecialchars(BASE_URL . 'public/admin/index.php?' . http_build_query($stockBase), ENT_QUOTES, 'UTF-8') ?>">Sau</a><?php endif; ?></nav><?php endif; ?>
  </div>
<script src="<?= htmlspecialchars(assetUrl('assets/js/admin-product-photos.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script><script src="<?= htmlspecialchars(assetUrl('assets/js/admin-stock.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</div>
<?php include APP_PATH . '/View/admin/layouts/AdminFooter.php'; ?>
