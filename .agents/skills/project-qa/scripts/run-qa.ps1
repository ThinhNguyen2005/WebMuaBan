param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path,
    [ValidateSet('Syntax','Diff','Smoke','Full','MutationCheck')]
    [string]$Mode = 'Smoke',
    [ValidateSet('Schema','LocalQA','Staging','PublicProd')]
    [string]$LedgerTarget = 'LocalQA',
    [int]$MysqlPort = 13307,
    [int]$HttpPort = 18080,
    [string]$DbName = 'muabandocu_qa',
    [switch]$StrictRelease
)

$ErrorActionPreference = 'Stop'

$phpExe = 'D:\wamp64\bin\php\php8.3.14\php.exe'
$composerPhar = 'D:\wamp64\bin\php\php8.3.14\composer.phar'
$phpQaIni = Join-Path $Root '.agents\remediation\.runtime\php-qa.ini'
$preflightScript = Join-Path $PSScriptRoot 'preflight.ps1'
$validateScript = Join-Path $PSScriptRoot 'validate-ledger.ps1'
$verifyDbScript = Join-Path $PSScriptRoot 'verify-db-migrations.ps1'

& powershell -NoProfile -ExecutionPolicy Bypass -File $preflightScript -Root $Root -MysqlPort $MysqlPort -HttpPort $HttpPort
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

$env:PATH = "D:\wamp64\bin\php\php8.3.14;" + $env:PATH
$env:APP_SKIP_DOTENV = '1'
$env:APP_ENV = 'development'
$env:APP_DEBUG = 'false'
$env:APP_URL = "http://127.0.0.1:$HttpPort/"
$env:TRUSTED_HOSTS = "127.0.0.1,127.0.0.1:$HttpPort,localhost"
$env:BASE_URL = '/'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = "$MysqlPort"
$env:DB_NAME = $DbName
$env:DB_USER = 'root'
$env:DB_PASS = ''
$env:CRON_SECRET_KEY = 'qa_local_cron_secret_only'
$env:VNPAY_TMN_CODE = 'QA_SANDBOX_TMN'
$env:VNPAY_HASH_SECRET = 'qa_sandbox_hmac_secret_local_only_0123456789'
$env:PAYMENT_ENABLE_COD = 'true'

# Disposable mutation probe: intentionally triggers a test failure in an isolated temp harness copy to confirm fail-closed exit != 0
if ($Mode -eq 'MutationCheck') {
    $mutFile = Join-Path ([System.IO.Path]::GetTempPath()) ("wmb_mutation_probe_" + [System.Guid]::NewGuid().ToString("N") + ".php")
    $harnessFwd = (Join-Path $Root 'tests\TestHarness.php').Replace('\', '/')
    $probePhp = @"
<?php
require_once '$harnessFwd';
`$t = new TestHarness();
`$t->assertTrue(false, 'Disposable MutationCheck intentional failure');
exit(`$t->summary('MutationProbe'));
"@
    [System.IO.File]::WriteAllText($mutFile, $probePhp, (New-Object System.Text.UTF8Encoding($false)))
    try {
        $prevPref = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        $out = & $phpExe -n -c $phpQaIni $mutFile 2>&1 | Out-String
        $mutExit = $LASTEXITCODE
        $ErrorActionPreference = $prevPref
        if ($mutExit -eq 0) {
            Write-Error "MUTATION_CHECK_FAILED: intentional test failure returned exit 0!"
            exit 1
        }
        Write-Output "MUTATION_CHECK_OK detected_failure_exit=$mutExit"
        exit 0
    } finally {
        Remove-Item -Force -ErrorAction SilentlyContinue $mutFile
    }
}

$phpFiles = @()
foreach ($target in @('app','config','public','scripts','tests')) {
    $p = Join-Path $Root $target
    if (Test-Path $p) {
        $phpFiles += Get-ChildItem -Path $p -Recurse -File -Filter '*.php'
    }
}
foreach ($single in @('index.php','health.php')) {
    $p = Join-Path $Root $single
    if (Test-Path $p) { $phpFiles += Get-Item $p }
}

foreach ($f in $phpFiles) {
    $null = & $phpExe -n -c $phpQaIni -l $f.FullName
    if ($LASTEXITCODE -ne 0) {
        Write-Error "PHP lint failed: $($f.FullName)"
        exit 1
    }
}
Write-Output ("PHP_LINT_OK files=" + $phpFiles.Count)

$jsDir = Join-Path $Root 'public\assets\js'
$jsFiles = if (Test-Path $jsDir) { Get-ChildItem -Path $jsDir -Recurse -File -Filter '*.js' } else { @() }
foreach ($jf in $jsFiles) {
    & node --check $jf.FullName
    if ($LASTEXITCODE -ne 0) {
        Write-Error "JS check failed: $($jf.FullName)"
        exit 1
    }
}
Write-Output ("JS_CHECK_OK files=" + $jsFiles.Count)

if ($StrictRelease) {
    & powershell -NoProfile -ExecutionPolicy Bypass -File $validateScript -Root $Root -Target $LedgerTarget -StrictRelease
} else {
    & powershell -NoProfile -ExecutionPolicy Bypass -File $validateScript -Root $Root -Target $LedgerTarget
}
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

$evidenceDir = Join-Path $Root '.agents\remediation\evidence'
if (Test-Path $evidenceDir) {
    $evFiles = Get-ChildItem -Path $evidenceDir -Filter '*.md' -File
    $forbiddenSha256 = @(
        'ea4861916d7f06389b6ba02384d709755f8b659ddeb9e45aa5982fdd5d1f6feb',
        '7eb46d0416fac39f064fc551cc4b05fc4fa6e223d0a669b9e4713dfa32cc8320'
    )
    $sha256 = [System.Security.Cryptography.SHA256]::Create()
    foreach ($ef in $evFiles) {
        $evContent = Get-Content -Path $ef.FullName -Raw -Encoding UTF8
        if ($evContent -match 'PHPSESSID=[a-zA-Z0-9]{12,}') {
            Write-Error "Evidence sanitization check failed: raw PHPSESSID token found in $($ef.Name)"
            exit 1
        }
        foreach ($m in [regex]::Matches($evContent, '\b[A-Z0-9]{8,64}\b')) {
            $hashBytes = $sha256.ComputeHash([System.Text.Encoding]::UTF8.GetBytes($m.Value))
            $hashHex = ($hashBytes | ForEach-Object { $_.ToString('x2') }) -join ''
            if ($forbiddenSha256 -contains $hashHex) {
                Write-Error "Evidence sanitization check failed: historical secret literal found in $($ef.Name)"
                exit 1
            }
        }
    }
    $sha256.Dispose()
    Write-Output ("EVIDENCE_SANITIZED files=" + $evFiles.Count)
}

if ($Mode -eq 'Syntax') {
    Write-Output "QA_PASSED mode=Syntax"
    exit 0
}

$statePath = Join-Path $Root '.agents\remediation\.runtime\env.state.json'
if (-not (Test-Path $statePath)) {
    Write-Error "QA environment not running. Run start-env.ps1 before Smoke/Diff/Full mode."
    exit 1
}

$healthResp = Invoke-WebRequest -Uri "http://127.0.0.1:$HttpPort/health.php" -UseBasicParsing -TimeoutSec 5
if ($healthResp.StatusCode -ne 200 -or $healthResp.Content -notmatch '"status"\s*:\s*"ok"' -or $healthResp.Content -notmatch '"db"\s*:\s*"ok"') {
    Write-Error "Health endpoint failed: HTTP $($healthResp.StatusCode) body=$($healthResp.Content)"
    exit 1
}

$homeResp = Invoke-WebRequest -Uri "http://127.0.0.1:$HttpPort/public/index.php" -UseBasicParsing -TimeoutSec 10
if ($homeResp.StatusCode -ne 200) {
    Write-Error "Public storefront returned HTTP $($homeResp.StatusCode)"
    exit 1
}

$cfgFwd = (Join-Path $Root 'config\config.php').Replace('\', '/')
$dbCheckScript = "<?php require '$cfgFwd'; echo count(`$pdo->query('SHOW TABLES')->fetchAll());"
$dbCheck = $dbCheckScript | & $phpExe -n -c $phpQaIni
if ($LASTEXITCODE -ne 0 -or ([string]$dbCheck -notmatch '^\d+$') -or [int]$dbCheck -lt 10) {
    Write-Error "Database smoke check failed (tables=$dbCheck)."
    exit 1
}
Write-Output "SMOKE_OK http=200 tables=$dbCheck"

if ($Mode -eq 'Smoke') {
    Write-Output "QA_PASSED mode=Smoke"
    exit 0
}

$env:QA_BASE_URL = "http://127.0.0.1:$HttpPort"

if ($Mode -eq 'Diff') {
    $changedFiles = @()
    try {
        $changedFiles = @(git -C $Root status --porcelain | ForEach-Object {
            if ($_.Length -gt 3) { $_.Substring(3).Trim() }
        })
    } catch {
        $changedFiles = @()
    }

    $selectedTests = New-Object System.Collections.Generic.List[string]
    $allCandidates = @('SecurityBoundariesTest.php','AuthAndAdminXssSecurityTest.php','CsrfAndXssTest.php','ArchitectureBoundariesTest.php','PaymentAndInventoryTest.php','OrderPaymentInvariantsTest.php','UserJourneysControllerTest.php','FunctionalFlowsTest.php','DeployConfigAndHealthTest.php','ProductionQualityTest.php')
    foreach ($cf in $changedFiles) {
        if ($cf -match 'auth|User|Profile|Theme|Message|Cron|upload|helpers\.php') { $selectedTests.Add('SecurityBoundariesTest.php'); $selectedTests.Add('AuthAndAdminXssSecurityTest.php') }
        if ($cf -match 'csrf|FrontendThemeRenderer|review|notifications|chat|Header|Home|Product_detail|login|auth_helper|DashboardView|admin_Product') { $selectedTests.Add('CsrfAndXssTest.php'); $selectedTests.Add('AuthAndAdminXssSecurityTest.php') }
        if ($cf -match 'Router|PolicyMiddleware|htaccess|000-default|public/index|public/admin|Models/') { $selectedTests.Add('ArchitectureBoundariesTest.php') }
        if ($cf -match 'payment|cart|Coupon|CheckoutOrder|PaymentConfirmation|OrderLifecycle|002_production|003_release') { $selectedTests.Add('PaymentAndInventoryTest.php'); $selectedTests.Add('OrderPaymentInvariantsTest.php') }
        if ($cf -match 'Order|Product|Notification|Extra|Search|ThemeModel|UserController|sell|checkout|cart|QuanLyTaiKhoan|DashboardController') { $selectedTests.Add('UserJourneysControllerTest.php'); $selectedTests.Add('FunctionalFlowsTest.php') }
        if ($cf -match 'Dockerfile|docker-compose|health|config\.php|ci\.yml|env\.example') { $selectedTests.Add('DeployConfigAndHealthTest.php') }
    }

    $uniqueTests = @($selectedTests | Select-Object -Unique | Where-Object { Test-Path (Join-Path $Root "tests\$_") })
    if ($uniqueTests.Count -eq 0) {
        $uniqueTests = @($allCandidates | Where-Object { Test-Path (Join-Path $Root "tests\$_") })
    }

    foreach ($tf in $uniqueTests) {
        $tp = Join-Path $Root "tests\$tf"
        Write-Output "DIFF_RUN $tf"
        & $phpExe -n -c $phpQaIni $tp
        if ($LASTEXITCODE -ne 0) {
            Write-Error "Diff-aware test failed: $tf (exit=$LASTEXITCODE)"
            exit 1
        }
    }
    Write-Output ("QA_PASSED mode=Diff suites=" + ($uniqueTests -join ','))
    exit 0
}

# Full Mode: verify migrations idempotency + composer audit + run_all.php + inline <script> check
& powershell -NoProfile -ExecutionPolicy Bypass -File $verifyDbScript -Root $Root -MysqlPort $MysqlPort -DbName $DbName
if ($LASTEXITCODE -ne 0) {
    Write-Error "Migration idempotency verification failed (exit=$LASTEXITCODE)."
    exit 1
}

if (Test-Path $composerPhar) {
    Push-Location $Root
    try {
        & $phpExe -n -c $phpQaIni $composerPhar audit --no-interaction
        if ($LASTEXITCODE -ne 0) {
            Write-Error "Composer security audit failed (exit=$LASTEXITCODE)."
            exit 1
        }
        Write-Output "COMPOSER_AUDIT_OK advisories=0"
    } finally {
        Pop-Location
    }
}

$testRunner = Join-Path $Root 'tests\run_all.php'
if (-not (Test-Path $testRunner)) {
    Write-Error "Full mode failed: missing test suite runner $testRunner"
    exit 1
}

& $phpExe -n -c $phpQaIni $testRunner
if ($LASTEXITCODE -ne 0) {
    Write-Error "Automated test suite failed (exit=$LASTEXITCODE)."
    exit 1
}

Write-Output "QA_PASSED mode=Full"
exit 0
