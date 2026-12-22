<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();

// Retired customer and preview URLs must not render legacy templates or dispatch old APIs.
$retiredPages = [
    'home', 'product-detail', 'login-admin', 'login', 'register', 'profile',
    'vouchers', 'notifications', 'orders', 'order-details', 'my-products',
    'app/View/Home.php', 'app/View/product/Product_detail.php',
    'app/View/user/login.php', 'app/View/user/register.php',
    'app/View/user/ProfileUserView.php', 'app/View/user/vouchers.php',
    'app/View/extra/notifications.php', 'app/View/order/order_history.php',
    'app/View/order/order_details.php', 'app/View/product/Product.php',
];

foreach ($retiredPages as $path) {
    $response = $t->httpRequest('GET', $path);
    $t->assertEquals(404, $response['status'], "Retired route /{$path} returns 404");
}

foreach (['app/View/user/login.php', 'app/View/user/register.php'] as $retiredView) {
    $t->assertTrue(!is_file($t->rootDir() . '/' . $retiredView), "Retired view file {$retiredView} is absent");
}

foreach (['login', 'register', 'profile', 'vouchers', 'notifications', 'orders', 'order-details', 'my-products', 'home', 'product-detail', 'login-admin'] as $page) {
    $response = $t->httpRequest('GET', 'public/index.php?page=' . rawurlencode($page));
    $t->assertEquals(404, $response['status'], "Retired front-controller page {$page} returns 404");
}

$retiredApis = [
    'api/chat', 'api/profile', 'api/notifications',
    'api/chat/messages', 'api/chat/send', 'api/chat/update', 'api/chat/delete',
    'api/profile/update', 'api/notifications/feed',
    'app/Controllers/message/SendMessageController.php',
    'app/Controllers/message/GetMessagesController.php',
    'app/Controllers/message/UpdateMessageController.php',
    'app/Controllers/message/DeleteMessageController.php',
    'app/Controllers/NotificationController.php',
    'app/Controllers/extra/NotificationAPI.php',
    'app/Controllers/user/ProfileUserController.php',
    'app/Controllers/product/ProductUserController.php',
];
foreach ($retiredApis as $path) {
    $response = $t->httpRequest('GET', $path);
    $t->assertEquals(404, $response['status'], "Retired API/direct controller /{$path} returns 404");
    $postResponse = $t->httpRequest('POST', $path, []);
    $t->assertEquals(404, $postResponse['status'], "Retired API/direct controller POST /{$path} returns 404");
}

$removedPageAliases = [
    'public/index.php?page=home', 'public/index.php?page=products',
    'public/index.php?page=categories', 'public/index.php?page=product_detail',
    'public/index.php?page=checkout', 'public/TrangChu.php',
    'app/Controllers/cart/CartController.php', 'app/Controllers/extra/SearchAPI.php',
    'app/Controllers/extra/api.php', 'app/Controllers/Api/ApiRouter.php',
    'app/Controllers/cart/CartCountAPI.php',
    'api/cart/count',
];
foreach ($removedPageAliases as $path) {
    $response = $t->httpRequest('GET', $path);
    $t->assertEquals(404, $response['status'], "Removed compatibility alias /{$path} returns 404");
    $postResponse = $t->httpRequest('POST', $path, []);
    $t->assertEquals(404, $postResponse['status'], "Removed compatibility alias POST /{$path} returns 404");
}

foreach (['cocoon-preview/', 'cocoon-preview/index.html', 'public/cocoon-preview/', 'public/cocoon-preview/index.html'] as $path) {
    $response = $t->httpRequest('GET', $path);
    $t->assertEquals(404, $response['status'], "Retired preview /{$path} returns 404");
}

exit($t->summary('RetiredRoutesTest'));
