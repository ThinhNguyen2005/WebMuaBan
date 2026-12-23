<?php
$adminNavGroups = [
  'Kinh doanh' => [['dashboard', 'Tổng quan'], ['payments', 'Doanh thu']],
  'Cửa hàng' => [['products', 'Sản phẩm'], ['stock', 'Tồn kho'], ['orders', 'Đơn hàng'], ['coupons', 'Mã giảm giá']],
  'Hệ thống' => [['admin_logs', 'Lịch sử quản trị']],
];
$adminNavIcons = ['dashboard' => 'house', 'products' => 'package', 'stock' => 'boxes', 'orders' => 'shopping-bag', 'payments' => 'banknote', 'coupons' => 'ticket-percent', 'admin_logs' => 'scroll-text'];
?>
<aside class="admin-sidebar" data-admin-sidebar aria-label="Điều hướng quản trị">
  <a class="admin-brand" href="<?= BASE_URL ?>public/admin/index.php?page=dashboard">
    <span><strong>WebMuaBan</strong><small>Cửa hàng của bạn</small></span>
  </a>
  <nav id="admin-navigation" class="admin-nav">
    <?php foreach ($adminNavGroups as $groupLabel => $items): ?>
      <section class="admin-nav-group" aria-label="<?= htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8') ?>">
        <h2 class="admin-nav-label"><?= htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8') ?></h2>
        <?php foreach ($items as [$key, $label]): $active = $currentAdminPage === $key; $navHref = $key === 'stock' ? BASE_URL . 'admin/stock' : BASE_URL . 'public/admin/index.php?page=' . urlencode($key); ?>
        <a href="<?= htmlspecialchars($navHref, ENT_QUOTES, 'UTF-8') ?>" class="admin-nav-link<?= $active ? ' is-active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>><span class="admin-nav-icon" aria-hidden="true"><img src="<?= BASE_URL ?>public/assets/icons/admin/<?= $adminNavIcons[$key] ?>.svg" alt=""></span><span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span></a>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </nav>
  <div class="admin-sidebar-foot"><a href="<?= BASE_URL ?>public/index.php">← Mở cửa hàng</a></div>
</aside>
<button class="admin-scrim" type="button" aria-label="Đóng menu" data-admin-scrim hidden></button>
