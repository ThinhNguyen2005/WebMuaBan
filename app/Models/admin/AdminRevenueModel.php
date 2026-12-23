<?php
declare(strict_types=1);

final class AdminRevenueModel
{
    private const EXCLUDED_ORDER_STATUSES = "'cancelled','canceled','failed','expired','refunded','refund','reconciliation_required'";

    public function __construct(private PDO $pdo)
    {
    }

    public static function dateRange(string $period, $year = null): array
    {
        $year = $year ?? date('Y');
        switch ($period) {
            case 'today': return ['start' => date('Y-m-d 00:00:00'), 'end' => date('Y-m-d 23:59:59')];
            case 'week': return ['start' => date('Y-m-d 00:00:00', strtotime('monday this week')), 'end' => date('Y-m-d 23:59:59', strtotime('sunday this week'))];
            case 'month': return ['start' => date('Y-m-01 00:00:00'), 'end' => date('Y-m-t 23:59:59')];
            case 'year': return ['start' => "$year-01-01 00:00:00", 'end' => "$year-12-31 23:59:59"];
            case '7days': return ['start' => date('Y-m-d 00:00:00', strtotime('-6 days')), 'end' => date('Y-m-d 23:59:59')];
            case '30days': return ['start' => date('Y-m-d 00:00:00', strtotime('-29 days')), 'end' => date('Y-m-d 23:59:59')];
            default: return ['start' => date('Y-m-01 00:00:00'), 'end' => date('Y-m-t 23:59:59')];
        }
    }

    public static function previousDateRange(string $period, $year): array
    {
        switch ($period) {
            case 'today':
                $yesterday = date('Y-m-d', strtotime('-1 day'));
                return ['start' => "$yesterday 00:00:00", 'end' => "$yesterday 23:59:59"];
            case 'week':
                return ['start' => date('Y-m-d 00:00:00', strtotime('monday last week')), 'end' => date('Y-m-d 23:59:59', strtotime('sunday last week'))];
            case 'month':
            default:
                $previousMonth = date('Y-m-d', strtotime('first day of last month'));
                $previousMonthEnd = date('Y-m-t 23:59:59', strtotime('first day of last month'));
                return ['start' => "$previousMonth 00:00:00", 'end' => $previousMonthEnd];
            case 'year':
                $previousYear = (int) $year - 1;
                return ['start' => "$previousYear-01-01 00:00:00", 'end' => "$previousYear-12-31 23:59:59"];
            case '7days':
                return ['start' => date('Y-m-d 00:00:00', strtotime('-13 days')), 'end' => date('Y-m-d 23:59:59', strtotime('-7 days'))];
            case '30days':
                return ['start' => date('Y-m-d 00:00:00', strtotime('-59 days')), 'end' => date('Y-m-d 23:59:59', strtotime('-30 days'))];
        }
    }

    public static function exclusiveEnd(string $inclusiveEnd): string
    {
        return (new DateTimeImmutable($inclusiveEnd))->modify('+1 second')->format('Y-m-d H:i:s');
    }

    public static function paidCondition(string $alias = ''): string
    {
        $prefix = $alias === '' ? '' : $alias . '.';
        return $prefix . "payment_status = 'paid' AND " . $prefix . 'status NOT IN (' . self::EXCLUDED_ORDER_STATUSES . ')';
    }

    public function revenue(string $start, string $endExclusive, ?string $orderStatus = null): float
    {
        $statusFilter = $orderStatus !== null ? ' AND status = ?' : '';
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE created_at >= ? AND created_at < ? AND ' . self::paidCondition() . $statusFilter);
        $params = [$start, $endExclusive];
        if ($orderStatus !== null) $params[] = $orderStatus;
        $stmt->execute($params);
        return (float) $stmt->fetchColumn();
    }

    public function paidCount(string $start, string $endExclusive, ?string $orderStatus = null): int
    {
        $statusFilter = $orderStatus !== null ? ' AND status = ?' : '';
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM orders WHERE created_at >= ? AND created_at < ? AND ' . self::paidCondition() . $statusFilter);
        $params = [$start, $endExclusive];
        if ($orderStatus !== null) $params[] = $orderStatus;
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function paidOrderCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM orders WHERE ' . self::paidCondition())->fetchColumn();
    }

    public function dailyRevenue(string $start, string $endExclusive, ?string $orderStatus = null): array
    {
        $statusFilter = $orderStatus !== null ? ' AND status = ?' : '';
        $stmt = $this->pdo->prepare('SELECT DATE(created_at) AS date, COALESCE(SUM(total_amount), 0) AS revenue FROM orders WHERE created_at >= ? AND created_at < ? AND ' . self::paidCondition() . $statusFilter . ' GROUP BY DATE(created_at) ORDER BY date');
        $params = [$start, $endExclusive];
        if ($orderStatus !== null) $params[] = $orderStatus;
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function summary(): array
    {
        $paid = self::paidCondition();
        $valid = 'status NOT IN (' . self::EXCLUDED_ORDER_STATUSES . ')';
        $today = new DateTimeImmutable('today');
        $todayStart = $today->format('Y-m-d 00:00:00');
        $todayEnd = $today->modify('+1 day')->format('Y-m-d 00:00:00');
        $monthStart = $today->modify('first day of this month')->format('Y-m-d 00:00:00');
        $monthEnd = $today->modify('first day of next month')->format('Y-m-d 00:00:00');
        $sql = "SELECT COUNT(*) AS count,
            COALESCE(SUM(CASE WHEN $paid THEN total_amount ELSE 0 END), 0) AS revenue,
            COALESCE(SUM(CASE WHEN $paid AND created_at >= ? AND created_at < ? THEN total_amount ELSE 0 END), 0) AS today,
            COALESCE(SUM(CASE WHEN $paid AND created_at >= ? AND created_at < ? THEN total_amount ELSE 0 END), 0) AS month,
            SUM(CASE WHEN $paid THEN 1 ELSE 0 END) AS paid,
            SUM(CASE WHEN payment_status = 'pending' AND $valid THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status NOT IN ('cancelled','canceled') AND (payment_status IN ('failed','refunded') OR status IN ('failed','expired','refunded','refund','reconciliation_required')) THEN 1 ELSE 0 END) AS failed,
            SUM(CASE WHEN status IN ('cancelled','canceled') THEN 1 ELSE 0 END) AS cancelled
            FROM orders";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$todayStart, $todayEnd, $monthStart, $monthEnd]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function paymentBreakdown(): array
    {
        $sql = "SELECT CASE WHEN status IN ('cancelled','canceled') THEN 'cancelled' WHEN status IN ('failed','expired','refunded','refund','reconciliation_required') OR payment_status IN ('failed','refunded') THEN 'failed' WHEN payment_status='paid' THEN 'paid' WHEN payment_status='pending' THEN 'pending' ELSE 'other' END AS status_group, COUNT(*) AS amount FROM orders GROUP BY status_group";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findOrders(bool $isOrdersPage, string $paymentStatus, string $orderStatus, string $search, int $page, int $pageSize): array
    {
        $where = 'WHERE 1=1';
        $params = [];
        if ($isOrdersPage && $paymentStatus === 'failed') {
            $where .= " AND o.status NOT IN ('cancelled','canceled') AND (o.payment_status IN ('failed','refunded') OR o.status IN ('failed','expired','refunded','refund','reconciliation_required'))";
        } elseif ($isOrdersPage && in_array($paymentStatus, ['pending', 'paid'], true)) {
            $where .= ' AND o.payment_status = :ps';
            $params[':ps'] = $paymentStatus;
            if (in_array($paymentStatus, ['pending', 'paid'], true)) $where .= " AND o.status NOT IN (" . self::EXCLUDED_ORDER_STATUSES . ')';
        }
        if ($isOrdersPage && $orderStatus === 'cancelled') $where .= " AND o.status IN ('cancelled','canceled')";
        elseif ($isOrdersPage && in_array($orderStatus, ['pending','confirmed','shipping','delivered'], true)) {
            $where .= ' AND o.status = :os';
            $params[':os'] = $orderStatus;
        }
        if ($isOrdersPage && $search !== '') {
            $where .= ' AND (o.order_number LIKE :q_order OR u.username LIKE :q_user OR u.email LIKE :q_email OR o.recipient_name LIKE :q_recipient)';
            $params[':q_order'] = $params[':q_user'] = $params[':q_email'] = $params[':q_recipient'] = '%' . $search . '%';
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN users u ON u.id=o.buyer_id $where");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        if (!$isOrdersPage) return [[], $total];

        $offset = ($page - 1) * $pageSize;
        $stmt = $this->pdo->prepare("SELECT o.id,o.order_number,o.buyer_id,o.recipient_name,o.total_amount,o.status,o.payment_method,o.payment_status,o.inventory_state,o.created_at,o.shipping_address,o.shipping_phone,o.notes,u.username,u.email FROM orders o LEFT JOIN users u ON u.id=o.buyer_id $where ORDER BY o.created_at DESC LIMIT $pageSize OFFSET $offset");
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($orders) {
            $ids = array_column($orders, 'id');
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $itemsStmt = $this->pdo->prepare("SELECT oi.order_id, SUM(oi.quantity) item_count, GROUP_CONCAT(CONCAT(oi.product_title, ' ×', oi.quantity) ORDER BY oi.id SEPARATOR ', ') items FROM order_items oi WHERE oi.order_id IN ($marks) GROUP BY oi.order_id");
            $itemsStmt->execute($ids);
            $items = [];
            foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $item) $items[$item['order_id']] = $item;
            foreach ($orders as &$order) $order['item_summary'] = $items[$order['id']] ?? ['item_count' => 0, 'items' => ''];
            unset($order);
        }
        return [$orders, $total];
    }
}
