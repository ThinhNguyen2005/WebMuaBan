<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$root = $t->rootDir();
$phpExe = PHP_BINARY;
$phpIni = php_ini_loaded_file();
$iniArg = ($phpIni !== false && is_file($phpIni)) ? (' -c ' . escapeshellarg($phpIni)) : '';
$nFlag = ($phpIni !== false && is_string($phpIni) && basename($phpIni) === 'php-qa.ini') ? ' -n' : '';

$runIsolatedConfigSnippet = static function (array $envOverrides, string $code) use ($root, $phpExe, $iniArg, $nFlag): array {
    $env = array_merge(getenv() ?: [], $_ENV);
    $env['APP_SKIP_DOTENV'] = '1';
    foreach ($env as $k => $v) {
        if (!is_string($k) || is_array($v)) {
            unset($env[$k]);
        } else {
            $env[$k] = (string) $v;
        }
    }
    foreach ($envOverrides as $k => $v) {
        if ($v === null) {
            unset($env[$k]);
            putenv($k);
        } else {
            $env[$k] = (string) $v;
        }
    }
    $tmp = tempnam(sys_get_temp_dir(), 'cfgtest_');
    file_put_contents($tmp, "<?php\n" . $code);
    $cmd = escapeshellarg($phpExe) . $nFlag . $iniArg . ' ' . escapeshellarg($tmp);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $root, $env);
    $stdout = '';
    $stderr = '';
    $exit = 1;
    if (is_resource($proc)) {
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
    }
    @unlink($tmp);
    return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr];
};

// 1. RA-06.2 / F-03.3: Production fail-fast & canonical Host / APP_URL enforcement
$prodMissingRes = $runIsolatedConfigSnippet([
    'APP_ENV' => 'production',
    'DB_HOST' => '',
    'DB_NAME' => '',
    'DB_USER' => '',
    'DB_PASS' => '',
    'MYSQL_URL' => '',
    'DATABASE_URL' => '',
    'MYSQLHOST' => '',
    'APP_URL' => '',
    'CRON_SECRET_KEY' => '',
    'VNPAY_TMN_CODE' => '',
    'VNPAY_HASH_SECRET' => '',
], "require 'config/config.php'; echo 'SHOULD_NOT_REACH';");
$t->assertTrue($prodMissingRes['exit'] !== 0, 'RA-06.2 APP_ENV=production missing DB/secrets fails fast with non-zero CLI exit', 'exit=' . $prodMissingRes['exit'] . ' out=' . $prodMissingRes['stdout']);
$t->assertNotContains('SHOULD_NOT_REACH', $prodMissingRes['stdout'], 'RA-06.2 APP_ENV=production aborts execution cleanly');
$t->assertNotContains('rootpassword', $prodMissingRes['stdout'] . $prodMissingRes['stderr'], 'RA-06.2 Failure output leaks no credentials');

// Malicious HTTP_HOST cannot poison $vnp_Returnurl when APP_URL or TRUSTED_HOSTS is set
$hostPoisonRes = $runIsolatedConfigSnippet([
    'APP_ENV' => 'development',
    'APP_URL' => 'https://shop.example.com/',
    'TRUSTED_HOSTS' => 'shop.example.com,localhost,127.0.0.1',
    'DB_HOST' => (string) (getenv('DB_HOST') ?: '127.0.0.1'),
    'DB_PORT' => (string) getenv('DB_PORT'),
    'DB_NAME' => (string) getenv('DB_NAME'),
    'DB_USER' => (string) (getenv('DB_USER') ?: 'root'),
    'DB_PASS' => (string) (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''),
    'BASE_URL' => '/',
], "\$_SERVER['HTTP_HOST'] = 'evil-attacker.test'; require 'config/config.php'; echo \$vnp_Returnurl;");
$t->assertEquals(0, $hostPoisonRes['exit'], 'RA-06.2 Canonical APP_URL resolves clean return URL', $hostPoisonRes['stderr']);
$t->assertNotContains('evil-attacker.test', $hostPoisonRes['stdout'], 'RA-06.2 Untrusted HTTP_HOST cannot poison $vnp_Returnurl');
$t->assertContains('https://shop.example.com/', $hostPoisonRes['stdout'], 'RA-06.2 $vnp_Returnurl uses canonical APP_URL');

// CLI DB failure must exit non-zero (never silently exit 0)
$cliDbDownRes = $runIsolatedConfigSnippet([
    'APP_ENV' => 'development',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '19999',
    'DB_NAME' => 'nonexistent_db',
    'DB_USER' => 'root',
    'DB_PASS' => '',
], "require 'config/config.php'; echo 'SHOULD_NOT_REACH';");
$t->assertTrue($cliDbDownRes['exit'] !== 0, 'RA-06.2 CLI DB connection failure exits non-zero (never silent 0)', 'exit=' . $cliDbDownRes['exit']);
$t->assertNotContains('SHOULD_NOT_REACH', $cliDbDownRes['stdout'], 'RA-06.2 CLI DB connection failure stops before body execution');

// 2. RA-06.3: Healthcheck verifies live PDO SELECT 1 (200 ok when up, 503 degraded when DB unreachable)
$healthLive = $t->httpRequest('GET', 'health.php');
$t->assertEquals(200, $healthLive['status'], 'RA-06.3 Live GET /health.php returns HTTP 200');
$healthJson = json_decode($healthLive['body'], true);
$t->assertTrue(($healthJson['status'] ?? '') === 'ok' && ($healthJson['db'] ?? '') === 'ok', 'RA-06.3 /health.php confirms live DB query SELECT 1 ok', $healthLive['body']);

$healthDown = $runIsolatedConfigSnippet([
    'APP_ENV' => 'production',
    'APP_URL' => 'https://shop.example.com/',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '19999',
    'DB_NAME' => 'muabandocu_qa',
    'DB_USER' => 'bad_user',
    'DB_PASS' => 'secret_pass_should_not_leak',
    'CRON_SECRET_KEY' => 'prod_cron_secret_ok',
    'VNPAY_TMN_CODE' => 'PROD_TMN',
    'VNPAY_HASH_SECRET' => 'prod_hash_secret_ok',
], "require 'public/health.php'; echo '::CODE=' . http_response_code();");
$t->assertContains('"status":"degraded"', $healthDown['stdout'], 'RA-06.3 public/health.php reports degraded status when DB unreachable', $healthDown['stdout']);
$t->assertContains('::CODE=503', $healthDown['stdout'], 'RA-06.3 public/health.php returns HTTP 503 when DB unreachable', $healthDown['stdout']);
$t->assertNotContains('secret_pass_should_not_leak', $healthDown['stdout'], 'RA-06.3 Unhealthy healthcheck never leaks DB credentials');
$t->assertNotContains('SQLSTATE', $healthDown['stdout'], 'RA-06.3 Unhealthy healthcheck never leaks raw SQLSTATE');

// 3. RA-06.1: Dockerfile, .dockerignore, .docker/entrypoint.sh, docker-compose.yml hygiene
$dockerIgnore = (string) file_get_contents($root . '/.dockerignore');
$t->assertContains('.agents', $dockerIgnore, 'RA-06.1 .dockerignore excludes .agents directory');
$t->assertContains('tests', $dockerIgnore, 'RA-06.1 .dockerignore excludes tests directory');

$dockerfile = (string) file_get_contents($root . '/Dockerfile');
$t->assertContains('public/assets/uploads', $dockerfile, 'RA-06.1 Dockerfile initializes public/assets/uploads subdirectories');
$t->assertContains('vendor/autoload.php', file_get_contents($root . '/config/config.php'), 'RA-06.1 config checks vendor autoload');

$entrypoint = (string) file_get_contents($root . '/.docker/entrypoint.sh');
$t->assertContains('public/assets/uploads', $entrypoint, 'RA-06.1 .docker/entrypoint.sh initializes public/assets/uploads permissions');

$compose = (string) file_get_contents($root . '/docker-compose.yml');
$t->assertNotContains('PMA_ARBITRARY: 1', $compose, 'RA-06.1 docker-compose.yml removes unsafe PMA_ARBITRARY: 1');
$t->assertContains('/var/www/html/vendor', $compose, 'RA-06.1 docker-compose.yml protects container vendor/ from bind-mount overwrite');
$t->assertContains('002_production_remediation.sql', $compose, 'RA-06.1 docker-compose.yml mounts 002 migration into initdb');
$t->assertContains('003_release_blocker_remediation.sql', $compose, 'RA-06.1 docker-compose.yml mounts 003 migration into initdb');
$t->assertContains('healthcheck:', $compose, 'RA-06.1 docker-compose.yml declares container healthchecks');

// 4. RA-06.3 & F-17.1: .env.example & .github/workflows/ci.yml completeness
$envExample = (string) file_get_contents($root . '/.env.example');
foreach (['APP_URL=', 'TRUSTED_HOSTS=', 'CRON_SECRET_KEY=', 'PAYMENT_ENABLE_COD='] as $reqKey) {
    $t->assertContains($reqKey, $envExample, "RA-06.3 .env.example documents {$reqKey}");
}

$ciYml = (string) file_get_contents($root . '/.github/workflows/ci.yml');
$t->assertContains('003_release_blocker_remediation.sql', $ciYml, 'F-17.1 ci.yml applies 003_release_blocker_remediation.sql');
$t->assertContains('composer audit', $ciYml, 'F-17.1 ci.yml runs composer audit');
$t->assertContains('CRON_SECRET_KEY', $ciYml, 'F-17.1 ci.yml sets CRON_SECRET_KEY for Apache/tests');
$t->assertContains('php8.3-mysql', $ciYml, 'F-17.1 ci.yml installs Apache PHP 8.3 extensions');

exit($t->summary('DeployConfigAndHealthTest'));
