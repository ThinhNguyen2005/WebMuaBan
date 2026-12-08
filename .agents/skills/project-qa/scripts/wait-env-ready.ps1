param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path,
    [int]$MysqlPort = 13307,
    [int]$HttpPort = 18080,
    [int]$TimeoutSec = 30,
    [int]$PollMs = 500
)

$ErrorActionPreference = 'Stop'

if ($MysqlPort -eq 3306) {
    Write-Error "Safety check failed: refusing MySQL port 3306. Use isolated QA port (default 13307)."
    exit 2
}

$runtimeDir = Join-Path $Root '.agents\remediation\.runtime'
$statePath = Join-Path $runtimeDir 'env.state.json'
$mysqlErrLog = Join-Path $runtimeDir 'mysql-error.log'
$apacheErrLog = Join-Path $runtimeDir 'apache\logs\error.log'

function Test-TcpPortBounded {
    param(
        [string]$HostAddr,
        [int]$Port,
        [int]$ConnectTimeoutMs = 1500
    )
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $iar = $client.BeginConnect($HostAddr, $Port, $null, $null)
        $connected = $iar.AsyncWaitHandle.WaitOne($ConnectTimeoutMs, $false)
        if ($connected -and $client.Connected) {
            $client.EndConnect($iar)
            return $true
        }
        return $false
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Write-StartupLogTails {
    foreach ($logFile in @($mysqlErrLog, $apacheErrLog)) {
        if (Test-Path $logFile) {
            Write-Output ("--- LOG TAIL: {0} ---" -f $logFile)
            Get-Content -Path $logFile -Tail 25 -ErrorAction SilentlyContinue | ForEach-Object { Write-Output $_ }
        }
    }
}

$deadline = (Get-Date).AddSeconds([Math]::Max(1, $TimeoutSec))
$lastReason = 'Waiting for env.state.json'

while ((Get-Date) -lt $deadline) {
    if (-not (Test-Path $statePath)) {
        $lastReason = "Missing $statePath"
        Start-Sleep -Milliseconds $PollMs
        continue
    }

    $state = $null
    try {
        $state = Get-Content -Path $statePath -Raw -Encoding UTF8 | ConvertFrom-Json
    } catch {
        $lastReason = "Unreadable env.state.json: $($_.Exception.Message)"
        Start-Sleep -Milliseconds $PollMs
        continue
    }

    $targetMysqlPort = if ($state.mysqlPort) { [int]$state.mysqlPort } else { $MysqlPort }
    $targetHttpPort = if ($state.httpPort) { [int]$state.httpPort } else { $HttpPort }
    if ($targetMysqlPort -eq 3306) {
        Write-Error "Safety check failed: state references forbidden MySQL port 3306."
        exit 2
    }

    $mPid = if ($state.mysqldPid) { [int]$state.mysqldPid } else { 0 }
    $hPid = if ($state.httpdPid) { [int]$state.httpdPid } else { 0 }
    $mProc = if ($mPid -gt 4) { Get-Process -Id $mPid -ErrorAction SilentlyContinue } else { $null }
    $hProc = if ($hPid -gt 4) { Get-Process -Id $hPid -ErrorAction SilentlyContinue } else { $null }

    if (-not $mProc) {
        Write-Output "ENV_WAIT_FAIL reason=mysqld_not_running pid=$mPid"
        Write-StartupLogTails
        exit 1
    }
    if (-not $hProc) {
        Write-Output "ENV_WAIT_FAIL reason=httpd_not_running pid=$hPid"
        Write-StartupLogTails
        exit 1
    }

    if (-not (Test-TcpPortBounded -HostAddr '127.0.0.1' -Port $targetMysqlPort -ConnectTimeoutMs 1500)) {
        $lastReason = "TCP 127.0.0.1:$targetMysqlPort not ready"
        Start-Sleep -Milliseconds $PollMs
        continue
    }

    if (-not (Test-TcpPortBounded -HostAddr '127.0.0.1' -Port $targetHttpPort -ConnectTimeoutMs 1500)) {
        $lastReason = "TCP 127.0.0.1:$targetHttpPort not ready"
        Start-Sleep -Milliseconds $PollMs
        continue
    }

    try {
        $resp = Invoke-WebRequest -Uri "http://127.0.0.1:$targetHttpPort/health.php" -UseBasicParsing -TimeoutSec 3
        if ($resp.StatusCode -eq 200 -and $resp.Content -match '"status"\s*:\s*"ok"' -and $resp.Content -match '"db"\s*:\s*"ok"') {
            $sessId = if ($state.sessionId) { $state.sessionId } else { 'legacy' }
            Write-Output ("ENV_READY sessionId={0} mysqldPid={1} httpdPid={2} mysql=127.0.0.1:{3} http=http://127.0.0.1:{4} health=200" -f $sessId, $mPid, $hPid, $targetMysqlPort, $targetHttpPort)
            exit 0
        }
        $lastReason = "Unexpected health response HTTP $($resp.StatusCode)"
    } catch {
        $lastReason = "Health request error: $($_.Exception.Message)"
    }

    Start-Sleep -Milliseconds $PollMs
}

Write-Output ("ENV_WAIT_TIMEOUT timeoutSec={0} reason={1}" -f $TimeoutSec, $lastReason)
Write-StartupLogTails
exit 1
