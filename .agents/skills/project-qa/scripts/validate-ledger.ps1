param(
    [string]$Root = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path,
    [ValidateSet('Schema','LocalQA','Staging','PublicProd')]
    [string]$Target = 'Schema',
    [switch]$StrictRelease
)

$ErrorActionPreference = 'Stop'

if ($StrictRelease -and $Target -eq 'Schema') {
    $Target = 'PublicProd'
}

$ledgerPath = Join-Path $Root '.agents\remediation\findings.jsonl'
$featureMapPath = Join-Path $Root '.agents\FEATURE_MAP.md'
$remediationDir = Join-Path $Root '.agents\remediation'

if (-not (Test-Path $ledgerPath)) {
    Write-Error "Missing ledger: $ledgerPath"
    exit 1
}
if (-not (Test-Path $featureMapPath)) {
    Write-Error "Missing FEATURE_MAP.md: $featureMapPath"
    exit 1
}

$featureMapLines = Get-Content -Path $featureMapPath -Encoding UTF8
$featureTargets = @{}
$lines = Get-Content -Path $ledgerPath -Encoding UTF8
if ($lines.Count -eq 0) {
    Write-Error "findings.jsonl is empty."
    exit 1
}

$requiredProps = @('id','parent_id','original_severity','current_severity','features','evidence','affected_symbols','root_cause','dependencies','acceptance_criteria','verification_method','status','evidence_ref','blocker')
$validStatuses = @('open','in_progress','implemented','fixed','verified','verified_local','verified_staging','blocked_external','failed')
$ids = @{}
$objects = @()
$parents = @{}
$statusCounts = @{}
$errors = @()

# Keep historical ledger IDs, but require each to resolve through the current feature map.
foreach ($mapLine in $featureMapLines) {
    if ($mapLine -match '^\|\s*(FT-\d{2})\s*\|.*\]\((features/[a-z-]+\.md)\)\s*\|\s*$') {
        $featureId = $Matches[1]
        $featurePath = $Matches[2]
        if ($featureTargets.ContainsKey($featureId)) {
            $errors += "FEATURE_MAP.md: duplicate mapping for '$featureId'."
        } else {
            $featureTargets[$featureId] = $featurePath
        }
        $featureFile = Join-Path $Root (Join-Path '.agents' ($featurePath -replace '/', '\'))
        if (-not (Test-Path -LiteralPath $featureFile -PathType Leaf)) {
            $errors += "FEATURE_MAP.md: mapped document '$featurePath' for '$featureId' does not exist."
        }
    }
}

for ($idx = 0; $idx -lt $lines.Count; $idx++) {
    $lineNum = $idx + 1
    $raw = $lines[$idx].Trim()
    if (-not $raw) {
        $errors += "Line $lineNum is blank."
        continue
    }
    try {
        $obj = $raw | ConvertFrom-Json
    } catch {
        $errors += "Line $lineNum invalid JSON: $($_.Exception.Message)"
        continue
    }

    foreach ($prop in $requiredProps) {
        if (-not ($obj.PSObject.Properties.Name -contains $prop)) {
            $errors += "Line $lineNum ($($obj.id)) missing field '$prop'."
        }
    }

    if ($ids.ContainsKey($obj.id)) {
        $errors += "Duplicate finding id '$($obj.id)' at line $lineNum."
    } else {
        $ids[$obj.id] = $obj
    }
    $objects += $obj
    $parents[$obj.parent_id] = $true

    if ($validStatuses -notcontains $obj.status) {
        $errors += "$($obj.id): invalid status '$($obj.status)'."
    }
    if (-not $statusCounts.ContainsKey($obj.status)) { $statusCounts[$obj.status] = 0 }
    $statusCounts[$obj.status]++

    foreach ($ft in $obj.features) {
        if (-not $featureTargets.ContainsKey($ft)) {
            $errors += "$($obj.id): feature '$ft' has no current mapping in FEATURE_MAP.md."
        }
    }

    if ($obj.status -in @('fixed','verified','verified_local','verified_staging')) {
        if (-not $obj.evidence_ref) {
            $errors += "$($obj.id): status '$($obj.status)' requires non-null evidence_ref."
        } else {
            $evFile = Join-Path $remediationDir $obj.evidence_ref
            if (-not (Test-Path $evFile)) {
                $errors += "$($obj.id): evidence_ref '$($obj.evidence_ref)' not found on disk."
            }
        }
    }
}

# Dependency graph checks: existence, false external-block check, and cycle detection
foreach ($obj in $objects) {
    foreach ($dep in $obj.dependencies) {
        if (-not $ids.ContainsKey($dep) -and ($dep -notmatch '^WP-\d+$')) {
            $errors += "$($obj.id): dependency '$dep' does not reference any known finding or WP."
        } elseif ($ids.ContainsKey($dep)) {
            $depObj = $ids[$dep]
            $allowExt = ($obj.PSObject.Properties.Name -contains 'allow_external_dep') -and [bool]$obj.allow_external_dep
            if ($obj.status -ne 'blocked_external' -and $depObj.status -eq 'blocked_external' -and -not $allowExt) {
                $errors += "$($obj.id): non-blocked finding incorrectly depends on blocked_external finding '$dep'."
            }
        }
    }
}

# DFS cycle check across finding IDs
$visitState = @{} # 0=unvisited, 1=visiting, 2=visited
function Test-Cycle([string]$nodeId, [System.Collections.Generic.List[string]]$trail) {
    $state = if ($visitState.ContainsKey($nodeId)) { $visitState[$nodeId] } else { 0 }
    if ($state -eq 1) { return $true }
    if ($state -eq 2) { return $false }
    $visitState[$nodeId] = 1
    $trail.Add($nodeId)
    $node = $ids[$nodeId]
    foreach ($dep in $node.dependencies) {
        if ($ids.ContainsKey($dep)) {
            if (Test-Cycle $dep $trail) { return $true }
        }
    }
    $trail.RemoveAt($trail.Count - 1)
    $visitState[$nodeId] = 2
    return $false
}

foreach ($k in $ids.Keys) {
    $trail = New-Object 'System.Collections.Generic.List[string]'
    if (Test-Cycle $k $trail) {
        $errors += "Dependency cycle detected involving: $($trail -join ' -> ')."
        break
    }
}

# Target gate checks
foreach ($obj in $objects) {
    if ($Target -eq 'LocalQA') {
        if ($obj.status -eq 'blocked_external') {
            if ([string]::IsNullOrWhiteSpace($obj.blocker)) {
                $errors += "LocalQA failed: $($obj.id) is blocked_external without blocker text."
            }
        } elseif ($obj.status -notin @('verified','verified_local','verified_staging')) {
            $errors += "LocalQA failed: $($obj.id) has status '$($obj.status)'."
        }
    } elseif ($Target -eq 'Staging') {
        if ($obj.id -eq 'RA-06.4') {
            if ($obj.status -notin @('verified','verified_staging')) {
                $errors += "Staging failed: Docker runtime verification ($($obj.id)) has status '$($obj.status)' (must be verified_staging)."
            }
        } elseif ($obj.status -eq 'blocked_external') {
            if ($obj.id -ne 'F-20.1' -and $obj.id -ne 'EXT-01') {
                $errors += "Staging failed: unexpected blocked_external finding '$($obj.id)'."
            }
        } elseif ($obj.status -notin @('verified','verified_local','verified_staging')) {
            $errors += "Staging failed: $($obj.id) has status '$($obj.status)'."
        }
    } elseif ($Target -eq 'PublicProd') {
        if ($obj.status -notin @('verified','verified_staging')) {
            $errors += "PublicProd failed: $($obj.id) has status '$($obj.status)'."
        }
        if ($obj.status -eq 'blocked_external' -and [string]::IsNullOrWhiteSpace($obj.blocker)) {
            $errors += "PublicProd failed: $($obj.id) is blocked_external without blocker text."
        }
    }
}

for ($n = 1; $n -le 20; $n++) {
    $expected = "F-{0:D2}" -f $n
    if (-not $parents.ContainsKey($expected)) {
        $errors += "Missing parent finding $expected in findings.jsonl."
    }
}

if ($errors.Count -gt 0) {
    foreach ($e in $errors) { Write-Error $e }
    exit 1
}

$summaryParts = $statusCounts.Keys | Sort-Object | ForEach-Object { "$_=$($statusCounts[$_])" }
Write-Output ("LEDGER_OK target=" + $Target + " total=" + $lines.Count + " parents=20 " + ($summaryParts -join ' '))
exit 0
