<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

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
$t->loginViaHttp($seller['email'], $seller['password'], $sellerJar);
$t->loginViaHttp($buyer['email'], $buyer['password'], $buyerJar);
$t->loginViaHttp($otherUser['email'], $otherUser['password'], $otherJar);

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

// Verify invoice page F-10.1 displays true total 300.000 without fabricated 10.000 shipping / 20.000 tax
$invoiceResp = $t->httpRequest('GET', 'order-details?id=' . $codOrderId, null, $buyerJar);
$t->assertEquals(200, $invoiceResp['status'], 'F-10.1 Order details renders HTTP 200');
$t->assertNotContains('10.000 VNĐ', $invoiceResp['body'], 'F-10.1 Order details omits fabricated 10.000 VNĐ shipping line');
$t->assertNotContains('20.000 VNĐ', $invoiceResp['body'], 'F-10.1 Order details omits fabricated 20.000 VNĐ tax line');

// Cancel COD order via /api/orders/cancel
$cancelResp = $t->postWithCsrf('api/orders/cancel', json_encode(['order_id' => $codOrderId, 'reason' => 'Doi y']), $buyerJar, ['Content-Type: application/json']);
$cancelJson = json_decode($cancelResp['body'], true);
$t->assertTrue($cancelResp['status'] === 200 && ($cancelJson['success'] ?? false) === true, 'F-09.1 POST /api/orders/cancel succeeds', 'status=' . $cancelResp['status'] . ' body=' . substr($cancelResp['body'], 0, 120));

$cancelledStatus = (string) $t->pdo->query("SELECT status FROM orders WHERE id = {$codOrderId}")->fetchColumn();
$restockedProd = $t->pdo->query("SELECT stock_quantity, status FROM products WHERE id = {$prodCancel}")->fetch(PDO::FETCH_ASSOC);
$t->assertEquals('cancelled', $cancelledStatus, 'F-09.1 Cancelled order uses ENUM cancelled (not failed)');
$t->assertEquals(1, (int) $restockedProd['stock_quantity'], 'F-09.1 COD cancel restores stock_quantity 0 -> 1');
$t->assertEquals('active', $restockedProd['status'], 'F-09.1 COD cancel restores product status sold -> active');

// Reorder via /api/orders/reorder puts product into buyer cart
$reorderResp = $t->postWithCsrf('api/orders/reorder', json_encode(['order_id' => $codOrderId]), $buyerJar, ['Content-Type: application/json']);
$reorderJson = json_decode($reorderResp['body'], true);
$t->assertTrue($reorderResp['status'] === 200 && ($reorderJson['success'] ?? false) === true, 'F-09.1 POST /api/orders/reorder adds active product to cart', 'status=' . $reorderResp['status'] . ' body=' . substr($reorderResp['body'], 0, 120));

// 2. F-12.1: Header shows real cart count (now 1) for logged-in user
$homeLoggedIn = $t->httpRequest('GET', '', null, $buyerJar);
$t->assertTrue((bool) preg_match('/cart-count[^>]*>\s*1\s*</s', $homeLoggedIn['body']), 'F-12.1 Header renders live cart count badge (1) from carts+cart_items');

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
$t->assertEquals(1, $buyerVerifiedFlag, 'F-10.2 LoadReviewsController marks verified buyer is_verified_purchase=1');
$t->assertEquals(0, $nonBuyerVerifiedFlag, 'F-10.2 LoadReviewsController marks non-buyer is_verified_purchase=0');

$detailHtml = $t->httpRequest('GET', 'product?id=' . $prodFeat, null, $buyerJar)['body'];
$verifiedOccurrences = substr_count($detailHtml, 'Đã mua hàng');
$t->assertEquals(1, $verifiedOccurrences, 'F-10.2 Product_detail renders verified buyer badge strictly for actual buyer (1 of 2 reviews)');

// 4. F-09.3: sell.php field attributes + Seller update resets active product status to pending
$sellHtml = $t->httpRequest('GET', 'sell', null, $sellerJar)['body'];
$t->assertContains('name="purchase_date"', $sellHtml, 'F-09.3 sell.php includes name="purchase_date"');
$t->assertContains('name="attachments"', $sellHtml, 'F-09.3 sell.php includes name="attachments"');
$t->assertContains('for="condition"', $sellHtml, 'F-09.3 sell.php binds label for="condition"');

require_once $root . '/app/Controllers/product/ProductUserController.php';
updateProduct($t->pdo, $seller['id'], $prodFeat, [
    'category_id' => 1,
    'title' => 'QA Featured Camera XYZ Updated',
    'description' => 'Updated desc',
    'price' => 490000,
    'condition_status' => 'good',
    'location' => 'HCM',
]);
$featStatusAfterEdit = (string) $t->pdo->query("SELECT status FROM products WHERE id = {$prodFeat}")->fetchColumn();
$t->assertEquals('pending', $featStatusAfterEdit, 'F-09.3 Seller editing active product resets status to pending for re-moderation');
$t->pdo->prepare("UPDATE products SET status = 'active' WHERE id = ?")->execute([$prodFeat]);

// 5. F-11.1 & F-11.2: Notifications broadcast read isolation + NotificationModel class & bool return
require_once $root . '/app/Models/admin/NotificationModel.php';
$t->assertTrue(class_exists('NotificationModel'), 'F-11.2 NotificationModel class exists for Container compatibility');
$t->assertTrue(class_exists('UserModel'), 'F-12.2 UserModel class exists for Container compatibility');

$badCreateNotif = createNotification($t->pdo, ['user_id' => 999999999, 'title' => 'Fail', 'message' => 'Fail', 'type' => 'admin']);
$t->assertTrue($badCreateNotif === false, 'F-11.2 createNotification returns strict bool false on DB FK failure (never truthy error array)');

$t->pdo->prepare("INSERT INTO notifications (user_id, title, message, type, is_read, created_at) VALUES (NULL, 'QA Broadcast', 'Broadcast message body', 'admin', 0, NOW())")->execute();
$broadcastId = (int) $t->pdo->lastInsertId();

// Buyer marks broadcast read via NotificationController
$markReadResp = $t->postWithCsrf('api/notifications?action=mark_read', json_encode(['notification_id' => $broadcastId]), $buyerJar, ['Content-Type: application/json']);
$markReadJson = json_decode($markReadResp['body'], true);
$t->assertTrue(($markReadJson['success'] ?? false) === true, 'F-11.1 User marks broadcast notification as read cleanly');

// Check buyer sees is_read=1 while otherUser still sees is_read=0
$buyerNotifs = json_decode($t->httpRequest('GET', 'api/notifications?status=all', null, $buyerJar)['body'], true)['data'] ?? [];
$otherNotifs = json_decode($t->httpRequest('GET', 'api/notifications?status=all', null, $otherJar)['body'], true)['data'] ?? [];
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
