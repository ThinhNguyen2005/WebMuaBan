<?php
require_once __DIR__ . '/../../Services/GuestOrderLookupService.php';

final class GuestOrderLookupController
{
    public function __construct(private PDO $pdo) {}

    public function handle(): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            $this->render();
            return;
        }
        $number = trim((string) ($_POST['order_number'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        try {
            $limit = $this->pdo->prepare("SELECT COUNT(*) FROM rate_limits WHERE action = 'guest_order_lookup' AND ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
            $limit->execute([$ip]);
            if ((int) $limit->fetchColumn() >= 8 || strlen($number) > 64 || strlen($phone) > 32) {
                http_response_code(429);
                $this->render('Không tìm thấy đơn hàng phù hợp. Vui lòng thử lại sau.');
                return;
            }
            $log = $this->pdo->prepare("INSERT INTO rate_limits (action, identifier, ip_address, created_at) VALUES ('guest_order_lookup', ?, ?, NOW())");
            $log->execute([hash('sha256', $ip), $ip]);
        } catch (Throwable $e) {
            error_log('Guest order lookup rate limit failed: ' . $e->getMessage());
            http_response_code(503);
            $this->render('Tạm thời không thể tra cứu đơn hàng. Vui lòng thử lại sau.');
            return;
        }
        $order = (new GuestOrderLookupService($this->pdo))->lookup($number, $phone);
        if (!$order) {
            http_response_code(404);
            $this->render('Không tìm thấy đơn hàng phù hợp. Kiểm tra lại mã đơn và số điện thoại.');
            return;
        }
        $this->render('', $order);
    }

    private function render(string $error = '', ?array $order = null): void
    {
        require_once APP_PATH . '/Components/header/GreenHeader.php';
        require_once APP_PATH . '/Components/footer/Footer.php';
        $esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $statusLabels = ['pending' => 'Chờ xác nhận', 'processing' => 'Đang xử lý', 'confirmed' => 'Đã xác nhận', 'shipped' => 'Đang giao hàng', 'delivered' => 'Đã giao hàng', 'completed' => 'Hoàn tất', 'cancelled' => 'Đã hủy', 'canceled' => 'Đã hủy', 'expired' => 'Hết hạn'];
        $paymentLabels = ['pending' => 'Chưa thanh toán', 'paid' => 'Đã thanh toán', 'failed' => 'Thanh toán thất bại', 'refunded' => 'Đã hoàn tiền'];
        ?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?><link rel="icon" type="image/svg+xml" href="<?= $esc(assetUrl('assets/images/favicon.svg')) ?>"><title>Tra cứu đơn hàng - WebMuaBan</title><link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/green-shell.css'), ENT_QUOTES, 'UTF-8') ?>"><link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/green-shop.css'), ENT_QUOTES, 'UTF-8') ?>"><link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/guest-order-lookup.css'), ENT_QUOTES, 'UTF-8') ?>"></head><body class="green-shop"><?php renderGreenHeader([], 0); ?><main id="main-content" class="lookup-card"><p class="lookup-eyebrow">Hỗ trợ khách hàng</p><h1>Tra cứu đơn hàng</h1><p>Nhập mã đơn hàng và số điện thoại bạn đã dùng khi đặt hàng.</p><?php if ($error !== ''): ?><p class="lookup-alert lookup-error" role="alert"><?= $esc($error) ?></p><?php endif; ?><?php if ($order): ?><section class="lookup-alert" aria-live="polite"><h2>Đơn <?= $esc((string) $order['order_number']) ?></h2><p>Trạng thái đơn hàng: <?= $esc($statusLabels[strtolower((string) $order['status'])] ?? 'Đang cập nhật') ?></p><p>Thanh toán: <?= $esc($paymentLabels[strtolower((string) $order['payment_status'])] ?? 'Đang cập nhật') ?></p></section><?php endif; ?><form class="lookup-form" method="post" action="<?= htmlspecialchars(BASE_URL . 'order-lookup', ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= $esc(function_exists('generateCSRFToken') ? generateCSRFToken() : '') ?>"><div class="lookup-field"><label for="order_number">Mã đơn hàng</label><input id="order_number" name="order_number" required maxlength="64" autocomplete="off" aria-describedby="order-number-help"><small id="order-number-help">Bạn có thể xem mã đơn trên màn hình xác nhận sau khi đặt hàng.</small></div><div class="lookup-field"><label for="phone">Số điện thoại nhận hàng</label><input id="phone" name="phone" type="tel" autocomplete="tel" required maxlength="32"></div><button type="submit">Tra cứu đơn hàng</button></form><p class="lookup-home"><a href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>">Về trang chủ</a></p></main><?php footer(); ?></body></html><?php
    }
}
