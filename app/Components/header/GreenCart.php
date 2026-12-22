<?php
// Included from renderGreenHeader after the header markup.
?>
<link rel="stylesheet" href="<?= $esc(function_exists('assetUrl') ? assetUrl('assets/css/green-cart.css') : $url('public/assets/css/green-cart.css')) ?>">
<div class="green-cart-scrim" data-green-cart-close hidden></div>
<aside class="green-cart" id="greenMiniCart" role="dialog" aria-modal="true" aria-labelledby="greenCartTitle" aria-hidden="true" data-cart-url="<?= $esc($url('api/cart')) ?>" data-cart-page="<?= $esc($url('cart')) ?>" data-products-url="<?= $esc($url('products')) ?>" data-csrf="<?= $esc($csrfToken) ?>" inert>
  <header class="green-cart__head"><h2 id="greenCartTitle">Giỏ hàng <span role="status" aria-live="polite" aria-atomic="true" data-cart-count><?= $cartCount ?></span></h2><button type="button" data-green-cart-close>Đóng</button></header>
  <div class="green-cart__content" data-cart-content aria-live="polite"><p class="green-cart__status">Đang tải giỏ hàng…</p></div>
  <div class="green-cart__foot"><div><span>Tạm tính</span><strong data-cart-total>0 ₫</strong></div><a href="<?= $esc($url('cart')) ?>">Xem giỏ hàng</a></div>
</aside>
<script src="<?= $esc(function_exists('assetUrl') ? assetUrl('assets/js/green-cart.js') : $url('public/assets/js/green-cart.js')) ?>" defer></script>

