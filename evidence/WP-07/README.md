# WP-07 — Catalog and content slice evidence

**Status:** passed for the reviewed WP-07 catalog/content scope. PM verified the browser and isolated QA results below. Six Axe rules had no violations after the badge fix; this is a limited check, not a comprehensive WCAG 2.2 AA audit. WP-06 passed its reviewed local intermediate gate; hosted CI remains unverified. Keep WP-01 scope, WP-02 journey decisions, WP-04 approved direction and WP-06 boundaries in force.

## Per-slice record

For each catalog/content slice, add a short dated subsection with:

- **User outcome and scope:** route/view and the smallest complete behavior delivered; note explicit exclusions.
- **Revision and files:** tested revision plus changed source, view, asset, route and test paths. Record candidate hashes when reviewing a working tree.
- **Data and policy:** relevant shape/fixture, read/write behavior, authorization and CSRF checks where applicable; state how production data was avoided.
- **Verification:** exact commands and results, targeted regression rationale, and browser route/viewport checks for visible changes. Record keyboard/focus, responsive behavior, loading/empty/error states and loaded/versioned assets when relevant.
- **Issues and decision:** failures, limitations, retests, rollback point, and pass/blocked decision with reviewer/date.

Link raw logs, captures and reports rather than copying large outputs here. Never claim a test, browser check or hosted CI run without its actual result. Keep catalog read-only where the approved slice is read-only; do not introduce checkout/payment scope here. Preserve existing server-side authorization and CSRF requirements for any mutation.

## Verified operator checkpoint — slices 1–5

PM checked the storefront in Chrome against the QA database at `localhost:18080`. The initial checkpoint observations were extended through the final browser and regression review below.

1. **Shared header and navigation:** search for “Dream” reaches the matching catalog results; Escape returns focus to the search trigger. Menu opens and cart interaction works.
2. **Server-backed cart:** adding a product from detail changes the visible cart count from 0 to 1 through `POST /api/cart`; the item remains in the cart on the detail page. This records the observed QA behavior only; checkout acceptance belongs to WP-08.
3. **Home page and approved direction:** the responsive hero was refined with an inset and light sage treatment against the approved prototype.
4. **Catalog card and grid:** product card/grid display server-provided price and availability status.
5. **Search, filters, sort and return navigation:** “Dream” shows one available product by default; explicitly setting `in_stock=0` adds an unavailable active product. Initial F-12.1 testing caught an incorrect default; it was corrected and the corrected behavior was browser-checked. Sorting price ascending with `min_price=1000`, moving to page 2, opening a detail page, then using Back retained the URL and selected filters.

## Final browser and regression verification

- PM checked seven pages/states at 320, 390, 768, 1024 and 1440px with no horizontal overflow. Home hero layout was responsive; cards do not expose marketplace condition controls. Catalog filters, pagination and back navigation behaved as recorded above.
- Item `22` (`160000`, quantity 1) was available and addable. Item `15` was active with zero quantity, displayed “Hết hàng” and had no buy action. Inactive item `18` returned 404.
- Broken image responses on card and detail showed fallback content. An invalid price range showed an inline error. A simulated failed add showed retry; retry succeeded and cart count became 1. Empty promotions and articles states were checked.
- At 1440px, six selected Axe rules reported no violations after the badge fix. This does not establish full WCAG AA conformance.
- Isolated QA database `wp07_browse_qa`: `FunctionalFlowsTest` 46/46 (including the main span price corrected to 490000 after a stale fixture was found), `UserJourneysControllerTest` 71/71, `ProductionQualityTest` 62/62, `GuestCheckoutTest` 31/31, and final `tests/run_all.php` 18/18 suites.
- Browser captures: [home 390](home-390.png), [home 1440](home-1440.png), [catalog 390](catalog-390.png), [catalog 1440](catalog-1440.png), [detail 390](detail-390.png), [detail 1440](detail-1440.png), [promotions 390](promos-390.png), [promotions 1440](promos-1440.png).

## Operator notes for maintenance

- Continue from the QA setup at `localhost:18080`; keep fixture data isolated from production.
- Recheck default search results separately from explicit availability filters. Include F-12.1 when changing this behavior so an omitted filter cannot silently become “include unavailable.”
- For every list/detail change, verify URL, selected filters and Back navigation together. Check server-rendered price/status against the actual QA fixture.
- Keep the hero responsive and aligned with the approved inset/light-sage direction; recapture mobile and desktop when it changes.
- Keep cart evidence at the cart boundary; hand checkout, repricing, payment and order lifecycle acceptance to WP-08.
