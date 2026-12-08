<?php
// app/Cron/expire_orders_cron.php

require_once __DIR__ . '/../../config/config.php';

if (php_sapi_name() !== 'cli') {
    $expectedKey = (string) getConfig('CRON_SECRET_KEY', '');
    $providedKey = $_GET['secret_key'] ?? '';
    if ($expectedKey === '' || !is_string($providedKey) || !hash_equals($expectedKey, $providedKey)) {
        http_response_code(403);
        exit('Access denied');
    }
}

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Services/OrderLifecycleService.php';

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();

    $service = new OrderLifecycleService($pdo);
    $expired = $service->expireStaleReservations(null, 100);

    echo "Expired $expired stale unpaid VNPay order reservations.\n";
    error_log("[" . date('Y-m-d H:i:s') . "] Expire Orders Cron: Expired $expired reservations.");
} catch (Throwable $e) {
    http_response_code(500);
    echo "Error expiring stale reservations.\n";
    error_log("[" . date('Y-m-d H:i:s') . "] Expire Orders Cron Error: " . $e->getMessage());
}
