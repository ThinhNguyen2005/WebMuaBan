<?php
// app/Cron/send_notifications_cron.php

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
require_once __DIR__ . '/../Models/admin/NotificationQueueModel.php';
require_once __DIR__ . '/../Models/admin/NotificationModel.php';

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();

    $service = new NotificationService($pdo);
    $count = $service->dispatchPendingQueue(50);

    echo "Successfully processed $count notifications.\n";
} catch (Exception $e) {
    http_response_code(500);
    echo "Error processing notifications.\n";
    error_log("[" . date('Y-m-d H:i:s') . "] Send Notification Cron Error: " . $e->getMessage());
}
