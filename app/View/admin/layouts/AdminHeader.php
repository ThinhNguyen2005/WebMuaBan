<?php
require_once __DIR__ . '/../../../../config/config.php';
require_once APP_PATH . '/Controllers/auth_helper.php';
requireAdmin();
$pageTitle = $pageTitle ?? 'Tổng quan';
$currentAdminPage = $currentAdminPage ?? ($_GET['page'] ?? 'dashboard');
$adminName = $_SESSION['username'] ?? 'Quản trị viên';
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> · WebMuaBan</title>
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-style.css'), ENT_QUOTES, 'UTF-8') ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-shell.css'), ENT_QUOTES, 'UTF-8') ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-type.css'), ENT_QUOTES, 'UTF-8') ?>">
  <?php if (!in_array($currentAdminPage, ['dashboard', 'orders', 'payments', 'products', 'stock'], true)): ?><script src="https://cdn.tailwindcss.com"></script><?php endif; ?>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <?php if (!in_array($currentAdminPage, ['dashboard', 'orders', 'payments', 'products', 'stock'], true)): ?><script src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js" defer></script><?php endif; ?>
  <script>window.baseUrl = <?= json_encode(BASE_URL) ?>;</script>
  <?php
  if (!isset($themeRenderer)) { require_once APP_PATH . '/Components/admin/AdminThemeRenderer.php'; $themeRenderer = new AdminThemeRenderer(); }
  if (!in_array($currentAdminPage, ['dashboard', 'orders', 'payments', 'products', 'stock'], true)) $themeRenderer->renderThemeStyles();
  ?>
</head>
<body class="admin-shell<?= in_array($currentAdminPage, ['coupons', 'admin_logs'], true) ? ' admin-shell-secondary' : '' ?>">
<div class="admin-app">
  <?php include APP_PATH . '/View/admin/layouts/AdminSidebar.php'; ?>
  <div class="admin-workspace">
    <header class="admin-topbar">
        <button class="admin-menu-toggle" type="button" aria-label="Mở menu" aria-expanded="false" aria-controls="admin-navigation" data-admin-menu-toggle><span aria-hidden="true"><img src="<?= BASE_URL ?>public/assets/icons/admin/menu.svg" alt=""></span></button>
      <div class="admin-topbar-title"><span>Cửa hàng · Quản trị</span><strong><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></strong></div>
      <div class="admin-account">
        <button class="admin-account-button" type="button" aria-label="Mở menu tài khoản quản trị của <?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?>" aria-haspopup="menu" aria-controls="adminAccountMenu" aria-expanded="false" data-account-toggle>
          <span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($adminName, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
          <span class="admin-account-name"><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></span><img class="admin-account-chevron" src="<?= BASE_URL ?>public/assets/icons/admin/chevron-down.svg" alt="" aria-hidden="true">
        </button>
        <div class="admin-account-menu" id="adminAccountMenu" role="menu" aria-label="Tài khoản quản trị" data-account-menu hidden>
          <strong role="presentation"><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong>
          <a role="menuitem" href="<?= BASE_URL ?>public/index.php">Về trang cửa hàng</a>
          <form method="POST" action="<?= BASE_URL ?>logout"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRF(), ENT_QUOTES, 'UTF-8') ?>"><button role="menuitem" type="submit">Đăng xuất</button></form>
        </div>
      </div>
    </header>
    <main class="admin-main admin-content">
