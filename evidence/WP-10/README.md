# WP-10 — Motion and progressive enhancement

**Status: in progress.** This checkpoint records the current home and storefront motion implementation and local QA. Performance acceptance remains unresolved; this is not a WP-10 pass or release approval.

## Implementation

- Home hero changes are user controlled; there is no autoplay. Horizontal swipes change slides, vertical swipes continue scrolling. A short GSAP timeline coordinates heading and supporting copy; rapid changes kill the prior timeline. Reduced motion clears in-flight inline properties. Scroll reveals use `immediateRender: false`; the content stays visible if scripts or GSAP fail.
- Marquee motion and its pause control are enabled only after the home script runs and when reduced motion and Save-Data are off. Without JavaScript, the marquee is static and its pause control is hidden.
- Home and catalog motion use existing GSAP core and ScrollTrigger only. No plugin or dependency was added. Desktop-only image parallax is omitted on mobile, reduced-motion, and Save-Data conditions.

## Browser behavior

Chrome QA used the fresh demo with CPU throttling set to 4x, viewport height 850px, and widths 320, 360, 390, 768, 1024, 1440, and 1920px. Each run loaded the page, tabbed through the hero, used Next, and scrolled four wheel steps.

- Seven-width runs: [before](demo-before.json), [after](demo-after.json), [repeat](demo-repeat.json). All report no horizontal overflow; maximum CLS is 0.02646 before and 0.02644 after.
- Interaction stress: [84 rapid slide changes](stress.json) remained stable. [Page checks](pages.json) include 28 viewport/route checks with no overflow. [Navigation checks](navigation.json) record 12/12 rapid keyboard navigation open/Escape checks and swipe results: `-70/-180` scrolls without changing slides; `-185/-5` advances. [Cart interaction checks](interaction-check.json) are separate evidence.
- Lifecycle checks in [lifecycle.json](lifecycle.json): resizing twice kept home ScrollTrigger counts at 6/8 (390/1440px) and catalog at 8/8; a live reduced-motion switch removed all home triggers and restored heading opacity to 1; Save-Data left home trigger counts at zero. The [390px mobile cart CSS check](interaction-check-mobile-css.json) records reduced motion and no horizontal overflow.
- [Reduced-motion and normal-motion pairs](paired.json) cover 390px and 1440px in reduced/on/on/reduced order. Long-task counts were 35 with reduced motion and 36 with normal motion, which does not show clear motion attribution.
- [Mobile fallback](fallback-mobile.json) covers static content without JavaScript and reduced motion. [390px](demo-trace-390.json.gz) and [1440px](demo-trace-1440.json.gz) Chrome traces include filmstrips; final views are [390px](final-390.png) and [1440px](final-1440.png).

## Performance evidence and limits

The same refreshed demo data and run protocol were used for the three seven-width measurement sets. Aggregated decoded JS/CSS bytes were 752,445 before, 756,195 after, and 756,190 on repeat. Median LCP was 312ms before, 700ms after, and 712ms on repeat. Long tasks totaled 14, 64, and 56. Median page-peak event timing was 32ms, 120ms, and 136ms; worst observed values were 80ms, 296ms, and 200ms. These local synthetic results are noisy and do not establish a performance improvement.

Frames with requestAnimationFrame gaps above 50ms, including startup, were 24/1,805 before, 85/1,178 after, and 74/1,352 on repeat. These counts do not establish 60 FPS. There is no field INP or field Core Web Vitals evidence. Bundle size, LCP, long-task, event-timing, and frame-gap results remain open performance concerns.

The 390px Chrome trace contains a 127ms Layout event (558/560 dirty nodes) after font requests and a 72ms Layout event (543/573 dirty nodes) inside a `gsap.min.js` animation-frame callback. The 1440px trace has no Layout event over 25ms. These observations do not establish attribution to GSAP or a causal performance defect.

[demo-final.json](demo-final.json) records an additional fresh-demo seven-width 4x CPU run after later edits. Decoded JS/CSS bytes were 756,783 at widths 320–1440 and 757,239 at 1920. Across the seven records, median LCP was 388ms, aggregate long tasks were 24, median per-width peak event timing was 40ms (maximum 104ms), and 35 frames had requestAnimationFrame gaps above 50ms across 1,663 samples. Maximum CLS was 0.02644. The 320px LCP was 1,468ms; the median does not hide that outlier. This is a separate later capture, not a replacement or direct same-data comparison for the earlier before/after/repeat series. The results remain local synthetic measurements and do not establish 60 FPS, field INP, or field Core Web Vitals. Performance acceptance remains unresolved and WP-10 is still in progress.

## Historical captures

The earlier [before.json](before.json), [after.json](after.json), [390px Chrome timeline](chrome-390.json.gz), and [1440px Chrome timeline](chrome-1440.json.gz) are retained as historical evidence. Their before/after demo data differed, so those values must not be compared with each other or substituted for the same-data series above.

## Motion hardening pass — 2026-12-23

- Unified GSAP `3.12.5` and `ScrollTrigger` onto `https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/` with `defer`, `crossorigin="anonymous"`, and verified SHA-384 SRI in both `app/View/Home.php` and `app/View/product/products.php` (replacing `cdn.jsdelivr.net` on Products so Home → Products shares one cached asset):
  - `gsap.min.js`: `sha384-g4NTh/Iv5PPU4xPyhEWqPcwtNXOvdaDI8LLnyYfyNZOjKJeYQyjzQ9X5275eBjpt`
  - `ScrollTrigger.min.js`: `sha384-Z3REaz79l2IaAZqJsSABtTbhjgOUYyV3p90XNnAPCSHg3EMTz1fouunq9WZRtj3d`
- Hardened `public/assets/js/green-home.js`:
  - Removed the above-the-fold `.gh-hero-copy` `ScrollTrigger` `fromTo` block to eliminate the startup `1 → 0.88 → 1` dip and unnecessary startup layout reads.
  - Added `clearProps: "transform,opacity"` to the remaining scroll-reveal `fromTo` animations (`[data-reveal-stagger]` / `.gh-criteria` / `.gh-promotions` / `.gh-products` and `[data-feature-title]`).
  - Added dynamic `isSaveData()` check (also used in hero slide transitions) and wrapped `ScrollTrigger` `gsap.matchMedia()` setup in `syncScrollMotion()` listening to `navigator.connection?.addEventListener?.("change", syncScrollMotion)` so toggling Save-Data ON reverts/clears ScrollTriggers live and toggling OFF re-initializes once without duplicate triggers.
  - Preserved user-controlled hero swipes, keyboard controls, reduced-motion handling, marquee pause control, and no-JS visibility.
- Hardened `app/View/product/products.php` inline `ScrollTrigger.batch` script:
  - Added `clearProps: "transform,opacity"` to the reveal `fromTo`.
  - Gated setup on `navigator.connection?.saveData !== true` with a live `navigator.connection?.addEventListener?.("change", syncMotion)` listener that reverts `motion` when Save-Data turns ON and avoids duplicate triggers when turned OFF.
- Hero LCP and CLS hygiene in `app/View/Home.php`:
  - Added `<link rel="preload" as="image" href="<?= $e($imageUrl("hero-lifestyle.jpg")) ?>" fetchpriority="high">` in `<head>`.
  - Added `width="2200" height="1467"` on the hero `<img>` (verified natural image dimensions `2200×1467`). Confirmed `public/assets/css/green-home.css` applies `width: 100%; height: 100%; object-fit: cover;` to `.green-home .gh-hero-art img` and `.green-home .gh-hero-slide img` (with `object-position` rules on slide images and no overriding `height: auto`), so the explicit attributes do not distort aspect ratio.
  - Changed below-fold article images from `loading="eager" fetchpriority="low"` to `loading="lazy" decoding="async"`.
- Verification:
  - `php -l` (`D:\wamp64\bin\php\php8.3.14\php.exe`) passed on `app/View/Home.php` and `app/View/product/products.php`.
  - `node --check public/assets/js/green-home.js` and extracted inline `<script>` check for `app/View/product/products.php` exited `0`.
  - `powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget LocalQA` → exit `0`, `PHP_LINT_OK files=136`, `JS_CHECK_OK files=18`, `SMOKE_OK http=200 tables=30`, `MIGRATIONS_IDEMPOTENT_AND_VERIFIED=OK`, `COMPOSER_AUDIT_OK advisories=0`, `RUN_ALL_PASSED suites=18/18` (`AdminOperationsTest` `155/155`, `ProductionQualityTest` `62/62`, `UserJourneysControllerTest` `71/71`, `FunctionalFlowsTest` `46/46`, `RetiredRoutesTest` `96/96`), `sessionId=f7f32ba84bc849e8a5e99936df6732eb`, `ENV_STOPPED clean=True`.
- Limits and open gates: historical 7-width / 4x-CPU captures above remain unchanged and were not overwritten. No new browser trace was captured in this pass; field CWV, 60 FPS, and WP-10 performance acceptance remain open pending fresh browser trace verification.


## Post-SRI browser recheck — 2026-12-23

A fresh 4× CPU Chrome run used 850px height and seven widths. Each fresh context loaded Home, tabbed to Next, pressed Enter, then scrolled four wheel steps. See [post-SRI metrics](post-sri-metrics.json), [Save-Data toggle runs](post-sri-toggle.json), [reduced-motion recheck](post-sri-recheck.json), and compressed [390px](post-sri-390.json.gz)/[1440px](post-sri-1440.json.gz) traces.

- No horizontal overflow occurred. The 390px trace has one 404 for `/favicon.ico`; other widths report no resource errors.
- The Save-Data property/event simulation exercised off→on→off→on→off at 390px and 1440px for Home and Products. Counts returned to zero while enabled and returned to baseline when disabled, with zero recorded JS errors.
- The post-SRI metrics report raw cumulative layout shift totals, not session-window CLS. At 1024px the value is 0.11548 and needs investigation. The 390px LCP 6,244ms is also high; the separate retest measured TTFB 5,227ms and hero resource timing 5,236–5,257ms. Do not attribute this delay to motion from these runs alone.
- EventTiming peak uses the harness threshold of 16ms; it is not INP. Captures overlapped other QA work, so timing values are not comparable with the earlier before/after/repeat or demo-final series.
- On 390px Home, reduced motion showed five triggers at the initial 500ms check but zero at 2,500ms; the later [recheck](post-sri-recheck.json) shows the settled zero-trigger state. Keep this asynchronous settling behavior visible in follow-up checks.

These rechecks support behavior observations only. Performance acceptance, field CWV, 60 FPS and motion-release gates remain open.

### CTA font-loading follow-up at 1024px

A 1200ms WOFF delay reproduced a transient Home hero CTA reflow: height 103→56→103px and y-position 215→238→213px. The intermediate `post-sri-cta.json` also recorded a 64px moved link; treat it as a real transient observation, not a stable final layout. Final CSS stacks hero CTAs naturally from 701px through 1200px. In `post-sri-cta-final.json`, CTA height stayed 103px through font/slide swaps and the run's raw cumulative shift total was 0.00278 (not session-window CLS or field CLS); both anchor targets remained present. Live resize across 390, 701, 768, 1024, 1200, 1201 and 1440px showed no horizontal overflow. This narrows the 1024px follow-up but does not close general layout/performance acceptance.

## Production hardening pass — 2026-12-23

- Isolated sequential TTFB check (reference measurement prior to this pass): `/` measured `43.5–72.3ms` across 10 sequential runs and `/products` measured `37.3–53.0ms`, contrasting with the earlier contended `5,227ms` outlier.
- Single-PDO reuse fix: added `Database::adoptConnection(PDO $pdo)` in `app/Core/Database.php` and invoked it from `config/config.php` so each HTTP request opens one PDO connection instead of two.
- `/favicon.ico` 404 fix: added `public/assets/images/favicon.svg`, generated a real 32×32 PNG-inside-ICO `public/favicon.ico` via PHP GD, registered `/favicon.ico` (`POLICY_PUBLIC`) in `app/Core/Router.php`, and linked the SVG favicon in `Home.php`, `products.php`, and `AdminHeader.php`.
- Production guest cart hardening (zero schema migration): added `app/Services/GuestCartTokenService.php` (HttpOnly, SameSite=Lax 30-day cookie; SHA-256 hash stored in `carts.guest_token`), updated `CartController`, `GreenHeader`, `create_payment`, `CartModel`, and `CheckoutOrderService` to eliminate passive-GET cookies/rows and refresh `carts.updated_at` on mutations, and added `app/Cron/cleanup_guest_carts_cron.php` (`/cron/cleanup-guest-carts`).
- Limits: this does not establish field Core Web Vitals, 60 FPS, fresh 4×-CPU trace acceptance, or Production Readiness. WP-10 remains `in progress` and WP-11 remains `pending` until remaining release gates are verified.