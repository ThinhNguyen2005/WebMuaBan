<?php

require_once __DIR__ . '/PolicyMiddleware.php';

/**
 * Pragmatic Front Controller router with explicit route table & access policies.
 */
final class Router
{
    public static function dispatch(): void
    {
        if (!defined('APP_FRONT_CONTROLLER_DISPATCH')) {
            define('APP_FRONT_CONTROLLER_DISPATCH', true);
        }
        $rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($rawUri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';

        $basePrefix = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        if ($basePrefix !== '' && $basePrefix !== '/' && strpos($path, $basePrefix) === 0) {
            $path = substr($path, strlen($basePrefix));
        }

        $path = '/' . ltrim($path, '/');
        $path = preg_replace('#/+#', '/', $path);
        if ($path !== '/' && substr($path, -1) === '/') {
            $trimmed = rtrim($path, '/');
            if ($trimmed !== '') {
                $path = $trimmed;
            }
        }

        // Front-controller ?page=... queries share one clean handler map
        if (in_array($path, ['/', '/index.php', '/public/index.php'], true)) {
            self::dispatchQueryPage($path);
            return;
        }

        if (preg_match('#^/app/Models(?:/|$)#i', $path)) {
            self::forbidden($path);
            return;
        }

        $routes = self::getRouteTable();
        if (!isset($routes[$path])) {
            self::notFound($path);
            return;
        }

        $route = $routes[$path];
        $expectsJson = !empty($route['json']);
        self::sendRouteHeaders($path);

        try {
            PolicyMiddleware::enforce($route['policy'], $path, $expectsJson);
            if ($route['type'] === 'callable') {
                ($route['handler'])();
            } else {
                self::requireTargetFile(BASE_PATH . '/' . ltrim($route['target'], '/'));
            }
        } catch (Throwable $e) {
            PolicyMiddleware::handleUncaughtException($e, $path);
        }
    }

    private static function dispatchQueryPage(string $path): void
    {
        $page = $_GET['page'] ?? null;
        $routes = self::getRouteTable();
        if ($page !== null && $page !== 'logout') {
            self::notFound($path);
            return;
        }
        $route = $page === 'logout' ? $routes['/logout'] : $routes['/'];
        self::sendRouteHeaders($path);

        try {
            PolicyMiddleware::enforce($route['policy'], $path, !empty($route['json']));
            if ($route['type'] === 'callable') {
                ($route['handler'])();
            } else {
                self::requireTargetFile(BASE_PATH . '/' . ltrim($route['target'], '/'));
            }
        } catch (Throwable $e) {
            PolicyMiddleware::handleUncaughtException($e, $path);
        }
    }

    /**
     * Explicit route allowlist covering canonical URLs and registered compatibility aliases.
     * Unlisted paths under config/, data/, logs/, vendor/, tests/, or app/ return 404.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function getRouteTable(): array
    {
        $publicProducts = ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'json' => false, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/product/FrontendProductController.php'; (new FrontendProductController())->index(); }];
        $publicCategories = ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'json' => false, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/product/FrontendProductController.php'; (new FrontendProductController())->categories(); }];
        $logoutHandler = [
            'type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'json' => false,
            'handler' => static function (): void {
                if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed'); }
                $wasAdmin = ($_SESSION['user_role'] ?? '') === 'admin';
                $result = (new UserController())->logout();
                if (!empty($result['success'])) { $_SESSION['logout_message'] = $result['message']; }
                header('Location: ' . BASE_URL . ($wasAdmin ? 'admin/login?logout=success' : '?logout=success')); exit;
            },
        ];
        $cartHandler = ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'json' => true, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/cart/CartController.php'; CartController::handleHttpRequest($GLOBALS['pdo']); }];
        $searchApiHandler = ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'json' => true, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/extra/SearchAPI.php'; (new SearchAPI())->handleRequest(); }];
        $themeControllerHandler = ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'json' => true, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/admin/ThemeController.php'; (new ThemeController())->handleRequest(); }];

        return [
            '/' => ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'json' => false, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/HomeController.php'; (new HomeController())->index(); }],
            // Health & SEO
            '/favicon.ico' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_PUBLIC,
                'json' => false,
                'handler' => static function (): void {
                    $icoPath = PUBLIC_PATH . '/favicon.ico';
                    if (!is_file($icoPath)) {
                        http_response_code(404);
                        return;
                    }
                    header('Content-Type: image/x-icon');
                    header('Cache-Control: public, max-age=604800');
                    header('X-Content-Type-Options: nosniff');
                    readfile($icoPath);
                },
            ],
            '/health.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/health.php', 'json' => true],
            '/robots.txt' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/robots.php'],
            '/sitemap.xml' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/sitemap.php'],
            '/sitemap.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/sitemap.php'],

            // Storefront public views (canonical + legacy aliases)
            '/products' => $publicProducts,
            '/categories' => $publicCategories,
            '/articles' => ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'json' => false, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/GreenContentController.php'; (new GreenContentController($GLOBALS['pdo']))->articles(); }],
            '/promotions' => ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'json' => false, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/GreenContentController.php'; (new GreenContentController($GLOBALS['pdo']))->promotions(); }],
            '/category' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/category.php'],
            '/product' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/Product_detail.php'],
            '/shop' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/shop.php'],
            '/search' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/extra/search_advanced.php'],
            '/cart' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/cart/index.php'],

            // Auth views (canonical + legacy aliases)
            // Customer accounts are disabled; legacy links return to the public storefront.
            '/admin/login' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/login_admin.php'],
            '/logout' => $logoutHandler,

            // Authenticated user views
            '/checkout' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/checkout/index.php'],
            '/order-lookup' => ['type' => 'callable', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'json' => false, 'handler' => static function (): void { require_once APP_PATH . '/Controllers/order/GuestOrderLookupController.php'; (new GuestOrderLookupController($GLOBALS['pdo']))->handle(); }],
            '/api/newsletter/subscribe' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/Controllers/NewsletterSubscriptionController.php', 'json' => true],
            '/sell' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/product/sell.php'],

            // Admin front & direct legacy admin views
            '/admin' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'public/admin/index.php'],
            '/public/admin/index.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'public/admin/index.php'],
            '/admin/stock' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/stock.php'],

            // Payments & Webhooks
            '/payment/success' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/payment/success.php'],
            '/payment/vnpay/create' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/Controllers/payment/create_payment.php'],
            '/payment/create' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/Controllers/payment/create_payment.php'],
            '/payment/vnpay/return' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/payment/return.php'],
            '/app/Controllers/payment/return.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/payment/return.php'],
            '/webhooks/vnpay/ipn' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_WEBHOOK_VNPAY, 'target' => 'app/Controllers/payment/ipn.php', 'json' => true],
            '/app/Controllers/payment/ipn.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_WEBHOOK_VNPAY, 'target' => 'app/Controllers/payment/ipn.php', 'json' => true],
            '/app/Controllers/payment/query.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/Controllers/payment/query.php'],
            '/app/Controllers/payment/refund.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/Controllers/payment/refund.php'],

            // Public & User AJAX / API controllers

            '/api/cart' => $cartHandler,



            '/api/search' => $searchApiHandler,
            '/api/extra' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/extra/api.php', 'json' => true],

            // Admin AJAX controllers
            '/app/Controllers/admin/ThemeController.php' => $themeControllerHandler,
            '/app/Controllers/admin/CouponController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/admin/CouponController.php', 'json' => true],
            '/app/Controllers/admin/DashboardController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/admin/DashboardController.php', 'json' => true],

            // Cron endpoints (strict CLI or CRON_SECRET_KEY)
            '/cron/abandoned-carts' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/check_abandoned_carts_cron.php'],
            '/app/Cron/check_abandoned_carts_cron.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/check_abandoned_carts_cron.php'],
            '/cron/send-notifications' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/send_notifications_cron.php'],
            '/app/Cron/send_notifications_cron.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/send_notifications_cron.php'],
            '/cron/expire-orders' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/expire_orders_cron.php'],
            '/app/Cron/expire_orders_cron.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/expire_orders_cron.php'],
            '/cron/cleanup-guest-carts' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/cleanup_guest_carts_cron.php'],
            '/app/Cron/cleanup_guest_carts_cron.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/cleanup_guest_carts_cron.php'],

            '/api/sell/create' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/sell/SellController.php';
                    handleCreateProduct($GLOBALS['pdo']);
                },
            ],
            '/api/my-products' => [
                'type' => 'callable', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'json' => true,
                'handler' => static function (): void { require_once APP_PATH . '/Controllers/product/ProductUserController.php'; handleProductUserApi($GLOBALS['pdo']); },
            ],
            '/api/admin/products/moderate' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/admin/AdminProductApiController.php';
                    AdminProductApiController::handleModerate($GLOBALS['pdo']);
                },
            ],
            '/api/admin/products/detail' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/admin/AdminProductApiController.php';
                    AdminProductApiController::handleDetail($GLOBALS['pdo']);
                },
            ],
            '/api/admin/products/stock' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/admin/AdminProductApiController.php';
                    AdminProductApiController::updateStock($GLOBALS['pdo']);
                },
            ],
            '/api/admin/products/update' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/admin/AdminProductApiController.php';
                    AdminProductApiController::updateCatalog($GLOBALS['pdo']);
                },
            ],
            '/api/admin/orders/status' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/admin/AdminOrderController.php';
                    AdminOrderController::updateStatus($GLOBALS['pdo']);
                },
            ],
            '/api/admin/dashboard-metrics' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW,
                'json' => true,
                'handler' => static function (): void {
                    $_GET['action'] = $_GET['action'] ?? 'metrics';
                    self::requireTargetFile(BASE_PATH . '/app/Controllers/admin/DashboardController.php');
                },
            ],
        ];
    }

    private static function sendRouteHeaders(string $path): void
    {
        if (headers_sent() || $path === '/favicon.ico') {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        if ($path === '/api/search') {
            header('Cache-Control: private, max-age=60');
            return;
        }
        $privateExact = [
            '/admin',
            '/public/admin/index.php',
            '/admin/stock',
            '/admin/login',
            '/sell',
            '/cart',
            '/checkout',
            '/order-lookup',
            '/payment/success',
            '/payment/create',
            '/payment/vnpay/create',
            '/payment/vnpay/return',
            '/webhooks/vnpay/ipn',
        ];
        $isPrivate = in_array($path, $privateExact, true)
            || strpos($path, '/api/') === 0
            || strpos($path, '/app/Controllers/admin/') === 0
            || strpos($path, '/app/Controllers/payment/') === 0
            || strpos($path, '/cron/') === 0;
        if ($isPrivate) {
            header('Cache-Control: no-store, private');
            header('Pragma: no-cache');
        }
    }

    private static function requireTargetFile(string $fullPath): void
    {
        $real = realpath($fullPath);
        if ($real === false || !is_file($real)) {
            self::notFound($fullPath);
            return;
        }
        $prevCwd = getcwd();
        @chdir(dirname($real));
        try {
            global $pdo, $db, $container, $baseUrl, $vnp_TmnCode, $vnp_HashSecret, $vnp_Url, $vnp_Returnurl, $vnp_apiUrl, $startTime, $expire;
            require $real;
        } finally {
            if ($prevCwd !== false) {
                @chdir($prevCwd);
            }
        }
    }

    private static function forbidden(string $path): void
    {
        http_response_code(403);
        if (PolicyMiddleware::isApiLikeRequest($path)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Direct access to internal Models is forbidden.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>403 - Không có quyền truy cập</title></head>'
            . '<body style="font-family:sans-serif;padding:2rem;text-align:center;">'
            . '<h1>403 - Không có quyền truy cập</h1>'
            . '<p>Đường dẫn nội bộ không cho phép truy cập trực tiếp.</p>'
            . '<p><a href="/">Về trang chủ</a></p></body></html>';
    }

    private static function notFound(string $path): void
    {
        http_response_code(404);
        if (PolicyMiddleware::isApiLikeRequest($path)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Route not found.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        require APP_PATH . '/View/errors/not-found.php';
    }
}
