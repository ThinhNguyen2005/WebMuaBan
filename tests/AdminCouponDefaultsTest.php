<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/Models/admin/CouponModel.php';

$t = new TestHarness();
$code = 'QANOCAP' . strtoupper(bin2hex(random_bytes(3)));

try {
    createCoupon($t->pdo, [
        'code' => $code,
        'discount_type' => 'percent',
        'discount_value' => 10,
        'min_order_value' => 0,
        'start_date' => null,
        'end_date' => null,
        'usage_limit' => 0,
        'status' => 1,
    ]);
    $stmt = $t->pdo->prepare('SELECT max_discount_amount, usage_limit FROM coupons WHERE code = ?');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $t->assertEquals('0.00', (string) ($coupon['max_discount_amount'] ?? ''), 'Optional coupon cap defaults to schema-safe zero');
    $t->assertEquals('0', (string) ($coupon['usage_limit'] ?? ''), 'Zero coupon usage limit remains unlimited');
} finally {
    $stmt = $t->pdo->prepare('DELETE FROM coupons WHERE code = ?');
    $stmt->execute([$code]);
}

exit($t->summary('AdminCouponDefaultsTest'));
