param(
    [string]$OutputCsv = (Join-Path $PSScriptRoot 'metrics-task-proxy.csv')
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$inputs = @(
    'app/View/admin/manage_products.php',
    'app/View/admin/stock.php'
)
$results = @()
$sha256 = [System.Security.Cryptography.SHA256]::Create()

for ($run = 1; $run -le 3; $run++) {
    $timer = [System.Diagnostics.Stopwatch]::StartNew()
    $loaded = @{}
    $originalHashes = @{}
    $bytesRead = 0
    foreach ($relative in $inputs) {
        $path = Join-Path $root $relative
        $bytes = [System.IO.File]::ReadAllBytes($path)
        $bytesRead += $bytes.Length
        $loaded[$relative] = [System.Text.Encoding]::UTF8.GetString($bytes)
        $originalHashes[$relative] = ([BitConverter]::ToString($sha256.ComputeHash($bytes))).Replace('-', '')
    }

    # Simulate two small form diffs in memory: accessible names for catalog search
    # and the admin stock save button. Nothing is written back to source files.
    $catalogBefore = $loaded['app/View/admin/manage_products.php']
    $stockBefore = $loaded['app/View/admin/stock.php']
    $catalogAnchor = '<form method="get" action="<?= htmlspecialchars(BASE_URL . ''public/admin/index.php'', ENT_QUOTES, ''UTF-8'') ?>">'
    $catalogReplacement = $catalogAnchor.Replace(' method="get"', ' method="get" aria-label="Lọc sản phẩm"')
    $stockAnchor = '<button type="button" class="stock-save'
    $stockReplacement = '<button type="button" aria-label="Lưu tồn kho" class="stock-save'
    $catalog = $catalogBefore.Replace($catalogAnchor, $catalogReplacement)
    $stock = $stockBefore.Replace($stockAnchor, $stockReplacement)
    $catalogChanged = $catalog -ne $catalogBefore
    $stockChanged = $stock -ne $stockBefore
    $simulatedAddedBytes = [System.Text.Encoding]::UTF8.GetByteCount($catalog) + [System.Text.Encoding]::UTF8.GetByteCount($stock) - $bytesRead
    $sourceFingerprintUnchanged = $true
    foreach ($relative in $inputs) {
        $currentBytes = [System.IO.File]::ReadAllBytes((Join-Path $root $relative))
        $currentHash = ([BitConverter]::ToString($sha256.ComputeHash($currentBytes))).Replace('-', '')
        if ($currentHash -ne $originalHashes[$relative]) { $sourceFingerprintUnchanged = $false }
    }

    $checks = [ordered]@{
        catalog_diff_anchor_found = $catalogChanged
        catalog_form_accessible_name_added = $catalog.Contains('aria-label="Lọc sản phẩm"')
        catalog_filter_preserved = $catalog.Contains('name="status"') -and $catalog.Contains('name="keyword"')
        admin_form_diff_anchor_found = $stockChanged
        admin_stock_accessible_name_added = $stock.Contains('aria-label="Lưu tồn kho"')
        admin_stock_product_binding_preserved = $stock.Contains('data-product-id=')
        original_source_fingerprint_unchanged = $sourceFingerprintUnchanged
    }
    $diffCheckPassed = -not ($checks.Values -contains $false)
    $timer.Stop()

    $results += [pscustomobject]@{
        Run = $run
        TaskProxy = 'in-memory catalog filter + admin stock form accessibility diff check'
        ElapsedMs = [Math]::Round($timer.Elapsed.TotalMilliseconds, 3)
        FilesRead = ($inputs -join ';')
        BytesRead = $bytesRead
        FilesChanged = 0
        BytesChanged = 0
        SimulatedAddedBytes = $simulatedAddedBytes
        DiffCheckPassed = $diffCheckPassed
        Checks = (($checks.GetEnumerator() | ForEach-Object { "$($_.Key)=$($_.Value)" }) -join ';')
    }
}

$results | Export-Csv -LiteralPath $OutputCsv -NoTypeInformation -Encoding utf8
$times = @($results | ForEach-Object { [double]$_.ElapsedMs } | Sort-Object)
$median = $times[1]
$summary = [pscustomobject]@{
    Runs = $results.Count
    MinMs = $times[0]
    MedianMs = $median
    MaxMs = $times[2]
    AllChecksPassed = -not ($results.DiffCheckPassed -contains $false)
    OutputCsv = $OutputCsv
}
$summary | Format-List
