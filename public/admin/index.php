<?php
require_once __DIR__ . '/../../config/config.php';
require_once APP_PATH . '/Controllers/auth_helper.php';

// Xác thực admin trực tiếp từ CSDL thay vì tin cậy SESSION cũ
requireAdmin();

// Xác định trang hiện tại qua tham số ?page=
$page = $_GET['page'] ?? $_POST['page'] ?? 'dashboard';

// Ánh xạ tên page -> file view tương ứng
$routes = [
    'dashboard' => APP_PATH . '/View/admin/DashboardView.php',
    'products' => APP_PATH . '/View/admin/manage_products.php',
    'stock' => APP_PATH . '/View/admin/stock.php',
    'payments' => APP_PATH . '/View/admin/PaymentsView.php',
    'orders' => APP_PATH . '/View/admin/PaymentsView.php',
    'admin_logs' => APP_PATH . '/View/admin/AdminLogsView.php',
    'coupons' => APP_PATH . '/View/admin/coupons.php',
];

if ($page === 'users') {
    http_response_code(404);
    echo '<h1>404 - Trang quản trị không tồn tại</h1>';
    exit;
}

// Nếu không tồn tại route, đưa về dashboard (hoặc có thể hiển thị 404 riêng)
if (!array_key_exists($page, $routes)) {
    $page = 'dashboard';
}

$viewFile = $routes[$page];

if (!file_exists($viewFile)) {
    http_response_code(404);
    echo '<h1>404 - Trang quản trị không tồn tại</h1>';
    exit;
}

// Biến $currentAdminPage có thể dùng trong layout (highlight menu, breadcrumb, ...)
$currentAdminPage = $page;

require $viewFile;
