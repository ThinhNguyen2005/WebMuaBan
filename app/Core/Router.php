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
        if (in_array($path, ['/', '/index.php', '/public/index.php', '/public/TrangChu.php'], true)) {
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
        $page = (string) ($_GET['page'] ?? 'home');

        $pageMap = [
            'home' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_PUBLIC,
                'json' => false,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/HomeController.php';
                    (new HomeController())->index();
                },
            ],
            'login' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/login.php'],
            'register' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/register.php'],
            'logout' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF,
                'json' => false,
                'handler' => static function (): void {
                    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
                        http_response_code(405);
                        header('Allow: POST');
                        exit('Method Not Allowed');
                    }
                    $userController = new UserController();
                    $result = $userController->logout();
                    if (!empty($result['success'])) {
                        $_SESSION['logout_message'] = $result['message'];
                    }
                    header('Location: ' . BASE_URL . 'public/index.php?page=login&logout=success');
                    exit;
                },
            ],
            'product_detail' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/Product_detail.php'],
            'payment_success' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/payment/success.php'],
            'products' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_PUBLIC,
                'json' => false,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/product/FrontendProductController.php';
                    (new FrontendProductController())->index();
                },
            ],
            'categories' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_PUBLIC,
                'json' => false,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/product/FrontendProductController.php';
                    (new FrontendProductController())->categories();
                },
            ],
            'checkout' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/checkout/index.php'],
            'notification_api' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_AUTH_USER,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/extra/NotificationAPI.php';
                    (new NotificationAPI())->handleRequest();
                },
            ],
        ];

        $route = $pageMap[$page] ?? $pageMap['home'];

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
        $publicHome = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_PUBLIC,
            'json' => false,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/HomeController.php';
                (new HomeController())->index();
            },
        ];

        $publicProducts = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_PUBLIC,
            'json' => false,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/product/FrontendProductController.php';
                (new FrontendProductController())->index();
            },
        ];

        $publicCategories = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_PUBLIC,
            'json' => false,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/product/FrontendProductController.php';
                (new FrontendProductController())->categories();
            },
        ];

        $logoutHandler = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF,
            'json' => false,
            'handler' => static function (): void {
                if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
                    http_response_code(405);
                    header('Allow: POST');
                    exit('Method Not Allowed');
                }
                $userController = new UserController();
                $result = $userController->logout();
                if (!empty($result['success'])) {
                    $_SESSION['logout_message'] = $result['message'];
                }
                header('Location: ' . BASE_URL . 'login?logout=success');
                exit;
            },
        ];

        $cartHandler = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF,
            'json' => true,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/cart/CartController.php';
                CartController::handleHttpRequest($GLOBALS['pdo']);
            },
        ];

        $notificationApiHandler = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_AUTH_USER,
            'json' => true,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/extra/NotificationAPI.php';
                (new NotificationAPI())->handleRequest();
            },
        ];

        $searchApiHandler = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_PUBLIC,
            'json' => true,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/extra/SearchAPI.php';
                (new SearchAPI())->handleRequest();
            },
        ];

        $apiRouterHandler = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF,
            'json' => true,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/Api/ApiRouter.php';
                (new ApiRouter())->handleRequest();
            },
        ];

        $themeControllerHandler = [
            'type' => 'callable',
            'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF,
            'json' => true,
            'handler' => static function (): void {
                require_once APP_PATH . '/Controllers/admin/ThemeController.php';
                (new ThemeController())->handleRequest();
            },
        ];

        return [
            // Health & SEO
            '/health.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/health.php', 'json' => true],
            '/robots.txt' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/robots.php'],
            '/sitemap.xml' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/sitemap.php'],
            '/sitemap.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'public/sitemap.php'],

            // Storefront public views (canonical + legacy aliases)
            '/home' => $publicHome,
            '/app/View/Home.php' => $publicHome,
            '/app/View/TrangChu.php' => $publicHome,
            '/products' => $publicProducts,
            '/app/View/product/products.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/products.php'],
            '/categories' => $publicCategories,
            '/app/View/product/categories.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/categories.php'],
            '/category' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/category.php'],
            '/app/View/product/category.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/category.php'],
            '/product' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/Product_detail.php'],
            '/product-detail' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/Product_detail.php'],
            '/app/View/product/Product_detail.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/Product_detail.php'],
            '/shop' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/shop.php'],
            '/app/View/product/shop.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/product/shop.php'],
            '/search' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/extra/search_advanced.php'],
            '/app/View/extra/search_advanced.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/extra/search_advanced.php'],
            '/cart' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/cart/index.php'],
            '/app/View/cart/index.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/cart/index.php'],

            // Auth views (canonical + legacy aliases)
            '/login' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/login.php'],
            '/app/View/user/login.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/login.php'],
            '/login-admin' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/login_admin.php'],
            '/admin/login' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/login_admin.php'],
            '/app/View/user/login_admin.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/login_admin.php'],
            '/register' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/register.php'],
            '/app/View/user/register.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/register.php'],
            '/forgot-password' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/forgot_password.php'],
            '/app/View/user/forgot_password.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/forgot_password.php'],
            '/reset-password' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/reset_password.php'],
            '/app/View/user/reset_password.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/reset_password.php'],
            '/logout' => $logoutHandler,
            '/app/View/user/logout.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/View/user/logout.php'],

            // Authenticated user views
            '/checkout' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/checkout/index.php'],
            '/app/View/checkout/index.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/checkout/index.php'],
            '/orders' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/order/order_history.php'],
            '/app/View/order/order_history.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/order/order_history.php'],
            '/order-details' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/order/order_details.php'],
            '/app/View/order/order_details.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/order/order_details.php'],
            '/sell' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/product/sell.php'],
            '/app/View/product/sell.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/product/sell.php'],
            '/my-products' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/product/Product.php'],
            '/app/View/product/Product.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/product/Product.php'],
            '/profile' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/user/ProfileUserView.php'],
            '/app/View/user/ProfileUserView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/user/ProfileUserView.php'],
            '/vouchers' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/user/vouchers.php'],
            '/app/View/user/vouchers.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/user/vouchers.php'],
            '/notifications' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/extra/notifications.php'],
            '/app/View/extra/notifications.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/View/extra/notifications.php'],

            // Admin front & direct legacy admin views
            '/admin' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'public/admin/index.php'],
            '/public/admin/index.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'public/admin/index.php'],
            '/app/View/admin/DashboardView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/DashboardView.php'],
            '/app/View/admin/QuanLyTaiKhoanView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/QuanLyTaiKhoanView.php'],
            '/app/View/admin/products.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/products.php'],
            '/app/View/admin/manage_products.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/manage_products.php'],
            '/app/View/admin/DanhSachBoxChatView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/DanhSachBoxChatView.php'],
            '/app/View/admin/PaymentsView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/PaymentsView.php'],
            '/app/View/admin/AdminLogsView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/AdminLogsView.php'],
            '/app/View/admin/UserLogsView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/UserLogsView.php'],
            '/app/View/admin/UserBehaviorDashboardView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/UserBehaviorDashboardView.php'],
            '/app/View/admin/coupons.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/coupons.php'],
            '/app/View/admin/notifications.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/notifications.php'],
            '/app/View/admin/ThemeCustomizationView.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/View/admin/ThemeCustomizationView.php'],

            // Payments & Webhooks
            '/payment/success' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/payment/success.php'],
            '/app/View/payment/success.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/View/payment/success.php'],
            '/payment/vnpay/create' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/payment/create_payment.php'],
            '/app/Controllers/payment/create_payment.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/payment/create_payment.php'],
            '/payment/vnpay/return' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/payment/return.php'],
            '/app/Controllers/payment/return.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/payment/return.php'],
            '/webhooks/vnpay/ipn' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_WEBHOOK_VNPAY, 'target' => 'app/Controllers/payment/ipn.php', 'json' => true],
            '/app/Controllers/payment/ipn.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_WEBHOOK_VNPAY, 'target' => 'app/Controllers/payment/ipn.php', 'json' => true],
            '/app/Controllers/payment/query.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/Controllers/payment/query.php'],
            '/app/Controllers/payment/refund.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_VIEW, 'target' => 'app/Controllers/payment/refund.php'],

            // Public & User AJAX / API controllers
            '/api/auth/firebase' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/Controllers/user/FirebaseAuthController.php', 'json' => true],
            '/app/Controllers/user/FirebaseAuthController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC_CSRF, 'target' => 'app/Controllers/user/FirebaseAuthController.php', 'json' => true],
            '/api/profile/update' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/user/ProfileUserController.php'],
            '/app/Controllers/user/ProfileUserController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/user/ProfileUserController.php'],

            '/api/cart' => $cartHandler,
            '/app/Controllers/cart/CartController.php' => $cartHandler,
            '/api/cart/count' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/cart/CartCountAPI.php', 'json' => true],
            '/app/Controllers/cart/CartCountAPI.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/cart/CartCountAPI.php', 'json' => true],

            '/api/reviews/list' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/review/LoadReviewsController.php', 'json' => true],
            '/app/Controllers/review/LoadReviewsController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/review/LoadReviewsController.php', 'json' => true],
            '/api/reviews/create' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/review/SendReviewController.php'],
            '/app/Controllers/review/SendReviewController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/review/SendReviewController.php'],

            '/api/chat/messages' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/Controllers/message/GetMessagesController.php', 'json' => true],
            '/app/Controllers/message/GetMessagesController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER, 'target' => 'app/Controllers/message/GetMessagesController.php', 'json' => true],
            '/api/chat/send' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/message/SendMessageController.php', 'json' => true],
            '/app/Controllers/message/SendMessageController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/message/SendMessageController.php', 'json' => true],
            '/api/chat/update' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/message/UpdateMessageController.php', 'json' => true],
            '/app/Controllers/message/UpdateMessageController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/message/UpdateMessageController.php', 'json' => true],
            '/api/chat/delete' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/message/DeleteMessageController.php', 'json' => true],
            '/app/Controllers/message/DeleteMessageController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/message/DeleteMessageController.php', 'json' => true],

            '/api/notifications' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/NotificationController.php', 'json' => true],
            '/app/Controllers/NotificationController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/NotificationController.php', 'json' => true],
            '/api/notifications/feed' => $notificationApiHandler,
            '/app/Controllers/extra/NotificationAPI.php' => $notificationApiHandler,

            '/api/search' => $searchApiHandler,
            '/app/Controllers/extra/SearchAPI.php' => $searchApiHandler,
            '/api/extra' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/extra/api.php', 'json' => true],
            '/app/Controllers/extra/api.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_PUBLIC, 'target' => 'app/Controllers/extra/api.php', 'json' => true],
            '/app/Controllers/Api/ApiRouter.php' => $apiRouterHandler,
            '/app/Controllers/product/ProductUserController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF, 'target' => 'app/Controllers/product/ProductUserController.php'],

            // Admin AJAX controllers
            '/app/Controllers/admin/ThemeController.php' => $themeControllerHandler,
            '/app/Controllers/admin/CouponController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/admin/CouponController.php', 'json' => true],
            '/app/Controllers/admin/DashboardController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/admin/DashboardController.php', 'json' => true],
            '/app/Controllers/admin/NotificationController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/admin/NotificationController.php', 'json' => true],
            '/app/Controllers/admin/NotificationTemplateController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/admin/NotificationTemplateController.php', 'json' => true],
            '/app/Controllers/admin/QuanLyTaiKhoanController.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_ADMIN_CSRF, 'target' => 'app/Controllers/admin/QuanLyTaiKhoanController.php', 'json' => true],

            // Cron endpoints (strict CLI or CRON_SECRET_KEY)
            '/cron/abandoned-carts' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/check_abandoned_carts_cron.php'],
            '/app/Cron/check_abandoned_carts_cron.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/check_abandoned_carts_cron.php'],
            '/cron/send-notifications' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/send_notifications_cron.php'],
            '/app/Cron/send_notifications_cron.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/send_notifications_cron.php'],
            '/cron/expire-orders' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/expire_orders_cron.php'],
            '/app/Cron/expire_orders_cron.php' => ['type' => 'file', 'policy' => PolicyMiddleware::POLICY_CRON_TOKEN, 'target' => 'app/Cron/expire_orders_cron.php'],

            '/api/orders/cancel' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/order/OrderController.php';
                    handleOrderApiAction($GLOBALS['pdo'], 'cancel');
                },
            ],
            '/api/orders/reorder' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/order/OrderController.php';
                    handleOrderApiAction($GLOBALS['pdo'], 'reorder');
                },
            ],
            '/api/sell/create' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/sell/SellController.php';
                    handleCreateProduct($GLOBALS['pdo']);
                },
            ],
            '/api/my-products' => [
                'type' => 'callable',
                'policy' => PolicyMiddleware::POLICY_AUTH_USER_CSRF,
                'json' => true,
                'handler' => static function (): void {
                    require_once APP_PATH . '/Controllers/product/ProductUserController.php';
                    handleProductUserApi($GLOBALS['pdo']);
                },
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
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>404 - Không tìm thấy trang</title></head>'
            . '<body style="font-family:sans-serif;padding:2rem;text-align:center;">'
            . '<h1>404 - Không tìm thấy trang</h1>'
            . '<p>Đường dẫn bạn yêu cầu không tồn tại hoặc không được phép truy cập.</p>'
            . '<p><a href="/">Về trang chủ</a></p></body></html>';
    }
}
