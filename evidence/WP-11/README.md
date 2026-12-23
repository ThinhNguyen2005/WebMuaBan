# WP-11 — SEO, WCAG 2.2 AA, Performance Budgets, Security & VNPay Lockdown

**Status:** `in progress` — technical/security/VNPay-lockdown/SEO/automated-QA hardening and `tests/Wp11HardeningTest.php` (`86/86`) passed in isolated QA (`20/20` suites, `sessionId=06afbe547cbc49cc960e2f9586d234f0`, `ENV_STOPPED clean=True`). **Not yet closed:** live browser visual/axe-core/keyboard/zoom/reflow WCAG 2.2 AA verification could not run in this pass because the built-in `webview_browser` runner timed out (60s × 3 on AUIT webview), and **WP-12** still owns final repeated `AFTER` benchmark parity and p75 Web Vitals verification. Production Readiness is **not** claimed.

---

## 1. VNPay Initiation Lockdown (P0 — Stage 1 `COD-only`)

| Surface | State | Verification |
|---|---|---|
| `app/View/checkout/index.php` | Form `action` switched from `payment/vnpay/create` → `payment/create`; unused legacy VNPay hidden inputs removed (`amount`, `order_desc`, `language`, `order_type`, `bank_code`, `txtexpire`, `txt_bill_country`, `txt_bill_state`); `#txt_bill_city` retained for `checkout_address.js`; only hidden `payment_method="cod"` rendered. | `Wp11HardeningTest` (`GET /checkout` checks) + diff inspection. |
| `POST /payment/create` & `POST /payment/vnpay/create` (`app/Controllers/payment/create_payment.php`) | Rejects any `payment_method !== 'cod'` with HTTP `400` (`code: '99'`). `/payment/vnpay/create` route stays mapped in `Router.php` so regression tests verify rejection & idempotency. `CheckoutOrderService.php` PHP-level fixture allowance preserved for pre-existing VNPay unit fixtures (`GuestCheckoutTest.php:63`). | `Wp11HardeningTest`, `GuestCheckoutTest`, `PaymentAndInventoryTest`. |
| `app/Controllers/payment/query.php` & `app/Controllers/payment/refund.php` | Outbound `curl_init`, `VNPAY DEMO` forms, and broken relative CSS links removed. Preserves `requireAdmin()` + `requirePostAndCsrf(false)` on POST, then responds HTTP `403` with `Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow`, and Vietnamese disabled notice. | `Wp11HardeningTest` (admin GET/POST `403`, no `<form`, no `curl_init`), `SecurityBoundariesTest` (non-admin `401/403`), `AuthAndAdminXssSecurityTest` (POST without CSRF `403`). |
| `config/config.php` production boot check | Removed `VNPAY_TMN_CODE` and `VNPAY_HASH_SECRET` from mandatory `APP_ENV=production` fail-fast loop (retaining `CRON_SECRET_KEY`, `APP_URL`, and DB credentials). Stage-1 COD-only deployment no longer requires dummy VNPay secrets. | `Wp11HardeningTest` isolated CLI production boot test (`APP_ENV=production`, empty `VNPAY_*`, valid `DB_*`/`APP_URL`/`CRON_SECRET_KEY`). |
| Dormant callbacks (`return.php`, `ipn.php`) | Unchanged: fail closed with HTTP `503` when `$vnp_HashSecret` is empty; retain HMAC-SHA512 `hash_equals`, `FOR UPDATE` locking, exact-amount check, and replay idempotency. | `OrderPaymentInvariantsTest`, `PaymentAndInventoryTest`, `ArchitectureBoundariesTest`. |
| `app/View/payment/success.php` | Fixed bug where `$formatted_pay_date = 'N/A'` unconditionally overwrote the DB order timestamp on COD orders; replaced retired `/orders` link with canonical `/order-lookup` (`Tra cứu đơn hàng`). | `UserJourneysControllerTest:99` (`72/72`) + diff inspection. |

---

## 2. Security, Headers, Cache, PII, Rate-Limit, Upload & SRI (P0)

### Implemented & Verified
- **HTTP security headers (`public/.htaccess`):** Added `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, HTTPS-only `Strict-Transport-Security: max-age=31536000; includeSubDomains` (`expr=%{HTTPS} == 'on' || %{HTTP:X-Forwarded-Proto} == 'https'`), and enforcing `Content-Security-Policy` (`default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://code.jquery.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self' https://provinces.open-api.vn https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'`). Confirmed live on `http://127.0.0.1:28080` across `/`, `/cart`, `/order-lookup`, `/admin/login`, `/api/search`, and SVG assets.
- **Cache policy (`app/Core/Router.php`, `public/.htaccess`):**
  - `Cache-Control: no-store, private` + `Pragma: no-cache` on `/admin`, `/public/admin/index.php`, `/admin/stock`, `/admin/login`, `/sell`, `/cart`, `/checkout`, `/order-lookup`, `/payment/*`, `/webhooks/vnpay/ipn`, `/api/*` (except `/api/search`), `/app/Controllers/admin/*`, `/app/Controllers/payment/*`, `/cron/*`.
  - `/api/search`: `Cache-Control: private, max-age=60`.
  - Static images/SVG (`no-image.svg`, `favicon.svg`): live `Cache-Control: max-age=31536000` (1 year).
- **Rate limiting & brute-force defense:**
  - `app/Controllers/NewsletterSubscriptionController.php`: added DB-backed `rate_limits` check (`newsletter_subscribe`, max 5/IP/10 min, HTTP `429`, fail-closed `503`) using `resolveLogClientIp()`.
  - `app/Models/user/Auth.php`: added IP-level failed-login cap (`login_failed`, `>= 20`/IP/15 min, fail-closed) alongside existing per-email limit (`>= 5`/15 min).
- **PII & CORS hygiene:**
  - `app/Models/user/Auth.php`: replaced `"Failed login attempt for email: $email"` with `'Failed login attempt'` in `user_logs`.
  - `app/Controllers/extra/SearchAPI.php`: removed `Access-Control-Allow-Origin: *` and noisy `error_log("getSearchSuggestions called")`.
  - Confirmed `LogPresentation.php` redacts `email|phone|address` and omits `session|password|token|secret|authorization|cookie`; `GuestOrderLookupService.php` strips phone fields before returning; `create_payment.php:161` logs exception class only.
- **Upload consistency:** `config/config.php:324` `ALLOWED_IMAGE_TYPES` updated to include `'image/webp'`, matching `saveUploadedImage()` (`finfo`, `getimagesize()`, GD re-encode, `is_uploaded_file()`, max 5 MB, max 10000×10000 px, random hex filename, `0644`). Confirmed `public/uploads/.htaccess` and `public/assets/uploads/.htaccess` disable script execution.
- **Verified SHA-384 SRI & external placeholder removal:**
  - Added SHA-384 `integrity` + `crossorigin="anonymous"` to Bootstrap `5.3.0` CSS/JS, FontAwesome `6.4.0` CSS, and jQuery `3.6.0` JS across all live storefront views (`Home.php`, `products.php`, `Product_detail.php`, `categories.php`, `articles.php`, `promotions.php`, `cart/index.php`, `checkout/index.php`, `payment/success.php`, `search_advanced.php`). Live `curl.exe` audit across 9 HTML routes: `missingSri=0` on every route.
  - Replaced `font-awesome/6.4.0/js/all.min.js` (`1,468,161 B`) on `checkout/index.php` with `all.min.css` (`102,025 B`) + SRI (**−1,366,136 B / ~1.30 MiB JS saved on checkout**).
  - Replaced `https://placehold.co` / `flaticon.com` fallbacks with local `public/assets/images/no-image.svg` (`484 B`).
- **Dependency scan:** `composer audit` returned `COMPOSER_AUDIT_OK advisories=0` during full QA.

### Residual Security Risks / Follow-ups (WP-13 & Future)
- `Content-Security-Policy` retains `'unsafe-inline'` for `script-src` and `style-src` due to existing inline `<script>` / `style="..."` handlers across legacy views; moving to nonce/external JS is a post-stage-1 refactor.
- `public/.htaccess` uses `Header set` (not `Header always set`), so non-PHP Apache 4xx/5xx pages may omit added headers unless hardened at vhost/proxy level in WP-13.
- `/payment/create` intentionally has no tight PHP IP rate limit because loopback multi-order QA suites create many orders rapidly from `127.0.0.1`; enforce checkout rate limiting at reverse proxy/WAF in WP-13.
- `public/favicon.ico` was served directly by Apache with `Content-Type: image/vnd.microsoft.icon`, so `ExpiresByType image/x-icon` did not match; add `ExpiresByType image/vnd.microsoft.icon "access plus 1 year"` before WP-13 promotion.
- PHP `session_cache_limiter` causes `/` (public HTML) to emit `Cache-Control: no-store, no-cache, must-revalidate` and issue `PHPSESSID` on GET; acceptable for stage-1 single-node PHP, note before adding CDN HTML caching.
- `public/assets/css/admin-style.css` (`171,766 B`) still loads on `stock`, `coupons`, `admin_logs` (legacy CSS debt, not security).
- Pre-existing untracked `evidence/hero-before.png` was left untouched.

---

## 3. SEO & Canonical Verification

- **Host-header poisoning fixed (`app/View/product/Product_detail.php`):** replaced raw `$_SERVER['HTTP_HOST']` with `getCanonicalOrigin()` for `<link rel="canonical">`, `og:url`, `og:image`, and Schema.org `Product` JSON-LD. Verified live with `curl.exe -H "Host: evil.example.com" http://127.0.0.1:28080/product?id=101` — all URLs emitted `http://127.0.0.1:28080/...`, zero `evil.example.com`.
- **`/robots.txt` (`public/robots.php`):** Disallows `/admin`, `/api/`, `/cart`, `/checkout`, `/order-lookup`, `/payment/`, `/app/`, `/webhooks/`, `/cron/` and publishes canonical `Sitemap:`.
- **`/sitemap.xml` (`public/sitemap.php`):** Valid XML, sends `X-Content-Type-Options: nosniff`, includes `/`, `/products`, `/categories`, `/articles`, `/promotions`, active categories, active products, and published `/articles?slug=...` rows (no retired routes).
- **Per-route metadata (verified live via `curl.exe`):**
  - Public indexable (`/`, `/products`, `/categories`, `/articles`, `/promotions`, `/product?id=101`): `200`, `description=True`, `canonical=True`, `noindex=False`, `favicon=True`.
  - Transactional/private/admin (`/cart`, `/order-lookup`, `/admin/login`, plus `/checkout` via `Wp11HardeningTest`): `noindex, nofollow`, `favicon=True`. (`search_advanced.php`: `noindex, follow`; `articles.php` missing slug & `errors/not-found.php`: `noindex, nofollow`.)
  - `/search?q=tui` returned HTTP `302` (redirects cleanly to canonical `/products?search=...`).

---

## 4. WCAG 2.2 AA Audit & Fixes

### Source-Verified Fixes Applied
- **`app/View/checkout/index.php` & `public/assets/js/checkout.js`:** heading hierarchy fixed (`h1` → `h2` → `h3`); `[data-coupon-empty]` changed from clickable `<div>` to semantic `<button type="button">`; added `<label class="visually-hidden" for="manual-coupon-code">`; modal close `aria-label="Đóng"`; `.toast-container` has `role="status" aria-live="polite" aria-atomic="false"` and toast close button has `aria-label="Đóng thông báo"`; voucher left badge changed from low-contrast orange `#ee4d2d → #ff7337` (~2.7:1 white text) to brand green `#173f32 → #24583e` (>8.5:1); added skip link, `<main id="main-content">`, and `aria-hidden="true"` on decorative icons.
- **`app/View/cart/index.php`:** added skip link + `<main id="main-content">`, changed item & suggestion headings to `h2`, included product title in remove/add-to-cart `aria-label`, added `aria-hidden="true"` on decorative icons.
- **`app/View/green/articles.php`, `app/View/green/promotions.php`, `app/View/product/categories.php`, `app/View/extra/search_advanced.php`:** added `<main id="main-content">` and skip links (`.gh-skip-link` / `visually-hidden-focusable`).
- **`app/View/admin/layouts/AdminHeader.php` + `public/assets/css/admin-shell.css`:** added `.admin-skip-link` and `id="admin-main-content"`.
- **`app/View/payment/success.php`:** added `<main id="main-content">`, `aria-hidden="true"` on decorative icons, and `@media (prefers-reduced-motion: reduce)` disabling `.status-icon` animation.
- **`public/assets/css/admin-orders-revenue.css`:** added `line-height: normal` on `.or-chart select` for vertical centering.

### Live DOM Verification & Open WCAG 2.2 AA Gaps
Live `curl.exe` rendered DOM audit across `127.0.0.1:28080`:

| Route | HTTP | `<h1>` | `<main id="main-content">` | Skip link (`#main-content`) | `missingSri` |
|---|---:|---:|---|---|---:|
| `/` | 200 | 1 | True | True | 0 |
| `/products` | 200 | 1 | True | **False** | 0 |
| `/categories` | 200 | 1 | True | True | 0 |
| `/articles` | 200 | 1 | True | True | 0 |
| `/promotions` | 200 | 1 | True | True | 0 |
| `/product?id=101` | 200 | 1 | True | **False** | 0 |
| `/cart` | 200 | 1 | True | True | 0 |
| `/order-lookup` | 200 | 1 | True | **False** | 0 |
| `/admin/login` | 200 | 1 | True (`login-container`) | False (single form) | 0 |

**Remaining open items before Comprehensive WCAG 2.2 AA signoff:**
1. Add skip links to `/products`, `/product?id=…`, and `/order-lookup`.
2. Re-run live browser verification (built-in `webview_browser` timed out at 60s × 3 on AUIT webview; no browser screenshot/axe/focus/200%-zoom pass completed in this WP-11 turn) covering all storefront + 7 admin routes at 320/390/768/1024/1366/1440px, 200% zoom reflow, keyboard tab order & focus-not-obscured, target size (`>=24×24px`), color/non-text contrast, and axe-core full ruleset.
3. Screen-reader spot-check and representative user usability testing (WP-12).

---

## 5. Locked Numeric Performance, Asset & Cache Budgets

Grounded in actual measured baselines — **WP-05** (`run_all` median `34,834ms`, task `12.412s`), **WP-10** (`demo-final.json` decoded JS/CSS `756,783–757,239 B`, median LCP `388ms`, 320px LCP `1,468ms`, max CLS `0.02644`; isolated QA TTFB after single-PDO fix `/` `45.3–78.6ms`, `/products` `35.0–50.7ms`), and **WP-11** local file sizes measured on 2026-12-23. **Note:** Concurrent browser/curl traffic against dev Apache reproduced `2.89–5.23s` spikes (`/products`, `/articles`); final `AFTER` parity must be measured isolated on WP-12 with the same route/device/network/config protocol.

| Metric | Current Measured Reference | WP-11 Locked Budget (Target / Gate) | Source / Caveat |
|---|---:|---:|---|
| Uncompressed HTML (`/`, `/products`, `/product?id=101`) | `47,039 B` / `43,636 B` / `41,326 B` | `≤ 60 KB` per storefront HTML doc | `curl.exe` WP-11 (2026-12-23) |
| Uncompressed HTML (`/articles`, `/promotions`, `/cart`, `/order-lookup`) | `21.6–24.6 KB` | `≤ 35 KB` per doc | `curl.exe` WP-11 |
| Checkout FontAwesome payload | `102,025 B` CSS (down from `1,468,161 B` JS) | `≤ 120 KB` icon asset on checkout | SHA-384 download WP-11 |
| Local hero image (`hero-lifestyle.jpg`) | `344,859 B` (`2200×1467`) | `≤ 200 KB` target for prod (current `345 KB` exceeds target — optimize to WebP/resize before launch) | File stat WP-11 |
| Local custom JS (`green-home.js` / `green-shell.js` / `checkout.js`) | `9,544 B` / `6,545 B` / `13,353 B` | `≤ 25 KB` each uncompressed | File stat WP-11 |
| Local storefront CSS (`green-home.css` / `green-shell.css` / `green-shop.css` / `articles.css`) | `35.1 KB` / `46.3 KB` / `18.0 KB` / `5.0 KB` | `≤ 50 KB` per stylesheet | File stat WP-11 |
| Legacy admin CSS (`admin-style.css`) | `171,766 B` (loaded on 3 pages only) | No growth; do not add to other routes | File stat WP-11 |
| Isolated sequential server TTFB (`/`, `/products`) | `/` `45.3–78.6ms` (med `54.9ms`), `/products` `35.0–50.7ms` (med `38.3ms`) | `p75 ≤ 200ms` local isolated; `≤ 500ms` staging origin | WP-10 Production Hardening pass |
| Synthetic 4×-CPU LCP (lab) | Median `388ms`, 320px outlier `1,468ms` (`demo-final.json`) | `p75 ≤ 2,500ms` (CWV Good), lab 4×-CPU median `≤ 1,500ms` | WP-10 `demo-final.json`; WP-12 re-measures |
| CLS (lab & field) | Max `0.02644` (`demo-final.json`); 1024px font reflow `0.00278` (`post-sri-cta-final.json`) | `≤ 0.1` (CWV Good) | Field CLS unverified |
| INP (field) | `unknown` (synthetic EventTiming peak `40ms` med / `104ms` max ≠ INP) | `≤ 200ms` (CWV Good) | Measure on staging/RUM |
| Static image/SVG cache TTL | `max-age=31536000` (`favicon.svg`, `no-image.svg`) | `≥ 7 days` unversioned / `1 year` versioned or immutable media | Fix `/favicon.ico` MIME match |
| Sensitive route cache | `Cache-Control: no-store, private` | `no-store, private` on all admin/cart/checkout/order-lookup/payment/API mutation routes | Verified live + `Wp11HardeningTest` |
| Isolated Full QA suite runtime | WP-05 median `34,834ms` (`18/18`); WP-11 `20/20` green | All suites pass (`0` failures, `0` skipped assertions) | `sessionId=06afbe547cbc49cc960e2f9586d234f0` |

**No claim made for:** 60 FPS, field Core Web Vitals / INP, `AFTER` DX speedup vs WP-05, or Production Readiness.

---

## 6. Verification Log

- Worker `php -l` (24 modified/created PHP files), `node --check public/assets/js/checkout.js`, `php tests/fitness_articles.php`: exit `0` (`CHECKS_FAILED=0`).
- Isolated Full QA: `powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget LocalQA`
  - `exit=0`, `sessionId=06afbe547cbc49cc960e2f9586d234f0`
  - `PHP_LINT_OK files=140`, `JS_CHECK_OK files=18`
  - `LEDGER_OK target=LocalQA total=83 parents=20 blocked_external=1 verified=41 verified_staging=41`
  - `SMOKE_OK http=200 tables=30`, `MIGRATIONS_IDEMPOTENT_AND_VERIFIED=OK`, `COMPOSER_AUDIT_OK advisories=0`
  - `RUN_ALL_PASSED suites=20/20` (`Wp11HardeningTest: 86/86`, `UserJourneysControllerTest: 72/72`, `NewsletterSubscriptionTest: 7/7`, `SecurityBoundariesTest: 55/55`, `AuthAndAdminXssSecurityTest: 42/42`, `GuestCartProductionTest: 43/43`, `GuestCheckoutTest: 53/53`, `AdminOperationsTest: 155/155`)
  - `ENV_STOPPED clean=True`
- `git diff --check`: exit `0` (only pre-existing LF/CRLF warnings).
- PM independent diff review + live `curl.exe` verification on `127.0.0.1:28080` (headers, CSP, `Cache-Control`, `/robots.txt`, `/sitemap.xml`, Host-header poisoning on `/product?id=101`, static SVG cache headers, 10-route DOM/SEO/SRI matrix, asset sizes).
- Built-in `webview_browser` verification: **blocked** (`timed out after 1m0s waiting for AUIT webview to fulfill browser action "script"` × 3).
