<?php
if (!defined('HEALTHCHECK_RETURN_ON_DB_ERROR')) {
    define('HEALTHCHECK_RETURN_ON_DB_ERROR', true);
}
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException('Database handle unavailable');
    }
    $ok = (int) $pdo->query('SELECT 1')->fetchColumn();
    if ($ok !== 1) {
        throw new RuntimeException('Unexpected healthcheck result');
    }
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'db' => 'ok']);
} catch (Throwable $e) {
    error_log('Healthcheck failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'degraded', 'db' => 'unreachable']);
}
