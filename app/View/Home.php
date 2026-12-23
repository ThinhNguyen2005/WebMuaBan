<?php
if (!defined("BASE_URL")) {
    require_once __DIR__ . "/../../config/config.php";
}
$featured_products = is_array($featured_products ?? null)
    ? $featured_products
    : [];
$regular_products = is_array($regular_products ?? null)
    ? $regular_products
    : [];
$categories = is_array($categories ?? null) ? $categories : [];
$articles = is_array($articles ?? null) ? $articles : [];
$promotions = is_array($promotions ?? null) ? $promotions : [];
require_once __DIR__ . "/../Components/header/GreenHeader.php";
require_once __DIR__ . "/../Components/footer/Footer.php";
require_once __DIR__ . "/../Components/frontend/FrontendThemeRenderer.php";
$frontendTheme = new FrontendThemeRenderer();
$e = static fn($value) => htmlspecialchars(
    (string) $value,
    ENT_QUOTES,
    "UTF-8",
);
$productUrl = static fn($id) => BASE_URL .
    "product?id=" .
    rawurlencode((string) $id);
$imageUrl = static function ($path) {
    return assetUrl("assets/images/green-home/" . $path);
};
$products = array_values(array_merge($featured_products, $regular_products));
$featured = $featured_products[0] ?? ($products[0] ?? null);
?>
<!doctype html>
<html lang="vi">
<head>
 <meta charset="UTF-8">
 <?php if (function_exists("csrfMetaTag")) {
     echo csrfMetaTag();
 } ?>
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <title>WebMuaBan — Đồ đẹp cho nhịp sống mỗi ngày</title>
 <meta name="description" content="Khám phá đồ gia dụng và phong cách sống được chọn lọc cho ngôi nhà xanh, bền đẹp mỗi ngày.">
 <?php
 $homeBasePrefix = rtrim((string) BASE_URL, '/');
 $homeCanonical = getCanonicalOrigin() . ($homeBasePrefix === '' ? '' : $homeBasePrefix) . '/';
 ?>
 <link rel="canonical" href="<?= $e($homeCanonical) ?>">
 <meta property="og:type" content="website">
 <meta property="og:title" content="WebMuaBan — Đồ đẹp cho nhịp sống mỗi ngày">
 <meta property="og:description" content="Khám phá đồ gia dụng và phong cách sống được chọn lọc cho ngôi nhà xanh, bền đẹp mỗi ngày.">
 <meta property="og:url" content="<?= $e($homeCanonical) ?>">
 <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(assetUrl('assets/images/favicon.svg'), ENT_QUOTES, 'UTF-8') ?>">
 <link rel="preload" as="image" href="<?= $e($imageUrl("hero-lifestyle.jpg")) ?>" fetchpriority="high">

 <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
 <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
 <link rel="stylesheet" href="<?= $e(assetUrl("assets/css/index.css")) ?>">
 <link rel="stylesheet" href="<?= $e(
     assetUrl("assets/css/mobile-responsive-enhanced.css"),
 ) ?>">
 <link rel="stylesheet" href="<?= $e(
     assetUrl("assets/css/unified-product-cards.css"),
 ) ?>">
 <link rel="stylesheet" href="<?= $e(
     assetUrl("assets/css/home-improvements.css"),
 ) ?>">
 <?php $frontendTheme->renderThemeStyles(); ?>
<?php $homeHero = $frontendTheme->getGreenStorefrontContent(); $homeHeroLines = preg_split('/\R/u', trim($homeHero['title']), 2) ?: []; ?>
 <link rel="stylesheet" href="<?= $e(assetUrl("assets/css/green-home.css")) ?>">
 <link rel="stylesheet" href="<?= $e(assetUrl("assets/css/home-products.css")) ?>">
</head>
<body class="green-home">
<a class="gh-skip-link" href="#main-content">Bỏ qua điều hướng</a>
<?php renderGreenHeader(
    $categories,
    $cart_count ?? 0,
    $unread_notifications ?? 0,
); ?>
<?php echo $frontendTheme->renderBannerSlider(); ?>
<main id="main-content">
 <section class="gh-hero" aria-label="Khám phá WebMuaBan" data-hero>
  <div class="gh-hero-art" aria-label="Sản phẩm và phong cách sống WebMuaBan">
   <div class="gh-hero-slide is-active" data-hero-slide data-title="<?= $e($homeHero['title']) ?>" data-subtitle="<?= $e($homeHero['subtitle']) ?>"><img src="<?= $e(
       $imageUrl("hero-lifestyle.jpg"),
   ) ?>" alt="Giỏ đan thủ công bên khung cửa sáng dịu" width="2200" height="1467" fetchpriority="high"></div>
   <?php foreach (array_slice($products, 0, 3) as $slideProduct): ?>
    <?php $slideImagePath = ltrim((string) ($slideProduct["image_path"] ?? ""), "/"); $slideCutout = strtolower(basename($slideImagePath)) === "canvas-bag.jpg" && is_file(__DIR__ . "/../../public/assets/images/green-home/products/canvas-bag-cutout.png"); ?>
    <a class="gh-hero-slide" data-hero-slide data-title="<?= $e($slideProduct['title'] ?? '') ?>" data-subtitle="<?= $e($slideProduct['description'] ?? '') ?>" href="<?= $e(
        $productUrl($slideProduct["id"] ?? ""),
    ) ?>">
     <?php if (!empty($slideProduct["image_path"])): ?><img class="<?= $slideCutout ? "gh-hero-cutout" : "" ?>" src="<?= $e(
    $slideCutout ? $imageUrl("products/canvas-bag-cutout.png") : BASE_URL . "public/" . $slideImagePath,
) ?>" alt="<?= $e(
    $slideProduct["title"] ?? "Sản phẩm",
) ?>" loading="lazy"><?php else: ?><span class="gh-hero-no-image">Ảnh sản phẩm chưa có</span><?php endif; ?>
    </a>
   <?php endforeach; ?>
  </div>
  <div class="gh-hero-copy">
   <p class="gh-kicker">Những điều nhỏ làm nên một mái nhà</p>
   <h1 data-hero-title><?= $e($homeHeroLines[0] ?? '') ?><?php if (!empty($homeHeroLines[1])): ?><br><em><?= $e($homeHeroLines[1]) ?></em><?php endif; ?></h1>
   <p class="gh-lede" data-hero-subtitle><?= $e($homeHero['subtitle']) ?></p>
   <div class="gh-pathways"><a class="gh-button" href="#used-goods" data-hero-cta><?= $e($homeHero['button1_text']) ?> <span aria-hidden="true">↗</span></a><a class="gh-text-link" href="#categories"><?= $e($homeHero['button2_text']) ?> <span aria-hidden="true">↗</span></a></div>
  </div>
  <div class="gh-hero-controls"><button type="button" data-hero-prev aria-label="Ảnh trước">←</button><div data-hero-dots role="group" aria-label="Chọn ảnh"></div><button type="button" data-hero-next aria-label="Ảnh tiếp">→</button></div>
 </section>
 <?php if ($featured): ?>
 <section class="gh-feature" aria-label="Sản phẩm nổi bật" data-feature>
  <h2 class="gh-feature-title" data-feature-title><?= $e(
    $featured["title"] ?? "",
  ) ?></h2>
  <div class="gh-feature-image"><a href="<?= $e(
      $productUrl($featured["id"] ?? ""),
  ) ?>"><?php if (!empty($featured["image_path"])): ?><?php $featureImagePath = ltrim((string) $featured["image_path"], "/"); $featureCutout = strtolower(basename($featureImagePath)) === "canvas-bag.jpg" ? __DIR__ . "/../../public/assets/images/green-home/products/canvas-bag-cutout.png" : null; ?><img data-feature-image src="<?= $e(
    $featureCutout && is_file($featureCutout)
        ? assetUrl("assets/images/green-home/products/canvas-bag-cutout.png")
        : BASE_URL . "public/" . $featureImagePath,
) ?>" alt="<?= $e(
    $featured["title"] ?? "Sản phẩm nổi bật",
) ?>" loading="lazy"><?php else: ?><div class="gh-image-empty">Ảnh sản phẩm chưa có</div><?php endif; ?></a></div>
  <div class="gh-feature-copy"><?php if (!empty($featured["description"])): ?><p class="gh-feature-desc"><?= $e(
    $featured["description"],
  ) ?></p><?php endif; ?><strong><?= function_exists(
    "formatPrice",
)
    ? $e(number_format((float) ($featured["price"] ?? 0), 0, ",", ".") . " ₫")
    : $e(number_format((float) ($featured["price"] ?? 0), 0, ",", ".") . " ₫") ?></strong><a class="gh-button" href="<?= $e(
    $productUrl($featured["id"] ?? ""),
  ) ?>">Mua ngay <span aria-hidden="true">→</span></a></div>
 </section>
 <?php endif; ?>
 <section class="gh-story"><img src="<?= $e(
     $imageUrl("story.webp"),
 ) ?>" alt="Gốm thủ công, vải linen và giỏ đan trong căn nhà xanh" loading="lazy"><div class="gh-story-card"><p class="gh-kicker">THƯƠNG HIỆU WEBMUABAN</p><h2><em>Chọn điều</em> <span>TỰ NHIÊN</span></h2><p>Từ sợi cotton đến gỗ tre và gốm thủ công, tìm món đồ hợp với nhịp sống của bạn.</p><a class="gh-story-cta" href="#categories">Khám phá danh mục <span aria-hidden="true">→</span></a></div></section>
 <div class="gh-marquee" aria-label="Đẹp tự nhiên, dùng mỗi ngày"><div data-marquee-track aria-hidden="true"><span>ĐẸP TỰ NHIÊN　✳　CHỌN CHẤT LIỆU THÂN THIỆN　✳　SỐNG XANH TỪ ĐIỀU GIẢN DỊ　✳　</span><span>ĐẸP TỰ NHIÊN　✳　CHỌN CHẤT LIỆU THÂN THIỆN　✳　SỐNG XANH TỪ ĐIỀU GIẢN DỊ　✳　</span></div><button type="button" data-marquee-toggle aria-pressed="false" aria-label="Tạm dừng chuyển động">Ⅱ</button></div>
 <section class="gh-criteria" id="criteria"><span class="gh-criteria-symbol" aria-hidden="true">✳</span><div><p class="gh-kicker">SỐNG XANH MỖI NGÀY</p><h2>Chất liệu gần gũi.<br>Lựa chọn bền lâu.</h2></div><div class="gh-criteria-copy"><p>Chọn những vật dụng thiết kế để đồng hành cùng bạn: chất liệu tự nhiên, cách dùng tiện lợi và vẻ đẹp không chóng cũ.</p><a class="gh-text-link" href="<?= $e(
     BASE_URL,
 ) ?>products">Xem bộ sưu tập ↗</a></div></section>
 <div class="gh-material-controls"><span class="gh-kicker">CHẤT LIỆU GẦN GŨI</span><button type="button" data-scroll="prev" data-target="material-gallery" aria-label="Ảnh chất liệu trước">←</button><button type="button" data-scroll="next" data-target="material-gallery" aria-label="Ảnh chất liệu tiếp">→</button></div>
 <section class="gh-material-gallery" id="material-gallery" tabindex="0" aria-label="Chất liệu xanh trong đời sống. Dùng phím mũi tên để cuộn ảnh." data-reveal-stagger>
  <article><img src="<?= $e($imageUrl("products/linen.jpg")) ?>" alt="Vải linen tự nhiên" loading="lazy"><span>Vải linen</span></article>
  <article><img src="<?= $e($imageUrl("products/ceramic-mug.jpg")) ?>" alt="Gốm thủ công" loading="lazy"><span>Gốm thủ công</span></article>
  <article><img src="<?= $e($imageUrl("products/cutting-board.jpg")) ?>" alt="Thớt gỗ tự nhiên" loading="lazy"><span>Gỗ tự nhiên</span></article>
  <article><img src="<?= $e($imageUrl("products/basket.jpg")) ?>" alt="Giỏ đan thủ công" loading="lazy"><span>Đan thủ công</span></article>
 </section>
 <section class="gh-products" id="used-goods">
  <div class="gh-section-head">
   <div><p class="gh-kicker">ĐƯỢC CHỌN CHO NGÔI NHÀ</p><h2>Những món đồ<br>đáng dùng mỗi ngày</h2></div>
   <div class="gh-rail-controls"><a class="gh-text-link" href="<?= $e(
       BASE_URL,
   ) ?>products">Xem tất cả sản phẩm ↗</a><button type="button" data-scroll="prev" data-target="products-rail" aria-label="Sản phẩm trước">←</button><button type="button" data-scroll="next" data-target="products-rail" aria-label="Sản phẩm tiếp">→</button></div>
  </div>
  <?php if (!$products): ?>
   <div class="gh-empty"><h3>Bộ sưu tập đang được cập nhật</h3><p>Hãy ghé lại để xem những lựa chọn mới.</p></div>
  <?php else: ?>
   <div class="gh-product-rail" data-rail id="products-rail" tabindex="0" role="region" aria-label="Sản phẩm đang được chọn">
    <?php foreach ($products as $product): ?>
    <article class="gh-product">
     <a class="gh-product-image" href="<?= $e(
         $productUrl($product["id"] ?? ""),
     ) ?>">
      <?php if (!empty($product["image_path"])): ?><img class="gh-product-image-front" src="<?= $e(
    (stripos((string) ($product['title'] ?? ''), 'canvas') !== false || stripos((string) ($product['image_path'] ?? ''), 'canvas-bag') !== false)
        ? $imageUrl('products/canvas-bag-cutout.png')
        : BASE_URL . "public/" . ltrim((string) $product["image_path"], "/"),
      ) ?>" alt="<?= $e($product["title"] ?? "Sản phẩm") ?>" loading="lazy"><?php if (!empty($product['image_path'])): ?><img class="gh-product-image-back" src="<?= $e(BASE_URL . "public/" . ltrim((string) ($product['alternate_image_path'] ?? $product['image_path']), "/")) ?>" alt="" loading="lazy"><?php endif; ?><?php else: ?><span>Ảnh sản phẩm chưa có</span><?php endif; ?>
     </a>
     <p class="gh-product-meta">
      <?= $e($product['category_name'] ?? 'Được chọn cho ngôi nhà') ?>
     </p>
     <h3><a href="<?= $e($productUrl($product["id"] ?? "")) ?>"><?= $e(
    $product["title"] ?? "",
) ?></a></h3>
     <p class="gh-product-description"><?= $e(trim(strip_tags((string) ($product['description'] ?? 'Món đồ được chọn lọc cho nhịp sống mỗi ngày.')))) ?></p>
     <div class="gh-product-buy"><strong><?= function_exists("formatPrice")
         ? $e(formatPrice($product["price"] ?? 0))
         : $e($product["price"] ?? "") ?></strong>
     <?php if (
         (int) ($product["stock_quantity"] ?? 0) > 0
     ): ?><button class="gh-cart-add" type="button" onclick="addToCart(event, <?= (int) ($product[
    "id"
] ?? 0) ?>)" aria-label="Thêm <?= $e(
    $product["title"] ?? "sản phẩm",
) ?> vào giỏ"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i></button><?php endif; ?></div>
    </article>
    <?php endforeach; ?>
   </div>
  <?php endif; ?>
 </section>
 <?php if ($promotions): ?>
 <section class="gh-promotions" id="promotions">
  <div class="gh-section-head"><div><p class="gh-kicker">DÀNH CHO BẠN</p><h2>Ưu đãi đang có</h2></div><a class="gh-text-link" href="<?= $e(
      BASE_URL,
  ) ?>promotions">Tất cả ưu đãi ↗</a></div>
  <div class="gh-promo-rail">
   <?php foreach (array_slice($promotions, 0, 4) as $promotion): ?>
   <article class="gh-promo">
    <span class="gh-promo-mark">MÃ <?= $e(
        $promotion["code"] ?? "Ưu đãi",
    ) ?></span>
    <h3>
     <?php if (($promotion["discount_type"] ?? "") === "percent"): ?>
      Giảm <?= $e(
          number_format((float) ($promotion["discount_value"] ?? 0), 0),
      ) ?>%
     <?php else: ?>
      Giảm <?= function_exists("formatPrice")
          ? $e(formatPrice($promotion["discount_value"] ?? 0))
          : $e($promotion["discount_value"] ?? 0) ?>
     <?php endif; ?>
     <?php if ((float) ($promotion["max_discount_amount"] ?? 0) > 0): ?>
      · tối đa <?= function_exists("formatPrice")
          ? $e(formatPrice($promotion["max_discount_amount"]))
          : $e($promotion["max_discount_amount"]) ?>
     <?php endif; ?>
    </h3>
    <?php if (
        (float) ($promotion["min_order_value"] ?? 0) > 0
    ): ?><p>Đơn tối thiểu <?= function_exists("formatPrice")
    ? $e(formatPrice($promotion["min_order_value"]))
    : $e($promotion["min_order_value"]) ?></p><?php endif; ?>
    <?php if (!empty($promotion["end_date"])): ?><p>Đến <?= $e(
    date("d/m/Y", strtotime($promotion["end_date"])),
) ?></p><?php endif; ?>
    <a href="<?= $e(BASE_URL) ?>promotions">Xem cách sử dụng ↗</a>
   </article>
   <?php endforeach; ?>
  </div>
 </section>
 <?php endif; ?>
 <?php if ($articles): ?>
 <section class="gh-journal" id="articles">
  <div class="gh-section-head"><div><p class="gh-kicker">CẢM HỨNG SỐNG XANH</p><h2>Ý tưởng cho ngôi nhà</h2></div><a class="gh-text-link" href="<?= $e(
      BASE_URL,
  ) ?>articles">Tất cả bài viết ↗</a></div>
 <div class="gh-article-rail">
   <?php foreach (array_slice($articles, 0, 3) as $article): ?>
   <?php $articleSlug = (string) ($article["slug"] ?? ""); $articleImage = str_contains($articleSlug, "tao-goc-xanh") ? $imageUrl("story.webp") : (str_contains($articleSlug, "vat-dung-bep") ? $imageUrl("products/cutting-board.jpg") : (!empty($article["image_path"]) ? BASE_URL . "public/" . ltrim((string) $article["image_path"], "/") : "")); ?>
   <article class="gh-article"><a class="gh-article-image" href="<?= $e(
       BASE_URL .
           "articles?slug=" .
           rawurlencode((string) ($article["slug"] ?? "")),
   ) ?>"><?php if ($articleImage !== ""): ?><img src="<?= $e($articleImage) ?>" alt="<?= $e(
    $article["title"] ?? "Bài viết",
) ?>" loading="lazy" decoding="async"><?php else: ?><span>Ảnh bài viết</span><?php endif; ?></a><p class="gh-product-meta"><?= !empty(
    $article["published_at"]
)
    ? $e(date("d/m/Y", strtotime($article["published_at"])))
    : "Từ WebMuaBan" ?></p><h3><a href="<?= $e(
    BASE_URL .
        "articles?slug=" .
        rawurlencode((string) ($article["slug"] ?? "")),
) ?>"><?= $e($article["title"] ?? "") ?></a></h3><p><?= $e(
    $article["excerpt"] ?? "",
) ?></p></article>
   <?php endforeach; ?>
  </div>
 </section>
 <?php endif; ?>
 <?php if ($categories): ?>
 <section class="gh-categories" id="categories">
  <div class="gh-section-head"><div><p class="gh-kicker">TÌM THEO NHU CẦU</p><h2>Khám phá theo<br>danh mục</h2></div><div class="gh-rail-controls"><button type="button" data-scroll="prev" data-target="categories-rail" aria-label="Danh mục trước">←</button><button type="button" data-scroll="next" data-target="categories-rail" aria-label="Danh mục tiếp">→</button></div></div>
  <div class="gh-category-rail" id="categories-rail">
   <?php foreach ($categories as $category): ?>
   <a href="<?= $e(
       BASE_URL . "products?category=" . (int) ($category["id"] ?? 0),
   ) ?>"><span><?= $e(
    $category["name"] ?? "",
) ?></span><b aria-hidden="true">↗</b></a>
   <?php endforeach; ?>
  </div>
 </section>
 <?php endif; ?>
</main>
<?php renderFooter(); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script><script src="<?= $e(
    assetUrl("assets/js/main.js"),
) ?>"></script><script defer src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js" integrity="sha384-g4NTh/Iv5PPU4xPyhEWqPcwtNXOvdaDI8LLnyYfyNZOjKJeYQyjzQ9X5275eBjpt" crossorigin="anonymous"></script><script defer src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js" integrity="sha384-Z3REaz79l2IaAZqJsSABtTbhjgOUYyV3p90XNnAPCSHg3EMTz1fouunq9WZRtj3d" crossorigin="anonymous"></script><script defer src="<?= $e(
    assetUrl("assets/js/green-home.js"),
) ?>"></script>
</body></html>
