<?php
// Check if session already started before starting a new one
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Sử dụng đường dẫn tuyệt đối thay vì tương đối để tránh lỗi khi được gọi từ router
$config_path = __DIR__ . '/../../../config/config.php';
require_once($config_path);
require_once(__DIR__ . '/../../helpers.php'); // For helper functions
require_once __DIR__ . '/../../Components/header/GreenHeader.php';
require_once __DIR__ . '/../../Components/footer/Footer.php';

// Retrieve VNPAY parameters from URL
$vnp_TxnRef = htmlspecialchars($_GET['vnp_TxnRef'] ?? 'N/A');
$vnp_Amount = htmlspecialchars($_GET['vnp_Amount'] ?? '0');
$vnp_OrderInfo = htmlspecialchars($_GET['vnp_OrderInfo'] ?? 'N/A');
$vnp_ResponseCode = htmlspecialchars($_GET['vnp_ResponseCode'] ?? 'N/A');
$vnp_TransactionNo = htmlspecialchars($_GET['vnp_TransactionNo'] ?? 'N/A');
$vnp_BankCode = htmlspecialchars($_GET['vnp_BankCode'] ?? 'N/A');
$vnp_PayDate = htmlspecialchars($_GET['vnp_PayDate'] ?? 'N/A');

// Custom parameters we added in return.php
$payment_status_message = (string) ($_GET['payment_status_message'] ?? 'Không có thông tin trạng thái.');
$payment_successful = false;
$orderPlaced = false;
$orderNumber = (string) ($_GET['app_order_id'] ?? $_GET['vnp_TxnRef'] ?? '');
$order = null;
if ($orderNumber !== '') {
    if (!empty($_SESSION['user_id'])) {
        $orderStmt = $pdo->prepare('SELECT order_number, total_amount, payment_method, payment_status, status, created_at, updated_at FROM orders WHERE order_number = ? AND buyer_id = ? LIMIT 1');
        $orderStmt->execute([$orderNumber, (int) $_SESSION['user_id']]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } elseif (hash_equals((string) ($_SESSION['guest_last_order_number'] ?? ''), $orderNumber)) {
        $orderStmt = $pdo->prepare('SELECT order_number, total_amount, payment_method, payment_status, status, created_at, updated_at FROM orders WHERE order_number = ? AND buyer_id IS NULL LIMIT 1');
        $orderStmt->execute([$orderNumber]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// A URL flag is not proof of payment. Render order state from the buyer-owned row.
if ($order) {
    $validOrder = !in_array((string) $order['status'], ['cancelled', 'canceled', 'failed', 'expired', 'refunded', 'refund', 'reconciliation_required'], true);
    $payment_successful = $order['payment_status'] === 'paid' && $validOrder;
    $orderPlaced = $validOrder && $order['payment_method'] === 'cod' && $order['payment_status'] === 'pending';
    $orderNumber = (string) $order['order_number'];
    $display_amount = number_format((float) $order['total_amount'], 0, ',', '.') . ' ₫';
    $orderTime = $payment_successful ? ($order['updated_at'] ?: $order['created_at']) : $order['created_at'];
    $formatted_pay_date = date('d/m/Y H:i:s', strtotime((string) $orderTime));
    if ($order['payment_method'] === 'cod' && $order['payment_status'] === 'pending' && $validOrder) {
        $payment_status_message = 'Đơn hàng đã được tạo. Bạn sẽ thanh toán khi nhận hàng.';
    } elseif ($payment_successful) {
        $payment_status_message = 'Thanh toán đã được xác nhận.';
    } else {
        $payment_status_message = 'Đơn hàng chưa được thanh toán thành công.';
    }
} else {
    $orderNumber = '';
    $payment_status_message = 'Không tìm thấy đơn hàng phù hợp.';
    $display_amount = '0 VNĐ';
    $formatted_pay_date = 'N/A';
}
$payment_status_message = htmlspecialchars($payment_status_message, ENT_QUOTES, 'UTF-8');
$app_order_id = htmlspecialchars($orderNumber !== '' ? $orderNumber : 'N/A', ENT_QUOTES, 'UTF-8');

// Format PayDate (YYYYMMDDHHMMSS to d/m/Y H:i:s) for non-COD gateway orders
if ($order && $order['payment_method'] !== 'cod' && strlen($vnp_PayDate) === 14) {
    try {
        $date_obj = DateTime::createFromFormat('YmdHis', $vnp_PayDate);
        if ($date_obj) {
            $formatted_pay_date = $date_obj->format('d/m/Y H:i:s');
        }
    } catch (Exception $e) {
        // Keep DB order timestamp
    }
}

if ($payment_successful && isset($_SESSION['cart'])) {
    unset($_SESSION['cart']);
}

$page_title = $payment_successful ? 'Thanh toán thành công' : ($orderPlaced ? 'Đặt hàng thành công' : 'Thanh toán chưa hoàn tất');

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="<?php echo htmlspecialchars(assetUrl('assets/images/favicon.svg'), ENT_QUOTES, 'UTF-8'); ?>">
    <title><?php echo $page_title; ?> - WebMuaBan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/storefront-type.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/payment-success-editorial.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/legacy-customer-green.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <style>
        :root {
            --success-color: #00b894;
            --danger-color: #ff7675;
            --bg-color: #f0f2f5;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-color);
            color: #2d3436;
        }
        .container { max-width: 650px; padding: 40px 15px; }
        .success-card {
            background: white;
            border-radius: 24px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            overflow: hidden;
            border: none;
            transition: transform 0.3s ease;
        }
        .success-header {
            padding: 40px 20px 20px;
            text-align: center;
        }
        .status-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            margin: 0 auto 20px;
            animation: scaleIn 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        .status-icon.success {
            background-color: rgba(0, 184, 148, 0.1);
            color: var(--success-color);
        }
        .status-icon.error {
            background-color: rgba(255, 118, 117, 0.1);
            color: var(--danger-color);
        }
        @keyframes scaleIn {
            from { transform: scale(0); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
        @media (prefers-reduced-motion: reduce) {
            .status-icon { animation: none; }
        }
        .card-title {
            font-weight: 700;
            color: #2d3436;
            margin-bottom: 10px;
        }
        .status-msg {
            color: #636e72;
            font-size: 1rem;
            margin-bottom: 30px;
        }
        .order-info-box {
            background: #f8f9fa;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 30px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px dashed #dfe6e9;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: #636e72; font-weight: 500; }
        .info-value { color: #2d3436; font-weight: 600; text-align: right; }

        .action-buttons {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: 20px;
        }
        .btn-premium {
            padding: 14px 24px;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-amazon {
            background: #FF9900;
            color: #000;
            border: none;
        }
        .btn-amazon:hover {
            background: #e68a00;
            transform: translateY(-2px);
        }
        .btn-outline-custom {
            border: 2px solid #dfe6e9;
            color: #2d3436;
        }
        .btn-outline-custom:hover {
            background: #f8f9fa;
            border-color: #b2bec3;
        }

        /* Responsive adjustments */
        @media (max-width: 576px) {
            .info-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 4px;
            }
            .info-value { text-align: left; }
            .status-icon { width: 60px; height: 60px; font-size: 30px; }
        }
    </style>
</head>
<body class="green-shop">
<?php renderGreenHeader(); ?>

<main id="main-content" class="container">
    <div class="success-card">
        <div class="success-header">
            <div class="status-icon <?php echo ($payment_successful || $orderPlaced) ? 'success' : 'error'; ?>">
                <i class="fas <?php echo ($payment_successful || $orderPlaced) ? 'fa-check-circle' : 'fa-times-circle'; ?>" aria-hidden="true"></i>
            </div>
            <h1 class="card-title"><?php echo $page_title; ?></h1>
            <p class="status-msg"><?php echo $payment_status_message; ?></p>
        </div>

        <div class="card-body px-4 pb-4 px-md-5 pb-md-5">
            <div class="order-info-box">
                <?php if ($order): ?><div class="info-row">
                    <span class="info-label">Mã đơn hàng:</span>
                    <span class="info-value"><span id="order-number">#<?php echo $app_order_id; ?></span>
                        <button type="button" class="btn btn-sm btn-outline-success ms-2" id="copy-order-number" aria-label="Sao chép mã đơn hàng">Sao chép</button>
                    </span>
                </div>
                <p id="copy-order-status" class="small text-muted mb-2" role="status" aria-live="polite"></p>
                <?php endif; ?>
                <?php if ($order): ?><div class="info-row">
                    <span class="info-label">Trạng thái đơn</span>
                    <span class="info-value"><?php echo $orderPlaced ? 'Đã tiếp nhận' : htmlspecialchars((string) $order['status'], ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Trạng thái thanh toán</span>
                    <span class="info-value"><?php echo $payment_successful ? 'Đã thanh toán' : ($order['payment_status'] === 'pending' ? 'Chờ thanh toán khi nhận hàng' : 'Chưa thanh toán'); ?></span>
                </div>
                <?php endif; ?>
                <?php if ($order): ?><div class="info-row">
                    <span class="info-label">Số tiền:</span>
                    <span class="info-value text-danger fs-5"><?php echo $display_amount; ?></span>
                </div>
                <?php endif; ?>
                <?php if ($payment_successful && $order['payment_method'] !== 'cod'): ?>
                <div class="info-row">
                    <span class="info-label">Ngân hàng:</span>
                    <span class="info-value"><?php echo $vnp_BankCode; ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Thời gian:</span>
                    <span class="info-value"><?php echo $formatted_pay_date; ?></span>
                </div>
                <?php endif; ?>
                <?php if ($vnp_OrderInfo !== 'N/A'): ?><div class="info-row">
                    <span class="info-label">Mô tả:</span>
                    <span class="info-value text-truncate" style="max-width: 250px;"><?php echo $vnp_OrderInfo; ?></span>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($payment_successful): ?>
                <div class="alert alert-success border-0 bg-success bg-opacity-10 text-success p-3 rounded-4 mb-4">
                    <div class="d-flex gap-2">
                        <i class="fas fa-gift mt-1" aria-hidden="true"></i>
                        <small>Cảm ơn bạn đã tin tưởng! Đơn hàng của bạn sẽ được xử lý trong vòng 24h tới.</small>
                    </div>
                </div>
            <?php endif; ?>

            <div class="action-buttons">
                <?php if ($order): ?>
                    <a href="<?= BASE_URL . 'order-lookup' ?>" class="btn-premium btn-amazon shadow-sm">
                        <i class="fas fa-box-open" aria-hidden="true"></i> Tra cứu đơn hàng
                    </a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>cart" class="btn-premium btn-amazon shadow-sm">
                        <i class="fas fa-shopping-cart" aria-hidden="true"></i> Xem lại giỏ hàng
                    </a>
                <?php endif; ?>

                <a href="<?= BASE_URL ?>" class="btn-premium btn-outline-custom">
                    <i class="fas fa-search" aria-hidden="true"></i> Tiếp tục mua sản phẩm khác
                </a>
            </div>

            <div class="text-center mt-4">
                <p class="text-muted small">Cần hỗ trợ? <a href="mailto:support@muabandocu.vn" class="text-decoration-none">Liên hệ ngay</a></p>
            </div>
        </div>
    </div>
</main>

<?php footer(); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
<script>
document.getElementById('copy-order-number')?.addEventListener('click', async function () {
    const number = document.getElementById('order-number')?.textContent?.trim() || '';
    const status = document.getElementById('copy-order-status');
    try {
        if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
        await navigator.clipboard.writeText(number);
        this.textContent = 'Đã sao chép';
        this.setAttribute('aria-label', 'Đã sao chép mã đơn hàng');
        if (status) status.textContent = 'Mã đơn hàng đã được sao chép.';
    } catch (error) {
        const selection = window.getSelection();
        const range = document.createRange();
        range.selectNodeContents(document.getElementById('order-number'));
        selection.removeAllRanges(); selection.addRange(range);
        const copied = document.execCommand?.('copy') === true;
        this.textContent = copied ? 'Đã sao chép' : 'Chọn mã';
        this.setAttribute('aria-label', copied ? 'Đã sao chép mã đơn hàng' : 'Chọn mã đơn hàng để sao chép thủ công');
        if (status) status.textContent = copied
            ? 'Mã đơn hàng đã được sao chép.'
            : 'Mã đơn đã được chọn. Sao chép bằng Ctrl+C hoặc giữ để sao chép trên điện thoại.';
    }
});
</script>
</body>
</html>
