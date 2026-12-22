<?php

final class GuestOrderLookupService
{
    public function __construct(private PDO $pdo)
    {
    }

    public static function normalizeVietnamesePhone(string $phone): ?string
    {
        $phone = trim($phone);
        if ($phone === '' || preg_match('/[^0-9+()\s.-]/', $phone)) return null;
        $digits = preg_replace('/[\s().-]+/', '', $phone);
        if (substr_count($digits, '+') > 1 || (str_contains($digits, '+') && !str_starts_with($digits, '+'))) return null;
        $digits = ltrim($digits, '+');
        if ($digits === '') return null;
        if (str_starts_with($digits, '0084')) $digits = '0' . substr($digits, 4);
        elseif (str_starts_with($digits, '84')) $digits = '0' . substr($digits, 2);
        return preg_match('/^0[0-9]{9,10}$/', $digits) ? $digits : null;
    }

    public function lookup(string $orderNumber, string $phone): ?array
    {
        $normalized = self::normalizeVietnamesePhone($phone);
        if ($normalized === null) return null;
        $stmt = $this->pdo->prepare("SELECT id, order_number, status, payment_method, payment_status, total_amount, created_at, recipient_phone_normalized, recipient_phone, shipping_phone FROM orders WHERE order_number = ? LIMIT 1");
        $stmt->execute([trim($orderNumber)]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) return null;
        $stored = self::normalizeVietnamesePhone((string) ($order['recipient_phone_normalized'] ?: ($order['recipient_phone'] ?: $order['shipping_phone'])));
        if ($stored !== $normalized) return null;
        unset($order['recipient_phone_normalized'], $order['recipient_phone'], $order['shipping_phone']);
        return $order;
    }
}
