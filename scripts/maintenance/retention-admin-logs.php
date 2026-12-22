<?php
// Opt-in CLI retention cleanup. Disabled unless ADMIN_LOG_RETENTION_DAYS is explicitly set.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$days = filter_var(getenv('ADMIN_LOG_RETENTION_DAYS'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
if (!$days) { fwrite(STDOUT, "Log retention is disabled; set ADMIN_LOG_RETENTION_DAYS to enable.\n"); exit(0); }
require_once __DIR__ . '/../../config/config.php';
$pdo->beginTransaction();
try {
    $cutoff = (new DateTimeImmutable('now'))->modify('-' . $days . ' days')->format('Y-m-d H:i:s');
    foreach (['user_logs', 'admin_action_logs'] as $table) {
        $stmt = $pdo->prepare("DELETE FROM $table WHERE created_at < :cutoff LIMIT 5000");
        $stmt->execute([':cutoff' => $cutoff]);
        fwrite(STDOUT, "$table: " . $stmt->rowCount() . " rows removed\n");
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Retention failed: " . $e->getMessage() . "\n");
    exit(1);
}
