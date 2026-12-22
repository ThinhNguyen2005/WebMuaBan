<?php
declare(strict_types=1);

/**
 * Shared test harness for isolated QA runs against Apache (18080) and MySQL (13307).
 */
final class TestHarness
{
    public PDO $pdo;
    public string $baseUrl;
    private string $rootDir;
    private string $cookieDir;
    private int $assertions = 0;
    private int $failures = 0;
    /** @var string[] */
    private array $failureMessages = [];

    public function __construct()
    {
        $this->rootDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
        if (getenv('DB_HOST') === false) {
            putenv('DB_HOST=127.0.0.1');
            $_ENV['DB_HOST'] = '127.0.0.1';
        }
        if (getenv('DB_PORT') === false) {
            putenv('DB_PORT=13307');
            $_ENV['DB_PORT'] = '13307';
        }
        if ((int) getenv('DB_PORT') === 3306) {
            throw new RuntimeException('Safety guard: refusing MySQL port 3306 in tests.');
        }
        if (getenv('DB_NAME') === false) {
            putenv('DB_NAME=muabandocu_qa');
            $_ENV['DB_NAME'] = 'muabandocu_qa';
        }
        if (getenv('DB_USER') === false) {
            putenv('DB_USER=root');
            $_ENV['DB_USER'] = 'root';
        }
        if (getenv('DB_PASS') === false) {
            putenv('DB_PASS=');
            $_ENV['DB_PASS'] = '';
        }
        if (getenv('BASE_URL') === false) {
            putenv('BASE_URL=/');
            $_ENV['BASE_URL'] = '/';
        }
        if (getenv('VNPAY_TMN_CODE') === false) {
            putenv('VNPAY_TMN_CODE=QA_SANDBOX_TMN');
            $_ENV['VNPAY_TMN_CODE'] = 'QA_SANDBOX_TMN';
        }
        if (getenv('VNPAY_HASH_SECRET') === false) {
            putenv('VNPAY_HASH_SECRET=qa_sandbox_hmac_secret_local_only_0123456789');
            $_ENV['VNPAY_HASH_SECRET'] = 'qa_sandbox_hmac_secret_local_only_0123456789';
        }

        $this->baseUrl = rtrim(getenv('QA_BASE_URL') ?: 'http://127.0.0.1:18080', '/');
        $this->cookieDir = $this->rootDir . '/.agents/remediation/.runtime/test-cookies/' . getmypid();
        if (!is_dir($this->cookieDir)) {
            mkdir($this->cookieDir, 0777, true);
        }

        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        global $pdo, $db, $baseUrl, $vnp_TmnCode, $vnp_HashSecret, $vnp_Url, $vnp_Returnurl, $vnp_apiUrl;
        require_once $this->rootDir . '/config/config.php';
        if (!($pdo instanceof PDO)) {
            throw new RuntimeException('Failed to initialize isolated test PDO connection.');
        }
        $this->pdo = $pdo;
    }

    public function rootDir(): string
    {
        return $this->rootDir;
    }

    public function newCookieJar(string $name): string
    {
        $path = $this->cookieDir . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $name) . '.txt';
        if (file_exists($path)) {
            unlink($path);
        }
        return $path;
    }

    public function getCookieValue(string $cookieJar, string $cookieName): ?string
    {
        if (!file_exists($cookieJar)) {
            return null;
        }
        $lines = file($cookieJar, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos($line, '#') === 0 && strpos($line, '#HttpOnly_') !== 0) {
                continue;
            }
            $cols = explode("\t", $line);
            if (count($cols) >= 7 && $cols[5] === $cookieName) {
                return $cols[6];
            }
        }
        return null;
    }

    /**
     * @return array{status:int, headers:string, body:string, effective_url:string}
     */
    public function httpRequest(
        string $method,
        string $path,
        $body = null,
        ?string $cookieJar = null,
        array $headers = [],
        bool $followLocation = false
    ): array {
        $url = (strpos($path, 'http') === 0) ? $path : ($this->baseUrl . '/' . ltrim($path, '/'));
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $followLocation);

        if ($cookieJar !== null) {
            curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
            curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
        }

        if ($body !== null) {
            if (is_array($body)) {
                $hasCurlFile = false;
                foreach ($body as $val) {
                    if ($val instanceof CURLFile) {
                        $hasCurlFile = true;
                        break;
                    }
                }
                curl_setopt($ch, CURLOPT_POSTFIELDS, $hasCurlFile ? $body : http_build_query($body));
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
            }
        }

        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException("HTTP request failed ($url): $err");
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $effectiveUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        return [
            'status' => $status,
            'headers' => substr($raw, 0, $headerSize),
            'body' => substr($raw, $headerSize),
            'effective_url' => $effectiveUrl,
        ];
    }

    public function createTestUser(string $role = 'user', string $status = 'active', string $password = 'QaPass!123'): array
    {
        $suffix = bin2hex(random_bytes(5));
        $username = "qa_{$role}_{$suffix}";
        $email = "{$username}@example.test";
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $this->pdo->prepare(
            "INSERT INTO users (username, email, password, full_name, phone, address, role, status, created_at)
             VALUES (?, ?, ?, ?, '0900000001', '123 QA Street', ?, ?, NOW())"
        );
        $stmt->execute([$username, $email, $hash, "QA {$role} {$suffix}", $role, $status]);
        $id = (int) $this->pdo->lastInsertId();

        return [
            'id' => $id,
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'role' => $role,
            'status' => $status,
        ];
    }

    public function loginViaHttp(string $emailOrUser, string $password, string $cookieJar): array
    {
        $lookup = $this->pdo->prepare('SELECT id, role, status FROM users WHERE email = ? OR username = ? LIMIT 1');
        $lookup->execute([$emailOrUser, $emailOrUser]);
        $account = $lookup->fetch(PDO::FETCH_ASSOC);
        if ($account && $account['role'] !== 'admin' && $account['status'] === 'active') {
            return $this->loginAsTestFixture((int) $account['id'], $cookieJar);
        }

        $loginPath = $account && $account['role'] === 'admin' ? 'admin/login' : 'login';
        $csrf = $this->fetchCsrfToken($cookieJar, $loginPath);
        $resp = $this->httpRequest('POST', $loginPath, [
            'email' => $emailOrUser,
            'password' => $password,
            'csrf_token' => $csrf,
        ], $cookieJar, $csrf !== '' ? ['X-CSRF-Token: ' . $csrf] : [], false);

        return $resp;
    }

    /** Establish a DB-backed session for test-only user role coverage; never used by production code. */
    private function loginAsTestFixture(int $userId, string $cookieJar): array
    {
        $resp = $this->httpRequest('GET', 'public/index.php', null, $cookieJar);
        $sessionId = $this->getCookieValue($cookieJar, session_name());
        if (!$sessionId || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $sessionId)) {
            throw new RuntimeException('Could not create a QA session cookie.');
        }
        $sessionDir = ini_get('session.save_path');
        $sessionFile = rtrim((string) $sessionDir, '/\\') . DIRECTORY_SEPARATOR . 'sess_' . $sessionId;
        $fixture = 'user_id|i:' . $userId . ';user_role|s:4:"user";';
        if (file_put_contents($sessionFile, $fixture, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the isolated QA session fixture.');
        }
        return ['status' => $resp['status'], 'headers' => $resp['headers'], 'body' => $resp['body'], 'effective_url' => $resp['effective_url']];
    }

    public function fetchCsrfToken(string $cookieJar, string $pagePath = 'public/index.php'): string
    {
        $resp = $this->httpRequest('GET', $pagePath, null, $cookieJar);
        if (preg_match('/<meta\s+name=["\']csrf-token["\']\s+content=["\']([a-f0-9]{64})["\']/i', $resp['body'], $m)) {
            return $m[1];
        }
        if (preg_match('/name=["\']csrf_token["\']\s+value=["\']([a-f0-9]{64})["\']/i', $resp['body'], $m2)) {
            return $m2[1];
        }
        return '';
    }

    public function postWithCsrf(string $path, $body, string $cookieJar, array $headers = [], string $tokenPage = 'public/index.php'): array
    {
        $token = $this->fetchCsrfToken($cookieJar, $tokenPage);
        if ($token !== '') {
            $headers[] = 'X-CSRF-Token: ' . $token;
        }
        return $this->httpRequest('POST', $path, $body, $cookieJar, $headers, false);
    }

    public function assertTrue(bool $cond, string $label, string $detail = ''): void
    {
        $this->assertions++;
        if ($cond) {
            echo "[PASS] $label\n";
        } else {
            $this->failures++;
            $msg = "[FAIL] $label" . ($detail !== '' ? " :: $detail" : '');
            $this->failureMessages[] = $msg;
            echo "$msg\n";
        }
    }

    public function assertEquals($expected, $actual, string $label): void
    {
        $ok = ($expected === $actual);
        $this->assertTrue(
            $ok,
            $label,
            $ok ? '' : 'expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true)
        );
    }

    public function assertNotEquals($unexpected, $actual, string $label): void
    {
        $ok = ($unexpected !== $actual);
        $this->assertTrue(
            $ok,
            $label,
            $ok ? '' : 'unexpected=' . var_export($unexpected, true)
        );
    }

    public function assertContains(string $needle, string $haystack, string $label): void
    {
        $this->assertTrue(
            strpos($haystack, $needle) !== false,
            $label,
            "missing substring: $needle"
        );
    }

    public function assertNotContains(string $needle, string $haystack, string $label): void
    {
        $this->assertTrue(
            strpos($haystack, $needle) === false,
            $label,
            "unexpected substring found: $needle"
        );
    }

    public function summary(string $suiteName): int
    {
        $passed = $this->assertions - $this->failures;
        echo "\n=== $suiteName SUMMARY: $passed/{$this->assertions} passed, {$this->failures} failed ===\n";
        return $this->failures === 0 ? 0 : 1;
    }
}
