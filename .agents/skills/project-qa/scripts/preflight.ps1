param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path,
    [int]$MysqlPort = 13307,
    [int]$HttpPort = 18080
)

$ErrorActionPreference = 'Stop'

if ($MysqlPort -eq 3306) {
    Write-Error "Safety check failed: refusing MySQL port 3306. Use isolated QA port (default 13307)."
    exit 2
}

$phpExe = 'D:\wamp64\bin\php\php8.3.14\php.exe'
$phpExtDir = 'D:/wamp64/bin/php/php8.3.14/ext'
$phpApacheDll = 'D:\wamp64\bin\php\php8.3.14\php8apache2_4.dll'
$mysqldExe = 'D:\wamp64\bin\mysql\mysql9.1.0\bin\mysqld.exe'
$mysqlExe = 'D:\wamp64\bin\mysql\mysql9.1.0\bin\mysql.exe'
$mysqladminExe = 'D:\wamp64\bin\mysql\mysql9.1.0\bin\mysqladmin.exe'
$httpdExe = 'D:\wamp64\bin\apache\apache2.4.62.1\bin\httpd.exe'
$apacheModRewrite = 'D:\wamp64\bin\apache\apache2.4.62.1\modules\mod_rewrite.so'
$cacertPath = 'D:\wamp64\apps\phpmyadmin5.2.1\vendor\composer\ca-bundle\res\cacert.pem'

$requiredPaths = @(
    (Join-Path $Root 'config\config.php'),
    (Join-Path $Root 'composer.json'),
    (Join-Path $Root 'vendor\autoload.php'),
    (Join-Path $Root '.agents\remediation\findings.jsonl'),
    $phpExe,
    $phpApacheDll,
    $mysqldExe,
    $mysqlExe,
    $mysqladminExe,
    $httpdExe,
    $apacheModRewrite
)

foreach ($path in $requiredPaths) {
    if (-not (Test-Path $path)) {
        Write-Error "Missing required prerequisite path: $path"
        exit 1
    }
}

$nodeCmd = Get-Command node -ErrorAction SilentlyContinue
if (-not $nodeCmd) {
    Write-Error "Missing node binary in PATH."
    exit 1
}

$runtimeDir = Join-Path $Root '.agents\remediation\.runtime'
$sessionDir = Join-Path $runtimeDir 'sessions'
$tmpDir = Join-Path $runtimeDir 'tmp'
$apacheLogDir = Join-Path $runtimeDir 'apache\logs'
foreach ($dir in @($runtimeDir, $sessionDir, $tmpDir, $apacheLogDir)) {
    if (-not (Test-Path $dir)) {
        New-Item -ItemType Directory -Force -Path $dir | Out-Null
    }
}

$rtFwd = $runtimeDir.Replace('\', '/')
$caLine = if (Test-Path $cacertPath) { "openssl.cafile = `"$($cacertPath.Replace('\','/'))`"`ncurl.cainfo = `"$($cacertPath.Replace('\','/'))`"" } else { "" }

$iniContent = @"
[PHP]
engine = On
short_open_tag = Off
precision = 14
output_buffering = 4096
zlib.output_compression = Off
implicit_flush = Off
serialize_precision = -1
expose_php = Off
max_execution_time = 120
max_input_time = 60
memory_limit = 512M
error_reporting = E_ALL
display_errors = Off
display_startup_errors = Off
log_errors = On
error_log = "$rtFwd/php-errors.log"
default_charset = "UTF-8"
extension_dir = "$phpExtDir"
cgi.fix_pathinfo = 0

extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=mysqli
extension=openssl
extension=pdo_mysql
extension=sodium
extension=zip

upload_max_filesize = 10M
post_max_size = 16M
date.timezone = "Asia/Ho_Chi_Minh"
session.save_path = "$rtFwd/sessions"
session.use_strict_mode = 1
session.cookie_httponly = 1
$caLine
"@

$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
$phpQaIni = Join-Path $runtimeDir 'php-qa.ini'
$phpApacheIni = Join-Path $runtimeDir 'php.ini'
[System.IO.File]::WriteAllText($phpQaIni, $iniContent, $utf8NoBom)
[System.IO.File]::WriteAllText($phpApacheIni, $iniContent, $utf8NoBom)

$env:PATH = "D:\wamp64\bin\php\php8.3.14;" + $env:PATH
$loadedMods = & $phpExe -n -c $phpQaIni -r "echo implode(',', get_loaded_extensions());"
if ($LASTEXITCODE -ne 0) {
    Write-Error "Failed to execute PHP 8.3.14 with php-qa.ini"
    exit 1
}

$requiredExts = @('pdo_mysql', 'mysqli', 'mbstring', 'fileinfo', 'gd', 'openssl', 'curl', 'intl', 'zip', 'sodium')
$modList = $loadedMods.Split(',')
$missingExts = $requiredExts | Where-Object { $modList -notcontains $_ }
if ($missingExts.Count -gt 0) {
    Write-Error ("Missing PHP extensions: " + ($missingExts -join ', '))
    exit 1
}

$statePath = Join-Path $runtimeDir 'env.state.json'
$trackedPids = @()
if (Test-Path $statePath) {
    try {
        $st = Get-Content $statePath -Raw | ConvertFrom-Json
        if ($st.mysqldPid) { $trackedPids += [int]$st.mysqldPid }
        if ($st.httpdPid) { $trackedPids += [int]$st.httpdPid }
        if ($st.trackedPids) {
            foreach ($tp in $st.trackedPids) { $trackedPids += [int]$tp }
        }
    } catch { }
}
foreach ($pf in @((Join-Path $runtimeDir 'mysql.pid'), (Join-Path $runtimeDir 'apache\logs\httpd.pid'))) {
    if (Test-Path $pf) {
        $rawPid = (Get-Content $pf -Raw -ErrorAction SilentlyContinue).Trim()
        if ($rawPid -match '^\d+$') { $trackedPids += [int]$rawPid }
    }
}
$trackedPids = $trackedPids | Select-Object -Unique

foreach ($port in @($MysqlPort, $HttpPort)) {
    $conns = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue
    if ($conns) {
        foreach ($c in $conns) {
            $ownerPid = [int]$c.OwningProcess
            if ($trackedPids -contains $ownerPid) { continue }
            $parentId = $null
            try {
                $wproc = Get-CimInstance Win32_Process -Filter "ProcessId=$ownerPid" -ErrorAction SilentlyContinue
                if ($wproc) { $parentId = [int]$wproc.ParentProcessId }
            } catch { }
            if ($parentId -and ($trackedPids -contains $parentId)) { continue }
            Write-Error "Port $port is already bound by untracked PID $ownerPid."
            exit 1
        }
    }
}

Write-Output "PREFLIGHT_OK root=$Root php=8.3.14 extensions=OK mysqlPort=$MysqlPort httpPort=$HttpPort"
exit 0
