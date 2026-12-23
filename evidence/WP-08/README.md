# WP-08 — Guest checkout and COD evidence

**Status: local WP-08 integration passed on `041e657` plus local candidate.** This is a local integration result, not release approval or production readiness. Evidence used the isolated `wp07_browse_qa` candidate at `http://127.0.0.1:18080` (DB port `13307`). Payment initiation is COD-only; VNPay is deferred.

## Verified journey and states

| Journey / state | Evidence | Result |
|---|---|---|
| Guest cart → checkout, 390px | [checkout-390.png](checkout-390.png) | Form and summary rendered without horizontal overflow; recipient autofill tokens checked in markup. This confirms browser-recognized tokens, not saved device profile data. |
| Submit → simulated aborted first success response → retry with same key and fields | [confirmation-390.png](confirmation-390.png) | Retry returned the same order; no duplicate order or second stock/coupon consumption. Customer input remained available through retry. |
| Confirmation copy fallback, 1440px | [copy-fallback-1440.png](copy-fallback-1440.png) | Mobile copy succeeded. Desktop clipboard permission was denied and `execCommand` returned false; manual selection/copy fallback was shown. Mobile contact link is hidden. |
| Guest order lookup | Isolated browser run | Wrong phone returned a generic no-match response. Correct phone returned order/payment state only. |
| Admin visibility and persisted fields | Isolated QA admin | Admin saw QA order `ORD-20261223012733-E42DFA0B4C`, COD pending, exact QA shipping details, and customer notes separately from the address. |
| Guest checkout replay preserves next checkout state | Final full suite | GuestCheckout 53/53, including replay returning the same order while preserving the newer cart key and coupon. |
| Full regression | Final full suite | `tests/run_all.php` 18/18 suites passed. Earlier targeted counts: AdminOperations 69/69; OrderPaymentInvariants 62/62; PaymentAndInventory 42/42; UserJourneysController 71/71. |
| Adjacent admin image rollback regression | Chrome + aborted/invalid request checks | Admin edit ID 22 cancel kept the original image (`naturalWidth` 600) and cleared the file input; aborted POST then reload retained the same image source; invalid image POST returned 4xx and rolled back. |

## Limits and deferred checks

- Idempotency is scoped to the same server session. The bounded session map retains at most ten checkout keys; this is not cross-session recovery.
- VNPay initiation and real gateway behavior are not part of WP-08 acceptance. Existing callback code remains dormant and is not evidence of gateway readiness.
- Device-saved autofill data was not tested. Desktop manual clipboard fallback could not write to the clipboard in this environment, though the fallback UI appeared; mobile copy succeeded.
- Test counts above are the reported isolated candidate results. The QA database/configuration is required to reproduce them; no production data was used.

## Rollback

Stop checkout promotion and route traffic to the previous stable checkout or maintenance state. Preserve existing orders and payment records; reconcile inventory and coupon consumption before retrying any interrupted operation. Do not delete or reverse committed QA/production order data as a code rollback step. Keep the current candidate and artifacts for diagnosis.

## Gate record

PM confirmed the local WP-08 integration gate passed on `041e657` plus local candidate. Production release gates remain separate; this evidence does not authorize release.
