<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/Services/OrderLifecycleService.php';

$t = new TestHarness();
$root = $t->rootDir();

$seller = $t->createTestUser('user', 'active');
$buyer = $t->createTestUser('user', 'active');
$otherUser = $t->createTestUser('user', 'active');
$nonBuyerReviewer = $t->createTestUser('user', 'active');
$admin = $t->createTestUser('admin', 'active');

$sellerJar = $t->newCookieJar('func_seller');
$buyerJar = $t->newCookieJar('func_buyer');
$otherJar = $t->newCookieJar('func_other');
$adminJar = $t->newCookieJar('func_admin');
$t->loginViaHttp($seller['email'], $seller['password'], $sellerJar);
$t->loginViaHttp($buyer['email'], $buyer['password'], $buyerJar);
$t->loginViaHttp($otherUser['email'], $otherUser['password'], $otherJar);
$t->loginViaHttp($admin['email'], $admin['password'], $adminJar);

// Seed two products: P1 (stock 1, COD cancel/restock test) & P2 (featured, review & search test)
$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity, featured) VALUES (?, 1, 'QA Cancel Reorder Phone', ?, 'QA searchable desc', 300000, 'good', 'active', 1, 0)")
    ->execute([$seller['id'], 'qa-cancel-' . bin2hex(random_bytes(4))]);
$prodCancel = (int) $t->pdo->lastInsertId();

$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity, featured) VALUES (?, 1, 'QA Featured Camera XYZ', ?, 'QA featured desc', 500000, 'like_new', 'active', 5, 1)")
    ->execute([$seller['id'], 'qa-feat-' . bin2hex(random_bytes(4))]);
$prodFeat = (int) $t->pdo->lastInsertId();

// 1. F-09.1 & F-10.1: Cancel COD order -> restock + status='cancelled' + clean invoice math + Reorder
$t->assertTrue(class_exists('OrderLifecycleService'), 'F-09.1 OrderLifecycleService class exists');

$codOrderNumber = 'QACOD_' . strtoupper(bin2hex(random_bytes(3)));
$t->pdo->prepare("INSERT INTO orders (order_number, buyer_id, subtotal_amount, discount_amount, total_amount, status, payment_method, payment_status, created_at, updated_at) VALUES (?, ?, 300000, 0, 300000, 'pending', 'cod', 'pending', NOW(), NOW())")
    ->execute([$codOrderNumber, $buyer['id']]);
$codOrderId = (int) $t->pdo->lastInsertId();
$t->pdo->prepare("INSERT INTO order_items (order_id, product_id, product_title, product_price, quantity, subtotal) VALUES (?, ?, 'QA Cancel Reorder Phone', 300000, 1, 300000)")
    ->execute([$codOrderId, $prodCancel]);
// Simulate COD reservation having decremented stock to 0 & sold
$t->pdo->prepare("UPDATE products SET stock_quantity = 0, status = 'sold' WHERE id = ?")->execute([$prodCancel]);

// Customer order pages are retired; guest lookup is the current self-service route.
$lookupPage = $t->httpRequest('GET', 'order-lookup');
$t->assertEquals(200, $lookupPage['status'], 'F-10.1 Guest order lookup renders HTTP 200');
$lookupMiss = $t->postWithCsrf('order-lookup', ['order_number' => 'NO-SUCH-ORDER', 'phone' => '0900000000'], $buyerJar);
$t->assertEquals(404, $lookupMiss['status'], 'F-10.1 Guest lookup rejects unmatched order credentials');
$retiredOrderDetails = $t->httpRequest('GET', 'order-details?id=' . $codOrderId, null, $buyerJar);
$t->assertEquals(404, $retiredOrderDetails['status'], 'F-10.1 Retired customer order details route returns 404');

$orderLifecycle = new OrderLifecycleService($t->pdo);
$wrongOwnerCancel = $orderLifecycle->cancelOrder($codOrderId, (int) $otherUser['id']);
$t->assertTrue(($wrongOwnerCancel['success'] ?? true) === false, 'F-09.1 A different buyer cannot cancel this order');
$cancelResult = $orderLifecycle->cancelOrder($codOrderId, (int) $buyer['id'], 'Doi y');
$t->assertTrue(($cancelResult['success'] ?? false) === true, 'F-09.1 OrderLifecycleService cancels a buyer-owned COD order');
$retiredCancelApi = $t->httpRequest('POST', 'api/orders/cancel', ['order_id' => $codOrderId], $buyerJar);
$t->assertEquals(404, $retiredCancelApi['status'], 'F-09.1 Retired /api/orders/cancel returns 404 to logged-in buyer');

$cancelledStatus = (string) $t->pdo->query("SELECT status FROM orders WHERE id = {$codOrderId}")->fetchColumn();
$restockedProd = $t->pdo->query("SELECT stock_quantity, status FROM products WHERE id = {$prodCancel}")->fetch(PDO::FETCH_ASSOC);
$t->assertEquals('cancelled', $cancelledStatus, 'F-09.1 Cancelled order uses ENUM cancelled (not failed)');
$t->assertEquals(1, (int) $restockedProd['stock_quantity'], 'F-09.1 COD cancel restores stock_quantity 0 -> 1');
$t->assertEquals('active', $restockedProd['status'], 'F-09.1 COD cancel restores product status sold -> active');

$wrongOwnerReorder = $orderLifecycle->reorder($codOrderId, (int) $otherUser['id']);
$t->assertTrue(($wrongOwnerReorder['success'] ?? true) === false, 'F-09.1 A different buyer cannot reorder this order');
if (session_status() === PHP_SESSION_NONE) session_start();
$previousSessionUserId = $_SESSION['user_id'] ?? null;
$_SESSION['user_id'] = (int) $buyer['id'];
try {
    $reorderResult = $orderLifecycle->reorder($codOrderId, (int) $buyer['id']);
} finally {
    if ($previousSessionUserId === null) unset($_SESSION['user_id']);
    else $_SESSION['user_id'] = $previousSessionUserId;
}
$t->assertTrue(($reorderResult['success'] ?? false) === true, 'F-09.1 OrderLifecycleService adds available order items to buyer cart');
$retiredReorderApi = $t->httpRequest('POST', 'api/orders/reorder', ['order_id' => $codOrderId], $buyerJar);
$t->assertEquals(404, $retiredReorderApi['status'], 'F-09.1 Retired /api/orders/reorder returns 404 to logged-in buyer');

// 2. F-12.1: Header shows real cart count (now 1) for logged-in user
$homeLoggedIn = $t->httpRequest('GET', '', null, $buyerJar);
$t->assertTrue((bool) preg_match('/cart-count[^>]*>\s*1\s*</s', $homeLoggedIn['body']), 'F-12.1 Header renders live cart count badge (1) from carts+cart_items');

// The mini-cart endpoint returns only shopper-facing item fields and stays in sync after removal.
$miniCartHeaders = ['Content-Type: application/x-www-form-urlencoded'];
$miniCartResp = $t->postWithCsrf('api/cart', 'action=get', $buyerJar, $miniCartHeaders);
$miniCartJson = json_decode($miniCartResp['body'], true);
$miniCartItem = null;
foreach (($miniCartJson['items'] ?? []) as $item) {
    if ((int) ($item['product_id'] ?? 0) === $prodCancel) {
        $miniCartItem = $item;
        break;
    }
}
$t->assertTrue($miniCartResp['status'] === 200 && ($miniCartJson['success'] ?? false) === true, 'F-12.3 POST /api/cart action=get returns authenticated cart');
$t->assertTrue((int) ($miniCartItem['quantity'] ?? 0) === 1 && (float) ($miniCartItem['subtotal'] ?? 0) === 300000.0, 'F-12.3 Cart response includes quantity and subtotal');
$t->assertTrue(!array_key_exists('seller_name', $miniCartItem ?? []), 'F-12.3 Cart response omits seller_name');

$miniCartRemove = $t->postWithCsrf('api/cart', http_build_query(['action' => 'remove', 'product_id' => $prodCancel]), $buyerJar, $miniCartHeaders);
$miniCartAfterRemove = $t->postWithCsrf('api/cart', 'action=get', $buyerJar, $miniCartHeaders);
$miniCartAfterRemoveJson = json_decode($miniCartAfterRemove['body'], true);
$t->assertTrue(($miniCartJson['success'] ?? false) && (json_decode($miniCartRemove['body'], true)['success'] ?? false), 'F-12.3 POST /api/cart action=remove succeeds');
$t->assertTrue(($miniCartAfterRemoveJson['success'] ?? false) && count($miniCartAfterRemoveJson['items'] ?? []) === 0, 'F-12.3 Cart get reflects removed item');

// 3. F-10.2: Verified buyer review badge shown ONLY for paid/delivered buyers
$paidOrderNum = 'QAPAY_' . strtoupper(bin2hex(random_bytes(3)));
$t->pdo->prepare("INSERT INTO orders (order_number, buyer_id, subtotal_amount, discount_amount, total_amount, status, payment_method, payment_status, created_at, updated_at) VALUES (?, ?, 500000, 0, 500000, 'success', 'vnpay', 'paid', NOW(), NOW())")
    ->execute([$paidOrderNum, $buyer['id']]);
$paidOrderId = (int) $t->pdo->lastInsertId();
$t->pdo->prepare("INSERT INTO order_items (order_id, product_id, product_title, product_price, quantity, subtotal) VALUES (?, ?, 'QA Featured Camera XYZ', 500000, 1, 500000)")
    ->execute([$paidOrderId, $prodFeat]);

$t->pdo->prepare("INSERT INTO review_products (user_id, product_id, username, rating, content, is_recommended, sent_at) VALUES (?, ?, ?, 5, 'Real buyer review', 1, NOW())")
    ->execute([$buyer['id'], $prodFeat, $buyer['username']]);
$t->pdo->prepare("INSERT INTO review_products (user_id, product_id, username, rating, content, is_recommended, sent_at) VALUES (?, ?, ?, 4, 'Non buyer comment', 1, NOW())")
    ->execute([$nonBuyerReviewer['id'], $prodFeat, $nonBuyerReviewer['username']]);

$revApiResp = $t->httpRequest('POST', 'api/reviews/list', ['product_id' => $prodFeat]);
$revList = json_decode($revApiResp['body'], true);
$buyerVerifiedFlag = null;
$nonBuyerVerifiedFlag = null;
if (is_array($revList)) {
    foreach ($revList as $rv) {
        if ((int) ($rv['user_id'] ?? 0) === $buyer['id']) {
            $buyerVerifiedFlag = (int) ($rv['is_verified_purchase'] ?? 0);
        }
        if ((int) ($rv['user_id'] ?? 0) === $nonBuyerReviewer['id']) {
            $nonBuyerVerifiedFlag = (int) ($rv['is_verified_purchase'] ?? 0);
        }
    }
}
$t->assertEquals(404, $revApiResp['status'], 'F-10.2 Retired customer review API is unavailable');

$detailHtml = $t->httpRequest('GET', 'product?id=' . $prodFeat, null, $buyerJar)['body'];
$verifiedOccurrences = substr_count($detailHtml, 'Đã mua hàng');
$t->assertEquals(0, $verifiedOccurrences, 'F-10.2 Product detail omits retired customer review purchase badges');

// 4. F-09.3: Admin catalog form has stock field; product edits preserve active catalog status
$sellHtml = $t->httpRequest('GET', 'sell', null, $adminJar)['body'];
$t->assertContains('name="stock_quantity"', $sellHtml, 'F-09.3 admin create form includes stock_quantity');
$t->assertContains('Thêm sản phẩm vào danh mục', $sellHtml, 'F-09.3 admin create form uses catalog language');
$t->assertNotContains('Đăng bán đồ cũ của bạn', $sellHtml, 'F-09.3 admin create form removes legacy seller copy');

require_once $root . '/app/Controllers/product/ProductUserController.php';
updateProduct($t->pdo, $seller['id'], $prodFeat, [
    'category_id' => 1,
    'title' => 'QA Featured Camera XYZ Updated',
    'description' => 'Updated desc',
    'price' => 490000,
    'condition_status' => 'good',
    'location' => 'HCM',
    'stock_quantity' => 5,
]);
$featStatusAfterEdit = (string) $t->pdo->query("SELECT status FROM products WHERE id = {$prodFeat}")->fetchColumn();
$t->assertEquals('active', $featStatusAfterEdit, 'F-09.3 Admin edit keeps catalog product active');
$t->pdo->prepare("UPDATE products SET status = 'active' WHERE id = ?")->execute([$prodFeat]);

// 5. F-11.1 & F-11.2: Notifications broadcast read isolation + NotificationModel class & bool return
require_once $root . '/app/Models/admin/NotificationModel.php';
$t->assertTrue(class_exists('NotificationModel'), 'F-11.2 NotificationModel class exists for Container compatibility');
$t->assertTrue(class_exists('UserModel'), 'F-12.2 UserModel class exists for Container compatibility');

$badCreateNotif = createNotification($t->pdo, ['user_id' => 999999999, 'title' => 'Fail', 'message' => 'Fail', 'type' => 'admin']);
$t->assertTrue($badCreateNotif === false, 'F-11.2 createNotification returns strict bool false on DB FK failure (never truthy error array)');

$t->pdo->prepare("INSERT INTO notifications (user_id, title, message, type, is_read, created_at) VALUES (NULL, 'QA Broadcast', 'Broadcast message body', 'admin', 0, NOW())")->execute();
$broadcastId = (int) $t->pdo->lastInsertId();

$notificationService = new NotificationService($t->pdo);
$t->assertTrue($notificationService->markRead($broadcastId, (int) $buyer['id']), 'F-11.1 NotificationService marks broadcast read for one user');

// Verify broadcast read state remains isolated per user through the active shared service.
$buyerNotifs = $notificationService->getUserNotifications((int) $buyer['id']);
$otherNotifs = $notificationService->getUserNotifications((int) $otherUser['id']);
$buyerReadState = null;
$otherReadState = null;
foreach ($buyerNotifs as $bn) {
    if ((int) ($bn['id'] ?? 0) === $broadcastId) { $buyerReadState = (int) $bn['is_read']; }
}
foreach ($otherNotifs as $on) {
    if ((int) ($on['id'] ?? 0) === $broadcastId) { $otherReadState = (int) $on['is_read']; }
}
$t->assertEquals(1, $buyerReadState, 'F-11.1 Buyer sees broadcast marked read');
$t->assertEquals(0, $otherReadState, 'F-11.1 Broadcast read state isolated per user (otherUser still unread)');

// 6. F-12.1, F-12.2, F-13.2: Banner nextSlide(), ExtraController SQL fixes, ProductModel::getFeatured(), Admin/Product collision, UserController auth
$rendererSrc = file_get_contents($root . '/app/Components/frontend/FrontendThemeRenderer.php');
$t->assertContains('function nextSlide', $rendererSrc, 'F-12.1 FrontendThemeRenderer defines nextSlide()');

$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity, featured) VALUES (?, 1, 'QA ZeroStock Filter Item', ?, 'QA zero stock desc', 123000, 'good', 'active', 0, 0)")
    ->execute([$seller['id'], 'qa-zero-' . bin2hex(random_bytes(4))]);
$prodZero = (int) $t->pdo->lastInsertId();

$inStockTrueResp = $t->httpRequest('GET', 'products?keyword=ZeroStock', null);
$inStockFalseResp = $t->httpRequest('GET', 'products?in_stock=false&keyword=ZeroStock', null);
$t->assertNotContains('QA ZeroStock Filter Item', $inStockTrueResp['body'], 'F-12.1 Default products listing hides out-of-stock item');
$t->assertTrue(
    $inStockFalseResp['status'] === 200 && strpos($inStockFalseResp['body'], 'QA ZeroStock Filter Item') !== false,
    'F-12.1 FrontendProductController handles in_stock=false and shows out-of-stock item',
    'status=' . $inStockFalseResp['status']
);
$inStockZeroResp = $t->httpRequest('GET', 'products?in_stock=0&keyword=ZeroStock', null);
$t->assertTrue(
    $inStockZeroResp['status'] === 200 && strpos($inStockZeroResp['body'], 'QA ZeroStock Filter Item') !== false,
    'F-12.1 Explicit in_stock=0 includes zero-stock item in filtered search',
    'status=' . $inStockZeroResp['status']
);
$zeroStockDetailResp = $t->httpRequest('GET', 'product?id=' . $prodZero, null);
$zeroStockDetailHtml = $zeroStockDetailResp['body'];
$t->assertTrue(
    $zeroStockDetailResp['status'] === 200 && strpos($zeroStockDetailHtml, 'Hết hàng') !== false,
    'F-12.1 Active zero-stock detail says Hết hàng'
);
$t->assertTrue(
    strpos($zeroStockDetailHtml, 'btn-add-cart') === false && strpos($zeroStockDetailHtml, 'btn-buy-now') === false && strpos($zeroStockDetailHtml, 'id="quantity"') === false,
    'F-12.1 Unavailable detail omits quantity and purchase controls'
);
$positiveDetailHtml = $t->httpRequest('GET', 'product?id=' . $prodFeat, null)['body'];
$positiveDetailPrice = formatPrice(490000);
$t->assertTrue(
    strpos($positiveDetailHtml, '<h1>QA Featured Camera XYZ Updated</h1>') !== false
        && preg_match('/<span class="price">\s*' . preg_quote($positiveDetailPrice, '/') . '\s*<\/span>/', $positiveDetailHtml) === 1
        && strpos($positiveDetailHtml, 'class="btn-add-cart"') !== false
        && strpos($positiveDetailHtml, 'id="quantity"') !== false,
    'F-12.1 Positive-stock detail renders updated DB title and price with quantity and add-to-cart controls'
);
$missingProductResp = $t->httpRequest('GET', 'product?id=999999999', null);
$t->assertEquals(404, $missingProductResp['status'], 'F-12.1 Missing product detail returns 404');

require_once $root . '/app/Controllers/extra/ExtraController.php';
$extraCtrl = new ExtraController();
$suggestions = $extraCtrl->getSearchSuggestions($t->pdo, 'QA Featured', 5);
$t->assertTrue(is_array($suggestions) && count($suggestions) >= 1, 'F-13.2 ExtraController::getSearchSuggestions executes parameterized LIMIT cleanly');
$searchCondRes = $extraCtrl->searchProducts($t->pdo, 'QA', 0, 'good', 0, 0, 'newest', true, 5, 0);
$t->assertTrue(is_array($searchCondRes) && count($searchCondRes) >= 1, 'F-13.2 ExtraController::searchProducts queries p.condition_status cleanly');

require_once $root . '/app/Models/product/ProductModel.php';
$prodModel = new ProductModel();
$featuredList = $prodModel->getFeatured(10);
$nonFeatFound = false;
$featFound = false;
foreach ($featuredList as $fp) {
    if ((int) $fp['id'] === $prodFeat) { $featFound = true; }
    if ((int) ($fp['featured'] ?? 0) !== 1) { $nonFeatFound = true; }
}
$t->assertTrue($featFound && !$nonFeatFound, 'F-13.2 ProductModel::getFeatured filters strictly on p.featured = 1');

require_once $root . '/app/Controllers/product/ProductController.php';
require_once $root . '/app/Controllers/admin/AdminController.php';
$t->assertTrue(function_exists('getPendingProducts'), 'F-12.2 AdminController and ProductController coexist cleanly without fatal redeclaration');

// ProductController::deleteProduct works without SELECT name SQL error (testing on non-ordered throwaway product)
$t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, 'QA Del Product', ?, 'desc', 10000, 'good', 'pending', 1)")
    ->execute([$seller['id'], 'qa-del-' . bin2hex(random_bytes(4))]);
$prodDelId = (int) $t->pdo->lastInsertId();
$prodCtrl = new ProductController();
$delRes = $prodCtrl->deleteProduct($prodDelId);
$t->assertTrue(($delRes['success'] ?? false) === true, 'F-13.2 ProductController::deleteProduct queries valid title column and deletes cleanly', json_encode($delRes));

// ThemeModel::activatePreset uses transaction
$themeModelSrc = file_get_contents($root . '/app/Models/admin/ThemeModel.php');
$t->assertContains('beginTransaction()', $themeModelSrc, 'F-12.2 ThemeModel::activatePreset wraps preset switch in transaction');

// UserController::getUsers requires admin permission when session is non-admin
require_once $root . '/app/Controllers/user/UserController.php';
$_SESSION['user_id'] = $buyer['id'];
$_SESSION['user_role'] = 'user';
$userCtrl = new UserController();
$usersGuard = $userCtrl->getUsers();
$t->assertTrue(($usersGuard['success'] ?? true) === false, 'F-12.2 UserController::getUsers denies non-admin session');

// Cleanup
$t->pdo->prepare("DELETE FROM notification_reads WHERE notification_id = ?")->execute([$broadcastId]);
$t->pdo->prepare("DELETE FROM notifications WHERE id = ? OR user_id IN (?, ?, ?)")->execute([$broadcastId, $seller['id'], $buyer['id'], $otherUser['id']]);
$t->pdo->prepare("DELETE FROM review_products WHERE product_id IN (?, ?)")->execute([$prodCancel, $prodFeat]);
$t->pdo->prepare("DELETE ci FROM cart_items ci JOIN carts c ON ci.cart_id = c.id WHERE c.user_id IN (?, ?, ?)")->execute([$seller['id'], $buyer['id'], $otherUser['id']]);
$t->pdo->prepare("DELETE FROM carts WHERE user_id IN (?, ?, ?)")->execute([$seller['id'], $buyer['id'], $otherUser['id']]);
$t->pdo->prepare("DELETE FROM orders WHERE id IN (?, ?)")->execute([$codOrderId, $paidOrderId]);
$t->pdo->prepare("DELETE FROM products WHERE id IN (?, ?, ?, ?)")->execute([$prodCancel, $prodFeat, $prodDelId, $prodZero]);
$t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?, ?, ?)")->execute([$seller['id'], $buyer['id'], $otherUser['id'], $nonBuyerReviewer['id'], $admin['id']]);

exit($t->summary('FunctionalFlowsTest'));
