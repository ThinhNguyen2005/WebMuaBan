# WP-09 intermediate DX trial

This repeats the **locked WP-05 task verbatim** three times using the same two-call start/read then copy/edit/lint/check rhythm documented in WP-06. The task adds an accessible name to the catalog filter form and product-specific escaped names to stock save buttons. Each run used fresh disposable copies under the system temp directory, PHP 8.3.14 `-n`, and no DB/network access. Repo runtime files were not edited by these measurement runs.

**Comparison validity:** the repository source has moved since the WP-05/06 lock (worktree HEAD still reports `041e65796adf7bdb167d956c927fcb25f83d7a6e`). Current hashes are `manage_products.php` `14A0E7211F35331E092BFFF2BBAECB5875ED018EADDEEAACBF373610C9CBBC91` and `stock.php` `0E6AD7C5FC564D3F86B8CF96D9023172E361F8193E5993712A78C959BD1028D4`; WP-05/06 locked hashes were `07F8AFD1C5DD28C34AD7471829BF1BB13496F0D6AD1C45BB71971AEA9F108D1C` and `B0AFE7D086F109B5CB1AC5D5E00922846606EBE1EC604D84B2B9F1AE9132EEFB`. Thus task text/tooling/procedure match, but source revision/hash does not. Treat as descriptive intermediate evidence, not a strict same-source comparison.

| Trial | Start UTC | End UTC | Elapsed seconds | Start payload bytes | Check output bytes | Result |
|---:|---|---|---:|---:|---:|---|
| 1 | 2026-12-23T07:59:35.5284707Z | 2026-12-23T08:00:09.3269040Z | 33.798433 | 3,050 | 302 | 4/4 checks, 2/2 lint |
| 2 | 2026-12-23T08:00:22.5844166Z | 2026-12-23T08:00:38.4415993Z | 15.857183 | 3,050 | 300 | 4/4 checks, 2/2 lint |
| 3 | 2026-12-23T08:00:53.0279156Z | 2026-12-23T08:01:09.8120882Z | 16.784173 | 3,050 | 300 | 4/4 checks, 2/2 lint |
| **Median / min–max** | — | — | **16.784173 / 15.857183–33.798433** | **3,050 each** | — | — |

Raw inputs/completions are in `trial-{1,2,3}-{start,end}.txt`. WP-05 task payload is embedded verbatim in each start record; source snippet line numbers reflect current files (`manage_products.php:28`, `stock.php:59`). The first trial had one lint result appended after its initial end record because the second lint output was not captured by the first command expression; its timer ends after that correction and is retained without exclusion.

This is a warm-session, small two-file accessibility edit sample. Cache state and tool latency were not controlled. Hidden system/ambient context is not measured. Source drift limits comparison to WP-05/06.
