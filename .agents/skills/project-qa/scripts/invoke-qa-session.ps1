param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path,
    [switch]$ResetDb,
    [ValidateSet('Syntax','Diff','Smoke','Full','MutationCheck')]
    [string]$Mode = 'Full',
    [ValidateSet('Schema','LocalQA','Staging','PublicProd')]
    [string]$LedgerTarget = 'LocalQA',
    [int]$MysqlPort = 13307,
    [int]$HttpPort = 18080,
    [string]$DbName = 'muabandocu_qa',
    [int]$ReadyTimeoutSec = 30,
    [switch]$StrictRelease,
    [switch]$ReuseExisting,
    [switch]$RunLighthouse,
    [switch]$LeaveRunning,
    [string]$EvidenceOutPath = ''
)

$ErrorActionPreference = 'Stop'

if ($MysqlPort -eq 3306) {
    Write-Error "Safety check failed: refusing MySQL port 3306. Use isolated QA port (default 13307)."
    exit 2
}

$startScript = Join-Path $PSScriptRoot 'start-env.ps1'
$waitScript = Join-Path $PSScriptRoot 'wait-env-ready.ps1'
$runQaScript = Join-Path $PSScriptRoot 'run-qa.ps1'
$stopScript = Join-Path $PSScriptRoot 'stop-env.ps1'
$statePath = Join-Path $Root '.agents\remediation\.runtime\env.state.json'

$startedBySession = $false
$qaExitCode = 1
$readyLine = ''
$lighthouseSummary = @()
$cleanupStatus = 'not_run'

try {
    # Step 1: Start server asynchronously (or reuse verified healthy QA instance when requested)
    $startArgs = @(
        '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $startScript,
        '-Root', $Root,
        '-MysqlPort', "$MysqlPort",
        '-HttpPort', "$HttpPort",
        '-DbName', $DbName,
        '-ReadyTimeoutSec', "$ReadyTimeoutSec"
    )
    if ($ResetDb) { $startArgs += '-ResetDb' }
    if ($ReuseExisting) { $startArgs += '-ReuseExisting' }

    & powershell @startArgs
    if ($LASTEXITCODE -ne 0) {
        throw "QA server startup failed (exit=$LASTEXITCODE)."
    }
    $startedBySession = $true

    # Step 2: Verify PID and ownership state recorded in runtime metadata
    if (-not (Test-Path $statePath)) {
        throw "Ownership tracking error: missing $statePath after startup."
    }
    $state = Get-Content -Path $statePath -Raw -Encoding UTF8 | ConvertFrom-Json
    if ([int]$state.mysqlPort -eq 3306) {
        throw "Refusing state referencing forbidden MySQL port 3306."
    }
    Write-Output ("OWNERSHIP_TRACKED sessionId={0} mysqldPid={1} httpdPid={2} ports={3}/{4}" -f $state.sessionId, $state.mysqldPid, $state.httpdPid, $state.mysqlPort, $state.httpPort)

    # Step 3: Bounded readiness check (TCP ports + owned PIDs + HTTP /health.php 200)
    $readyOut = & powershell -NoProfile -ExecutionPolicy Bypass -File $waitScript -Root $Root -MysqlPort $MysqlPort -HttpPort $HttpPort -TimeoutSec $ReadyTimeoutSec
    $readyCode = $LASTEXITCODE
    $readyOut | ForEach-Object { Write-Output $_ }
    if ($readyCode -ne 0) {
        throw "Bounded readiness verification failed (exit=$readyCode)."
    }
    $readyLine = ($readyOut | Where-Object { $_ -match '^ENV_READY' } | Select-Object -Last 1)

    # Step 4: Execute regression suite and optional Lighthouse checks independently
    $qaArgs = @(
        '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $runQaScript,
        '-Root', $Root,
        '-Mode', $Mode,
        '-LedgerTarget', $LedgerTarget,
        '-MysqlPort', "$MysqlPort",
        '-HttpPort', "$HttpPort",
        '-DbName', $DbName
    )
    if ($StrictRelease) { $qaArgs += '-StrictRelease' }

    & powershell @qaArgs
    $qaExitCode = $LASTEXITCODE
    if ($qaExitCode -ne 0) {
        throw "QA suite failed with exit=$qaExitCode."
    }

    if ($RunLighthouse) {
        $npxCmd = Get-Command npx.cmd -ErrorAction SilentlyContinue
        $chromeBin = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
        if ($npxCmd -and (Test-Path $chromeBin)) {
            $env:CHROME_PATH = $chromeBin
            $tmpLh = Join-Path ([System.IO.Path]::GetTempPath()) ("wmb_qa_lh_" + [System.Guid]::NewGuid().ToString("N"))
            New-Item -ItemType Directory -Force -Path $tmpLh | Out-Null
            try {
                $prevPref = $ErrorActionPreference
                $ErrorActionPreference = 'Continue'
                foreach ($pageTarget in @(
                    @{ Name = 'home'; Url = "http://127.0.0.1:$HttpPort/" },
                    @{ Name = 'products'; Url = "http://127.0.0.1:$HttpPort/products" }
                )) {
                    $jsonOut = Join-Path $tmpLh "$($pageTarget.Name).json"
                    & npx.cmd --no-install lighthouse $pageTarget.Url --output=json --output-path="$jsonOut" --chrome-flags="--headless=new --no-sandbox --disable-gpu" --only-categories=performance,accessibility,best-practices,seo --quiet 2>&1 | Out-Null
                    $lhCode = $LASTEXITCODE
                    if (Test-Path $jsonOut) {
                        $rep = Get-Content -Path $jsonOut -Raw -Encoding UTF8 | ConvertFrom-Json
                        $entry = @{
                            page = $pageTarget.Name
                            exit = $lhCode
                            perf = [math]::Round($rep.categories.performance.score * 100)
                            a11y = [math]::Round($rep.categories.accessibility.score * 100)
                            bp   = [math]::Round($rep.categories.'best-practices'.score * 100)
                            seo  = [math]::Round($rep.categories.seo.score * 100)
                        }
                        $lighthouseSummary += $entry
                        Write-Output ("LH_SCORE page={0} exit={1} perf={2} a11y={3} bp={4} seo={5}" -f $entry.page, $entry.exit, $entry.perf, $entry.a11y, $entry.bp, $entry.seo)
                    } else {
                        Write-Output ("LH_SKIPPED page={0} exit={1}" -f $pageTarget.Name, $lhCode)
                    }
                }
                $ErrorActionPreference = $prevPref
            } finally {
                Remove-Item -Recurse -Force -ErrorAction SilentlyContinue $tmpLh
            }
        } else {
            Write-Output "LH_SKIPPED reason=npx_or_chrome_unavailable"
        }
    }

    # Step 5: Collect structured evidence summary
    $evidenceObj = @{
        timestamp   = (Get-Date).ToString("o")
        sessionId   = $state.sessionId
        mysqldPid   = $state.mysqldPid
        httpdPid    = $state.httpdPid
        mysqlPort   = $MysqlPort
        httpPort    = $HttpPort
        mode        = $Mode
        ledger      = $LedgerTarget
        ready       = $readyLine
        qaExitCode  = $qaExitCode
        lighthouse  = $lighthouseSummary
    }
    if (-not [string]::IsNullOrWhiteSpace($EvidenceOutPath)) {
        $evDir = Split-Path -Parent $EvidenceOutPath
        if ($evDir -and (-not (Test-Path $evDir))) {
            New-Item -ItemType Directory -Force -Path $evDir | Out-Null
        }
        $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
        [System.IO.File]::WriteAllText($EvidenceOutPath, ($evidenceObj | ConvertTo-Json -Depth 10), $utf8NoBom)
    }
    Write-Output ("QA_SESSION_EVIDENCE mode={0} ledger={1} exit={2} sessionId={3}" -f $Mode, $LedgerTarget, $qaExitCode, $state.sessionId)
} finally {
    # Step 6: Deterministic ownership-scoped cleanup
    if ($LeaveRunning) {
        $cleanupStatus = 'left_running_by_flag'
        Write-Output "QA_SESSION_CLEANUP skipped=LeaveRunning"
    } elseif ($startedBySession -or (Test-Path $statePath)) {
        $prevPref = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        & powershell -NoProfile -ExecutionPolicy Bypass -File $stopScript -Root $Root
        $stopExit = $LASTEXITCODE
        $ErrorActionPreference = $prevPref
        $cleanupStatus = "stopped_exit=$stopExit"
    } else {
        $cleanupStatus = 'no_owned_server'
    }
}

exit $qaExitCode
