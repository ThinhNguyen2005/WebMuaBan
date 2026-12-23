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
$cancelCouponId = 0;
$rollbackOrderIds = [];
$rollbackCouponIds = [];
$rollbackTempFiles = [];
$uploadsDir = $t->rootDir() . '/public/uploads/products';
$beforeUploadFiles = is_dir($uploadsDir) ? (scandir($uploadsDir) ?: []) : [];
$triggerInstalled = false;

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
    $t->assertEquals(1, (int) $t->pdo->query("SELECT COUNT(*) FROM admin_action_logs WHERE admin_id = " . (int) $admin['id'] . " AND action = 'coupon_create' AND details LIKE '%\"coupon_id\":{$couponId}%'")->fetchColumn(), 'Coupon create is transactionally audited');

    $updateCoupon = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=update', [
        'id' => $couponId, 'code' => $couponCode, 'discount_type' => 'fixed', 'discount_value' => '1500',
        'max_discount_amount' => '1500', 'min_order_value' => '0', 'usage_limit' => '5', 'status' => '1',
    ], $adminJar);
    $t->assertTrue($updateCoupon['status'] === 200 && !empty(json_decode($updateCoupon['body'], true)['success']), 'Admin coupon update succeeds');
    $t->assertEquals(1, (int) $t->pdo->query("SELECT COUNT(*) FROM admin_action_logs WHERE admin_id = " . (int) $admin['id'] . " AND action = 'coupon_update' AND details LIKE '%\"coupon_id\":{$couponId}%'")->fetchColumn(), 'Coupon update is transactionally audited');

    $toggle = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=toggle_status', ['id' => $couponId], $adminJar);
    $t->assertTrue($toggle['status'] === 200 && !empty(json_decode($toggle['body'], true)['success']), 'Admin coupon status toggle succeeds');
    $t->assertEquals('0', (string) $t->pdo->query('SELECT status FROM coupons WHERE id = ' . $couponId)->fetchColumn(), 'Admin coupon toggle persists disabled status');
    $t->assertEquals(1, (int) $t->pdo->query("SELECT COUNT(*) FROM admin_action_logs WHERE admin_id = " . (int) $admin['id'] . " AND action = 'coupon_toggle_status' AND details LIKE '%\"coupon_id\":{$couponId}%'")->fetchColumn(), 'Coupon toggle is transactionally audited');

    foreach (['api/chat/send', 'api/chat/delete', 'app/Controllers/message/SendMessageController.php', 'app/Controllers/message/DeleteMessageController.php'] as $retiredChatPath) {
        $retiredChatPost = $t->httpRequest('POST', $retiredChatPath, [], $adminJar);
        $t->assertEquals(404, $retiredChatPost['status'], "Retired chat POST /{$retiredChatPath} returns 404");
    }

    $deleteCoupon = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=delete', ['id' => $couponId], $adminJar);
    $t->assertTrue($deleteCoupon['status'] === 200 && !empty(json_decode($deleteCoupon['body'], true)['success']), 'Admin coupon delete succeeds');
    $t->assertEquals('0', (string) $t->pdo->query('SELECT COUNT(*) FROM coupons WHERE id = ' . $couponId)->fetchColumn(), 'Admin coupon delete persists removal');
    $t->assertEquals(1, (int) $t->pdo->query("SELECT COUNT(*) FROM admin_action_logs WHERE admin_id = " . (int) $admin['id'] . " AND action = 'coupon_delete' AND details LIKE '%\"coupon_id\":{$couponId}%'")->fetchColumn(), 'Coupon delete is transactionally audited');

    $insertProduct = $t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity) VALUES (?, 1, ?, ?, 'QA admin stock test', 1000, 'good', ?, ?)");
    foreach ([['pending', 0], ['reject', 1], ['inactive', 2], ['active', 3], ['sold', 0]] as [$status, $stock]) {
        $title = 'QA admin stock ' . $suffix . ' ' . $status;
        $insertProduct->execute([$recipient['id'], $title, strtolower($suffix . '-' . $status), $status, $stock]);
        $productIds[$status] = (int) $t->pdo->lastInsertId();
    }
    require_once __DIR__ . '/../app/Controllers/admin/AdminCatalogController.php';
    $filteredCatalog = AdminCatalogController::getProductsPageData($t->pdo, ['product_id' => (string) $productIds['active']]);
    $t->assertEquals(1, count($filteredCatalog['all_products']), 'Admin product page filters to exact product_id');
    $t->assertEquals($productIds['active'], (int) $filteredCatalog['all_products'][0]['id'], 'Admin product_id filter returns the requested product');
    $pagedCatalog = AdminCatalogController::getProductsPageData($t->pdo, ['keyword' => $suffix, 'sort' => 'price', 'dir' => 'asc', 'p' => '1']);
    $t->assertEquals(30, $pagedCatalog['page_size'], 'Admin catalog exposes bounded server-side page size');
    $t->assertEquals('price', $pagedCatalog['sort'], 'Admin catalog accepts a whitelisted sort field');
    $t->assertEquals(1, $pagedCatalog['page'], 'Admin catalog clamps requested page to valid range');
    $pagedStock = AdminCatalogController::getStockPageData($t->pdo, ['keyword' => $suffix, 'sort' => 'stock', 'dir' => 'asc', 'p' => '1']);
    $t->assertEquals(30, $pagedStock['pageSize'], 'Admin stock exposes bounded server-side page size');
    $t->assertEquals('stock', $pagedStock['sort'], 'Admin stock accepts a whitelisted sort field');
    $stockView = $t->httpRequest('GET', 'public/admin/index.php?page=stock&keyword=' . rawurlencode($suffix), null, $adminJar);
    $stockMarkup = (string) $stockView['body'];
    $soldRowPattern = '~data-product-row="' . $productIds['sold'] . '"[^>]*>.*?<span class="catalog-status">Hết hàng</span>~s';
    $hiddenRowPattern = '~data-product-row="' . $productIds['inactive'] . '"[^>]*>.*?<span class="catalog-status">Ẩn</span>~s';
    $t->assertTrue((bool) preg_match($soldRowPattern, $stockMarkup), 'Zero-stock sold item is labeled out of stock in inventory');
    $t->assertTrue((bool) preg_match($hiddenRowPattern, $stockMarkup), 'Inactive product remains labeled hidden in inventory');
    $productsView = $t->httpRequest('GET', 'public/admin/index.php?page=products&product_id=' . $productIds['sold'], null, $adminJar);
    $productMarkup = (string) $productsView['body'];
    $t->assertTrue((bool) preg_match('~data-product-id="' . $productIds['sold'] . '" data-field="status"[^>]*>.*?<option value="sold" selected>Hết hàng</option>~s', $productMarkup), 'Products view shows zero-stock availability without changing raw sold status');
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
    require_once __DIR__ . '/../app/Models/admin/AdminRevenueModel.php';
    [$pendingOrders] = (new AdminRevenueModel($t->pdo))->findOrders(true, '', '', $orderNumber, 1, 30);
    $t->assertEquals('reserved', (string) ($pendingOrders[0]['inventory_state'] ?? ''), 'Admin order read model projects inventory state for action eligibility');
    $pendingOrderHtml = $t->httpRequest('GET', 'public/admin/index.php?page=orders&q=' . rawurlencode($orderNumber), null, $adminJar);
    $pendingMarkup = (string) $pendingOrderHtml['body'];
    $t->assertTrue(str_contains($pendingMarkup, 'data-order-id="' . $orderId . '" data-next-status="confirmed"'), 'Pending COD order renders confirm action');
    $t->assertTrue(str_contains($pendingMarkup, 'data-order-id="' . $orderId . '" data-next-status="cancelled"'), 'Pending COD order also renders cancellation action');
    foreach (['confirmed', 'shipping', 'delivered', 'mark_cod_paid'] as $nextStatus) {
        $orderResponse = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $orderId, 'status' => $nextStatus], $adminJar);
        $t->assertTrue($orderResponse['status'] === 200 && !empty(json_decode($orderResponse['body'], true)['success']), "Admin order transition {$nextStatus} succeeds");
        if ($nextStatus === 'confirmed') {
            $confirmedOrderHtml = $t->httpRequest('GET', 'public/admin/index.php?page=orders&q=' . rawurlencode($orderNumber), null, $adminJar);
            $confirmedMarkup = (string) $confirmedOrderHtml['body'];
            $t->assertTrue(str_contains($confirmedMarkup, 'data-order-id="' . $orderId . '" data-next-status="shipping"'), 'Confirmed COD order renders shipping action');
            $t->assertTrue(str_contains($confirmedMarkup, 'data-order-id="' . $orderId . '" data-next-status="cancelled"'), 'Confirmed COD order also renders cancellation action');
        }
        if ($nextStatus === 'shipping') {
            $shippingCancel = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $orderId, 'status' => 'cancelled', 'reason' => 'QA'], $adminJar);
            $t->assertEquals(409, $shippingCancel['status'], 'Shipping order cancellation is rejected');
        }
    }
    $orderState = $t->pdo->query('SELECT status, payment_status, inventory_state FROM orders WHERE id = ' . $orderId)->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($orderState && $orderState['status'] === 'delivered' && $orderState['payment_status'] === 'paid' && $orderState['inventory_state'] === 'committed', 'Admin COD flow persists delivery and payment state');
    $orderLogs = $t->pdo->prepare('SELECT action, details FROM admin_action_logs WHERE admin_id = ? AND details LIKE ? ORDER BY id');
    $orderLogs->execute([$admin['id'], '%"order_id":' . $orderId . '%']);
    $orderAudit = $orderLogs->fetchAll(PDO::FETCH_ASSOC);
    $t->assertEquals(4, count($orderAudit), 'Admin fulfillment and COD payment write audit records');
    $t->assertEquals('order_cod_paid', (string) ($orderAudit[3]['action'] ?? ''), 'COD payment audit is distinguished from fulfillment status');
    $paidCancel = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $orderId, 'status' => 'cancelled', 'reason' => 'QA'], $adminJar);
    $t->assertEquals(409, $paidCancel['status'], 'Paid order cancellation is rejected');

    $cancelOrderNumber = 'QAOPS-CANCEL-' . $suffix;
    $insertOrder->execute([$cancelOrderNumber, $recipient['id']]);
    $cancelOrderId = (int) $t->pdo->lastInsertId();
    $t->pdo->prepare('INSERT INTO order_items (order_id, product_id, product_title, product_price, quantity, subtotal) VALUES (?, ?, ?, 2000, 1, 2000)')->execute([$cancelOrderId, $productIds['inactive'], 'QA cancel ' . $suffix]);
    $t->pdo->prepare("INSERT INTO coupons (code, discount_type, discount_value, max_discount_amount, min_order_value, usage_limit, used_count, status) VALUES (?, 'fixed', 100, 0, 0, 5, 1, 1)")->execute(['QACANCEL' . $suffix]);
    $cancelCouponId = (int) $t->pdo->lastInsertId();
    $t->pdo->prepare('UPDATE orders SET coupon_id = ?, coupon_consumed = 1 WHERE id = ?')->execute([$cancelCouponId, $cancelOrderId]);
    $stockBeforeCancel = (int) $t->pdo->query('SELECT stock_quantity FROM products WHERE id = ' . $productIds['inactive'])->fetchColumn();
    $cancelResponse = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $cancelOrderId, 'status' => 'cancelled', 'reason' => 'QA duplicate inventory check'], $adminJar);
    $t->assertTrue($cancelResponse['status'] === 200 && !empty(json_decode($cancelResponse['body'], true)['success']), 'Admin cancels eligible unpaid COD order with reason');
    $cancelledOrderHtml = $t->httpRequest('GET', 'public/admin/index.php?page=orders&q=' . rawurlencode($cancelOrderNumber), null, $adminJar);
    $t->assertTrue(!str_contains((string) $cancelledOrderHtml['body'], 'data-order-id="' . $cancelOrderId . '" data-next-status="cancelled"'), 'Cancelled order no longer renders cancellation action');
    $t->assertEquals($stockBeforeCancel + 1, (int) $t->pdo->query('SELECT stock_quantity FROM products WHERE id = ' . $productIds['inactive'])->fetchColumn(), 'Admin cancellation restores reserved stock once');
    $t->assertEquals('inactive', (string) $t->pdo->query('SELECT status FROM products WHERE id = ' . $productIds['inactive'])->fetchColumn(), 'Admin cancellation keeps hidden products hidden');
    $t->assertEquals(0, (int) $t->pdo->query('SELECT used_count FROM coupons WHERE id = ' . $cancelCouponId)->fetchColumn(), 'Admin cancellation releases consumed coupon usage exactly once');
    $t->assertEquals(1, (int) $t->pdo->query("SELECT COUNT(*) FROM admin_action_logs WHERE admin_id = " . (int) $admin['id'] . " AND action = 'order_cancel' AND details LIKE '%\"order_id\":{$cancelOrderId}%'")->fetchColumn(), 'Admin cancellation writes audit in its transaction');
    $cancelReplay = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $cancelOrderId, 'status' => 'cancelled', 'reason' => 'duplicate'], $adminJar);
    $t->assertEquals(409, $cancelReplay['status'], 'Admin cancellation replay is rejected');
    $t->assertEquals($stockBeforeCancel + 1, (int) $t->pdo->query('SELECT stock_quantity FROM products WHERE id = ' . $productIds['inactive'])->fetchColumn(), 'Admin cancellation replay does not restore stock twice');
    $t->assertEquals(0, (int) $t->pdo->query('SELECT used_count FROM coupons WHERE id = ' . $cancelCouponId)->fetchColumn(), 'Admin cancellation replay does not release coupon usage twice');
    $t->pdo->prepare('DELETE FROM admin_action_logs WHERE admin_id = ? AND details LIKE ?')->execute([$admin['id'], '%"order_id":' . $cancelOrderId . '%']);
    $t->pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$cancelOrderId]);
    $t->pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$cancelOrderId]);
    $t->pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$cancelCouponId]);
    $cancelCouponId = 0;

    require_once __DIR__ . '/../app/Controllers/auth_helper.php';
    $stockBeforeAuditFailure = (int) $t->pdo->query('SELECT stock_quantity FROM products WHERE id = ' . $productIds['inactive'])->fetchColumn();
    $t->pdo->beginTransaction();
    $t->pdo->prepare('UPDATE products SET stock_quantity = 999 WHERE id = ?')->execute([$productIds['inactive']]);
    $strictAuditFailed = false;
    try {
        log_admin_action($t->pdo, 0, 'qa_forced_audit_failure', $productIds['inactive'], [], true);
    } catch (InvalidArgumentException $e) {
        $strictAuditFailed = true;
    }
    if ($t->pdo->inTransaction()) $t->pdo->rollBack();
    $t->assertTrue($strictAuditFailed, 'Strict admin audit failure is surfaced to the mutation transaction');
    $t->assertEquals($stockBeforeAuditFailure, (int) $t->pdo->query('SELECT stock_quantity FROM products WHERE id = ' . $productIds['inactive'])->fetchColumn(), 'Strict audit failure rolls back preceding product mutation');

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

    // Per-route audit-failure rollback tests using a temporary MySQL trigger.
    $rbProductSeed = $t->pdo->prepare("INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, featured, stock_quantity) VALUES (?, 1, ?, ?, 'QA rollback desc', 5000, 'good', ?, ?, ?)");
    $rbFixtures = [
        'stock_sold' => ['sold', 0, 0],
        'catalog' => ['active', 0, 6],
        'mod_approve' => ['pending', 0, 2],
        'mod_reject' => ['pending', 0, 2],
        'mod_feature' => ['active', 0, 2],
        'mod_delete' => ['active', 0, 2],
        'mod_field' => ['active', 0, 2],
        'bulk_1' => ['active', 0, 2],
        'bulk_2' => ['active', 1, 2],
        'order_item' => ['inactive', 0, 7],
    ];
    foreach ($rbFixtures as $key => [$st, $feat, $qty]) {
        $rbProductSeed->execute([$recipient['id'], "QA rb {$suffix} {$key}", strtolower("rb-{$suffix}-{$key}"), $st, $feat, $qty]);
        $productIds['rb_' . $key] = (int) $t->pdo->lastInsertId();
    }
    $t->pdo->prepare("INSERT INTO product_images (product_id, image_path, is_primary, created_at) VALUES (?, 'uploads/products/qa-existing-primary.jpg', 1, NOW())")->execute([$productIds['rb_catalog']]);

    $rbCouponSeed = $t->pdo->prepare("INSERT INTO coupons (code, discount_type, discount_value, max_discount_amount, min_order_value, usage_limit, used_count, status) VALUES (?, 'fixed', 1000, 0, 0, 5, 1, 1)");
    $rbCouponCodeExisting = 'QARB' . $suffix;
    $rbCouponSeed->execute([$rbCouponCodeExisting]);
    $rbCouponId = (int) $t->pdo->lastInsertId();
    $rollbackCouponIds[] = $rbCouponId;
    $rbCouponCodeNew = 'QARBNEW' . $suffix;

    $rbOrderSeed = $t->pdo->prepare("INSERT INTO orders (order_number, buyer_id, subtotal_amount, total_amount, status, payment_method, payment_status, inventory_state, shipping_address, shipping_phone, notes, coupon_id, coupon_consumed) VALUES (?, ?, 5000, 5000, ?, 'cod', 'pending', 'reserved', 'QA rb addr', '0900000002', 'Initial QA note', ?, ?)");
    $rbOrders = [];
    foreach (['pending', 'confirmed', 'shipping', 'delivered', 'cancel_pending', 'cancel_confirmed'] as $ordKey) {
        $dbStatus = str_starts_with($ordKey, 'cancel_') ? substr($ordKey, 7) : $ordKey;
        $cid = str_starts_with($ordKey, 'cancel_') ? $rbCouponId : null;
        $consumed = str_starts_with($ordKey, 'cancel_') ? 1 : 0;
        $rbOrderSeed->execute(["QARB-{$suffix}-{$ordKey}", $recipient['id'], $dbStatus, $cid, $consumed]);
        $oid = (int) $t->pdo->lastInsertId();
        $rbOrders[$ordKey] = $oid;
        $rollbackOrderIds[] = $oid;
        $t->pdo->prepare('INSERT INTO order_items (order_id, product_id, product_title, product_price, quantity, subtotal) VALUES (?, ?, ?, 5000, 1, 5000)')->execute([$oid, $productIds['rb_order_item'], "QA rb item {$suffix}"]);
    }

    $makeTinyJpg = static function (string $name) use (&$rollbackTempFiles): string {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $name . '.jpg';
        $img = imagecreatetruecolor(8, 8);
        $fill = imagecolorallocate($img, 36, 88, 62);
        imagefilledrectangle($img, 0, 0, 7, 7, $fill);
        imagejpeg($img, $path, 85);
        imagedestroy($img);
        $rollbackTempFiles[] = $path;
        return $path;
    };
    $validJpgCatalog = $makeTinyJpg('qa-rb-catalog-' . strtolower($suffix));
    $validJpgSell = $makeTinyJpg('qa-rb-sell-' . strtolower($suffix));
    $snapshotUploads = static function () use ($uploadsDir): array {
        $files = is_dir($uploadsDir) ? (scandir($uploadsDir) ?: []) : [];
        sort($files);
        return $files;
    };
    $uploadsBeforeTrigger = $snapshotUploads();
    $productImagesCountBefore = (int) $t->pdo->query('SELECT COUNT(*) FROM product_images')->fetchColumn();

    $t->pdo->exec('DROP TRIGGER IF EXISTS qa_fail_admin_audit');
    $t->pdo->exec("CREATE TRIGGER qa_fail_admin_audit BEFORE INSERT ON admin_action_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'QA forced audit failure'");
    $triggerInstalled = true;

    // 1. api/admin/products/stock rollback (including sold -> positive stays sold)
    $rbStock = $t->postWithCsrf('api/admin/products/stock', [
        'product_id' => $productIds['rb_stock_sold'], 'stock_quantity' => 5,
    ], $adminJar);
    $rbStockJson = json_decode($rbStock['body'], true);
    $rbStockState = $t->pdo->query('SELECT status, stock_quantity FROM products WHERE id = ' . $productIds['rb_stock_sold'])->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($rbStock['status'] >= 400 && ($rbStockJson['success'] ?? null) === false, 'Audit failure fails stock update API');
    $t->assertTrue($rbStockState && $rbStockState['status'] === 'sold' && (int) $rbStockState['stock_quantity'] === 0, 'Audit failure rolls back sold->positive stock update');

    // 2. api/admin/products/update rollback + primary image preserved + temp JPG cleaned up
    $rbCatalog = $t->postWithCsrf('api/admin/products/update', [
        'product_id' => $productIds['rb_catalog'],
        'title' => 'QA rb must not save ' . $suffix,
        'description' => 'Should roll back',
        'price' => '9999',
        'category_id' => '1',
        'condition_status' => 'new',
        'stock_quantity' => '99',
        'image' => new CURLFile($validJpgCatalog, 'image/jpeg', 'rb-catalog.jpg'),
    ], $adminJar);
    $rbCatalogJson = json_decode($rbCatalog['body'], true);
    $rbCatalogState = $t->pdo->query('SELECT title, description, price, condition_status, stock_quantity, status FROM products WHERE id = ' . $productIds['rb_catalog'])->fetch(PDO::FETCH_ASSOC);
    $rbCatalogImgs = $t->pdo->query('SELECT image_path, is_primary FROM product_images WHERE product_id = ' . $productIds['rb_catalog'])->fetchAll(PDO::FETCH_ASSOC);
    $t->assertTrue($rbCatalog['status'] >= 400 && ($rbCatalogJson['success'] ?? null) === false, 'Audit failure fails catalog update API');
    $t->assertTrue($rbCatalogState && $rbCatalogState['title'] === "QA rb {$suffix} catalog" && $rbCatalogState['description'] === 'QA rollback desc' && (float) $rbCatalogState['price'] === 5000.0 && $rbCatalogState['condition_status'] === 'good' && (int) $rbCatalogState['stock_quantity'] === 6 && $rbCatalogState['status'] === 'active', 'Audit failure rolls back all catalog update fields');
    $t->assertTrue(count($rbCatalogImgs) === 1 && $rbCatalogImgs[0]['image_path'] === 'uploads/products/qa-existing-primary.jpg' && (int) $rbCatalogImgs[0]['is_primary'] === 1, 'Audit failure preserves original primary product image row');
    $t->assertEquals([], array_values(array_diff($snapshotUploads(), $uploadsBeforeTrigger)), 'Audit failure removes newly uploaded JPG on catalog update rollback');

    // 3. api/admin/products/moderate rollback (approve, reject, toggle_featured, delete, update_field, bulk)
    foreach ([['approve', 'rb_mod_approve'], ['reject', 'rb_mod_reject']] as [$mAct, $mKey]) {
        $resp = $t->postWithCsrf('api/admin/products/moderate', ['action' => $mAct, 'id' => $productIds[$mKey]], $adminJar);
        $json = json_decode($resp['body'], true);
        $st = (string) $t->pdo->query('SELECT status FROM products WHERE id = ' . $productIds[$mKey])->fetchColumn();
        $t->assertTrue($resp['status'] >= 400 && ($json['success'] ?? null) === false, "Audit failure fails moderate {$mAct}");
        $t->assertEquals('pending', $st, "Audit failure rolls back moderate {$mAct}");
    }
    $rbFeat = $t->postWithCsrf('api/admin/products/moderate', ['action' => 'toggle_featured', 'id' => $productIds['rb_mod_feature']], $adminJar);
    $t->assertTrue($rbFeat['status'] >= 400 && (json_decode($rbFeat['body'], true)['success'] ?? null) === false, 'Audit failure fails toggle_featured');
    $t->assertEquals(0, (int) $t->pdo->query('SELECT featured FROM products WHERE id = ' . $productIds['rb_mod_feature'])->fetchColumn(), 'Audit failure rolls back toggle_featured');

    $rbDel = $t->postWithCsrf('api/admin/products/moderate', ['action' => 'delete', 'id' => $productIds['rb_mod_delete']], $adminJar);
    $t->assertTrue($rbDel['status'] >= 400 && (json_decode($rbDel['body'], true)['success'] ?? null) === false, 'Audit failure fails moderate delete');
    $t->assertEquals('active', (string) $t->pdo->query('SELECT status FROM products WHERE id = ' . $productIds['rb_mod_delete'])->fetchColumn(), 'Audit failure rolls back moderate delete');

    $rbUpdStatus = $t->postWithCsrf('api/admin/products/moderate', ['action' => 'update_field', 'id' => $productIds['rb_mod_field'], 'field' => 'status', 'value' => 'inactive'], $adminJar);
    $rbUpdCond = $t->postWithCsrf('api/admin/products/moderate', ['action' => 'update_field', 'id' => $productIds['rb_mod_field'], 'field' => 'condition_status', 'value' => 'poor'], $adminJar);
    $rbFieldState = $t->pdo->query('SELECT status, condition_status FROM products WHERE id = ' . $productIds['rb_mod_field'])->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($rbUpdStatus['status'] >= 400 && (json_decode($rbUpdStatus['body'], true)['success'] ?? null) === false, 'Audit failure fails update_field status');
    $t->assertTrue($rbUpdCond['status'] >= 400 && (json_decode($rbUpdCond['body'], true)['success'] ?? null) === false, 'Audit failure fails update_field condition_status');
    $t->assertTrue($rbFieldState && $rbFieldState['status'] === 'active' && $rbFieldState['condition_status'] === 'good', 'Audit failure rolls back update_field status and condition_status');

    $bulkIds = [$productIds['rb_bulk_1'], $productIds['rb_bulk_2']];
    foreach (['hide', 'feature', 'unfeature', 'delete'] as $bulkAct) {
        $rbBulk = $t->postWithCsrf('api/admin/products/moderate?action=bulk', [
            'action' => 'bulk', 'bulk_action' => $bulkAct, 'ids' => $bulkIds,
        ], $adminJar);
        $rbBulkJson = json_decode($rbBulk['body'], true);
        $b1 = $t->pdo->query('SELECT status, featured FROM products WHERE id = ' . $productIds['rb_bulk_1'])->fetch(PDO::FETCH_ASSOC);
        $b2 = $t->pdo->query('SELECT status, featured FROM products WHERE id = ' . $productIds['rb_bulk_2'])->fetch(PDO::FETCH_ASSOC);
        $t->assertTrue(($rbBulkJson['success_count'] ?? -1) === 0 && ($rbBulkJson['fail_count'] ?? -1) === count($bulkIds), "Audit failure rolls back all bulk {$bulkAct} items via savepoint");
        $t->assertTrue($b1 && $b1['status'] === 'active' && (int) $b1['featured'] === 0 && $b2 && $b2['status'] === 'active' && (int) $b2['featured'] === 1, "Bulk {$bulkAct} audit failure leaves product rows unchanged");
    }

    // 4. api/admin/orders/status rollback (confirmed, shipping, delivered, mark_cod_paid, cancelled)
    foreach ([['pending', 'confirmed'], ['confirmed', 'shipping'], ['shipping', 'delivered']] as [$orig, $next]) {
        $resp = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $rbOrders[$orig], 'status' => $next], $adminJar);
        $st = (string) $t->pdo->query('SELECT status FROM orders WHERE id = ' . $rbOrders[$orig])->fetchColumn();
        $t->assertTrue($resp['status'] >= 400 && (json_decode($resp['body'], true)['success'] ?? null) === false, "Audit failure fails order transition {$next}");
        $t->assertEquals($orig, $st, "Audit failure rolls back order transition {$orig} -> {$next}");
    }
    $rbPaid = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $rbOrders['delivered'], 'status' => 'mark_cod_paid'], $adminJar);
    $rbPaidState = $t->pdo->query('SELECT payment_status, inventory_state FROM orders WHERE id = ' . $rbOrders['delivered'])->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($rbPaid['status'] >= 400 && (json_decode($rbPaid['body'], true)['success'] ?? null) === false, 'Audit failure fails mark_cod_paid');
    $t->assertTrue($rbPaidState && $rbPaidState['payment_status'] === 'pending' && $rbPaidState['inventory_state'] === 'reserved', 'Audit failure rolls back mark_cod_paid');

    foreach (['cancel_pending', 'cancel_confirmed'] as $cKey) {
        $origStatus = substr($cKey, 7);
        $rbCancel = $t->postWithCsrf('api/admin/orders/status', ['order_id' => $rbOrders[$cKey], 'status' => 'cancelled', 'reason' => 'QA rb cancel reason'], $adminJar);
        $ordRow = $t->pdo->query('SELECT status, payment_status, inventory_state, notes, coupon_consumed FROM orders WHERE id = ' . $rbOrders[$cKey])->fetch(PDO::FETCH_ASSOC);
        $itemStockAfter = (int) $t->pdo->query('SELECT stock_quantity FROM products WHERE id = ' . $productIds['rb_order_item'])->fetchColumn();
        $couponUsedAfter = (int) $t->pdo->query('SELECT used_count FROM coupons WHERE id = ' . $rbCouponId)->fetchColumn();
        $t->assertTrue($rbCancel['status'] >= 400 && (json_decode($rbCancel['body'], true)['success'] ?? null) === false, "Audit failure fails cancel for {$origStatus} order");
        $t->assertTrue($ordRow && $ordRow['status'] === $origStatus && $ordRow['payment_status'] === 'pending' && $ordRow['inventory_state'] === 'reserved' && $ordRow['notes'] === 'Initial QA note' && (int) $ordRow['coupon_consumed'] === 1, "Audit failure rolls back order row for {$origStatus} cancellation");
        $t->assertEquals(7, $itemStockAfter, "Audit failure does not restore product stock on {$origStatus} cancellation");
        $t->assertEquals(1, $couponUsedAfter, "Audit failure does not release coupon used_count on {$origStatus} cancellation");
    }

    // 5. CouponController rollback (create, update, delete, toggle_status)
    $rbCpnCreate = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=create', [
        'code' => $rbCouponCodeNew, 'discount_type' => 'fixed', 'discount_value' => '2500',
        'max_discount_amount' => '0', 'min_order_value' => '1000', 'usage_limit' => '10', 'status' => '1',
    ], $adminJar);
    $t->assertTrue($rbCpnCreate['status'] >= 400 && (json_decode($rbCpnCreate['body'], true)['success'] ?? null) === false, 'Audit failure fails coupon create');
    $t->assertEquals(0, (int) $t->pdo->query('SELECT COUNT(*) FROM coupons WHERE code = ' . $t->pdo->quote($rbCouponCodeNew))->fetchColumn(), 'Audit failure rolls back coupon create');

    $rbCpnBefore = $t->pdo->query('SELECT code, discount_type, discount_value, max_discount_amount, min_order_value, usage_limit, status FROM coupons WHERE id = ' . $rbCouponId)->fetch(PDO::FETCH_ASSOC);
    $rbCpnUpdate = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=update', [
        'id' => $rbCouponId, 'code' => $rbCouponCodeExisting . 'X', 'discount_type' => 'percent', 'discount_value' => '25',
        'max_discount_amount' => '50000', 'min_order_value' => '100000', 'usage_limit' => '99',
    ], $adminJar);
    $rbCpnAfterUpdate = $t->pdo->query('SELECT code, discount_type, discount_value, max_discount_amount, min_order_value, usage_limit, status FROM coupons WHERE id = ' . $rbCouponId)->fetch(PDO::FETCH_ASSOC);
    $t->assertTrue($rbCpnUpdate['status'] >= 400 && (json_decode($rbCpnUpdate['body'], true)['success'] ?? null) === false, 'Audit failure fails coupon update');
    $t->assertEquals($rbCpnBefore, $rbCpnAfterUpdate, 'Audit failure rolls back all coupon update fields');

    $rbCpnDel = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=delete', ['id' => $rbCouponId], $adminJar);
    $t->assertTrue($rbCpnDel['status'] >= 400 && (json_decode($rbCpnDel['body'], true)['success'] ?? null) === false, 'Audit failure fails coupon delete');
    $t->assertEquals(1, (int) $t->pdo->query('SELECT COUNT(*) FROM coupons WHERE id = ' . $rbCouponId)->fetchColumn(), 'Audit failure rolls back coupon delete');

    $rbCpnToggle = $t->postWithCsrf('app/Controllers/admin/CouponController.php?action=toggle_status', ['id' => $rbCouponId], $adminJar);
    $t->assertTrue($rbCpnToggle['status'] >= 400 && (json_decode($rbCpnToggle['body'], true)['success'] ?? null) === false, 'Audit failure fails coupon toggle_status');
    $t->assertEquals(1, (int) $t->pdo->query('SELECT status FROM coupons WHERE id = ' . $rbCouponId)->fetchColumn(), 'Audit failure rolls back coupon toggle_status');

    // 6. api/sell/create rollback + temp JPG cleaned up
    $rbSellTitle = 'QA rb sell must not exist ' . $suffix;
    $rbSell = $t->postWithCsrf('api/sell/create', [
        'title' => $rbSellTitle,
        'category_id' => '1',
        'description' => 'Sell rollback test',
        'price' => '15000',
        'condition_status' => 'new',
        'stock_quantity' => '3',
        'main_image' => new CURLFile($validJpgSell, 'image/jpeg', 'rb-sell.jpg'),
    ], $adminJar);
    $rbSellJson = json_decode($rbSell['body'], true);
    $t->assertTrue($rbSell['status'] >= 400 && ($rbSellJson['success'] ?? null) === false, 'Audit failure fails sell/create API');
    $t->assertEquals(0, (int) $t->pdo->query('SELECT COUNT(*) FROM products WHERE title = ' . $t->pdo->quote($rbSellTitle))->fetchColumn(), 'Audit failure rolls back sell/create product row');
    $t->assertEquals($productImagesCountBefore, (int) $t->pdo->query('SELECT COUNT(*) FROM product_images')->fetchColumn(), 'Audit failure rolls back sell/create product_images row');
    $t->assertEquals([], array_values(array_diff($snapshotUploads(), $uploadsBeforeTrigger)), 'Audit failure removes newly uploaded JPG on sell/create rollback');
} finally {
    $t->pdo->exec('DROP TRIGGER IF EXISTS qa_fail_admin_audit');
    foreach ($rollbackTempFiles as $tmpFile) {
        if (is_file($tmpFile)) @unlink($tmpFile);
    }
    if (is_dir($uploadsDir)) {
        $afterUploadFiles = scandir($uploadsDir) ?: [];
        foreach (array_diff($afterUploadFiles, $beforeUploadFiles) as $extraUpload) {
            $extraPath = $uploadsDir . DIRECTORY_SEPARATOR . $extraUpload;
            if (is_file($extraPath)) @unlink($extraPath);
        }
    }
    foreach ($rollbackOrderIds as $rbOrderId) {
        $t->pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([(int) $rbOrderId]);
        $t->pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([(int) $rbOrderId]);
        $t->pdo->prepare('DELETE FROM admin_action_logs WHERE details LIKE ?')->execute(['%"order_id":' . (int) $rbOrderId . '%']);
    }
    foreach ($rollbackCouponIds as $rbCid) {
        $t->pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([(int) $rbCid]);
    }
    $t->pdo->prepare('DELETE FROM coupons WHERE code = ?')->execute(['QARBNEW' . $suffix]);
    if ($cancelCouponId > 0) $t->pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$cancelCouponId]);
    if ($couponId > 0) $t->pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$couponId]);
    if ($productIds) {
        $ids = array_values($productIds);
        $idList = implode(',', array_map('intval', $ids));
        $t->pdo->exec('DELETE FROM admin_action_logs WHERE product_id IN (' . $idList . ')');
        $t->pdo->exec('DELETE FROM product_images WHERE product_id IN (' . $idList . ')');
        if ($orderId > 0) {
            $t->pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$orderId]);
            $t->pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$orderId]);
            $t->pdo->prepare('DELETE FROM admin_action_logs WHERE details LIKE ?')->execute(['%"order_id":' . $orderId . '%']);
        }
        $t->pdo->prepare('DELETE FROM products WHERE id IN (' . $idList . ')')->execute();
    }
    $t->pdo->prepare('DELETE FROM notifications WHERE user_id = ?')->execute([$recipient['id']]);
    $t->pdo->prepare('DELETE FROM admin_action_logs WHERE admin_id = ? AND details LIKE ?')->execute([$admin['id'], '%' . $suffix . '%']);
    $t->pdo->prepare('DELETE FROM users WHERE id IN (?, ?)')->execute([$admin['id'], $recipient['id']]);
}

exit($t->summary('AdminOperationsTest'));
