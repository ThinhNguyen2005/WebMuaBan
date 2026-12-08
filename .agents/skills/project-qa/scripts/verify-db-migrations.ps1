param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path,
    [int]$MysqlPort = 13307,
    [string]$DbName = 'muabandocu_qa'
)

$ErrorActionPreference = 'Stop'

if ($MysqlPort -eq 3306) {
    Write-Error "Refusing MySQL port 3306. Use isolated QA port (default 13307)."
    exit 2
}

$mysqlExe = 'D:\wamp64\bin\mysql\mysql9.1.0\bin\mysql.exe'
$phpExe = 'D:\wamp64\bin\php\php8.3.14\php.exe'
$phpQaIni = Join-Path $Root '.agents\remediation\.runtime\php-qa.ini'
$statePath = Join-Path $Root '.agents\remediation\.runtime\env.state.json'

if (-not (Test-Path $statePath)) {
    Write-Error "QA environment not running on port $MysqlPort. Run start-env.ps1 first."
    exit 1
}

function Import-SqlFile {
    param([string]$FilePath)
    if (-not (Test-Path $FilePath)) {
        Write-Error "Missing SQL file: $FilePath"
        exit 1
    }
    $cmdLine = "`"$mysqlExe`" -h 127.0.0.1 -P $MysqlPort -u root --default-character-set=utf8mb4 $DbName < `"$FilePath`""
    cmd /c $cmdLine
    if ($LASTEXITCODE -ne 0) {
        Write-Error "SQL import failed on $FilePath (exit=$LASTEXITCODE)"
        exit 1
    }
}

$m002 = Join-Path $Root 'data\migrations\002_production_remediation.sql'
$m003 = Join-Path $Root 'data\migrations\003_release_blocker_remediation.sql'

# Pass 2 idempotency verification (env already imported pass 1 during start-env.ps1)
Import-SqlFile -FilePath $m002
Import-SqlFile -FilePath $m003

# Schema assertions via PDO
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = "$MysqlPort"
$env:DB_NAME = $DbName
$env:DB_USER = 'root'
$env:DB_PASS = ''

$verifyPhp = @'
<?php
$pdo = new PDO('mysql:host=127.0.0.1;port=' . getenv('DB_PORT') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$tables = ['orders', 'order_items', 'products', 'users', 'coupons', 'notification_reads', 'notification_queue', 'notification_templates', 'notification_settings', 'theme_presets'];
foreach ($tables as $tbl) {
    $eng = (string) $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tbl}'")->fetchColumn();
    if (strtoupper($eng) !== 'INNODB') {
        fwrite(STDERR, "Expected InnoDB for table {$tbl}, got '{$eng}'\n");
        exit(1);
    }
}

$reqCols = [
    'orders' => ['inventory_state', 'coupon_consumed', 'reservation_expires_at'],
    'users' => ['firebase_uid'],
    'user_logs' => ['details'],
];
foreach ($reqCols as $tbl => $cols) {
    foreach ($cols as $col) {
        $cnt = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tbl}' AND COLUMN_NAME = '{$col}'")->fetchColumn();
        if ($cnt !== 1) {
            fwrite(STDERR, "Missing migrated column {$tbl}.{$col}\n");
            exit(1);
        }
    }
}

$ordStatusType = (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'status'")->fetchColumn();
foreach (['expired', 'reconciliation_required', 'cancelled', 'confirmed'] as $enumVal) {
    if (strpos($ordStatusType, "'{$enumVal}'") === false) {
        fwrite(STDERR, "Missing orders.status ENUM value '{$enumVal}'\n");
        exit(1);
    }
}

$prodStatusType = (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'status'")->fetchColumn();
if (strpos($prodStatusType, "'deleted'") === false) {
    fwrite(STDERR, "Missing products.status ENUM value 'deleted'\n");
    exit(1);
}

$reqIndexes = [
    'products' => ['idx_products_status_cat_created', 'idx_products_status_feat_created'],
    'messages' => ['idx_messages_box_sent'],
];
foreach ($reqIndexes as $tbl => $indexes) {
    foreach ($indexes as $idxName) {
        $cnt = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tbl}' AND INDEX_NAME = '{$idxName}'")->fetchColumn();
        if ($cnt < 1) {
            fwrite(STDERR, "Missing migrated index {$tbl}.{$idxName}\n");
            exit(1);
        }
    }
}

echo "MIGRATIONS_IDEMPOTENT_AND_VERIFIED=OK\n";
'@

$tmpVerify = [System.IO.Path]::GetTempFileName() + '.php'
[System.IO.File]::WriteAllText($tmpVerify, $verifyPhp, (New-Object System.Text.UTF8Encoding($false)))
try {
    & $phpExe -n -c $phpQaIni $tmpVerify
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
} finally {
    Remove-Item -Force -ErrorAction SilentlyContinue $tmpVerify
}

exit 0
