<?php
// app/Cron/cleanup_guest_carts_cron.php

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

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();

    $rawItemDays = getConfig('GUEST_CART_RETENTION_DAYS', '30');
    $itemDays = is_numeric($rawItemDays) ? (int) $rawItemDays : 30;
    $itemDays = max(7, min(365, $itemDays));

    $rawEmptyDays = getConfig('EMPTY_GUEST_CART_RETENTION_DAYS', '7');
    $emptyDays = is_numeric($rawEmptyDays) ? (int) $rawEmptyDays : 7;
    $emptyDays = max(1, min(90, $emptyDays));

    $batchLimit = 1000;
    $maxBatches = 20;
    $deletedCarts = 0;
    $deletedItems = 0;

    $selectSql = "SELECT c.id
        FROM carts c
        LEFT JOIN cart_items ci ON ci.cart_id = c.id
        WHERE c.user_id IS NULL
        GROUP BY c.id, c.updated_at
        HAVING (
            COUNT(ci.id) = 0
            AND c.updated_at < DATE_SUB(NOW(), INTERVAL {$emptyDays} DAY)
        ) OR (
            COUNT(ci.id) > 0
            AND GREATEST(c.updated_at, COALESCE(MAX(ci.updated_at), c.updated_at)) < DATE_SUB(NOW(), INTERVAL {$itemDays} DAY)
        )
        LIMIT {$batchLimit}";

    for ($batch = 0; $batch < $maxBatches; $batch++) {
        $ids = $pdo->query($selectSql)->fetchAll(PDO::FETCH_COLUMN);
        if (!$ids) {
            break;
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id > 0));
        if (!$ids) {
            break;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->beginTransaction();
        try {
            $delItems = $pdo->prepare("DELETE FROM cart_items WHERE cart_id IN ({$placeholders})");
            $delItems->execute($ids);
            $batchItems = $delItems->rowCount();

            $delCarts = $pdo->prepare("DELETE FROM carts WHERE id IN ({$placeholders}) AND user_id IS NULL");
            $delCarts->execute($ids);
            $batchCarts = $delCarts->rowCount();

            $pdo->commit();
            $deletedItems += $batchItems;
            $deletedCarts += $batchCarts;
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }

        if (count($ids) < $batchLimit) {
            break;
        }
    }

    echo "Cleaned up {$deletedCarts} stale guest carts ({$deletedItems} items; retention={$itemDays}d, empty={$emptyDays}d).\n";
    error_log("[" . date('Y-m-d H:i:s') . "] Cleanup Guest Carts Cron: Deleted {$deletedCarts} carts, {$deletedItems} items (itemDays={$itemDays}, emptyDays={$emptyDays}).");
} catch (Throwable $e) {
    http_response_code(500);
    echo "Error cleaning up stale guest carts.\n";
    error_log("[" . date('Y-m-d H:i:s') . "] Cleanup Guest Carts Cron Error: " . $e->getMessage());
}
