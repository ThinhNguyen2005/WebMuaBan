<?php
/**
 * VNPay IPN Webhook Handler
 * Authenticates solely via VNPay HMAC-SHA512 signature & verifies exact amount atomically.
 */
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../Services/PaymentConfirmationService.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($vnp_HashSecret)) {
    http_response_code(503);
    echo json_encode(['RspCode' => '99', 'Message' => 'Payment gateway not configured'], JSON_UNESCAPED_UNICODE);
    exit;
}

$service = new PaymentConfirmationService($pdo);
$result = $service->processVnpayCallback($_GET, $vnp_HashSecret);

log_vnpay_debug_data('IPN_URL - RESULT', [
    'vnp_TxnRef' => $_GET['vnp_TxnRef'] ?? '',
    'RspCode' => $result['RspCode'],
    'Message' => $result['Message'],
]);

echo json_encode([
    'RspCode' => $result['RspCode'],
    'Message' => $result['Message'],
], JSON_UNESCAPED_UNICODE);
