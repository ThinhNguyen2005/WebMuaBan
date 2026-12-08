<?php
declare(strict_types=1);

/**
 * Unified automated test runner executing all tests/*Test.php suites
 * in isolated child PHP processes.
 */

$testsDir = __DIR__;
$preferredOrder = [
    'SecurityBoundariesTest.php',
    'AuthAndAdminXssSecurityTest.php',
    'CsrfAndXssTest.php',
    'ArchitectureBoundariesTest.php',
    'PaymentAndInventoryTest.php',
    'OrderPaymentInvariantsTest.php',
    'UserJourneysControllerTest.php',
    'FunctionalFlowsTest.php',
    'DeployConfigAndHealthTest.php',
    'ProductionQualityTest.php',
];

$discovered = glob($testsDir . DIRECTORY_SEPARATOR . '*Test.php') ?: [];
$byName = [];
foreach ($discovered as $path) {
    $byName[basename($path)] = $path;
}

$orderedPaths = [];
foreach ($preferredOrder as $name) {
    if (isset($byName[$name])) {
        $orderedPaths[] = $byName[$name];
        unset($byName[$name]);
    }
}
ksort($byName);
foreach ($byName as $extraPath) {
    $orderedPaths[] = $extraPath;
}

if (empty($orderedPaths)) {
    fwrite(STDERR, "No test suites discovered in {$testsDir}\n");
    exit(1);
}

$phpBin = PHP_BINARY;
$phpIni = php_ini_loaded_file();
$iniFlag = ($phpIni !== false && is_file($phpIni)) ? (' -c ' . escapeshellarg($phpIni)) : '';

$failedSuites = [];
$passedSuites = 0;

foreach ($orderedPaths as $suitePath) {
    $suiteName = basename($suitePath);
    echo ">>> Running {$suiteName}\n";

    $cmd = escapeshellarg($phpBin) . $iniFlag . ' ' . escapeshellarg($suitePath) . ' 2>&1';
    $lines = [];
    $exitCode = 1;
    exec($cmd, $lines, $exitCode);
    $output = implode("\n", $lines);
    echo $output . "\n";

    $hasValidSummary = preg_match('/^=== .+ SUMMARY: (\d+)\/(\d+) passed, 0 failed ===$/m', $output, $m) === 1
        && (int) $m[1] > 0
        && (int) $m[1] === (int) $m[2];

    if ($exitCode !== 0 || !$hasValidSummary) {
        $reason = $exitCode !== 0 ? "exit={$exitCode}" : 'missing valid passing SUMMARY';
        $failedSuites[] = $suiteName . " ({$reason})";
    } else {
        $passedSuites++;
    }
    echo "\n";
}

$total = count($orderedPaths);
if (!empty($failedSuites)) {
    echo "RUN_ALL_FAILED passed={$passedSuites}/{$total} failed=" . implode(', ', $failedSuites) . "\n";
    exit(1);
}

echo "RUN_ALL_PASSED suites={$passedSuites}/{$total}\n";
exit(0);
