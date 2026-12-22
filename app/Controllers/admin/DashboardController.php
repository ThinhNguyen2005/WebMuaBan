<?php
// app/Controllers/admin/DashboardController.php

// Suppress all error output - we'll handle errors as JSON
error_reporting(0);
ini_set('display_errors', 0);

// Start output buffering to prevent any accidental output
ob_start();

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../Models/admin/AdminRevenueModel.php';

// Clear any output that may have been generated
while (ob_get_level() > 0) {
    ob_end_clean();
}

// Set JSON header
header('Content-Type: application/json; charset=utf-8');

// Check admin permission via DB
requireAdminJson();

$action = $_GET['action'] ?? '';

try {
    if ($action === 'get_stats') {
        $period = $_GET['period'] ?? 'month';
        $year = $_GET['year'] ?? date('Y');
        $orderStatus = $_GET['status'] ?? 'all';
        
        $data = getStatsData($pdo, $period, $year, $orderStatus);
        echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        
    } elseif ($action === 'get_years') {
        $years = getAvailableYears($pdo);
        echo json_encode(['success' => true, 'years' => $years], JSON_UNESCAPED_UNICODE);
    } elseif ($action === 'metrics') {
        echo json_encode([
            'success' => true,
            'metrics' => getDashboardMetrics($pdo),
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action'], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    error_log('DashboardController error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Không thể tải dữ liệu bảng điều khiển lúc này.'], JSON_UNESCAPED_UNICODE);
}
exit;

function getDashboardMetrics(PDO $pdo): array {
    $revenue = new AdminRevenueModel($pdo);
    return [
        'total_orders' => (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn(),
        'paid_orders' => $revenue->paidOrderCount(),
        'pending_orders' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn(),
        'unread_messages' => (int) $pdo->query("SELECT COUNT(*) FROM box_chat WHERE is_read = 0")->fetchColumn(),
        'low_stock' => (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active' AND stock_quantity < 5")->fetchColumn(),
    ];
}

function getDateRange($period, $year = null) {
    return AdminRevenueModel::dateRange((string) $period, $year);
}

function getStatsData($pdo, $period, $year, $orderStatus) {
    $range = getDateRange($period, $year);
    $rangeEndExclusive = AdminRevenueModel::exclusiveEnd($range['end']);
    $revenueQuery = new AdminRevenueModel($pdo);
    
    // Build status filter
    $statusFilter = '';
    if ($orderStatus !== 'all') {
        $statusFilter = " AND status = " . $pdo->quote($orderStatus);
    }
    
    $revenue = $revenueQuery->revenue($range['start'], $rangeEndExclusive, $orderStatus === 'all' ? null : $orderStatus);
    
    // Orders count
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM orders 
        WHERE created_at >= ? AND created_at < ?
        $statusFilter
    ");
    $stmt->execute([$range['start'], $rangeEndExclusive]);
    $ordersCount = (int) $stmt->fetchColumn();
    
    // New users
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM users 
        WHERE created_at >= ? AND created_at < ?
    ");
    $stmt->execute([$range['start'], $rangeEndExclusive]);
    $newUsers = (int) $stmt->fetchColumn();
    
    // AOV (Average Order Value)
    $paidOrdersCount = $revenueQuery->paidCount($range['start'], $rangeEndExclusive, $orderStatus === 'all' ? null : $orderStatus);
    $aov = $paidOrdersCount > 0 ? $revenue / $paidOrdersCount : 0;
    
    // Get previous period for growth calculation
    $prevRange = getPreviousPeriodRange($period, $year);
    $prevRangeEndExclusive = AdminRevenueModel::exclusiveEnd($prevRange['end']);
    
    $prevRevenue = $revenueQuery->revenue($prevRange['start'], $prevRangeEndExclusive, $orderStatus === 'all' ? null : $orderStatus);
    
    $growthRate = $prevRevenue > 0 ? (($revenue - $prevRevenue) / $prevRevenue) * 100 : 0;
    
    // Orders by status
    $stmt = $pdo->prepare("
        SELECT status, COUNT(*) as count
        FROM orders
        WHERE created_at >= ? AND created_at < ?
        GROUP BY status
    ");
    $stmt->execute([$range['start'], $rangeEndExclusive]);
    $ordersByStatus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $revenueByDay = $revenueQuery->dailyRevenue($range['start'], $rangeEndExclusive, $orderStatus === 'all' ? null : $orderStatus);
    
    // Global stats (for stat cards that might stay global or need context)
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'");
    $totalUsersGlobal = (int) $stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM orders");
    $totalOrdersGlobal = (int) $stmt->fetchColumn();

    $todayRevenueGlobal = $revenueQuery->revenue(date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('tomorrow')));

    // Month-over-month growth stats
    $stmt = $pdo->query("
        SELECT COUNT(*) FROM orders 
        WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())
    ");
    $ordersThisMonth = (int) $stmt->fetchColumn();
    $stmt = $pdo->query("
        SELECT COUNT(*) FROM orders 
        WHERE YEAR(created_at) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) 
          AND MONTH(created_at) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    ");
    $ordersLastMonth = (int) $stmt->fetchColumn();
    $ordersMonthChange = $ordersLastMonth > 0 ? (($ordersThisMonth - $ordersLastMonth) / $ordersLastMonth) * 100 : 0;

    $stmt = $pdo->query("
        SELECT COUNT(*) FROM users 
        WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())
    ");
    $usersThisMonth = (int) $stmt->fetchColumn();
    $stmt = $pdo->query("
        SELECT COUNT(*) FROM users 
        WHERE YEAR(created_at) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) 
          AND MONTH(created_at) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    ");
    $usersLastMonth = (int) $stmt->fetchColumn();
    $usersMonthChange = $usersLastMonth > 0 ? (($usersThisMonth - $usersLastMonth) / $usersLastMonth) * 100 : 0;

    $topProducts = getTopProducts($pdo, $range['start'], $rangeEndExclusive, 20);
    $topCustomers = getTopCustomers($pdo, $range['start'], $rangeEndExclusive, 5);
    $returnRate = getReturnRate($pdo, $range['start'], $rangeEndExclusive);
    $recentOrders = getRecentOrdersDetailed($pdo, 10);
    
    return [
        'revenue' => $revenue,
        'orders_count' => $ordersCount,
        'paid_orders_count' => $paidOrdersCount,
        'new_users' => $newUsers,
        'aov' => $aov,
        'growth_rate' => $growthRate,
        'previous_revenue' => $prevRevenue,
        'today_revenue' => $todayRevenueGlobal,
        'total_orders' => $totalOrdersGlobal,
        'total_users' => $totalUsersGlobal,
        'orders_month_change' => $ordersMonthChange,
        'new_users_month_change' => $usersMonthChange,
        'month_revenue_change' => $growthRate, // If period is month, this matches
        'orders_by_status' => $ordersByStatus,
        'revenue_by_day' => $revenueByDay,
        'top_products' => $topProducts,
        'top_customers' => $topCustomers,
        'return_rate' => $returnRate,
        'recent_orders' => $recentOrders,
        'period' => $period,
        'year' => $year,
        'range' => $range,
        'status_filter' => $orderStatus
    ];
}

function getPreviousPeriodRange($period, $year) {
    return AdminRevenueModel::previousDateRange((string) $period, $year);
}

function getAvailableYears($pdo) {
    $stmt = $pdo->query("
        SELECT DISTINCT YEAR(created_at) as year 
        FROM orders 
        ORDER BY year DESC
    ");
    $years = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Add current year if not in list
    $currentYear = (int) date('Y');
    if (!in_array($currentYear, $years)) {
        array_unshift($years, $currentYear);
    }
    
    return $years;
}

// Get top selling products
function getTopProducts($pdo, $startDate, $endDate, $limit = 10) {
    $stmt = $pdo->prepare("
        SELECT 
            p.id,
            p.title as name,
            pi.image_path as image,
            p.price,
            p.stock_quantity,
            COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN oi.quantity ELSE 0 END), 0) as total_sold,
            COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN oi.quantity * oi.product_price ELSE 0 END), 0) as total_revenue
        FROM products p
        LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1
        INNER JOIN order_items oi ON p.id = oi.product_id
        INNER JOIN orders o ON oi.order_id = o.id AND o.created_at >= ? AND o.created_at < ? AND " . AdminRevenueModel::paidCondition('o') . "
        WHERE p.status != 'deleted'
        GROUP BY p.id, p.title, pi.image_path, p.price, p.stock_quantity
        ORDER BY total_sold DESC
        LIMIT ?
    ");
    $stmt->bindValue(1, $startDate);
    $stmt->bindValue(2, $endDate);
    $stmt->bindValue(3, max(1, min(100, (int) $limit)), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get top customers
function getTopCustomers($pdo, $startDate, $endDate, $limit = 5) {
    $stmt = $pdo->prepare("
        SELECT 
            u.id,
            u.username,
            u.email,
            u.avatar,
            COUNT(o.id) as order_count,
            COALESCE(SUM(o.total_amount), 0) as total_spent,
            MAX(o.created_at) as last_order_date
        FROM users u
        INNER JOIN orders o ON u.id = o.buyer_id
        WHERE o.created_at >= ? AND o.created_at < ?
        AND " . AdminRevenueModel::paidCondition('o') . "
        GROUP BY u.id
        ORDER BY total_spent DESC
        LIMIT ?
    ");
    $stmt->bindValue(1, $startDate);
    $stmt->bindValue(2, $endDate);
    $stmt->bindValue(3, max(1, min(100, (int) $limit)), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get return/cancellation rate
function getReturnRate($pdo, $startDate, $endDate) {
    // Total orders
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM orders 
        WHERE created_at >= ? AND created_at < ?
    ");
    $stmt->execute([$startDate, $endDate]);
    $totalOrders = (int) $stmt->fetchColumn();
    
    // Cancelled orders
    $stmt = $pdo->prepare("
        SELECT COUNT(*), COALESCE(SUM(total_amount), 0)
        FROM orders 
        WHERE created_at >= ? AND created_at < ?
        AND status = 'cancelled'
    ");
    $stmt->execute([$startDate, $endDate]);
    $result = $stmt->fetch(PDO::FETCH_NUM);
    $cancelledCount = (int) $result[0];
    $cancelledAmount = (float) $result[1];
    
    $cancelRate = $totalOrders > 0 ? ($cancelledCount / $totalOrders) * 100 : 0;
    
    return [
        'total_orders' => $totalOrders,
        'cancelled_count' => $cancelledCount,
        'cancelled_amount' => $cancelledAmount,
        'cancel_rate' => $cancelRate
    ];
}

// Get recent orders with detailed info
function getRecentOrdersDetailed($pdo, $limit = 10) {
    $stmt = $pdo->prepare("
        SELECT 
            o.id,
            o.order_number,
            o.total_amount,
            o.payment_status,
            o.status,
            o.created_at,
            o.recipient_name AS guest_name,
            u.id as user_id,
            COALESCE(NULLIF(u.username, ''), NULLIF(o.recipient_name, ''), 'Khách mua') AS username,
            u.email,
            u.avatar
        FROM orders o
        LEFT JOIN users u ON o.buyer_id = u.id
        ORDER BY o.created_at DESC, o.id DESC
        LIMIT ?
    ");
    $stmt->bindValue(1, max(1, min(100, (int) $limit)), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
