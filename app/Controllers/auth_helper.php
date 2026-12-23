<?php
/**
 * Auth Helper Functions
 * Sử dụng trong các controller và view để kiểm tra authentication
 */

require_once(__DIR__ . '/../Models/user/Auth.php');

/**
 * Khởi tạo Auth instance
 */
if (!function_exists('getAuth')) {
    function getAuth($pdo = null) {
        global $pdo;
        return new Auth($pdo);
    }
}

/**
 * Kiểm tra user đã đăng nhập chưa
 */
function isLoggedIn() {
    global $pdo;
    $auth = new Auth($pdo);
    return $auth->isLoggedIn();
}

/**
 * Lấy thông tin user hiện tại
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }

    global $pdo;
    $auth = new Auth($pdo);
    return $auth->getCurrentUser();
}

/**
 * Yêu cầu đăng nhập - redirect đến login nếu chưa đăng nhập
 */
function requireLogin($redirect_url = null) {
    if (!isLoggedIn()) {
        // Lưu URL hiện tại để redirect lại sau khi login
        if ($redirect_url) {
            $_SESSION['login_redirect_url'] = $redirect_url;
        } else {
            $_SESSION['login_redirect_url'] = $_SERVER['REQUEST_URI'];
        }

        header('Location: ' . BASE_URL);
        exit();
    }

    return $_SESSION;
}

/**
 * Yêu cầu quyền admin (xác thực lại role & status từ CSDL)
 */
function requireAdmin() {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL);
        exit();
    }
    $user = $_SESSION;

    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT id, role, status FROM users WHERE id = ?");
        $stmt->execute([$user['user_id']]);
        $userData = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$userData || $userData['role'] !== 'admin' || $userData['status'] !== 'active') {
            $_SESSION['user_role'] = $userData['role'] ?? 'user';
            http_response_code(403);
            die('Bạn không có quyền truy cập trang này.');
        }
        $_SESSION['user_role'] = $userData['role'];
    } catch (PDOException $e) {
        error_log("Check admin role error: " . $e->getMessage());
        http_response_code(500);
        die('Có lỗi xảy ra.');
    }

    return $user;
}

if (!function_exists('requireLoginJson')) {
    /**
     * Yêu cầu đăng nhập cho các JSON/AJAX endpoint
     */
    function requireLoginJson(): array {
        if (!isLoggedIn()) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Bạn cần đăng nhập để thực hiện thao tác này.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $_SESSION;
    }
}

if (!function_exists('requireAdminJson')) {
    /**
     * Yêu cầu quyền admin cho các JSON/AJAX endpoint (xác minh trực tiếp từ CSDL)
     */
    function requireAdminJson(): array {
        $session = requireLoginJson();

        global $pdo;
        try {
            $stmt = $pdo->prepare("SELECT id, role, status FROM users WHERE id = ?");
            $stmt->execute([$session['user_id']]);
            $userData = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$userData || $userData['role'] !== 'admin' || $userData['status'] !== 'active') {
                $_SESSION['user_role'] = $userData['role'] ?? 'user';
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $_SESSION['user_role'] = $userData['role'];
        } catch (PDOException $e) {
            error_log("Check admin JSON role error: " . $e->getMessage());
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Lỗi xác thực quyền hệ thống.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        return $session;
    }
}

/**
 * Tạo CSRF token thống nhất
 */
if (!function_exists('generateCSRFToken')) {
    function generateCSRFToken() {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

/**
 * Kiểm tra CSRF token thống nhất
 */
if (!function_exists('validateCSRFToken')) {
    function validateCSRFToken($token) {
        return is_string($token)
            && $token !== ''
            && isset($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }
}

/**
 * Tạo CSRF input hidden field
 */
if (!function_exists('csrfField')) {
    function csrfField() {
        $token = generateCSRFToken();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }
}

/**
 * Đọc JSON body của request (cache tĩnh tránh mất php://input)
 */
if (!function_exists('getRequestJsonBody')) {
    function getRequestJsonBody(): array {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $cached = is_array($decoded) ? $decoded : [];
            return $cached;
        }
        $cached = [];
        return $cached;
    }
}

/**
 * Trích xuất CSRF token từ POST field, HTTP header X-CSRF-Token hoặc JSON payload
 */
if (!function_exists('extractCsrfTokenFromRequest')) {
    function extractCsrfTokenFromRequest(): string {
        if (isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) && $_POST['csrf_token'] !== '') {
            return $_POST['csrf_token'];
        }
        if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN']) && $_SERVER['HTTP_X_CSRF_TOKEN'] !== '') {
            return $_SERVER['HTTP_X_CSRF_TOKEN'];
        }
        $json = getRequestJsonBody();
        if (isset($json['csrf_token']) && is_string($json['csrf_token']) && $json['csrf_token'] !== '') {
            return $json['csrf_token'];
        }
        return '';
    }
}

/**
 * Bắt buộc CSRF hợp lệ cho request hiện tại
 */
if (!function_exists('requireCsrfToken')) {
    function requireCsrfToken(bool $json = true): void {
        if (!validateCSRFToken(extractCsrfTokenFromRequest())) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            http_response_code(403);
            if ($json) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'CSRF token không hợp lệ hoặc đã hết hạn.'], JSON_UNESCAPED_UNICODE);
            } else {
                echo 'CSRF token không hợp lệ hoặc đã hết hạn.';
            }
            exit;
        }
    }
}

/**
 * Bắt buộc POST và CSRF token hợp lệ
 */
if (!function_exists('requirePostAndCsrf')) {
    function requirePostAndCsrf(bool $json = true): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            http_response_code(405);
            if ($json) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
            } else {
                echo 'Method Not Allowed';
            }
            exit;
        }
        requireCsrfToken($json);
    }
}

/**
 * Xuất thẻ meta CSRF và script tự động gắn header X-CSRF-Token cho fetch/XHR/form cùng origin
 */
if (!function_exists('csrfMetaTag')) {
    function csrfMetaTag(): string {
        static $emitted = false;
        if ($emitted) {
            return '';
        }
        $emitted = true;
        $token = htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8');
        return '<meta name="csrf-token" content="' . $token . '">' . "\n"
            . '<script>(function(){if(window.__csrfWired)return;window.__csrfWired=true;'
            . 'var getTok=function(){var m=document.querySelector(\'meta[name="csrf-token"]\');return m?m.getAttribute("content"):"";};'
            . 'var sameOrigin=function(u){try{return new URL(u,window.location.href).origin===window.location.origin;}catch(e){return false;}};'
            . 'if(window.fetch){var origFetch=window.fetch;window.fetch=function(input,init){init=init||{};var method=(init.method||(input&&input.method)||"GET").toUpperCase();var url=typeof input==="string"?input:(input&&input.url)||"";if(["POST","PUT","PATCH","DELETE"].indexOf(method)!==-1&&sameOrigin(url)){var h=new Headers(init.headers||(input&&input.headers)||{});if(!h.has("X-CSRF-Token"))h.set("X-CSRF-Token",getTok());init=Object.assign({},init,{headers:h});}return origFetch.call(this,input,init);};}'
            . 'if(window.XMLHttpRequest){var origOpen=XMLHttpRequest.prototype.open;var origSend=XMLHttpRequest.prototype.send;XMLHttpRequest.prototype.open=function(m,u){this.__csrfM=(m||"GET").toUpperCase();this.__csrfU=u;return origOpen.apply(this,arguments);};XMLHttpRequest.prototype.send=function(){if(["POST","PUT","PATCH","DELETE"].indexOf(this.__csrfM||"")!==-1&&sameOrigin(this.__csrfU||"")){try{this.setRequestHeader("X-CSRF-Token",getTok());}catch(e){}}return origSend.apply(this,arguments);};}'
            . 'document.addEventListener("submit",function(ev){var f=ev.target;if(!f||!f.tagName||f.tagName!=="FORM")return;if((f.getAttribute("method")||"GET").toUpperCase()!=="POST")return;var act=f.getAttribute("action")||window.location.href;if(!sameOrigin(act))return;var inp=f.querySelector(\'input[name="csrf_token"]\');if(!inp){inp=document.createElement("input");inp.type="hidden";inp.name="csrf_token";f.appendChild(inp);}inp.value=getTok();},true);'
            . '})();</script>';
    }
}

/**
 * Escape output để tránh XSS
 */
if (!function_exists('e')) {
    function e($string) {
        return htmlspecialchars((string) ($string ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Chuẩn hóa đường dẫn điều hướng nội bộ an toàn, chặn //evil.com, schema/host ngoài hoặc CRLF.
 */
if (!function_exists('sanitizeLocalRedirect')) {
    function sanitizeLocalRedirect(?string $url, ?string $fallback = null): string {
        $default = $fallback !== null ? $fallback : (BASE_URL . 'public/index.php');
        if (!is_string($url)) {
            return $default;
        }
        $candidate = trim($url);
        if ($candidate === '' || preg_match('/[\r\n\0\\\\]/', $candidate)) {
            return $default;
        }
        if (strpos($candidate, '//') === 0) {
            return $default;
        }
        $parsed = @parse_url($candidate);
        if ($parsed === false || isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['user']) || isset($parsed['pass'])) {
            return $default;
        }
        $path = $parsed['path'] ?? '';
        if (strpos($path, '//') === 0 || (strpos($path, '/') !== 0 && strpos($path, ':') !== false)) {
            return $default;
        }
        $result = $path;
        if (isset($parsed['query']) && $parsed['query'] !== '') {
            $result .= '?' . $parsed['query'];
        }
        if (isset($parsed['fragment']) && $parsed['fragment'] !== '') {
            $result .= '#' . $parsed['fragment'];
        }
        return $result !== '' ? $result : $default;
    }
}

/**
 * Redirect an toàn
 */
function safeRedirect($url, $allowed_domains = []) {
    $safeUrl = sanitizeLocalRedirect(is_string($url) ? $url : null, BASE_URL . 'public/index.php');
    if (is_string($url) && !empty($allowed_domains)) {
        $parsed = @parse_url(trim($url));
        if (is_array($parsed) && isset($parsed['host']) && in_array($parsed['host'], $allowed_domains, true) && !preg_match('/[\r\n\0]/', $url)) {
            $safeUrl = trim($url);
        }
    }
    header('Location: ' . $safeUrl);
    exit();
}

/**
 * Ghi log thao tác admin vào bảng admin_action_logs
 */
if (!function_exists('resolveLogClientIp')) {
    /** Resolve log IP from REMOTE_ADDR, trusting forwarded hops only behind explicitly trusted proxy IPs. */
    function resolveLogClientIp(array $server, ?string $trustedProxyIps = null): ?string
    {
        $peer = trim((string) ($server['REMOTE_ADDR'] ?? ''));
        $peerPacked = @inet_pton($peer);
        if ($peerPacked === false) {
            return null;
        }

        $trusted = [];
        foreach (explode(',', $trustedProxyIps ?? '') as $proxyIp) {
            $proxyIp = trim($proxyIp);
            $packed = @inet_pton($proxyIp);
            if ($packed !== false) {
                $trusted[bin2hex($packed)] = true;
            }
        }
        if (!isset($trusted[bin2hex($peerPacked)])) {
            return $peer;
        }

        $forwarded = trim((string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwarded === '') {
            return $peer;
        }
        $hops = array_map('trim', explode(',', $forwarded));
        $packedHops = [];
        foreach ($hops as $hop) {
            $packed = @inet_pton($hop);
            if ($packed === false) {
                return $peer;
            }
            $packedHops[] = [$hop, bin2hex($packed)];
        }

        for ($index = count($packedHops) - 1; $index >= 0; $index--) {
            [$ip, $packed] = $packedHops[$index];
            if (!isset($trusted[$packed])) {
                return $ip;
            }
        }
        return $packedHops[0][0] ?? $peer;
    }
}

if (!function_exists('log_admin_action')) {
    function log_admin_action(PDO $pdo, int $adminId, string $action, ?int $productId = null, array $details = [], bool $strict = false): bool
    {
        if ($adminId <= 0 || $action === '') {
            if ($strict) throw new InvalidArgumentException('Invalid admin audit identity or action.');
            return false;
        }

        try {
            $ip = resolveLogClientIp($_SERVER, getenv('TRUSTED_PROXY_IPS') ?: null);
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
            $detailsJson = !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;

            $stmt = $pdo->prepare("
                INSERT INTO admin_action_logs (admin_id, action, product_id, details, ip_address, user_agent)
                VALUES (:admin_id, :action, :product_id, :details, :ip_address, :user_agent)
            ");
            $stmt->execute([
                ':admin_id' => $adminId,
                ':action' => $action,
                ':product_id' => $productId,
                ':details' => $detailsJson,
                ':ip_address' => $ip,
                ':user_agent' => $ua,
            ]);
            return true;
        } catch (Throwable $e) {
            if ($strict) throw $e;
            // Không làm hỏng flow chính, chỉ log lỗi ra error_log
            error_log('log_admin_action error: ' . $e->getMessage());
            return false;
        }
    }
}

/**
 * Ghi log hành vi người dùng vào bảng user_logs
 */
if (!function_exists('log_user_action')) {
    function log_user_action(PDO $pdo, ?int $userId, string $action, string $description = '', array $details = []): void
    {
        if ($action === '') {
            return;
        }

        try {
            $ip = resolveLogClientIp($_SERVER, getenv('TRUSTED_PROXY_IPS') ?: null);
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
            if ($action === 'view_product' && isset($details['product_id'])) {
                $sessionMarker = session_id() !== '' ? hash('sha256', session_id()) : '';
                if ($sessionMarker !== '') {
                    $detailsJson = json_encode(['product_id' => (string)$details['product_id'], '_session' => $sessionMarker], JSON_UNESCAPED_UNICODE);
                    $recent = $pdo->prepare("SELECT id FROM user_logs WHERE user_id <=> :user_id AND action = 'view_product' AND details = :details AND created_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND) LIMIT 1");
                    $recent->execute([':user_id' => $userId, ':details' => $detailsJson]);
                    if ($recent->fetchColumn()) return;
                } else {
                    $detailsJson = json_encode($details, JSON_UNESCAPED_UNICODE);
                }
            } else {
                $detailsJson = !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;
            }

            $stmt = $pdo->prepare("
                INSERT INTO user_logs (user_id, action, description, details, ip_address, user_agent)
                VALUES (:user_id, :action, :description, :details, :ip_address, :user_agent)
            ");
            $stmt->execute([
                ':user_id' => $userId,
                ':action' => $action,
                ':description' => $description,
                ':details' => $detailsJson,
                ':ip_address' => $ip,
                ':user_agent' => $ua,
            ]);
        } catch (Throwable $e) {
            // Không làm hỏng flow chính, chỉ log lỗi ra error_log
            error_log('log_user_action error: ' . $e->getMessage());
        }
    }
}

/**
 * Tạo flash message
 */
function setFlashMessage($type, $message) {
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Lấy và xóa flash messages
 */
function getFlashMessages() {
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Hiển thị flash messages HTML
 */
function displayFlashMessages() {
    $messages = getFlashMessages();
    if (empty($messages)) return '';

    $html = '';
    foreach ($messages as $message) {
        $alertClass = $message['type'] === 'error' ? 'alert-danger' : 'alert-' . $message['type'];
        $html .= '<div class="alert ' . $alertClass . ' alert-dismissible fade show" role="alert">';
        $html .= e($message['message']);
        $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        $html .= '</div>';
    }

    return $html;
}
