param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path,
    [switch]$ResetDb,
    [switch]$ReuseExisting,
    [switch]$KeepAlive,
    [int]$MaxKeepAliveSec = 1800,
    [int]$ReadyTimeoutSec = 30,
    [int]$MysqlPort = 13307,
    [int]$HttpPort = 18080,
    [string]$DbName = 'muabandocu_qa'
)

$ErrorActionPreference = 'Stop'

if ($MysqlPort -eq 3306) {
    Write-Error "Refusing MySQL port 3306. Use isolated QA port (default 13307)."
    exit 2
}

$preflightScript = Join-Path $PSScriptRoot 'preflight.ps1'
$stopScript = Join-Path $PSScriptRoot 'stop-env.ps1'
$waitScript = Join-Path $PSScriptRoot 'wait-env-ready.ps1'

$runtimeDir = Join-Path $Root '.agents\remediation\.runtime'
$statePath = Join-Path $runtimeDir 'env.state.json'

function Invoke-BoundedKeepAlive {
    param([string]$StateFilePath, [int]$MaxSec)
    Write-Output "ENV_READY_KEEPALIVE maxSec=$MaxSec"
    $deadline = (Get-Date).AddSeconds([Math]::Max(2, $MaxSec))
    while ((Get-Date) -lt $deadline) {
        if (-not (Test-Path $StateFilePath)) {
            Write-Output "ENV_KEEPALIVE_STOPPED reason=state_removed"
            break
        }
        try {
            $st = Get-Content -Path $StateFilePath -Raw -Encoding UTF8 | ConvertFrom-Json
            $mAlive = $st.mysqldPid -and (Get-Process -Id ([int]$st.mysqldPid) -ErrorAction SilentlyContinue)
            $hAlive = $st.httpdPid -and (Get-Process -Id ([int]$st.httpdPid) -ErrorAction SilentlyContinue)
            if ((-not $mAlive) -or (-not $hAlive)) {
                Write-Output "ENV_KEEPALIVE_STOPPED reason=owned_process_exited"
                break
            }
        } catch {
            Write-Output "ENV_KEEPALIVE_STOPPED reason=state_unreadable"
            break
        }
        Start-Sleep -Seconds 2
    }
}

if ($ReuseExisting -and (-not $ResetDb) -and (Test-Path $statePath) -and (Test-Path $waitScript)) {
    $prevPref = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $reuseOut = & powershell -NoProfile -ExecutionPolicy Bypass -File $waitScript -Root $Root -MysqlPort $MysqlPort -HttpPort $HttpPort -TimeoutSec 3 2>&1
    $reuseExit = $LASTEXITCODE
    $ErrorActionPreference = $prevPref
    if ($reuseExit -eq 0) {
        $reuseOut | ForEach-Object { Write-Output $_ }
        Write-Output "ENV_REUSED mysql=127.0.0.1:$MysqlPort http=http://127.0.0.1:$HttpPort db=$DbName"
        if ($KeepAlive) {
            Invoke-BoundedKeepAlive -StateFilePath $statePath -MaxSec $MaxKeepAliveSec
        }
        exit 0
    }
}

if (Test-Path $statePath) {
    & powershell -NoProfile -ExecutionPolicy Bypass -File $stopScript -Root $Root
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Failed to clean up previous QA environment."
        exit 1
    }
}

& powershell -NoProfile -ExecutionPolicy Bypass -File $preflightScript -Root $Root -MysqlPort $MysqlPort -HttpPort $HttpPort
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

$mysqldExe = 'D:\wamp64\bin\mysql\mysql9.1.0\bin\mysqld.exe'
$mysqlExe = 'D:\wamp64\bin\mysql\mysql9.1.0\bin\mysql.exe'
$httpdExe = 'D:\wamp64\bin\apache\apache2.4.62.1\bin\httpd.exe'
$mysqlDataDir = Join-Path $runtimeDir 'mysql-data'
$mysqlPidFile = Join-Path $runtimeDir 'mysql.pid'
$mysqlErrLog = Join-Path $runtimeDir 'mysql-error.log'
$apacheDir = Join-Path $runtimeDir 'apache'
$apacheConf = Join-Path $apacheDir 'httpd-qa.conf'
$apacheLogs = Join-Path $apacheDir 'logs'
$apachePidFile = Join-Path $apacheLogs 'httpd.pid'

$mysqldProc = $null
$httpdProc = $null

function Invoke-MySqlQuery {
    param([string]$Query, [string]$Database = '', [switch]$Silent)
    $prevPref = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $argsList = @('-h', '127.0.0.1', '-P', "$MysqlPort", '-u', 'root', '--default-character-set=utf8mb4')
        if ($Silent) { $argsList += @('-N', '-B') }
        if ($Database) { $argsList += $Database }
        $argsList += @('-e', $Query)
        $out = & $mysqlExe @argsList 2>&1 | Out-String
        return @{ ExitCode = $LASTEXITCODE; Output = $out.Trim() }
    } finally {
        $ErrorActionPreference = $prevPref
    }
}

try {
    if ($ResetDb -and (Test-Path $mysqlDataDir)) {
        Remove-Item -Recurse -Force $mysqlDataDir
    }

    $freshDb = $false
    if (-not (Test-Path (Join-Path $mysqlDataDir 'mysql'))) {
        New-Item -ItemType Directory -Force -Path $mysqlDataDir | Out-Null
        if (Test-Path $mysqlErrLog) { Remove-Item -Force $mysqlErrLog -ErrorAction SilentlyContinue }
        $prevPref = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        & $mysqldExe --initialize-insecure --datadir="$mysqlDataDir" --log-error="$mysqlErrLog" 2>&1 | Out-Null
        $initCode = $LASTEXITCODE
        $ErrorActionPreference = $prevPref
        if ($initCode -ne 0) {
            throw "mysqld --initialize-insecure failed (exit=$initCode)."
        }
        $freshDb = $true
    }

    $mysqldProc = Start-Process -FilePath $mysqldExe -ArgumentList @(
        "--port=$MysqlPort",
        "--bind-address=127.0.0.1",
        "--datadir=$mysqlDataDir",
        "--pid-file=$mysqlPidFile",
        "--log-error=$mysqlErrLog",
        "--character-set-server=utf8mb4",
        "--collation-server=utf8mb4_unicode_ci"
    ) -PassThru -WindowStyle Hidden

    $mysqlReady = $false
    for ($i = 0; $i -lt 40; $i++) {
        Start-Sleep -Milliseconds 500
        if ($mysqldProc.HasExited) {
            throw "mysqld exited unexpectedly with code $($mysqldProc.ExitCode). Check $mysqlErrLog"
        }
        $res = Invoke-MySqlQuery -Query "SELECT 1;" -Silent
        if ($res.ExitCode -eq 0) {
            $mysqlReady = $true
            break
        }
    }

    if (-not $mysqlReady) {
        throw "Timed out waiting for MySQL on 127.0.0.1:$MysqlPort"
    }

    $dbRes = Invoke-MySqlQuery -Query "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DbName';" -Silent
    $tableCount = 0
    if ($dbRes.ExitCode -eq 0 -and $dbRes.Output -match '(\d+)\s*$') {
        $tableCount = [int]$Matches[1]
    }

    if ($freshDb -or $ResetDb -or $tableCount -eq 0) {
        $createRes = Invoke-MySqlQuery -Query "CREATE DATABASE IF NOT EXISTS ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        if ($createRes.ExitCode -ne 0) {
            throw "Failed to create database $DbName : $($createRes.Output)"
        }

        $sqlFiles = @()
        $baseSql = Join-Path $Root 'data\muabandocu.sql'
        if (Test-Path $baseSql) { $sqlFiles += $baseSql }
        $migDir = Join-Path $Root 'data\migrations'
        if (Test-Path $migDir) {
            $otherMigs = Get-ChildItem -Path $migDir -Filter '*.sql' -File | Where-Object { $_.Name -ne 'create_admin_theme_tables.sql' } | Sort-Object Name
            foreach ($m in $otherMigs) { $sqlFiles += $m.FullName }
        }

        foreach ($sqlFile in $sqlFiles) {
            Write-Output "Importing schema: $sqlFile"
            $prevPref = $ErrorActionPreference
            $ErrorActionPreference = 'Continue'
            $impOut = cmd /c "`"$mysqlExe`" -h 127.0.0.1 -P $MysqlPort -u root --default-character-set=utf8mb4 $DbName < `"$sqlFile`" 2>&1" | Out-String
            $impCode = $LASTEXITCODE
            $ErrorActionPreference = $prevPref
            if ($impCode -ne 0) {
                throw "SQL import failed for $sqlFile (exit=$impCode): $impOut"
            }
        }
    }

    $rootFwd = $Root.Replace('\', '/')
    $apacheModFwd = 'D:/wamp64/bin/apache/apache2.4.62.1/modules'
    $apacheLogsFwd = $apacheLogs.Replace('\', '/')
    $apachePidFwd = $apachePidFile.Replace('\', '/')
    $rtFwd = $runtimeDir.Replace('\', '/')
    $mimeTypesPath = 'D:/wamp64/bin/apache/apache2.4.62.1/conf/mime.types'

    $httpdConfContent = @"
ServerRoot "D:/wamp64/bin/apache/apache2.4.62.1"
Listen 127.0.0.1:$HttpPort
ServerName 127.0.0.1:$HttpPort
PidFile "$apachePidFwd"

LoadModule authz_core_module "$apacheModFwd/mod_authz_core.so"
LoadModule authz_host_module "$apacheModFwd/mod_authz_host.so"
LoadModule access_compat_module "$apacheModFwd/mod_access_compat.so"
LoadModule alias_module "$apacheModFwd/mod_alias.so"
LoadModule dir_module "$apacheModFwd/mod_dir.so"
LoadModule mime_module "$apacheModFwd/mod_mime.so"
LoadModule env_module "$apacheModFwd/mod_env.so"
LoadModule rewrite_module "$apacheModFwd/mod_rewrite.so"
LoadModule headers_module "$apacheModFwd/mod_headers.so"
LoadModule expires_module "$apacheModFwd/mod_expires.so"
LoadModule deflate_module "$apacheModFwd/mod_deflate.so"
LoadModule filter_module "$apacheModFwd/mod_filter.so"
LoadModule log_config_module "$apacheModFwd/mod_log_config.so"

LoadFile "D:/wamp64/bin/php/php8.3.14/libssh2.dll"
LoadFile "D:/wamp64/bin/php/php8.3.14/nghttp2.dll"
LoadFile "D:/wamp64/bin/php/php8.3.14/libsodium.dll"
LoadModule php_module "D:/wamp64/bin/php/php8.3.14/php8apache2_4.dll"
PHPIniDir "$rtFwd"

TypesConfig "$mimeTypesPath"
AddType application/x-httpd-php .php
DirectoryIndex index.php index.html

ErrorLog "$apacheLogsFwd/error.log"
LogLevel warn
LogFormat "%h %l %u %t \"%r\" %>s %b" common
CustomLog "$apacheLogsFwd/access.log" common

DocumentRoot "$rootFwd/public"

SetEnv APP_SKIP_DOTENV 1
SetEnv APP_ENV development
SetEnv APP_DEBUG false
SetEnv BASE_URL /
SetEnv DB_HOST 127.0.0.1
SetEnv DB_PORT $MysqlPort
SetEnv DB_NAME $DbName
SetEnv DB_USER root
SetEnv DB_PASS ""
SetEnv CRON_SECRET_KEY qa_local_cron_secret_only
SetEnv VNPAY_TMN_CODE QA_SANDBOX_TMN
SetEnv VNPAY_HASH_SECRET qa_sandbox_hmac_secret_local_only_0123456789

<Directory />
    AllowOverride None
    Require all denied
</Directory>

<Directory "$rootFwd">
    Options -Indexes
    AllowOverride None
    Require all denied
</Directory>

<Directory "$rootFwd/public">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>

<FilesMatch "(^\.env|^composer\.(json|lock)$|^Dockerfile|^docker-compose|firebase_admin_sdk\.json|^debug_log\.txt$|\.(sql|log|bak|pem)$)">
    Require all denied
</FilesMatch>

<Directory "$rootFwd/public/uploads">
    Options -Indexes -ExecCGI
    AllowOverride All
    <FilesMatch "\.(?i:php|php[0-9]?|phtml|phar|cgi|pl|py|sh|htaccess)$">
        Require all denied
    </FilesMatch>
</Directory>

<Directory "$rootFwd/public/assets/uploads">
    Options -Indexes -ExecCGI
    AllowOverride All
    <FilesMatch "\.(?i:php|php[0-9]?|phtml|phar|cgi|pl|py|sh|htaccess)$">
        Require all denied
    </FilesMatch>
</Directory>
"@

    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($apacheConf, $httpdConfContent, $utf8NoBom)

    $env:PATH = "D:\wamp64\bin\php\php8.3.14;" + $env:PATH
    $prevPref = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $cfgTest = & $httpdExe -t -f $apacheConf 2>&1 | Out-String
    $cfgCode = $LASTEXITCODE
    $ErrorActionPreference = $prevPref
    if ($cfgCode -ne 0) {
        throw "Apache config syntax test failed: $cfgTest"
    }

    $httpdProc = Start-Process -FilePath $httpdExe -ArgumentList @("-f", $apacheConf) -PassThru -WindowStyle Hidden

    # Write provisional state immediately so wait-env-ready.ps1 owns and polls bounded readiness
    $sessionId = [System.Guid]::NewGuid().ToString('N')
    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    $provisionalState = @{
        sessionId    = $sessionId
        launcherPid  = $PID
        mysqldPid    = $mysqldProc.Id
        httpdPid     = $httpdProc.Id
        trackedPids  = @($mysqldProc.Id, $httpdProc.Id)
        runtimeDir   = $runtimeDir
        mysqlExe     = $mysqldExe
        httpdExe     = $httpdExe
        expectedArgs = @("--port=$MysqlPort", "httpd-qa.conf")
        mysqlPort    = $MysqlPort
        httpPort     = $HttpPort
        dbName       = $DbName
        startedAt    = (Get-Date).ToString("o")
    }
    [System.IO.File]::WriteAllText($statePath, ($provisionalState | ConvertTo-Json -Depth 6), $utf8NoBom)

    if (-not (Test-Path $waitScript)) {
        throw "Missing bounded readiness script: $waitScript"
    }
    & powershell -NoProfile -ExecutionPolicy Bypass -File $waitScript -Root $Root -MysqlPort $MysqlPort -HttpPort $HttpPort -TimeoutSec $ReadyTimeoutSec
    if ($LASTEXITCODE -ne 0) {
        throw "Timed out waiting for Apache/MySQL readiness on http://127.0.0.1:$HttpPort/health.php"
    }

    $trackedList = @($mysqldProc.Id, $httpdProc.Id)
    foreach ($pf in @($mysqlPidFile, $apachePidFile)) {
        if (Test-Path $pf) {
            $rawPid = (Get-Content $pf -Raw -ErrorAction SilentlyContinue).Trim()
            if ($rawPid -match '^\d+$') { $trackedList += [int]$rawPid }
        }
    }
    foreach ($p in @($MysqlPort, $HttpPort)) {
        $conns = Get-NetTCPConnection -LocalPort $p -State Listen -ErrorAction SilentlyContinue
        foreach ($c in $conns) {
            if ([int]$c.OwningProcess -gt 4) { $trackedList += [int]$c.OwningProcess }
        }
    }
    foreach ($parentId in @($mysqldProc.Id, $httpdProc.Id)) {
        $children = Get-CimInstance Win32_Process -Filter "ParentProcessId=$parentId" -ErrorAction SilentlyContinue
        foreach ($ch in $children) {
            if ([int]$ch.ProcessId -gt 4) { $trackedList += [int]$ch.ProcessId }
        }
    }
    $trackedList = $trackedList | Select-Object -Unique

    $stateObj = @{
        sessionId    = $sessionId
        launcherPid  = $PID
        mysqldPid    = $mysqldProc.Id
        httpdPid     = $httpdProc.Id
        trackedPids  = @($trackedList)
        runtimeDir   = $runtimeDir
        mysqlExe     = $mysqldExe
        httpdExe     = $httpdExe
        expectedArgs = @("--port=$MysqlPort", "httpd-qa.conf")
        mysqlPort    = $MysqlPort
        httpPort     = $HttpPort
        dbName       = $DbName
        startedAt    = (Get-Date).ToString("o")
    }
    [System.IO.File]::WriteAllText($statePath, ($stateObj | ConvertTo-Json -Depth 6), $utf8NoBom)

    Write-Output "ENV_STARTED sessionId=$sessionId mysqldPid=$($mysqldProc.Id) httpdPid=$($httpdProc.Id) mysql=127.0.0.1:$MysqlPort http=http://127.0.0.1:$HttpPort db=$DbName"
    if ($KeepAlive) {
        Invoke-BoundedKeepAlive -StateFilePath $statePath -MaxSec $MaxKeepAliveSec
    }
    exit 0
} catch {
    if ($httpdProc -and (-not $httpdProc.HasExited)) {
        Stop-Process -Id $httpdProc.Id -Force -ErrorAction SilentlyContinue
    }
    if ($mysqldProc -and (-not $mysqldProc.HasExited)) {
        Stop-Process -Id $mysqldProc.Id -Force -ErrorAction SilentlyContinue
    }
    Write-Error $_
    exit 1
}
