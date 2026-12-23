<?php
/**
 * Configuration file - Cải thiện bảo mật và hiệu suất
 */

// Đặt timezone và khởi tạo session
date_default_timezone_set('Asia/Ho_Chi_Minh');

// Hằng số cho đường dẫn (nếu chưa được định nghĩa trong bootstrap.php)
if (!defined('BASE_PATH'))
    define('BASE_PATH', realpath(__DIR__ . '/..'));
if (!defined('APP_PATH'))
    define('APP_PATH', BASE_PATH . '/app');
if (!defined('PUBLIC_PATH'))
    define('PUBLIC_PATH', BASE_PATH . '/public');

// Load .env nếu có (ưu tiên biến môi trường hệ thống / Docker / PaaS; tắt bằng APP_SKIP_DOTENV=1 trong QA/test cô lập)
$skipDotEnv = in_array(strtolower((string) (getenv('APP_SKIP_DOTENV') ?: ($_ENV['APP_SKIP_DOTENV'] ?? $_SERVER['APP_SKIP_DOTENV'] ?? ''))), ['1', 'true', 'yes'], true);
$env_file = BASE_PATH . '/.env';
if (!$skipDotEnv && file_exists($env_file)) {
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $trimmedLine = trim($line);
        if ($trimmedLine !== '' && strpos($trimmedLine, '=') !== false && substr($trimmedLine, 0, 1) !== '#') {
            list($key, $value) = explode('=', $trimmedLine, 2);
            $key = trim($key);
            $value = trim($value);
            if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
                $value = substr($value, 1, -1);
            }

            if (getenv($key) === false && !isset($_ENV[$key]) && !isset($_SERVER[$key]) && !isset($_POST[$key])) {
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
}

if (!function_exists('getConfig')) {
    /**
     * Lấy cấu hình từ environment variables (hỗ trợ cả getenv, $_ENV, $_SERVER)
     */
    function getConfig($key, $default = null)
    {
        $envVal = getenv($key);
        if ($envVal !== false && $envVal !== '') {
            return $envVal;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }
        return $default;
    }
}

if (!function_exists('isHttpsRequest')) {
    /**
     * Kiểm tra request hiện tại có qua HTTPS (hỗ trợ reverse proxy trên PaaS)
     */
    function isHttpsRequest()
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($forwardedProto === 'https') {
            return true;
        }
        return false;
    }
}

if (!function_exists('resolveDbConfig')) {
    /**
     * Resolve cấu hình MySQL từ DB_*, MYSQL_URL/DATABASE_URL, hoặc MYSQL* (Railway)
     */
    function resolveDbConfig()
    {
        $isProd = strtolower((string) getConfig('APP_ENV', 'development')) === 'production';
        $host = getConfig('DB_HOST');
        $port = getConfig('DB_PORT');
        $name = getConfig('DB_NAME');
        $user = getConfig('DB_USER');
        $pass = getConfig('DB_PASS');
        $charset = getConfig('DB_CHARSET', 'utf8mb4');

        if ($host === null) {
            $url = getConfig('MYSQL_URL') ?: getConfig('DATABASE_URL');
            if ($url !== null) {
                $parts = parse_url($url);
                if (is_array($parts)) {
                    $host = $parts['host'] ?? null;
                    $port = isset($parts['port']) ? (string) $parts['port'] : $port;
                    if (!empty($parts['path'])) {
                        $name = $name ?? ltrim($parts['path'], '/');
                    }
                    $user = $user ?? (isset($parts['user']) ? rawurldecode($parts['user']) : null);
                    $pass = $pass ?? (isset($parts['pass']) ? rawurldecode($parts['pass']) : null);
                }
            }
        }

        $host = $host ?? getConfig('MYSQLHOST', $isProd ? null : 'localhost');
        $port = $port ?? getConfig('MYSQLPORT', '3306');
        $name = $name ?? getConfig('MYSQLDATABASE', $isProd ? null : 'muabandocu');
        $user = $user ?? getConfig('MYSQLUSER', $isProd ? null : 'root');
        $pass = $pass ?? getConfig('MYSQLPASSWORD', $isProd ? null : '');

        if ($isProd && (empty($host) || empty($name) || empty($user) || $pass === null || $pass === '')) {
            throw new RuntimeException('Missing required production database configuration.');
        }

        $sslRaw = strtolower((string) getConfig('DB_SSL', 'false'));
        $sslEnabled = in_array($sslRaw, ['1', 'true', 'yes', 'on'], true);
        $sslCa = getConfig('DB_SSL_CA');
        if ($sslEnabled && $sslCa === null) {
            $defaultCa = BASE_PATH . '/config/cacert.pem';
            if (is_readable($defaultCa)) {
                $sslCa = $defaultCa;
            }
        }
        $sslVerifyRaw = strtolower((string) getConfig('DB_SSL_VERIFY', 'true'));
        $sslVerify = !in_array($sslVerifyRaw, ['0', 'false', 'no', 'off'], true);

        return [
            'host' => $host,
            'port' => $port,
            'name' => $name,
            'user' => $user,
            'pass' => $pass,
            'charset' => $charset,
            'ssl' => $sslEnabled,
            'ssl_ca' => $sslCa,
            'ssl_verify' => $sslVerify,
        ];
    }
}

if (!function_exists('buildDbPdoOptions')) {
    /**
     * Tạo PDO options chuẩn (hỗ trợ SSL khi deploy cloud MySQL)
     */
    function buildDbPdoOptions(array $dbConfig, $persistent = false)
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => $persistent,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",
        ];

        if (!empty($dbConfig['ssl'])) {
            if (!empty($dbConfig['ssl_ca']) && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $dbConfig['ssl_ca'];
            }
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = !empty($dbConfig['ssl_verify']);
            }
        }

        return $options;
    }
}

$isProduction = strtolower((string) getConfig('APP_ENV', 'development')) === 'production';

if ($isProduction) {
    $missingProd = [];
    $appUrlCheck = (string) getConfig('APP_URL', '');
    if ($appUrlCheck === '' || filter_var($appUrlCheck, FILTER_VALIDATE_URL) === false) {
        $missingProd[] = 'APP_URL';
    }
    foreach (['CRON_SECRET_KEY'] as $reqEnv) {
        if ((string) getConfig($reqEnv, '') === '') {
            $missingProd[] = $reqEnv;
        }
    }
    if (!empty($missingProd)) {
        error_log('Production config fail-fast: missing ' . implode(', ', $missingProd));
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Configuration error in production environment.\n");
            exit(1);
        }
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Service configuration error.';
        exit(1);
    }
}

// Error reporting theo môi trường
if ($isProduction) {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}

// Cấu hình session để tăng tính ổn định
if (session_status() == PHP_SESSION_NONE) {
    // Cấu hình session trước khi khởi tạo
    ini_set('session.cookie_lifetime', 86400); // 24 giờ
    ini_set('session.gc_maxlifetime', 86400); // 24 giờ
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.use_strict_mode', 1);

    // Thiết lập cookie parameters
    session_set_cookie_params([
        'lifetime' => 86400, // 24 giờ
        'path' => '/',
        'domain' => '',
        'secure' => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();

    // Regenerate session ID định kỳ để tăng bảo mật
    if (!isset($_SESSION['last_regeneration'])) {
        $_SESSION['last_regeneration'] = time();
    } elseif (time() - $_SESSION['last_regeneration'] > 1800) { // 30 phút
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    }
}

if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
}

// Khởi tạo Autoloader nếu file tồn tại
$autoloader_file = APP_PATH . '/Core/Autoloader.php';
if (file_exists($autoloader_file)) {
    require_once $autoloader_file;

    // Đăng ký autoloader nếu class tồn tại
    if (class_exists('Autoloader')) {
        Autoloader::register();
    }

    // Load helpers.php nếu tồn tại
    $helpers_file = APP_PATH . '/helpers.php';
    if (file_exists($helpers_file)) {
        require_once $helpers_file;
    }
}

// Database connection
try {
    $dbConfig = resolveDbConfig();
    $db_host = $dbConfig['host'];
    $db_port = $dbConfig['port'];
    $db_name = $dbConfig['name'];
    $db_user = $dbConfig['user'];
    $db_pass = $dbConfig['pass'];
    $db_charset = $dbConfig['charset'];

    // Tạo DSN
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$db_charset}";

    // Tạo PDO object với error mode và SSL (nếu bật)
    $pdo = new PDO($dsn, $db_user, $db_pass, buildDbPdoOptions($dbConfig, false));

    // Tạo object Database nếu class tồn tại (tái sử dụng kết nối PDO duy nhất của request)
    if (class_exists('Database')) {
        $db = Database::adoptConnection($pdo);
    }

} catch (Throwable $e) {
    error_log("Database connection error: " . $e->getMessage());

    if (defined('HEALTHCHECK_RETURN_ON_DB_ERROR') && HEALTHCHECK_RETURN_ON_DB_ERROR) {
        $pdo = null;
        $db = null;
    } elseif (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Database connection failed.\n");
        exit(1);
    } elseif ($isProduction || strtolower((string) getConfig('APP_DEBUG', 'false')) !== 'true') {
        http_response_code(503);
        echo '<div style="background-color: #f8d7da; color: #721c24; padding: 20px; margin: 20px; border-radius: 5px; border: 1px solid #f5c6cb;">';
        echo '<h2>Không thể kết nối cơ sở dữ liệu</h2>';
        echo '<p>Hệ thống đang bảo trì hoặc gặp sự cố kết nối. Vui lòng thử lại sau.</p>';
        echo '</div>';
        exit(1);
    } else {
        http_response_code(503);
        echo '<div style="background-color: #f8d7da; color: #721c24; padding: 20px; margin: 20px; border-radius: 5px; border: 1px solid #f5c6cb;">';
        echo '<h2>Lỗi kết nối cơ sở dữ liệu</h2>';
        echo '<p>Không thể kết nối tới cơ sở dữ liệu phát triển. Kiểm tra log hệ thống để biết chi tiết.</p>';
        echo '</div>';
        exit(1);
    }
}

// Application constants
$baseUrl = getConfig('BASE_URL', '/WebMuaBanDoCu/');
if (strpos($baseUrl, '/') !== 0)
    $baseUrl = '/' . $baseUrl; // Đảm bảo bắt đầu bằng /
if (substr($baseUrl, -1) !== '/')
    $baseUrl .= '/'; // Đảm bảo kết thúc bằng /

define('BASE_URL', $baseUrl);
define('ASSETS_URL', BASE_URL . 'public/assets/');
define('CSS_URL', ASSETS_URL . 'css/');
define('JS_URL', ASSETS_URL . 'js/');
define('IMG_URL', ASSETS_URL . 'images/');
define('UPLOAD_URL', BASE_URL . 'public/uploads/');

// Các constants khác
define('ITEMS_PER_PAGE', 12);
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024);  // 5MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);

// VNPAY Configuration - Sử dụng environment variables để bảo mật
$vnp_TmnCode = getConfig('VNPAY_TMN_CODE', '');
$vnp_HashSecret = getConfig('VNPAY_HASH_SECRET', '');
$vnp_Url = getConfig('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html');

$canonicalOrigin = '';
$configuredAppUrl = trim((string) getConfig('APP_URL', ''));
if ($configuredAppUrl !== '') {
    $parsedApp = parse_url($configuredAppUrl);
    if (is_array($parsedApp) && !empty($parsedApp['scheme']) && !empty($parsedApp['host'])) {
        $canonicalOrigin = strtolower($parsedApp['scheme']) . '://' . $parsedApp['host']
            . (!empty($parsedApp['port']) ? ':' . (int) $parsedApp['port'] : '');
    }
}
if ($canonicalOrigin === '') {
    $protocol = isHttpsRequest() ? "https://" : "http://";
    $trustedRaw = (string) getConfig('TRUSTED_HOSTS', 'localhost,127.0.0.1,127.0.0.1:18080,localhost:8080');
    $trustedHosts = array_values(array_filter(array_map('trim', explode(',', strtolower($trustedRaw)))));
    $rawHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $safeHost = in_array($rawHost, $trustedHosts, true) ? $rawHost : ($trustedHosts[0] ?? 'localhost');
    $canonicalOrigin = $protocol . $safeHost;
}
if (!function_exists('getCanonicalOrigin')) {
    function getCanonicalOrigin(): string
    {
        global $canonicalOrigin;
        return rtrim((string) $canonicalOrigin, '/');
    }
}
$vnp_Returnurl = getConfig('VNPAY_RETURN_URL', $canonicalOrigin . BASE_URL . "app/Controllers/payment/return.php");
$vnp_apiUrl = getConfig('VNPAY_API_URL', 'http://sandbox.vnpayment.vn/merchant_webapi/merchant.html');

if (!function_exists('isCodPaymentEnabled')) {
    function isCodPaymentEnabled(): bool
    {
        $raw = strtolower(trim((string) getConfig('PAYMENT_ENABLE_COD', 'true')));
        return in_array($raw, ['1', 'true', 'yes', 'on'], true);
    }
}

// Expire time cho payment
$startTime = date("YmdHis");
$expire = date('YmdHis', strtotime('+15 minutes', strtotime($startTime)));

// Path constants
define('CONTROLLERS_PATH', APP_PATH . '/Controllers/');
define('MODELS_PATH', APP_PATH . '/Models/');
define('VIEWS_PATH', APP_PATH . '/Views/');
define('COMPONENTS_PATH', APP_PATH . '/Components/');

// Security settings
define('CSRF_TOKEN_NAME', 'csrf_token');
define('CSRF_TOKEN_EXPIRE', 3600); // 1 hour

/**
 * Validate CSRF token (đồng bộ cùng nguồn $_SESSION['csrf_token'] trong auth_helper)
 */
function validateCSRF($token)
{
    if (function_exists('validateCSRFToken')) {
        return validateCSRFToken($token);
    }
    return is_string($token)
        && $token !== ''
        && isset($_SESSION[CSRF_TOKEN_NAME])
        && is_string($_SESSION[CSRF_TOKEN_NAME])
        && hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

/**
 * Generate CSRF token
 */
function generateCSRF()
{
    if (function_exists('generateCSRFToken')) {
        return generateCSRFToken();
    }
    if (empty($_SESSION[CSRF_TOKEN_NAME]) || !is_string($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
        $_SESSION[CSRF_TOKEN_NAME . '_time'] = time();
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}
