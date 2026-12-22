<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$admin = $t->createTestUser('admin', 'active');
$recipient = $t->createTestUser('user', 'active');
$adminJar = $t->newCookieJar('admin_ops_admin');
$t->loginViaHttp($admin['email'], $admin['password'], $adminJar);
$suffix = strtoupper(bin2hex(random_bytes(5)));
$couponCode = 'QAOPS' . $suffix;
$couponId = 0;
$productIds = [];
$orderId = 0;

try {
    $adminHome = $t->httpRequest('GET', 'public/admin/index.php?page=dashboard', null, $adminJar);
    $t->assertEquals(200, $adminHome['status'], 'Admin login still grants access to the admin dashboard');
    $removedUsersPage = $t->httpRequest('GET', 'public/admin/index.php?page=users', null, $adminJar);
    $t->assertEquals(404, $removedUsersPage['status'], 'Admin account management page is removed');
    $removedLegacyView = $t->httpRequest('GET', 'app/View/admin/QuanLyTaiKhoanView.php', null, $adminJar);
    $t->assertEquals(404, $removedLegacyView['status'], 'Legacy account management view route is disabled');
    $removedAccountAction = $t->httpRequest('POST', 'app/Controllers/admin/QuanLyTaiKhoanController.php', [
        'action' => 'block', 'user_id' => $recipient['id'],
    ], $adminJar);
    $t->assertEquals(404, $removedAccountAction['status'], 'Legacy account management action endpoint is disabled');
    $t->assertEquals('active', (string) $t->pdo->query('SELECT status FROM users WHERE id = ' . (int) $recipient['id'])->fetchColumn(), 'Removing account management leaves user data unchanged');

    $createdCoupon = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=create', [
        'code' => $couponCode, 'discount_type' => 'fixed', 'discount_value' => '1000',
        'max_discount_amount' => '1000', 'min_order_value' => '0', 'usage_limit' => '5', 'status' => '1',
    ], $adminJar);
    $couponId = (int) $t->pdo->query('SELECT id FROM coupons WHERE code = ' . $t->pdo->quote($couponCode))->fetchColumn();
    $t->assertTrue($createdCoupon['status'] === 200 && !empty(json_decode($createdCoupon['body'], true)['success']), 'Admin coupon create succeeds', 'status=' . $createdCoupon['status'] . ' body=' . $createdCoupon['body']);
    $t->assertTrue($couponId > 0, 'Admin coupon create persists fixture');

    $toggle = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=toggle_status', ['id' => $couponId], $adminJar);
    $t->assertTrue($toggle['status'] === 200 && !empty(json_decode($toggle['body'], true)['success']), 'Admin coupon status toggle succeeds');
    $t->assertEquals('0', (string) $t->pdo->query('SELECT status FROM coupons WHERE id = ' . $couponId)->fetchColumn(), 'Admin coupon toggle persists disabled status');

    foreach (['api/chat/send', 'api/chat/delete', 'app/Controllers/message/SendMessageController.php', 'app/Controllers/message/DeleteMessageController.php'] as $retiredChatPath) {
        $retiredChatPost = $t->httpRequest('POST', $retiredChatPath, [], $adminJar);
        $t->assertEquals(404, $retiredChatPost['status'], "Retired chat POST /{$retiredChatPath} returns 404");
    }

    $deleteCoupon = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=delete', ['id' => $couponId], $adminJar);
    $t->assertTrue($deleteCoupon['status'] === 200 && !empty(json_decode($deleteCoupon['body'], true)['success']), 'Admin coupon delete succeeds');
    $t->assertEquals('0', (string) $t->pdo->query('SELECT COUNT(*) FROM coupons WHERE id = ' . $couponId)->fetchColumn(), 'Admin coupon delete persists removal');

    $insertProduct = $t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, ?, ?, 'QA admin stock test', 1000, 'good', ?, ?)");
    foreach ([['pending', 0], ['reject', 1], ['inactive', 2], ['active', 3], ['sold', 0]] as [$status, $stock]) {
        $title = 'QA admin stock ' . $suffix . ' ' . $status;
        $insertProduct->execute([$recipient['id'], $title, strtolower($suffix . '-' . $status), $status, $stock]);
        $productIds[$status] = (int) $t->pdo->lastInsertId();
    }
    foreach (['pending', 'reject', 'inactive'] as $status) {
        $response = $t->postWithCsrf('api/admin/products/stock', [
            'product_id' => $productIds[$status], 'stock_quantity' => 4,
        ], $adminJar);
        $state = $t->pdo->query('SELECT status, stock_quantity FROM products WHERE id = ' . $productIds[$status])->fetch(PDO::FETCH_ASSOC);
        $t->assertTrue($response['status'] === 200 && !empty(json_decode($response['body'], true)['success']), "Admin stock update succeeds for {$status} product");
        $t->assertTrue($state && $state['status'] === $status && (int) $state['stock_quantity'] === 4, "Stock update preserves {$status} listing state and persists quantity");
    }
    foreach (['active', 'inactive', 'sold'] as $initialStatus) {
        foreach ([0, 4] as $newStock) {
            $t->pdo->prepare('UPDATE products SET status = ?, stock_quantity = 2 WHERE id = ?')->execute([$initialStatus, $productIds[$initialStatus]]);
            $response = $t->postWithCsrf('api/admin/products/stock', [
                'product_id' => $productIds[$initialStatus], 'stock_quantity' => $newStock,
            ], $adminJar);
            $state = $t->pdo->query('SELECT status, stock_quantity FROM products WHERE id = ' . $productIds[$initialStatus])->fetch(PDO::FETCH_ASSOC);
            $expectedStatus = $initialStatus === 'sold' && $newStock > 0 ? 'active' : $initialStatus;
            $t->assertTrue($response['status'] === 200 && !empty(json_decode($response['body'], true)['success']), "Stock API accepts {$initialStatus} → {$newStock}");
            $t->assertTrue($state && $state['status'] === $expectedStatus && (int) $state['stock_quantity'] === $newStock, "Stock API transition {$initialStatus} → {$newStock} persists expected state {$expectedStatus}");
        }
    }
    $statusHide = $t->postWithCsrf('api/admin/products/moderate', [
        'action' => 'update_field', 'id' => $productIds['active'], 'field' => 'status', 'value' => 'inactive',
    ], $adminJar);
    $statusHidden = $t->pdo->query('SELECT status FROM products WHERE id = ' . $productIds['active'])->fetchColumn();
    $t->assertTrue($statusHide['status'] === 200 && !empty(json_decode($statusHide['body'], true)['success']), 'Admin can hide a listed product from the catalog status selector');
    $t->assertEquals('inactive', $statusHidden, 'Admin catalog status selector persists inactive status');
    $stockLog = $t->pdo->prepare("SELECT details FROM admin_action_logs WHERE admin_id = ? AND action = 'product_stock_update' AND product_id = ? ORDER BY id DESC LIMIT 1");
    $stockLog->execute([$admin['id'], $productIds['pending']]);
    $stockLogDetails = json_decode((string) $stockLog->fetchColumn(), true);
    $t->assertTrue(($stockLogDetails['old_stock'] ?? null) === 0 && ($stockLogDetails['new_stock'] ?? null) === 4, 'Product stock audit stores old and new quantities');

    $catalogUpdate = $t->postWithCsrf('api/admin/products/update', [
        'product_id' => $productIds['inactive'], 'title' => 'QA catalog updated ' . $suffix,
        'description' => 'QA catalog edit', 'price' => '2000', 'category_id' => '1',
        'condition_status' => 'good', 'stock_quantity' => '2',
    ], $adminJar);
    $updatedCatalog = $t->pdo->query('SELECT title, status FROM products WHERE id = ' . $productIds['inactive'])->fetch(PDO::FETCH_ASSOC);
    $catalogLog = $t->pdo->prepare("SELECT details FROM admin_action_logs WHERE admin_id = ? AND action = 'product_update' AND product_id = ? ORDER BY id DESC LIMIT 1");
    $catalogLog->execute([$admin['id'], $productIds['inactive']]);
    $t->assertTrue($catalogUpdate['status'] === 200 && !empty(json_decode($catalogUpdate['body'], true)['success']), 'Admin catalog edit succeeds');
    $t->assertTrue($updatedCatalog && $updatedCatalog['title'] === 'QA catalog updated ' . $suffix && $updatedCatalog['status'] === 'inactive', 'Catalog edit persists fields without changing hidden status');
    $t->assertTrue(in_array('title', (json_decode((string) $catalogLog->fetchColumn(), true)['changed_fields'] ?? []), true), 'Catalog edit audit records changed field names');

    $invalidImagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qa-invalid-image-' . strtolower($suffix) . '.txt';
    file_put_contents($invalidImagePath, 'not an image');
    $invalidImageEdit = $t->postWithCsrf('api/admin/products/update', [
        'product_id' => $productIds['inactive'], 'title' => 'QA must not persist ' . $suffix,
        'description' => 'Invalid image rollback check', 'price' => '3000', 'category_id' => '1',
        'condition_status' => 'good', 'stock_quantity' => '9',
        'image' => new CURLFile($invalidImagePath, 'text/plain', 'invalid.txt'),
    ], $adminJar);
    @unlink($invalidImagePath);
    $rollbackProduct = $t->pdo->query('SELECT title, description, price, stock_quantity FROM products WHERE id = ' . $productIds['inactive'])->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($invalidImageEdit['status'] >= 400, 'Admin catalog edit rejects invalid image');
    $t->assertTrue($rollbackProduct && $rollbackProduct['title'] === 'QA catalog updated ' . $suffix && $rollbackProduct['description'] === 'QA catalog edit' && (float) $rollbackProduct['price'] === 2000.0 && (int) $rollbackProduct['stock_quantity'] === 2, 'Invalid image leaves all catalog fields unchanged');
    $t->assertEquals(0, (int) $t->pdo->query("SELECT COUNT(*) FROM admin_action_logs WHERE admin_id = " . (int) $admin['id'] . " AND action = 'product_update' AND product_id = " . (int) $productIds['inactive'] . " AND details LIKE '%Invalid image rollback check%'")->fetchColumn(), 'Invalid image creates no success audit record');

    foreach (['active', 'inactive', 'sold'] as $initialStatus) {
        foreach ([0, 4] as $newStock) {
            $t->pdo->prepare('UPDATE products SET status = ?, stock_quantity = 2 WHERE id = ?')->execute([$initialStatus, $productIds[$initialStatus]]);
            $catalogMatrix = $t->postWithCsrf('api/admin/products/update', [
                'product_id' => $productIds[$initialStatus], 'title' => 'QA catalog matrix ' . $suffix,
                'description' => 'QA catalog state matrix', 'price' => '2000', 'category_id' => '1',
                'condition_status' => 'good', 'stock_quantity' => (string) $newStock,
            ], $adminJar);
            $state = $t->pdo->query('SELECT status, stock_quantity FROM products WHERE id = ' . $productIds[$initialStatus])->fetch(PDO::FETCH_ASSOC);
            $expectedStatus = $initialStatus === 'sold' && $newStock > 0 ? 'active' : $initialStatus;
            $t->assertTrue($catalogMatrix['status'] === 200 && !empty(json_decode($catalogMatrix['body'], true)['success']), "Catalog edit accepts {$initialStatus} → {$newStock}");
            $t->assertTrue($state && $state['status'] === $expectedStatus && (int) $state['stock_quantity'] === $newStock, "Catalog edit transition {$initialStatus} → {$newStock} persists expected state {$expectedStatus}");
        }
    }

    $orderNumber = 'QAOPS-' . $suffix;
    $insertOrder = $t->pdo->prepare("INSERT INTO orders (order_number, buyer_id, subtotal_amount, total_amount, status, payment_method, payment_status, inventory_state, shipping_address, shipping_phone) VALUES (?, ?, 2000, 2000, 'pending', 'cod', 'pending', 'reserved', 'QA test address', '0900000000')");
    $insertOrder->execute([$orderNumber, $recipient['id']]);
    $orderId = (int) $t->pdo->lastInsertId();
    $t->pdo->prepare('INSERT INTO order_items (order_id, product_id, product_title, product_price, quantity, subtotal) VALUES (?, ?, ?, 2000, 1, 2000)')->execute([$orderId, $productIds['inactive'], 'QA order ' . $suffix]);
    foreach (['confirmed', 'shipping', 'delivered', 'mark_cod_paid'] as $nextStatus) {
        $orderResponse = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $orderId, 'status' => $nextStatus], $adminJar);
        $t->assertTrue($orderResponse['status'] === 200 && !empty(json_decode($orderResponse['body'], true)['success']), "Admin order transition {$nextStatus} succeeds");
    }
    $orderState = $t->pdo->query('SELECT status, payment_status, inventory_state FROM orders WHERE id = ' . $orderId)->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($orderState && $orderState['status'] === 'delivered' && $orderState['payment_status'] === 'paid' && $orderState['inventory_state'] === 'committed', 'Admin COD flow persists delivery and payment state');
    $orderLogs = $t->pdo->prepare('SELECT action, details FROM admin_action_logs WHERE admin_id = ? AND details LIKE ? ORDER BY id');
    $orderLogs->execute([$admin['id'], '%"order_id":' . $orderId . '%']);
    $orderAudit = $orderLogs->fetchAll(PDO::FETCH_ASSOC);
    $t->assertEquals(4, count($orderAudit), 'Admin fulfillment and COD payment write audit records');
    $t->assertEquals('order_cod_paid', (string) ($orderAudit[3]['action'] ?? ''), 'COD payment audit is distinguished from fulfillment status');

    foreach (['approve', 'reject'] as $action) {
        $title = 'QA admin moderation ' . $suffix . ' ' . $action;
        $insertProduct->execute([$recipient['id'], $title, strtolower($suffix . '-moderate-' . $action), 'pending', 3]);
        $productIds['moderate_' . $action] = (int) $t->pdo->lastInsertId();
        $moderation = $t->postWithCsrf('api/admin/products/moderate', [
            'action' => $action, 'id' => $productIds['moderate_' . $action],
        ], $adminJar);
        $actualStatus = (string) $t->pdo->query('SELECT status FROM products WHERE id = ' . $productIds['moderate_' . $action])->fetchColumn();
        $expectedStatus = $action === 'approve' ? 'active' : 'reject';
        $moderationJson = json_decode($moderation['body'], true);
        $t->assertTrue($moderation['status'] === 200 && !empty($moderationJson['success']), "Admin product {$action} action succeeds");
        $t->assertEquals($expectedStatus, $actualStatus, "Admin product {$action} persists {$expectedStatus} status");
        $statusLog = $t->pdo->prepare('SELECT COUNT(*) FROM admin_action_logs WHERE admin_id = ? AND action = ? AND product_id = ?');
        $statusLog->execute([$admin['id'], 'product_' . $action, $productIds['moderate_' . $action]]);
        $t->assertEquals(1, (int) $statusLog->fetchColumn(), "Admin product {$action} writes an audit record");
    }

    $hiddenZero = $t->postWithCsrf('api/admin/products/stock', [
        'product_id' => $productIds['inactive'], 'stock_quantity' => 0,
    ], $adminJar);
    $hiddenState = $t->pdo->query('SELECT status, stock_quantity FROM products WHERE id = ' . $productIds['inactive'])->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($hiddenZero['status'] === 200 && !empty(json_decode($hiddenZero['body'], true)['success']), 'Admin stock update to zero succeeds for hidden product');
    $t->assertTrue($hiddenState && $hiddenState['status'] === 'inactive' && (int) $hiddenState['stock_quantity'] === 0, 'Zero stock preserves manually hidden product state');
} finally {
    if ($couponId > 0) $t->pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$couponId]);
    if ($productIds) {
        $ids = array_values($productIds);
        $t->pdo->exec('DELETE FROM admin_action_logs WHERE product_id IN (' . implode(',', array_map('intval', $ids)) . ')');
        if ($orderId > 0) {
            $t->pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$orderId]);
            $t->pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$orderId]);
            $t->pdo->prepare('DELETE FROM admin_action_logs WHERE details LIKE ?')->execute(['%"order_id":' . $orderId . '%']);
        }
        $t->pdo->prepare('DELETE FROM products WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->execute();
    }
    $t->pdo->prepare('DELETE FROM admin_action_logs WHERE admin_id = ? AND details LIKE ?')->execute([$admin['id'], '%' . $suffix . '%']);
    $t->pdo->prepare('DELETE FROM users WHERE id IN (?, ?)')->execute([$admin['id'], $recipient['id']]);
}

exit($t->summary('AdminOperationsTest'));
