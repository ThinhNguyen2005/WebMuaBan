<?php
$raw = trim((string) ($catalogImagePath ?? ''));
$imageUrl = '';
if (preg_match('~^(https?://|data:)~i', $raw)) {
  $imageUrl = $raw;
} else {
  $relative = ltrim($raw, '/');
  if (str_starts_with($relative, 'public/')) $relative = substr($relative, 7);
  $safeLocalPath = preg_match('~^(?:uploads/products|assets/uploads|assets/images)/[A-Za-z0-9._/-]+$~', $relative) && !preg_match('~(?:^|/)\.\.?(?:/|$)~', $relative);
  if ($safeLocalPath && is_file(dirname(__DIR__, 4) . '/public/' . $relative)) $imageUrl = BASE_URL . 'public/' . $relative;
}
?>
<?php if ($imageUrl): ?><img class="catalog-thumb" src="<?= htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" onerror="this.onerror=null;this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 64 64%22%3E%3Crect width=%2264%22 height=%2264%22 fill=%22%23eef2ed%22/%3E%3C/svg%3E'"><?php else: ?><span class="catalog-thumb catalog-thumb-empty" aria-hidden="true">Ảnh</span><?php endif; ?>
