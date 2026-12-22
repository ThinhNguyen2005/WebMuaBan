<?php
require_once APP_PATH . '/Components/header/GreenHeader.php';

$e = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$url = static fn(string $path) => BASE_URL . ltrim($path, '/');
$asset = static fn($path) => assetUrl((string) $path);
$articleImage = static function (array $item) use ($asset): string {
    $slug = (string) ($item['slug'] ?? '');
    $path = (string) ($item['image_path'] ?? '');
    if (str_contains($slug, 'tao-goc-xanh')) return assetUrl('assets/images/green-home/story.webp');
    if (str_contains($slug, 'vat-dung-bep') && str_contains(strtolower(basename($path)), 'story.webp')) return assetUrl('assets/images/green-home/products/cutting-board.jpg');
    return $asset($path);
};
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WebMuaBan — <?= $article ? $e($article['title']) : 'Bài viết sống xanh' ?></title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e(assetUrl('assets/css/green-content.css')) ?>">
</head>
<body class="green-home">
    <?php renderGreenHeader($categories, $cart_count, $unread_notifications); ?>

    <main class="gc-wrap">
        <?php if ($missingArticle): ?>
            <section class="gc-empty gc-not-found">
                <p class="gc-eyebrow">KHÔNG TÌM THẤY BÀI VIẾT</p>
                <h1>Bài viết này không còn ở đây.</h1>
                <p>Đường dẫn có thể đã thay đổi hoặc bài viết chưa được đăng.</p>
                <a class="gc-back" href="<?= $e($url('articles')) ?>">← Quay lại tất cả bài viết</a>
            </section>
        <?php elseif ($article): ?>
            <a class="gc-back" href="<?= $e($url('articles')) ?>">← Tất cả bài viết</a>
            <article class="gc-article">
                <p class="gc-eyebrow">
                    SỔ TAY SỐNG XANH · <?= $e(date('d.m.Y', strtotime($article['published_at']))) ?>
                </p>
                <h1><?= $e($article['title']) ?></h1>
                <p class="gc-lead"><?= $e($article['excerpt']) ?></p>
                <img class="gc-cover" src="<?= $e($articleImage($article)) ?>" alt="<?= $e($article['title']) ?>">
                <div class="gc-body"><?= nl2br($e($article['body'])) ?></div>
            </article>
        <?php else: ?>
            <?php $featuredArticle = $articles[0] ?? null; $remainingArticles = array_slice($articles, 1); ?>
            <header class="gc-intro">
                <p class="gc-eyebrow">GÓC SỐNG XANH</p>
                <h1>Chọn sống nhẹ hơn.</h1>
                <p>Những ý tưởng nhỏ giúp đồ vật được dùng lâu hơn, ngôi nhà bớt lãng phí và mỗi lần mua sắm trở nên có ý nghĩa.</p>
            </header>
            <?php if ($featuredArticle): ?>
                <a class="gc-feature" href="<?= $e($url('articles?slug=' . rawurlencode((string) $featuredArticle['slug']))) ?>" aria-label="Đọc bài viết: <?= $e($featuredArticle['title']) ?>">
                    <img src="<?= $e($articleImage($featuredArticle)) ?>" alt="<?= $e($featuredArticle['title']) ?>">
                    <span class="gc-feature-copy"><small><?= $e(date('d.m.Y', strtotime($featuredArticle['published_at']))) ?></small><strong><?= $e($featuredArticle['title']) ?></strong><span><?= $e($featuredArticle['excerpt']) ?></span><b>Đọc bài viết <span aria-hidden="true">→</span></b></span>
                </a>
            <?php endif; ?>
            <section class="gc-grid" aria-label="Bài viết sống xanh">
                <?php foreach ($remainingArticles as $item): ?>
                    <a class="gc-card" href="<?= $e($url('articles?slug=' . rawurlencode((string) $item['slug']))) ?>">
                        <img src="<?= $e($articleImage($item)) ?>" alt="<?= $e($item['title']) ?>">
                        <div class="gc-card-copy">
                            <small><?= $e(date('d.m.Y', strtotime($item['published_at']))) ?></small>
                            <h2><?= $e($item['title']) ?></h2>
                            <p><?= $e($item['excerpt']) ?></p>
                            <span>Đọc bài viết →</span>
                        </div>
                    </a>
                <?php endforeach; ?>
                <?php if (!$articles): ?>
                    <p class="gc-empty">Bài viết đang được chuẩn bị. Mời bạn quay lại sau nhé.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php require APP_PATH . '/View/components/footer.php'; ?>
</body>
</html>
