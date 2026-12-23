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
    <?php
    $artBasePrefix = rtrim((string) BASE_URL, '/');
    $artCanonical = getCanonicalOrigin() . ($artBasePrefix === '' ? '' : $artBasePrefix) . '/articles' . ($article ? ('?slug=' . rawurlencode((string) $article['slug'])) : '');
    $artMetaDesc = $article ? trim((string) ($article['excerpt'] ?? '')) : 'Những bài viết và ý tưởng nhỏ giúp chọn sống nhẹ hơn, dùng đồ bền hơn tại WebMuaBan.';
    ?>
    <?php if ($missingArticle): ?>
    <meta name="robots" content="noindex, nofollow">
    <?php else: ?>
    <meta name="description" content="<?= $e($artMetaDesc) ?>">
    <link rel="canonical" href="<?= $e($artCanonical) ?>">
    <?php endif; ?>
    <link rel="icon" type="image/svg+xml" href="<?= $e(assetUrl('assets/images/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= $e(assetUrl('assets/css/articles.css')) ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
</head>
<body class="green-home">
    <a class="gh-skip-link" href="#main-content">Bỏ qua điều hướng</a>
    <?php renderGreenHeader($categories, $cart_count, $unread_notifications); ?>

    <main id="main-content" class="wm-articles">
        <?php if ($missingArticle): ?>
            <section class="wm-articles__empty wm-articles__not-found">
                <p class="wm-articles__eyebrow">Không tìm thấy bài viết</p>
                <h1>Bài viết này không còn ở đây.</h1>
                <p>Đường dẫn có thể đã thay đổi hoặc bài viết chưa được đăng.</p>
                <a class="wm-articles__back" href="<?= $e($url('articles')) ?>">← Quay lại tất cả bài viết</a>
            </section>
        <?php elseif ($article): ?>
            <a class="wm-articles__back" href="<?= $e($url('articles')) ?>">← Tất cả bài viết</a>
            <article class="wm-articles__article">
                <p class="wm-articles__eyebrow">Sổ tay sống xanh · <?= $e(date('d.m.Y', strtotime($article['published_at']))) ?></p>
                <h1><?= $e($article['title']) ?></h1>
                <p class="wm-articles__lead"><?= $e($article['excerpt']) ?></p>
                <img class="wm-articles__cover" src="<?= $e($articleImage($article)) ?>" alt="<?= $e($article['title']) ?>">
                <div class="wm-articles__body"><?= nl2br($e($article['body'])) ?></div>
            </article>
        <?php else: ?>
            <?php $featuredArticle = $articles[0] ?? null; $remainingArticles = array_slice($articles, 1); ?>
            <header class="wm-articles__intro">
                <p class="wm-articles__eyebrow">GÓC SỐNG XANH</p>
                <h1>Chọn sống nhẹ hơn.</h1>
                <p>Những ý tưởng nhỏ giúp đồ vật được dùng lâu hơn, ngôi nhà bớt lãng phí và mỗi lần mua sắm trở nên có ý nghĩa.</p>
            </header>
            <?php if ($featuredArticle): ?>
                <a class="wm-articles__feature" href="<?= $e($url('articles?slug=' . rawurlencode((string) $featuredArticle['slug']))) ?>" aria-label="Đọc bài viết: <?= $e($featuredArticle['title']) ?>">
                    <img src="<?= $e($articleImage($featuredArticle)) ?>" alt="<?= $e($featuredArticle['title']) ?>">
                    <span class="wm-articles__feature-copy"><small><?= $e(date('d.m.Y', strtotime($featuredArticle['published_at']))) ?></small><strong><?= $e($featuredArticle['title']) ?></strong><span><?= $e($featuredArticle['excerpt']) ?></span><b>Đọc bài viết <span aria-hidden="true">→</span></b></span>
                </a>
            <?php endif; ?>
            <section class="wm-articles__grid" aria-label="Bài viết sống xanh">
                <?php foreach ($remainingArticles as $item): ?>
                    <a class="wm-articles__card" href="<?= $e($url('articles?slug=' . rawurlencode((string) $item['slug']))) ?>">
                        <img src="<?= $e($articleImage($item)) ?>" alt="<?= $e($item['title']) ?>" loading="lazy">
                        <div class="wm-articles__card-copy"><small><?= $e(date('d.m.Y', strtotime($item['published_at']))) ?></small><h2><?= $e($item['title']) ?></h2><p><?= $e($item['excerpt']) ?></p><span>Đọc bài viết →</span></div>
                    </a>
                <?php endforeach; ?>
                <?php if (!$articles): ?><p class="wm-articles__empty">Bài viết đang được chuẩn bị. Mời bạn quay lại sau nhé.</p><?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php require APP_PATH . '/View/components/footer.php'; ?>
</body>
</html>
