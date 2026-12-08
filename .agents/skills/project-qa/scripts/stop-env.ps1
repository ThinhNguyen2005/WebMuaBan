param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path
)

$ErrorActionPreference = 'Stop'
$runtimeDir = Join-Path $Root '.agents\remediation\.runtime'
$statePath = Join-Path $runtimeDir 'env.state.json'
$mysqladminExe = 'D:\wamp64\bin\mysql\mysql9.1.0\bin\mysqladmin.exe'

if (-not (Test-Path $statePath)) {
    Write-Output "ENV_STOPPED already_clean=True"
    exit 0
}

$state = Get-Content $statePath -Raw -Encoding UTF8 | ConvertFrom-Json
$mysqlPort = if ($state.mysqlPort) { [int]$state.mysqlPort } else { 13307 }
if ($mysqlPort -eq 3306) {
    Write-Error "Refusing to stop processes associated with MySQL port 3306."
    exit 2
}

$ownedRootPids = @()
if ($state.mysqldPid) { $ownedRootPids += [int]$state.mysqldPid }
if ($state.httpdPid) { $ownedRootPids += [int]$state.httpdPid }

# Protect port 3306 listeners strictly
$port3306Pids = @()
$conns3306 = Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue
if ($conns3306) {
    $port3306Pids = @($conns3306 | ForEach-Object { [int]$_.OwningProcess } | Select-Object -Unique)
}

function Test-OwnedQaProcess {
    param([int]$TargetPid)
    if ($TargetPid -le 4) { return $false }
    if ($port3306Pids -contains $TargetPid) { return $false }

    $wproc = Get-CimInstance Win32_Process -Filter "ProcessId=$TargetPid" -ErrorAction SilentlyContinue
    if (-not $wproc) { return $false }

    $procName = ([string]$wproc.Name).ToLowerInvariant()
    if ($procName -notin @('mysqld.exe', 'httpd.exe')) { return $false }

    $cmdLine = [string]$wproc.CommandLine
    $parentId = [int]$wproc.ParentProcessId
    $matchesRuntime = ($cmdLine -like '*.agents\remediation\.runtime*') -or
        ($cmdLine -like "*--port=$mysqlPort*") -or
        ($cmdLine -like '*httpd-qa.conf*')
    $isDirectChildOfOwned = ($ownedRootPids -contains $parentId) -and (
        ($cmdLine -like '*D:\wamp64\bin\mysql\*') -or ($cmdLine -like '*D:\wamp64\bin\apache\*')
    )

    return ($matchesRuntime -or $isDirectChildOfOwned)
}

if ($state.httpdPid -and (Test-OwnedQaProcess -TargetPid ([int]$state.httpdPid))) {
    $httpdProc = Get-Process -Id ([int]$state.httpdPid) -ErrorAction SilentlyContinue
    if ($httpdProc) {
        Stop-Process -Id $httpdProc.Id -Force -ErrorAction SilentlyContinue
        $httpdProc.WaitForExit(5000) | Out-Null
    }
}

if ($state.mysqldPid -and (Test-OwnedQaProcess -TargetPid ([int]$state.mysqldPid))) {
    $mysqldProc = Get-Process -Id ([int]$state.mysqldPid) -ErrorAction SilentlyContinue
    if ($mysqldProc) {
        if ((Test-Path $mysqladminExe) -and $mysqlPort -ne 3306) {
            $prevPref = $ErrorActionPreference
            $ErrorActionPreference = 'Continue'
            & $mysqladminExe -h 127.0.0.1 -P $mysqlPort -u root --default-character-set=utf8mb4 shutdown 2>&1 | Out-Null
            $ErrorActionPreference = $prevPref
            $null = $mysqldProc.WaitForExit(10000)
        }
        if (-not $mysqldProc.HasExited) {
            Stop-Process -Id $mysqldProc.Id -Force -ErrorAction SilentlyContinue
            $mysqldProc.WaitForExit(5000) | Out-Null
        }
    }
}

# Collect verified tracked PIDs plus any verified child workers spawned by owned mysqld/httpd
$candidatePids = New-Object System.Collections.Generic.List[int]
if ($state.trackedPids) {
    foreach ($tp in $state.trackedPids) { $candidatePids.Add([int]$tp) }
}
foreach ($rootPid in $ownedRootPids) {
    if ($rootPid -gt 4) {
        $children = Get-CimInstance Win32_Process -Filter "ParentProcessId=$rootPid" -ErrorAction SilentlyContinue
        foreach ($ch in $children) { $candidatePids.Add([int]$ch.ProcessId) }
    }
}
foreach ($port in @($mysqlPort, ([int]$state.httpPort))) {
    if ($port -and $port -ne 3306) {
        $conns = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue
        foreach ($c in $conns) { $candidatePids.Add([int]$c.OwningProcess) }
    }
}

foreach ($tPid in ($candidatePids | Select-Object -Unique)) {
    if (Test-OwnedQaProcess -TargetPid $tPid) {
        $leftover = Get-Process -Id $tPid -ErrorAction SilentlyContinue
        if ($leftover) {
            Stop-Process -Id $tPid -Force -ErrorAction SilentlyContinue
            $leftover.WaitForExit(3000) | Out-Null
        }
    }
}

Remove-Item -Path $statePath -Force -ErrorAction SilentlyContinue
$apachePidFile = Join-Path $runtimeDir 'apache\logs\httpd.pid'
$mysqlPidFile = Join-Path $runtimeDir 'mysql.pid'
Remove-Item -Path $apachePidFile -Force -ErrorAction SilentlyContinue
Remove-Item -Path $mysqlPidFile -Force -ErrorAction SilentlyContinue

Write-Output "ENV_STOPPED clean=True"
exit 0
