<?php
require_once __DIR__ . '/../../../config/config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ' . BASE_URL . 'admin/login');
    exit;
}

$isOrdersPage = ($_GET['page'] ?? 'payments') === 'orders';
$currentAdminPage = $isOrdersPage ? 'orders' : 'payments';
$pageTitle = $isOrdersPage ? 'Quản lý đơn hàng' : 'Doanh thu';
$baseUrl = BASE_URL . 'public/admin/index.php';
$esc = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$paymentStatus = is_string($_GET['payment_status'] ?? null) ? $_GET['payment_status'] : '';
$orderStatus = is_string($_GET['order_status'] ?? null) ? $_GET['order_status'] : '';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$range = in_array((int)($_GET['range'] ?? 7), [7, 30, 90], true) ? (int)($_GET['range'] ?? 7) : 7;
$from = (new DateTimeImmutable('today'))->modify('-' . ($range - 1) . ' days');
$orders = $revenueByDay = [];
$paymentBreakdown = [];
$summary = ['revenue' => 0, 'today' => 0, 'month' => 0, 'count' => 0, 'paid' => 0, 'pending' => 0, 'failed' => 0, 'cancelled' => 0];
$page = max(1, (int)($_GET['p'] ?? 1));
$pageSize = 30;
$orderTotal = 0;
$loadError = false;
try {
    require_once APP_PATH . '/Models/admin/AdminRevenueModel.php';
    $revenueModel = new AdminRevenueModel($pdo);
    $row = $revenueModel->summary();
    foreach ($summary as $key => $_) $summary[$key] = (float)($row[$key] ?? 0);
    $paymentBreakdown = $revenueModel->paymentBreakdown();

    $endExclusive = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    foreach ($revenueModel->dailyRevenue($from->format('Y-m-d'), $endExclusive) as $r) $revenueByDay[$r['date']] = (float)$r['revenue'];

    [$orders, $orderTotal] = $revenueModel->findOrders($isOrdersPage, $paymentStatus, $orderStatus, $search, $page, $pageSize);
} catch (Throwable $e) {
    error_log('Admin order/revenue view error: ' . $e->getMessage());
    $loadError = true;
}

$labels = $values = [];
for ($i = 0; $i < $range; $i++) {
    $day = $from->modify('+' . $i . ' days')->format('Y-m-d');
    $labels[] = $day;
    $values[] = $revenueByDay[$day] ?? 0;
}
$orderLabel = static function ($status): string {
    return ['pending'=>'Chờ xử lý','confirmed'=>'Đã xác nhận','shipping'=>'Đang giao','delivered'=>'Đã giao','success'=>'Thành công','completed'=>'Hoàn thành','failed'=>'Thất bại','cancelled'=>'Đã hủy','canceled'=>'Đã hủy','expired'=>'Hết hạn','reconciliation_required'=>'Cần đối soát'][strtolower((string)$status)] ?? 'Không rõ';
};
$paymentLabel = static function ($status, $method = '', $buyerId = null): string {
    if (strtolower((string)$status) === 'pending') {
        if ($method === 'cod') return empty($buyerId) ? 'Khách · COD · Thu khi nhận' : 'COD · Chưa thu tiền';
        if ($method === 'vnpay') return empty($buyerId) ? 'Khách · VNPay · Chờ thanh toán' : 'VNPay · Chờ thanh toán';
    }
    return ['pending'=>'Chờ thanh toán','paid'=>'Đã thanh toán','success'=>'Đã thanh toán','failed'=>'Thanh toán thất bại','refunded'=>'Đã hoàn tiền','cancelled'=>'Đã hủy','other'=>'Khác'][strtolower((string)$status)] ?? 'Không rõ';
};
include APP_PATH . '/View/admin/layouts/AdminHeader.php';
?>
<link rel="stylesheet" href="<?php echo $esc(assetUrl('assets/css/admin-orders-revenue.css')); ?>">
<section class="or-page">
  <header class="or-heading"><div><h1><?php echo $isOrdersPage ? 'Đơn hàng' : 'Doanh thu'; ?></h1><p><?php echo $isOrdersPage ? 'Theo dõi từng đơn và cập nhật trạng thái giao hàng.' : 'Doanh thu ghi nhận từ đơn đã thanh toán, trừ đơn hủy và hoàn tiền.'; ?></p></div></header>
  <?php if ($loadError): ?><p class="or-error" role="alert">Không tải được dữ liệu. Hãy thử tải lại trang.</p><?php endif; ?>
  <?php if ($isOrdersPage): ?>
  <?php if (!$loadError): ?><div class="or-stats"><article><span>Tất cả đơn</span><strong><?php echo number_format($summary['count']); ?></strong></article><article><span>Đã thanh toán</span><strong><?php echo number_format($summary['paid']); ?></strong></article><article><span>Chờ thanh toán</span><strong><?php echo number_format($summary['pending']); ?></strong></article><article><span>Đã hủy</span><strong><?php echo number_format($summary['cancelled']); ?></strong></article></div><?php endif; ?>
  <form class="or-filters" method="get"><input type="hidden" name="page" value="orders"><label>Tìm đơn hoặc khách<input type="search" name="q" value="<?php echo $esc($search); ?>" placeholder="Mã đơn, tên khách, email"></label><label>Trạng thái thanh toán<select name="payment_status"><option value="">Tất cả</option><?php foreach (['pending'=>'Chờ thanh toán','paid'=>'Đã thanh toán','failed'=>'Thất bại'] as $key=>$label): ?><option value="<?php echo $key; ?>" <?php echo $paymentStatus===$key?'selected':''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></label><label>Trạng thái đơn hàng<select name="order_status"><option value="">Tất cả trạng thái</option><?php foreach (['pending'=>'Chờ xử lý','confirmed'=>'Đã xác nhận','shipping'=>'Đang giao','delivered'=>'Đã giao','cancelled'=>'Đã hủy'] as $key=>$label): ?><option value="<?php echo $key; ?>" <?php echo $orderStatus===$key?'selected':''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></label><button type="submit">Lọc đơn</button><a href="<?php echo $esc($baseUrl); ?>?page=orders">Xóa lọc</a></form>
  <div class="or-orders"><?php if (!$orders): ?><p class="or-empty">Không tìm thấy đơn hàng phù hợp.</p><?php else: foreach ($orders as $order): $nextStatus = ['pending'=>'confirmed','confirmed'=>'shipping','shipping'=>'delivered'][$order['status'] ?? ''] ?? null; $nextLabel = ['confirmed'=>'Xác nhận','shipping'=>'Giao hàng','delivered'=>'Đã giao'][$nextStatus ?? ''] ?? ''; $codPaid = ($order['status']??'')==='delivered' && ($order['payment_method']??'')==='cod' && ($order['payment_status']??'')==='pending'; $displayPaymentLabel = in_array(($order['status'] ?? ''), ['cancelled','canceled'], true) && ($order['payment_status'] ?? '') === 'pending' ? 'Chưa thu tiền' : $paymentLabel($order['payment_status'], $order['payment_method'], $order['buyer_id']); ?>
    <article class="or-order"><div class="or-order-top"><div><strong><?php echo $esc($order['order_number']); ?></strong><span><?php echo $esc(date('d/m/Y · H:i', strtotime($order['created_at']))); ?></span></div><b><?php echo number_format((float)$order['total_amount'],0,',','.'); ?> ₫</b></div><div class="or-order-customer"><span><?php echo $esc($order['username'] ?: ($order['recipient_name'] ?: 'Khách hàng')); ?></span><?php if (!empty($order['email'])): ?><span><?php echo $esc($order['email']); ?></span><?php elseif (empty($order['username'])): ?><span>Khách đặt hàng</span><?php endif; ?></div><p class="or-items"><b><?php echo (int)$order['item_summary']['item_count']; ?> sản phẩm</b> · <?php echo $esc($order['item_summary']['items'] ?: 'Không có thông tin sản phẩm'); ?></p><div class="or-order-bottom"><div><span class="or-pill status-<?php echo $esc($order['status']); ?>"><?php echo $esc($orderLabel($order['status'])); ?></span><span class="or-pill pay-<?php echo $esc($order['payment_status']); ?>"><?php echo $esc($displayPaymentLabel); ?></span></div><div><?php if (($order['payment_method']??'')==='cod' && ($order['payment_status']??'')==='pending' && in_array(($order['status']??''), ['pending','confirmed'], true)): ?><button class="admin-order-transition" data-order-id="<?php echo (int)$order['id']; ?>" data-next-status="cancelled">Hủy đơn</button><?php endif; ?><?php if ($codPaid): ?><button class="admin-order-transition" data-order-id="<?php echo (int)$order['id']; ?>" data-next-status="mark_cod_paid">Xác nhận đã thu tiền</button><?php elseif ($nextStatus && (($order['payment_status']??'')==='paid' || ($order['payment_method']??'')==='cod')): ?><button class="admin-order-transition" data-order-id="<?php echo (int)$order['id']; ?>" data-next-status="<?php echo $esc($nextStatus); ?>"><?php echo $esc($nextLabel); ?></button><?php elseif ($nextStatus): ?><span class="or-muted">Chờ thanh toán</span><?php elseif (in_array(($order['status']??''), ['cancelled','canceled'], true)): ?><span class="or-muted">Đơn đã hủy</span><?php elseif (in_array(($order['status']??''), ['failed','expired'], true)): ?><span class="or-muted">Không thể xử lý</span><?php else: ?><span class="or-muted">Đã xử lý</span><?php endif; ?></div></div><details class="or-details"><summary>Thông tin giao nhận</summary><div><span><b>Điện thoại:</b> <?php echo $esc($order['shipping_phone'] ?: 'Chưa có'); ?></span><span><b>Địa chỉ:</b> <?php echo $esc($order['shipping_address'] ?: 'Chưa có'); ?></span><span><b>Thanh toán:</b> <?php echo $esc(strtoupper((string)$order['payment_method'])); ?></span><span><b>Ghi chú:</b> <?php echo $esc($order['notes'] ?: 'Không có'); ?></span></div></details></article>
  <?php endforeach; endif; ?></div><?php if ($orderTotal > $pageSize): ?><nav class="or-pagination" aria-label="Phân trang đơn hàng"><?php $pageCount = (int)ceil($orderTotal / $pageSize); $pages = array_unique(array_filter([1, $page-1, $page, $page+1, $pageCount], static fn($n) => $n >= 1 && $n <= $pageCount)); sort($pages); $previous=0; foreach ($pages as $n): if ($previous && $n > $previous + 1): ?><span aria-hidden="true">…</span><?php endif; ?><a aria-label="Trang <?php echo $n; ?>" <?php echo $n===$page?'aria-current="page"':''; ?> class="<?php echo $n===$page?'active':''; ?>" href="<?php echo $esc($baseUrl); ?>?page=orders&amp;p=<?php echo $n; ?>&amp;q=<?php echo rawurlencode($search); ?>&amp;payment_status=<?php echo rawurlencode($paymentStatus); ?>&amp;order_status=<?php echo rawurlencode($orderStatus); ?>"><?php echo $n; ?></a><?php $previous=$n; endforeach; ?></nav><?php endif; ?>
  <?php else: ?>
  <?php if (!$loadError): ?><div class="or-stats"><article class="or-feature"><span>Tổng doanh thu</span><strong><?php echo number_format($summary['revenue'],0,',','.'); ?> ₫</strong><small>Đơn đã thanh toán hợp lệ</small></article><article><span>Hôm nay</span><strong><?php echo number_format($summary['today'],0,',','.'); ?> ₫</strong></article><article><span>Tháng này</span><strong><?php echo number_format($summary['month'],0,',','.'); ?> ₫</strong></article><article><span>Đã thanh toán</span><strong><?php echo number_format($summary['paid']); ?> đơn</strong></article></div><?php endif; ?>
  <section class="or-chart"><div class="or-chart-heading"><div><h2>Doanh thu theo ngày</h2><p>Đơn đã thanh toán · ngày không có doanh thu bằng 0.</p></div><form method="get"><input type="hidden" name="page" value="payments"><label for="or-range">Khoảng thời gian</label><select id="or-range" name="range" onchange="this.form.submit()"><?php foreach ([7=>'7 ngày',30=>'30 ngày',90=>'90 ngày'] as $days=>$label): ?><option value="<?php echo $days; ?>" <?php echo $range===$days?'selected':''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></form></div><div class="or-chart-wrap"><canvas id="orRevenueChart" aria-label="Biểu đồ doanh thu theo ngày bằng đồng Việt Nam" role="img"></canvas><p id="or-chart-fallback" class="or-muted" role="status" hidden>Biểu đồ không tải được. Dữ liệu theo ngày vẫn có trong bảng bên dưới.</p></div><details class="or-data"><summary>Xem doanh thu từng ngày</summary><table><thead><tr><th>Ngày</th><th>Doanh thu</th></tr></thead><tbody><?php foreach ($labels as $i=>$day): ?><tr><td><?php echo $esc(date('d/m/Y', strtotime($day))); ?></td><td><?php echo number_format((float)$values[$i],0,',','.'); ?> ₫</td></tr><?php endforeach; ?></tbody></table></details><p class="or-chart-total">Tổng trong kỳ <strong><?php echo number_format(array_sum($values),0,',','.'); ?> ₫</strong></p><section class="or-breakdown"><h3>Trạng thái thanh toán</h3><?php $statusTotal=max(1,array_sum(array_map(static fn($item)=>(int)$item['amount'],$paymentBreakdown))); foreach ($paymentBreakdown as $item): $pct=(int)round(((int)$item['amount']/$statusTotal)*100); ?><div class="or-break-row"><span><?php echo $esc($paymentLabel($item['status_group'])); ?></span><div><i style="width:<?php echo $pct; ?>%"></i></div><b><?php echo (int)$item['amount']; ?></b></div><?php endforeach; ?></section></section>
  <?php endif; ?>
</section>
<?php if (!$isOrdersPage): ?><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js" integrity="sha384-Sse/HDqcypGpyTDpvZOJNnG0TT3feGQUkF9H+mnRvic+LjR+K1NhTt8f51KIQ3v3" crossorigin="anonymous"></script><?php endif; ?>
<script src="<?php echo $esc(assetUrl('assets/js/admin-orders-revenue.js')); ?>" defer></script>
<script>window.adminOrderStatusUrl=<?php echo json_encode(BASE_URL.'api/admin/orders/status'); ?>;<?php if (!$isOrdersPage): ?>window.adminRevenueSeries=<?php echo json_encode(['labels'=>$labels,'values'=>$values], JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP); ?>;<?php endif; ?></script>
<?php include APP_PATH . '/View/admin/layouts/AdminFooter.php'; ?>
