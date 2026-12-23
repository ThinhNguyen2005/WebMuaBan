# WP-06 — Foundation, component library and CI

## Current checkpoint

**Status: passed.** PM verified the intermediate gate in a detached Git worktree at candidate `041e65796adf7bdb167d956c927fcb25f83d7a6e`; all five candidate file SHA-256 values below matched. The read-only `/articles` pilot uses scoped design tokens and component styling under `.wm-articles` in `app/View/green/articles.php` and `public/assets/css/articles.css`. A narrow shared-header adjustment is in `public/assets/css/green-shell.css`; CI invokes `tests/fitness_articles.php` from `.github/workflows/ci.yml`.

The accepted architecture decision and locked scoped `BEFORE` are documented in [WP-05](../WP-05/README.md). Baseline anchors include 33 mapped modules, two conditional cycles and dependency depth 1; agent task median 12.411944 s with 2,632 visible context/task bytes; and three fresh QA DB pairs with 69/69 targeted checks and 18/18 full-suite suites passing. The corresponding QA medians are 3,798 ms and 34,834 ms. These are the comparison baseline, not WP-06 results.

WP-05's Chrome sample has 21 route/viewport samples and 143 assigned matched-rule overlap units. They are CSS declaration overlaps, not a count of user-visible defects. Pilot captures are available for [390px](articles-390.png) and [1440px](articles-1440.png). The 320px recheck is complete. Three paired target/full-suite timing samples are recorded in [qa-intermediate.txt](qa-intermediate.txt). Hosted CI clean-checkout behavior was not independently verified; this is an evidence limitation, not a newly added GitHub gate.

## Verified pilot results

- Local CI fitness command `php -n tests/fitness_articles.php`: positive and negative fixture cases verified. Workflow now includes the presentation fitness command.
- `ProductionQualityTest`: **62/62**; `RetiredRoutesTest`: **96/96**; `ArchitectureBoundariesTest`: **72/72**. Isolated PHP real-template check verified the empty state.
- Browser routes: article list/detail returned 200 and a missing article returned 404 at 320, 390, 768, 1024 and 1440px, without overflow. At 320px the menu and cart opened; the shared header was also checked on home, products and promotions. Keyboard focus and Enter activation were verified. Axe-core checked five rules on the main article page at 1440px only; this is a limited subset, not a comprehensive WCAG audit.
- In `green-shell.css`, the width-up-to-340px header rule constrains the shared `body:has(.green-header)` storefront header grid/actions. PM checked it on `/`, `/products`, `/articles` and `/promotions` at 320px. The body-margin reset is scoped to the article page. The 320px check passed for the article page plus menu/cart interactions and the listed shared-header routes.
- CSS overlap probes are in [articles-css-probes.json](articles-css-probes.json). They count the first `h1`, header, button, link and article probe against same-origin stylesheet declarations active at each media width; imports are excluded. The article detail slug was held unchanged. Counts at 1440/1024/390px are 3/3/7 versus WP-05's 4/4/8 for these probes (sum 16→13). This bounded article probe comparison is not extrapolated to the global 143-unit WP-05 inventory.
- Source diff review found no new `require`, `include`, `->` or `::` dependencies. Codebase Memory marks the PHP template unusable; WP-05's PHP module graph metrics are carried forward because the pilot adds no PHP module edge. No new business rule was introduced; the template change is one view within one existing module.

## Revision and file hashes

Repository HEAD during evidence capture: `041e65796adf7bdb167d956c927fcb25f83d7a6e`. These SHA-256 values are for the exact current working-tree contents; the files are uncommitted and may change.

| File | Working-tree SHA-256 |
|---|---|
| `.github/workflows/ci.yml` | `0C34E10FCF8EDE9CDE265E3E4780A21BBB6D53EE90EBDE1A9823BCAE52016CCA` |
| `app/View/green/articles.php` | `A8B9567635D80A5C4813EF248B07D1B63BE1E14E9EF9D2134F2160961D1CC25C` |
| `public/assets/css/articles.css` | `2A8BD453928E302D2FE1B897757A816571936BB491F87D1E705CB54C5B80AF78` |
| `public/assets/css/green-shell.css` | `2EB72EF7B97B9C18C1E49481F0A4B1526698729C07AF8496FA12F93E621658BE` |
| `tests/fitness_articles.php` | `C9A29A74A1CF7F9E0F441050DFE27EDCF61656A170353244A204A70343540F2E` |

The same locked task-time/visible-payload comparison is recorded in [metrics-report.md](metrics-report.md): WP-06 median 13.382198s (**+0.970254s**) and 2,632 visible bytes (unchanged) versus WP-05 12.411944s and 2,632 visible bytes. Two files and one module were touched by the same isolated task sample. Fresh QA DB pair medians are 3,962ms for AdminOperationsTest (69/69 each) and 33,698ms for run_all (18/18 each), from [qa-intermediate.txt](qa-intermediate.txt). Treat timings as repeatability data, not a speedup claim.

## Pilot boundaries and acceptance

- Keep `/articles` read-only and isolate page styling under `.wm-articles` in the two files above; the narrow shared-header exception is route scoped in `green-shell.css` and passed the sampled 320px checks.
- Do not bring checkout mutation or payment initiation into the pilot. COD-only payment changes and direct server-side rejection of new VNPay initiation belong to the future WP-08 cutover, while existing payment-history callback controls remain protected.
- Keep WP-04 PO design approvals and production release gates intact. Pilot/browser evidence does not substitute for production readiness or release approval.
- Acceptance still requires the plan's positive/negative CI fixtures, boundary and CSS checks, test-selection rationale, targeted caller checks, responsive and keyboard behavior, empty/error states, effective asset versioning, retired-route regression checks, and same-protocol WP-06 intermediate measurement.

## Intermediate gate verification

- In the detached worktree at the candidate revision, `composer install --no-dev` completed offline from the lock file. PHP lint covered 135 tracked PHP files plus fitness checks; JavaScript lint covered 16 files. Positive and negative article fitness cases passed.
- `tests/run_all.php` passed **18/18 suites** against fresh isolated QA database `wp06_iso_review`. The isolated worktree had a clean Git status after verification.
- Chrome checks at 390px and 1440px returned 200 for `/`, `/products` and `/promotions`; Bootstrap remained loaded on those legacy routes and no horizontal overflow was observed. `/articles` used isolated, versioned `articles.css` without Bootstrap. Temporarily removing the candidate in the isolated worktree restored the green-shell stylesheet on `/articles`; reapplying it restored `articles.css?v=...` and a 200 response.
- The CSS probe result remains limited to five article probes at three widths (16→13 overlap units). The locked DX task sample was 13.382198s versus 12.411944s baseline, with visible bytes unchanged at 2,632. It does not show a DX speedup.
- Hosted CI was not run; these are local clean-worktree results, not a hosted CI claim. WP-06 passed the reviewed local gate with that limitation recorded.
