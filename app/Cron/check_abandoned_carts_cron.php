<?php
// app/Cron/check_abandoned_carts_cron.php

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
require_once __DIR__ . '/../Services/AbandonedCartService.php';

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();

    $service = new AbandonedCartService($pdo);
    $count = $service->checkAbandonedCarts();

    echo "Successfully queued $count abandoned cart notifications.\n";
    error_log("[" . date('Y-m-d H:i:s') . "] Abandoned Cart Cron: Queued $count notifications.");
} catch (Exception $e) {
    http_response_code(500);
    echo "Error processing abandoned carts.\n";
    error_log("[" . date('Y-m-d H:i:s') . "] Abandoned Cart Cron Error: " . $e->getMessage());
}
