<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../Controllers/auth_helper.php';
requireAdmin();
require_once __DIR__ . '/../../Models/product/CategoryModel.php';
$currentAdminPage = 'products';
$pageTitle = 'Thêm sản phẩm';
$categoryModel = new CategoryModel();
$categories = method_exists($categoryModel, 'getAllActive') ? $categoryModel->getAllActive() : $categoryModel->getAll();
include APP_PATH . '/View/admin/layouts/AdminHeader.php';
?>
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-products.css'), ENT_QUOTES, 'UTF-8') ?>">
<header class="catalog-heading"><div><h1>Thêm sản phẩm vào danh mục</h1><p>Nhập thông tin để đưa sản phẩm vào danh mục.</p></div><a class="catalog-secondary" href="<?= htmlspecialchars(BASE_URL . 'public/admin/index.php?page=products', ENT_QUOTES, 'UTF-8') ?>">Quay lại danh sách</a></header>
<form id="sellForm" class="catalog-panel catalog-form" method="POST" action="<?= htmlspecialchars(BASE_URL . 'api/sell/create', ENT_QUOTES, 'UTF-8') ?>" enctype="multipart/form-data"><?php if(function_exists('csrfField')) echo csrfField(); ?>
<label>Tên sản phẩm<input type="text" name="title" required></label><label>Danh mục<select name="category_id" required><option value="">Chọn danh mục</option><?php foreach($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label><label>Giá bán (VNĐ)<input type="text" id="price" name="price" placeholder="Ví dụ: 500.000" required></label><label>Tồn kho<input type="number" name="stock_quantity" min="0" value="1" required></label><label class="catalog-form-wide">Mô tả<textarea name="description" rows="5" required></textarea></label>
<div class="catalog-form-wide catalog-photo-field"><label for="main_image">Ảnh đại diện <span>(bắt buộc)</span></label><p id="main-image-help" class="catalog-photo-help">JPG, PNG, GIF hoặc WEBP · tối đa 5 MB. Chọn ảnh chính để xem trước trước khi xuất bản.</p><input id="main_image" data-photo-preview="main-image-preview" type="file" name="main_image" accept="image/jpeg,image/png,image/gif,image/webp" required aria-describedby="main-image-help main-image-error"><p id="main-image-error" class="catalog-photo-error" role="alert"></p><div id="main-image-preview" class="catalog-photo-preview" aria-live="polite"><p class="catalog-photo-empty">Chưa chọn ảnh đại diện.</p></div></div>
<div class="catalog-form-wide catalog-photo-field"><label for="images_desc">Ảnh mô tả <span>(tối đa 3 ảnh, mỗi ảnh tối đa 5 MB)</span></label><p id="images-desc-help" class="catalog-photo-help">JPG, PNG, GIF hoặc WEBP. Có thể chọn thêm ảnh và bỏ từng ảnh khỏi danh sách xem trước.</p><input type="file" id="images_desc" name="images[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple aria-describedby="images-desc-help images_desc_error"><span id="images_desc_error" class="catalog-photo-error" role="alert"></span><div id="images_desc_preview" class="catalog-form-wide" aria-live="polite"></div></div><div class="catalog-form-actions"><button class="catalog-primary" type="submit">Xuất bản sản phẩm</button><a class="catalog-secondary" href="<?= htmlspecialchars(BASE_URL . 'public/admin/index.php?page=products', ENT_QUOTES, 'UTF-8') ?>">Hủy</a></div></form>
<script>window.userId=<?= (int)$_SESSION['user_id'] ?>;</script><script src="<?= htmlspecialchars(assetUrl('assets/js/admin-product-photos.js'), ENT_QUOTES, 'UTF-8') ?>"></script><script src="<?= htmlspecialchars(assetUrl('assets/js/sell.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<?php include APP_PATH . '/View/admin/layouts/AdminFooter.php'; ?>
