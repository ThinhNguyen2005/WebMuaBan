<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/Models/admin/AdminRevenueModel.php';

$t = new TestHarness();
$admin = $t->createTestUser('admin', 'active');
$adminJar = $t->newCookieJar('admin_revenue_query');
$t->loginViaHttp($admin['email'], $admin['password'], $adminJar);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$orderNumbers = [];
$baseDay = new DateTimeImmutable('today');
$start = $baseDay->modify('-2 days')->format('Y-m-d 00:00:00');
$end = $baseDay->format('Y-m-d 00:00:00');
$today = $baseDay->format('Y-m-d 12:00:00');

try {
    $model = new AdminRevenueModel($t->pdo);
    $weekRange = AdminRevenueModel::dateRange('7days');
    $weekPrevious = AdminRevenueModel::previousDateRange('7days', date('Y'));
    $t->assertEquals($baseDay->modify('-6 days')->format('Y-m-d 00:00:00'), $weekRange['start'], 'Dashboard seven-day range starts six days before today');
    $t->assertEquals($baseDay->format('Y-m-d 23:59:59'), $weekRange['end'], 'Dashboard seven-day range ends today and preserves its inclusive API boundary');
    $t->assertEquals($baseDay->modify('+1 day')->format('Y-m-d 00:00:00'), AdminRevenueModel::exclusiveEnd($weekRange['end']), 'Seven-day revenue query uses the next midnight as an exclusive boundary');
    $t->assertEquals($baseDay->modify('-13 days')->format('Y-m-d 00:00:00'), $weekPrevious['start'], 'Previous seven-day range starts thirteen days before today');
    $t->assertEquals($baseDay->modify('-7 days')->format('Y-m-d 23:59:59'), $weekPrevious['end'], 'Previous seven-day range ends six days before today');
    $monthRange = AdminRevenueModel::dateRange('month');
    $monthPrevious = AdminRevenueModel::previousDateRange('month', date('Y'));
    $yearRange = AdminRevenueModel::dateRange('year', date('Y'));
    $yearPrevious = AdminRevenueModel::previousDateRange('year', date('Y'));
    $t->assertEquals(date('Y-m-01 00:00:00'), $monthRange['start'], 'Monthly dashboard range starts on the first day');
    $t->assertEquals(date('Y-m-t 23:59:59'), $monthRange['end'], 'Monthly dashboard range ends on the final day');
    $t->assertEquals(date('Y-01-01 00:00:00'), $yearRange['start'], 'Year dashboard range starts on January first');
    $t->assertEquals(date('Y-12-31 23:59:59'), $yearRange['end'], 'Year dashboard range ends on December thirty-first');
    $previousMonth = new DateTimeImmutable('first day of last month');
    $t->assertEquals($previousMonth->format('Y-m-01 00:00:00'), $monthPrevious['start'], 'Previous month begins on its first day even after a long month');
    $t->assertEquals($previousMonth->format('Y-m-t 23:59:59'), $monthPrevious['end'], 'Previous month ends on its actual last day');
    $t->assertEquals(((int) date('Y') - 1) . '-01-01 00:00:00', $yearPrevious['start'], 'Previous year starts on January first');
    $t->assertEquals(((int) date('Y') - 1) . '-12-31 23:59:59', $yearPrevious['end'], 'Previous year ends on December thirty-first');
    $beforeSummary = $model->summary();
    $beforeBreakdown = array_column($model->paymentBreakdown(), 'amount', 'status_group');
    $beforeToday = $t->httpRequest('GET', 'app/Controllers/admin/DashboardController.php?action=get_stats&period=today&year=' . date('Y') . '&status=all', null, $adminJar);
    $beforeTodayData = json_decode($beforeToday['body'], true)['data'] ?? [];

    $fixtures = [
        ['guest_cod', null, 1200, 'delivered', 'cod', 'paid', $start],
        ['guest_vnpay', null, 2500, 'delivered', 'vnpay', 'paid', $baseDay->modify('-1 day')->format('Y-m-d 23:59:59')],
        ['cancelled_paid', null, 3000, 'cancelled', 'vnpay', 'paid', $baseDay->modify('-1 day')->format('Y-m-d 12:00:00')],
        ['failed', null, 4000, 'failed', 'vnpay', 'failed', $baseDay->modify('-1 day')->format('Y-m-d 13:00:00')],
        ['at_end', null, 5000, 'delivered', 'vnpay', 'paid', $end],
        ['today_paid', null, 700, 'delivered', 'cod', 'paid', $today],
    ];
    $insert = $t->pdo->prepare("INSERT INTO orders (order_number, buyer_id, subtotal_amount, total_amount, status, payment_method, payment_status, inventory_state, shipping_address, shipping_phone, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'committed', 'QA revenue address', '0900000000', ?, ?)");
    foreach ($fixtures as [$key, $buyerId, $amount, $status, $method, $paymentStatus, $createdAt]) {
        $number = 'QAREV-' . $suffix . '-' . $key;
        $orderNumbers[] = $number;
        $insert->execute([$number, $buyerId, $amount, $amount, $status, $method, $paymentStatus, $createdAt, $createdAt]);
    }

    $rangeRevenue = $model->revenue($start, $end);
    $t->assertEquals(3700.0, $rangeRevenue, 'Revenue includes guest COD/VNPay paid orders and excludes canceled, failed, and the exclusive period boundary');
    $t->assertEquals(2, $model->paidCount($start, $end), 'Eligible paid-order count follows revenue status and half-open date rules');
    $daily = $model->dailyRevenue($start, $end);
    $dailyTotal = array_sum(array_map(static fn(array $row): float => (float) $row['revenue'], $daily));
    $t->assertEquals($rangeRevenue, $dailyTotal, 'Payments daily series sums to the shared eligible revenue total');

    $afterSummary = $model->summary();
    $t->assertEquals((float) $beforeSummary['revenue'] + 9400.0, (float) $afterSummary['revenue'], 'Payments all-time KPI excludes canceled and failed fixtures but includes eligible guest orders');
    $afterBreakdown = array_column($model->paymentBreakdown(), 'amount', 'status_group');
    $t->assertEquals((int) ($beforeBreakdown['failed'] ?? 0) + 1, (int) ($afterBreakdown['failed'] ?? 0), 'Payment failure KPI and breakdown both classify the failed fixture once');
    $t->assertEquals((int) ($beforeBreakdown['cancelled'] ?? 0) + 1, (int) ($afterBreakdown['cancelled'] ?? 0), 'Canceled and failed status buckets do not double-count canceled orders');
    $afterToday = $t->httpRequest('GET', 'app/Controllers/admin/DashboardController.php?action=get_stats&period=today&year=' . date('Y') . '&status=all', null, $adminJar);
    $afterTodayData = json_decode($afterToday['body'], true)['data'] ?? [];
    $t->assertEquals(200, $afterToday['status'], 'Dashboard today revenue endpoint remains available to admin');
    $t->assertEquals((float) ($beforeTodayData['revenue'] ?? 0) + 5700.0, (float) ($afterTodayData['revenue'] ?? -1), 'Dashboard and Payments use the same eligible paid revenue rule and date boundary');
} finally {
    if ($orderNumbers) {
        $marks = implode(',', array_fill(0, count($orderNumbers), '?'));
        $t->pdo->prepare("DELETE FROM orders WHERE order_number IN ($marks)")->execute($orderNumbers);
    }
    $t->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$admin['id']]);
}

$t->summary('AdminRevenueQueryTest');
