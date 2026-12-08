<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../Services/PaymentConfirmationService.php';

if (empty($vnp_HashSecret)) {
    http_response_code(503);
    exit('VNPay chưa được cấu hình.');
}

$service = new PaymentConfirmationService($pdo);
$result = $service->processVnpayCallback($_GET, $vnp_HashSecret);

$paymentSuccessful = false;
$paymentMessage = 'Thanh toán không thành công.';

if ($result['RspCode'] === '97') {
    $paymentMessage = 'Chữ ký không hợp lệ. Giao dịch có thể đã bị thay đổi.';
} elseif ($result['RspCode'] === '04') {
    $paymentMessage = 'Số tiền thanh toán không khớp với giá trị đơn hàng.';
} elseif ($result['RspCode'] === '01') {
    $paymentMessage = 'Không tìm thấy đơn hàng.';
} elseif ($result['success'] === true) {
    $paymentSuccessful = true;
    $paymentMessage = 'Thanh toán thành công!';
} else {
    $respCode = (string) ($_GET['vnp_ResponseCode'] ?? ($result['response_code'] ?? ''));
    $paymentMessage = 'Thanh toán không thành công. Mã lỗi VNPAY: ' . htmlspecialchars($respCode, ENT_QUOTES, 'UTF-8');
}

$orderNumberFromVnpay = $_GET['vnp_TxnRef'] ?? null;
$redirectParams = [
    'vnp_TxnRef' => $_GET['vnp_TxnRef'] ?? '',
    'vnp_Amount' => $_GET['vnp_Amount'] ?? '',
    'vnp_OrderInfo' => $_GET['vnp_OrderInfo'] ?? '',
    'vnp_ResponseCode' => $_GET['vnp_ResponseCode'] ?? '',
    'vnp_TransactionNo' => $_GET['vnp_TransactionNo'] ?? '',
    'vnp_BankCode' => $_GET['vnp_BankCode'] ?? '',
    'vnp_PayDate' => $_GET['vnp_PayDate'] ?? '',
    'payment_status_message' => $paymentMessage,
    'payment_successful' => $paymentSuccessful ? '1' : '0',
];
if ($orderNumberFromVnpay) {
    $redirectParams['app_order_id'] = $orderNumberFromVnpay;
}

$successPageUrl = BASE_URL . 'payment/success';
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Location: ' . $successPageUrl . '?' . http_build_query($redirectParams));
exit;
