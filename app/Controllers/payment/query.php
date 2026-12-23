<?php
require_once(__DIR__ . "/../../../config/config.php");
require_once(__DIR__ . "/../auth_helper.php");
requireAdmin();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requirePostAndCsrf(false);
}
http_response_code(403);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Công cụ tra cứu VNPay đã tắt</title>
</head>
<body style="font-family:system-ui,-apple-system,sans-serif;background:#f6f5ef;color:#173f32;margin:0;padding:48px 20px;">
    <main style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #d9dfd7;border-radius:10px;padding:28px;">
        <h1 style="margin:0 0 12px;font-size:22px;">Công cụ tra cứu giao dịch VNPay đã tắt</h1>
        <p style="margin:0;line-height:1.6;color:#45584c;">Trong giai đoạn 1 chỉ hỗ trợ thanh toán khi nhận hàng (COD), chức năng tra cứu giao dịch VNPay trực tiếp tạm thời bị vô hiệu hóa.</p>
    </main>
</body>
</html>
