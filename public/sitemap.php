<?php
require_once __DIR__ . '/../config/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$basePrefix = rtrim((string) BASE_URL, '/');
$origin = getCanonicalOrigin() . ($basePrefix === '' ? '' : $basePrefix);

$urls = [
    ['loc' => $origin . '/', 'changefreq' => 'daily', 'priority' => '1.0'],
    ['loc' => $origin . '/products', 'changefreq' => 'daily', 'priority' => '0.9'],
    ['loc' => $origin . '/categories', 'changefreq' => 'weekly', 'priority' => '0.8'],
    ['loc' => $origin . '/articles', 'changefreq' => 'weekly', 'priority' => '0.8'],
    ['loc' => $origin . '/promotions', 'changefreq' => 'weekly', 'priority' => '0.7'],
];

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $catStmt = $pdo->query("SELECT id, created_at FROM categories WHERE status = 'active' ORDER BY id ASC LIMIT 100");
        foreach ($catStmt->fetchAll(PDO::FETCH_ASSOC) as $cat) {
            $urls[] = [
                'loc' => $origin . '/category?id=' . (int) $cat['id'],
                'lastmod' => !empty($cat['created_at']) ? date('Y-m-d', strtotime((string) $cat['created_at'])) : null,
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ];
        }

        $prodStmt = $pdo->query("SELECT id, updated_at, created_at FROM products WHERE status = 'active' ORDER BY updated_at DESC LIMIT 500");
        foreach ($prodStmt->fetchAll(PDO::FETCH_ASSOC) as $prod) {
            $ts = $prod['updated_at'] ?? $prod['created_at'] ?? null;
            $urls[] = [
                'loc' => $origin . '/product?id=' . (int) $prod['id'],
                'lastmod' => $ts ? date('Y-m-d', strtotime((string) $ts)) : null,
                'changefreq' => 'daily',
                'priority' => '0.8',
            ];
        }

        $artStmt = $pdo->query("SELECT slug, published_at FROM editorial_articles WHERE status = 'published' AND published_at <= NOW() ORDER BY published_at DESC LIMIT 100");
        foreach ($artStmt->fetchAll(PDO::FETCH_ASSOC) as $art) {
            $slug = trim((string) ($art['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $urls[] = [
                'loc' => $origin . '/articles?slug=' . rawurlencode($slug),
                'lastmod' => !empty($art['published_at']) ? date('Y-m-d', strtotime((string) $art['published_at'])) : null,
                'changefreq' => 'monthly',
                'priority' => '0.7',
            ];
        }
    } catch (Throwable $e) {
        error_log('Sitemap generation warning: ' . $e->getMessage());
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $item) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($item['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    if (!empty($item['lastmod'])) {
        echo '    <lastmod>' . htmlspecialchars($item['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</lastmod>\n";
    }
    if (!empty($item['changefreq'])) {
        echo '    <changefreq>' . htmlspecialchars($item['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</changefreq>\n";
    }
    if (!empty($item['priority'])) {
        echo '    <priority>' . htmlspecialchars($item['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</priority>\n";
    }
    echo "  </url>\n";
}
echo "</urlset>\n";
