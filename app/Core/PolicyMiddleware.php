<?php

/**
 * Centralized route access-policy & exception boundary middleware.
 */
final class PolicyMiddleware
{
    public const POLICY_PUBLIC = 'public';
    public const POLICY_PUBLIC_CSRF = 'public_csrf';
    public const POLICY_AUTH_USER = 'auth_user';
    public const POLICY_AUTH_USER_CSRF = 'auth_user_csrf';
    public const POLICY_ADMIN_VIEW = 'admin_view';
    public const POLICY_ADMIN_CSRF = 'admin_csrf';
    public const POLICY_CRON_TOKEN = 'cron_token';
    public const POLICY_WEBHOOK_VNPAY = 'webhook_vnpay';

    public static function enforce(string $policy, string $requestPath, bool $expectsJson = false): void
    {
        require_once __DIR__ . '/../Controllers/auth_helper.php';

        switch ($policy) {
            case self::POLICY_PUBLIC:
                return;

            case self::POLICY_PUBLIC_CSRF:
                if (self::isMutatingMethod()) {
                    requireCsrfToken($expectsJson || self::isApiLikeRequest($requestPath));
                }
                return;

            case self::POLICY_WEBHOOK_VNPAY:
                // External gateway callbacks authenticate via HMAC-SHA512 payload verification inside handler.
                return;

            case self::POLICY_CRON_TOKEN:
                if (PHP_SAPI === 'cli') {
                    return;
                }
                $expectedKey = function_exists('getConfig')
                    ? (string) getConfig('CRON_SECRET_KEY', '')
                    : (string) (getenv('CRON_SECRET_KEY') ?: '');
                $providedKey = (string) ($_GET['secret_key'] ?? '');
                if ($expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
                    self::abortJsonOrHtml(403, 'Access denied.', true);
                }
                return;

            case self::POLICY_AUTH_USER:
            case self::POLICY_AUTH_USER_CSRF:
                if ($expectsJson || self::isApiLikeRequest($requestPath)) {
                    requireLoginJson();
                } else {
                    requireLogin();
                }

                self::verifyActiveUserOrAbort($expectsJson || self::isApiLikeRequest($requestPath));

                if ($policy === self::POLICY_AUTH_USER_CSRF && self::isMutatingMethod()) {
                    requireCsrfToken($expectsJson || self::isApiLikeRequest($requestPath));
                }
                return;

            case self::POLICY_ADMIN_VIEW:
                requireAdmin();
                if (self::isMutatingMethod()) {
                    requireCsrfToken(false);
                }
                return;

            case self::POLICY_ADMIN_CSRF:
                requireAdminJson();
                if (self::isMutatingMethod()) {
                    requireCsrfToken(true);
                }
                return;

            default:
                self::abortJsonOrHtml(403, 'Unsupported route policy.', $expectsJson);
        }
    }

    public static function isMutatingMethod(): bool
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        return in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    public static function isApiLikeRequest(string $path): bool
    {
        if (strpos($path, '/api/') === 0 || strpos($path, '/app/Controllers/') === 0 || strpos($path, '/app/Models/') === 0) {
            return true;
        }
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        return strpos($accept, 'application/json') !== false || $xhr === 'xmlhttprequest';
    }

    public static function handleUncaughtException(Throwable $e, string $path): void
    {
        error_log('[Router Error] ' . $path . ' :: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        $isProd = function_exists('getConfig')
            ? strtolower((string) getConfig('APP_ENV', 'development')) === 'production'
            : true;

        if (self::isApiLikeRequest($path)) {
            self::abortJsonOrHtml(
                500,
                $isProd ? 'Có lỗi hệ thống xảy ra. Vui lòng thử lại sau.' : $e->getMessage(),
                true
            );
        }

        self::abortJsonOrHtml(
            500,
            $isProd ? 'Có lỗi hệ thống xảy ra. Vui lòng thử lại sau.' : htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'),
            false
        );
    }

    private static function verifyActiveUserOrAbort(bool $json): void
    {
        global $pdo;
        if (!($pdo instanceof PDO) || empty($_SESSION['user_id'])) {
            return;
        }

        $stmt = $pdo->prepare('SELECT status, role FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || $row['status'] !== 'active') {
            session_unset();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            if ($json) {
                self::abortJsonOrHtml(401, 'Phiên đăng nhập không hợp lệ hoặc tài khoản đã bị khóa.', true);
            }
            $loginUrl = defined('BASE_URL') ? BASE_URL . 'login' : '/login';
            header('Location: ' . $loginUrl);
            exit;
        }

        $_SESSION['user_role'] = $row['role'];
    }

    private static function abortJsonOrHtml(int $status, string $message, bool $json): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Lỗi ' . $status . '</title></head>'
                . '<body style="font-family:sans-serif;padding:2rem;text-align:center;">'
                . '<h1>HTTP ' . $status . '</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p><a href="/">Về trang chủ</a></p></body></html>';
        }
        exit;
    }
}
