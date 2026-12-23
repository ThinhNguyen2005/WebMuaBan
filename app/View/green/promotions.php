<?php
require_once APP_PATH . '/Components/header/GreenHeader.php';

$e = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$url = static fn(string $path) => BASE_URL . ltrim($path, '/');
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WebMuaBan — Ưu đãi đang có</title>
    <meta name="description" content="Tổng hợp mã giảm giá và ưu đãi đang có hiệu lực tại WebMuaBan.">
    <?php
    $promoBasePrefix = rtrim((string) BASE_URL, '/');
    $promoCanonical = getCanonicalOrigin() . ($promoBasePrefix === '' ? '' : $promoBasePrefix) . '/promotions';
    ?>
    <link rel="canonical" href="<?= $e($promoCanonical) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= $e(assetUrl('assets/images/favicon.svg')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
    <link rel="stylesheet" href="<?= $e(assetUrl('assets/css/green-content.css')) ?>">
</head>
<body class="green-home">
    <a class="gh-skip-link" href="#main-content">Bỏ qua điều hướng</a>
    <?php renderGreenHeader($categories, $cart_count, $unread_notifications); ?>

    <main id="main-content" class="gc-wrap">
        <header class="gc-intro">
            <p class="gc-eyebrow">ƯU ĐÃI ĐANG CÓ</p>
            <h1>Mua vừa đủ, nhận niềm vui.</h1>
            <p>Mã giảm giá được hiển thị theo điều kiện thực tế tại thời điểm này. Bạn có thể sao chép mã và nhập tại bước thanh toán.</p>
        </header>

        <section class="gc-promo-list" aria-label="Mã giảm giá khả dụng">
            <?php foreach ($promotions as $promo): ?>
                <article class="gc-promo" id="promo-<?= $e(rawurlencode((string) $promo['code'])) ?>">
                    <div>
                        <p class="gc-eyebrow">MÃ ƯU ĐÃI</p>
                        <h2><?= $e($promo['code']) ?></h2>
                        <p>
                            Giảm
                            <?= $promo['discount_type'] === 'percent'
                                ? $e(rtrim(rtrim(number_format((float) $promo['discount_value'], 2), '0'), '.') . '%')
                                : number_format((float) $promo['discount_value']) . 'đ' ?>
                            cho đơn từ <?= number_format((float) $promo['min_order_value']) ?>đ
                            <?= (float) $promo['max_discount_amount'] > 0
                                ? ' · tối đa ' . number_format((float) $promo['max_discount_amount']) . 'đ'
                                : '' ?>.
                        </p>
                        <small>
                            <?= $promo['end_date']
                                ? 'Có hiệu lực đến ' . $e(date('d/m/Y', strtotime($promo['end_date'])))
                                : 'Không có ngày hết hạn' ?>
                            <?= (int) $promo['usage_limit'] > 0
                                ? ' · Còn ' . max(0, (int) $promo['usage_limit'] - (int) $promo['used_count']) . ' lượt'
                                : '' ?>
                        </small>
                    </div>
                    <button type="button" class="gc-copy" data-code="<?= $e($promo['code']) ?>" aria-live="polite">Sao chép mã</button>
                </article>
            <?php endforeach; ?>

            <?php if (!$promotions): ?>
                <div class="gc-empty">
                    <h2>Chưa có ưu đãi khả dụng</h2>
                    <p>Các mã sẽ xuất hiện tại đây khi còn thời hạn và lượt sử dụng.</p>
                </div>
            <?php endif; ?>
        </section>

        <nav class="gc-next" aria-label="Tiếp tục mua sắm">
            <a href="<?= $e($url('products')) ?>">Xem sản phẩm <span>→</span></a>
            <a href="<?= $e($url('cart')) ?>">Giỏ hàng <span>→</span></a>
        </nav>
    </main>

    <?php require APP_PATH . '/View/components/footer.php'; ?>
    <script>
        document.querySelectorAll('.gc-copy').forEach((button) => {
            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(button.dataset.code);
                    button.textContent = 'Đã sao chép';
                    setTimeout(() => button.textContent = 'Sao chép mã', 1500);
                } catch (error) {
                    window.prompt('Sao chép mã ưu đãi', button.dataset.code);
                }
            });
        });
    </script>
</body>
</html>
