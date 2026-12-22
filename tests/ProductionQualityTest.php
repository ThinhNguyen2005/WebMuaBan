<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/helpers.php';

$t = new TestHarness();
$root = $t->rootDir();

// 1. F-18.1 Vietnamese slugify handles full diacritics & đ/Đ
$t->assertEquals(
    'dien-thoai-dep-99-gia-re',
    slugifyVietnamese('Điện thoại Đẹp 99% — Giá Rẻ!'),
    'F-18.1 slugifyVietnamese transliterates đ/Đ and Vietnamese diacritics cleanly'
);
$t->assertEquals(
    'san-pham',
    slugifyVietnamese('!!!'),
    'F-18.1 slugifyVietnamese returns fallback slug on empty/symbol input'
);

// 2. F-19.1 Canonical formatting helpers format cleanly
$t->assertEquals('150.000 VNĐ', formatPrice(150000), 'F-19.1 Canonical formatPrice renders VNĐ');
$t->assertEquals('Khá tốt', getConditionText('fair'), 'F-19.1 Canonical getConditionText maps condition_status');

// 3. F-15.1, F-15.2, F-16.1, F-14.1 Home HTML quality checks
$homeResp = $t->httpRequest('GET', '');
$t->assertEquals(200, $homeResp['status'], 'Home page returns HTTP 200');
$t->assertNotContains('admin-style.css', $homeResp['body'], 'F-15.2 Home omits admin-style.css');
$t->assertNotContains('clerk-auth-container', $homeResp['body'], 'F-14.1 Home omits unused #clerk-auth-container');
$t->assertNotContains('user-scalable=no', $homeResp['body'], 'F-16.1 Home omits user-scalable=no');
$t->assertNotContains('maximum-scale=1', $homeResp['body'], 'F-16.1 Home omits maximum-scale=1');
$articlesResp = $t->httpRequest('GET', 'articles');
$t->assertEquals(200, $articlesResp['status'], 'Green editorial index returns HTTP 200');
$t->assertContains('GÓC SỐNG XANH', $articlesResp['body'], 'Editorial index renders green content intro');
$t->assertContains('/articles?slug=', $articlesResp['body'], 'Editorial cards link to article detail');
$detailArticleResp = $t->httpRequest('GET', 'articles?slug=xe-dap-cu-them-vong-doi');
$t->assertEquals(200, $detailArticleResp['status'], 'Published editorial detail returns HTTP 200');
$t->assertContains('Một chiếc xe đạp cũ', $detailArticleResp['body'], 'Editorial detail renders article title');
$promotionsResp = $t->httpRequest('GET', 'promotions');
$t->assertEquals(200, $promotionsResp['status'], 'Promotions page returns HTTP 200');
$t->assertContains('Xem sản phẩm', $promotionsResp['body'], 'Promotions provide a product browse path');
$t->assertContains('Giỏ hàng', $promotionsResp['body'], 'Promotions provide a cart path');
$t->assertTrue(
    preg_match('/unified-product-cards\.css\?v=\d+/', $homeResp['body']) === 1,
    'F-15.1 Home uses numeric filemtime asset version for unified-product-cards.css'
);
preg_match_all('/font-awesome\/[^"\']+all\.min\.css/i', $homeResp['body'], $faMatches);
$t->assertTrue(
    count($faMatches[0] ?? []) <= 1,
    'F-15.2 Home loads at most 1 Font Awesome stylesheet',
    'count=' . count($faMatches[0] ?? [])
);

// 4. F-18.1 Product_detail SEO metadata, canonical, OG tags & Schema.org/Product JSON-LD
$seller = $t->createTestUser('user', 'active');
$catId = (int) $t->pdo->query("SELECT id FROM categories ORDER BY id ASC LIMIT 1")->fetchColumn();
$slug = 'qa-seo-product-' . bin2hex(random_bytes(3));
$t->pdo->prepare(
    "INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, stock_quantity, created_at)
     VALUES (?, ?, 'Laptop Gaming SEO QA', ?, 'Mo ta san pham SEO hop le', 12500000, 'like_new', 'active', 2, NOW())"
)->execute([$seller['id'], $catId, $slug]);
$prodId = (int) $t->pdo->lastInsertId();

$detailResp = $t->httpRequest('GET', 'product?id=' . $prodId);
$t->assertEquals(200, $detailResp['status'], 'F-18.1 Active product detail returns HTTP 200');
$t->assertNotContains('noindex', $detailResp['body'], 'F-18.1 Active product detail omits noindex');
$t->assertContains('<link rel="canonical"', $detailResp['body'], 'F-18.1 Product detail renders canonical link');
$t->assertContains('property="og:title"', $detailResp['body'], 'F-18.1 Product detail renders OpenGraph og:title');
$t->assertContains('"@type":"Product"', $detailResp['body'], 'F-18.1 Product detail renders Schema.org Product JSON-LD');

$t->pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$prodId]);
$t->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$seller['id']]);

// 5. F-18.1, RA-08.2 robots.txt & sitemap.xml canonical origin & clean category query
$robotsResp = $t->httpRequest('GET', 'robots.txt');
$t->assertEquals(200, $robotsResp['status'], 'F-18.1 /robots.txt returns HTTP 200');
$t->assertTrue(
    preg_match('/^Sitemap:\s+https?:\/\/[^\/\s]+\/sitemap\.xml/m', $robotsResp['body']) === 1,
    'RA-08.2 /robots.txt declares absolute canonical Sitemap URL'
);
$poisonRobots = $t->httpRequest('GET', 'robots.txt', ['headers' => ['Host: evil.example.com']]);
$t->assertEquals(200, $poisonRobots['status'], 'RA-08.2 /robots.txt responds cleanly under untrusted Host header');
$t->assertNotContains('evil.example.com', $poisonRobots['body'], 'RA-08.2 /robots.txt ignores poisoned Host header');

$sitemapResp = $t->httpRequest('GET', 'sitemap.xml');
$t->assertEquals(200, $sitemapResp['status'], 'F-18.1 /sitemap.xml returns HTTP 200');
$t->assertContains('<urlset', $sitemapResp['body'], 'F-18.1 /sitemap.xml emits XML urlset');
$t->assertContains('/category?id=', $sitemapResp['body'], 'RA-08.2 /sitemap.xml emits active category URLs cleanly');
$t->assertTrue(
    @simplexml_load_string($sitemapResp['body']) !== false,
    'F-18.1 /sitemap.xml parses cleanly as valid XML'
);
$poisonSitemap = $t->httpRequest('GET', 'sitemap.xml', ['headers' => ['Host: evil.example.com']]);
$t->assertEquals(200, $poisonSitemap['status'], 'RA-08.2 /sitemap.xml responds cleanly under untrusted Host header');
$t->assertNotContains('evil.example.com', $poisonSitemap['body'], 'RA-08.2 /sitemap.xml ignores poisoned Host header');

// 6. F-15.3 Retired polling scripts are absent; the storefront header renders cart state directly.
$t->assertTrue(!is_file($root . '/public/assets/js/cart-count-realtime.js'), 'F-15.3 Retired cart-count polling script is absent');
$t->assertTrue(!is_file($root . '/public/assets/js/user_chat_system.js') && !is_file($root . '/public/assets/js/admin_chat_system.js'), 'F-15.3 Retired chat polling scripts are absent');

// 7. RA-08.2 SEO meta description and <main> landmarks on Home & Products
$t->assertContains('<meta name="description"', $homeResp['body'], 'RA-08.2 Home declares meta description');
$t->assertContains('<main id="main-content"', $homeResp['body'], 'RA-08.1 Home declares <main id="main-content"> landmark');
$t->assertContains('footer.css?v=', $homeResp['body'], 'RA-08.1 Home cache-busts footer.css with assetUrl');
$t->assertContains('class="contact-float" href="#contact"', $homeResp['body'], 'RA-08.1 Home offers a direct contact anchor');
$t->assertNotContains('id="chat-trigger"', $homeResp['body'], 'RA-08.1 Home does not render a live chat launcher');
$t->assertNotContains('user_chat_system.js', $homeResp['body'], 'RA-08.1 Home does not load the live chat script');
$t->assertContains('.hero-btn.btn-transparent, .hero-btn.btn-transparent:hover { color: #ffffff !important; }', $homeResp['body'], 'RA-08.1 FrontendThemeRenderer keeps white high-contrast hero CTA text');

$productsResp = $t->httpRequest('GET', 'products');
$t->assertEquals(200, $productsResp['status'], 'RA-08.2 /products returns HTTP 200');
$t->assertContains('<meta name="description"', $productsResp['body'], 'RA-08.2 /products declares meta description');
$t->assertContains('<main id="main-content"', $productsResp['body'], 'RA-08.1 /products declares <main id="main-content"> landmark');

// 8. RA-08.1 Accessibility focus-visible rings, button contrast & mobile footer clearance
$indexCss = (string) file_get_contents($root . '/public/assets/css/index.css');
$homeImpCss = (string) file_get_contents($root . '/public/assets/css/home-improvements.css');
$mobileCss = (string) file_get_contents($root . '/public/assets/css/mobile-responsive-enhanced.css');
$chatCssPath = $root . '/public/assets/css/chat_widget_modern.css';
$chatCss = is_file($chatCssPath) ? (string) file_get_contents($chatCssPath) : '';
$headerCss = (string) file_get_contents($root . '/public/assets/css/header-simple.css');
$footerCss = (string) file_get_contents($root . '/public/assets/css/footer.css');

$t->assertNotContains('rgb(53, 67, 196)', $indexCss, 'RA-08.1 index.css removes low-contrast rgb(53, 67, 196) .btn-transparent text');
$t->assertContains('#ffffff', $indexCss, 'RA-08.1 index.css uses #ffffff high-contrast .btn-transparent text');
$t->assertContains('#ffffff', $homeImpCss, 'RA-08.1 home-improvements.css uses #ffffff high-contrast .btn-transparent text');
$t->assertContains(':focus-visible', $indexCss, 'RA-08.1 index.css defines global :focus-visible outline');
$t->assertContains(':focus-visible', $mobileCss, 'RA-08.1 mobile-responsive-enhanced.css defines :focus-visible outline');
$t->assertTrue(!is_file($chatCssPath), 'RA-08.1 Retired chat widget stylesheet is absent');
$t->assertContains(':focus-visible', $headerCss, 'RA-08.1 header-simple.css defines :focus-visible outline');
$t->assertContains('padding: 30px 0 88px', $footerCss, 'RA-08.1 footer.css clears floating contact navigation');
$t->assertContains('color: #315a40', $footerCss, 'RA-08.1 contact navigation uses a high-contrast green label');
$t->assertContains('body:has(#checkout-form) .contact-float', $footerCss, 'RA-08.1 contact navigation stays clear of checkout actions');

// 9. RA-08.2 Composite index existence & optimizer usage via temporary seeded rows
$requiredCompositeIndexes = [
    'products' => ['idx_products_status_cat_created', 'idx_products_status_feat_created'],
    'messages' => ['idx_messages_box_sent'],
];
foreach ($requiredCompositeIndexes as $tableName => $idxNames) {
    foreach ($idxNames as $idxName) {
        $idxStmt = $t->pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?"
        );
        $idxStmt->execute([$tableName, $idxName]);
        $t->assertTrue((int) $idxStmt->fetchColumn() >= 1, "RA-08.2 Index {$tableName}.{$idxName} exists");
    }
}

$benchSeller = $t->createTestUser('user', 'active');
$benchBuyer = $t->createTestUser('user', 'active');
$benchCatId = (int) $t->pdo->query("SELECT id FROM categories ORDER BY id ASC LIMIT 1")->fetchColumn();
$seededProductIds = [];
$seededBoxId = 0;
try {
    $insProd = $t->pdo->prepare(
        "INSERT INTO products (user_id, category_id, title, slug, description, price, condition_status, status, featured, stock_quantity, created_at)
         VALUES (?, ?, ?, ?, 'Bench QA', 100000, 'good', ?, ?, 1, NOW())"
    );
    for ($i = 0; $i < 6; $i++) {
        $pStatus = ($i % 2 === 0) ? 'active' : 'pending';
        $pFeat = ($i < 2) ? 1 : 0;
        $pSlug = 'qa-bench-' . $i . '-' . bin2hex(random_bytes(3));
        $insProd->execute([$benchSeller['id'], $benchCatId, "Bench {$i}", $pSlug, $pStatus, $pFeat]);
        $seededProductIds[] = (int) $t->pdo->lastInsertId();
    }

    $t->pdo->prepare("INSERT INTO box_chat (user_id, is_read) VALUES (?, 0)")
        ->execute([$benchBuyer['id']]);
    $seededBoxId = (int) $t->pdo->lastInsertId();
    $insMsg = $t->pdo->prepare("INSERT INTO messages (box_chat_id, role, content, sent_at) VALUES (?, 'user', 'bench msg', NOW())");
    for ($i = 0; $i < 4; $i++) {
        $insMsg->execute([$seededBoxId]);
    }

    $expCat = $t->pdo->query(
        "EXPLAIN SELECT id, title FROM products WHERE status = 'active' AND category_id = {$benchCatId} ORDER BY created_at DESC LIMIT 10"
    )->fetch(PDO::FETCH_ASSOC);
    $t->assertContains('idx_products_status_cat_created', (string) ($expCat['possible_keys'] ?? ''), 'RA-08.2 Category listing considers idx_products_status_cat_created');

    $expFeat = $t->pdo->query(
        "EXPLAIN SELECT id, title FROM products WHERE status = 'active' AND featured = 1 ORDER BY created_at DESC LIMIT 10"
    )->fetch(PDO::FETCH_ASSOC);
    $t->assertContains('idx_products_status_feat_created', (string) ($expFeat['possible_keys'] ?? ''), 'RA-08.2 Featured listing considers idx_products_status_feat_created');

    $expMsg = $t->pdo->query(
        "EXPLAIN SELECT id, content FROM messages WHERE box_chat_id = {$seededBoxId} ORDER BY sent_at ASC"
    )->fetch(PDO::FETCH_ASSOC);
    $t->assertEquals('idx_messages_box_sent', (string) ($expMsg['key'] ?? ''), 'RA-08.2 Chat thread query uses idx_messages_box_sent');
} finally {
    if ($seededBoxId > 0) {
        $t->pdo->prepare("DELETE FROM messages WHERE box_chat_id = ?")->execute([$seededBoxId]);
        $t->pdo->prepare("DELETE FROM box_chat WHERE id = ?")->execute([$seededBoxId]);
    }
    foreach ($seededProductIds as $pid) {
        $t->pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$pid]);
    }
    $t->pdo->prepare("DELETE FROM users WHERE id IN (?, ?)")->execute([$benchSeller['id'], $benchBuyer['id']]);
}

exit($t->summary('ProductionQualityTest'));
