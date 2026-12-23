# WP-06 intermediate DX task metrics

**Scope:** the locked WP-05 catalog/admin-form task, repeated three times on isolated copies. This is a task-time and visible payload comparison sample, not a broader DX or WP-06 acceptance result.

The identical task was read from `evidence/WP-05/metrics-dx-before-task.txt`. Each start payload reads that task and the same localized source lines from `app/View/admin/manage_products.php:22` and `app/View/admin/stock.php:52`; the next tool call creates copies, applies the same two accessible-name edits, runs PHP lint on both, and checks the names plus retained filter/product bindings. Raw visible start and completion payloads are saved under [`metrics/`](metrics/).

Environment and lock: Windows NT 10.0.26300.0, PowerShell 7.6.9, PHP CLI 8.3.14 with `-n`, `gpt-6-luna` high reasoning, revision `041e65796adf7bdb167d956c927fcb25f83d7a6e`; `composer.lock` SHA-256 `6616BFCEB36EB9E8516761DADAD9634733B2E3C35CE61558DDF7FC9593DDA264`. Source hashes match WP-05: `manage_products.php` `07F8AFD1C5DD28C34AD7471829BF1BB13496F0D6AD1C45BB71971AEA9F108D1C`; `stock.php` `B0AFE7D086F109B5CB1AC5D5E00922846606EBE1EC604D84B2B9F1AE9132EEFB`. Both use the same no-forced-purge cache policy; CLI processes were new while OS/filesystem cache fluctuations were uncontrolled. No DB/network interaction. Runtime files were not modified.

| Trial | Start UTC | End UTC | Elapsed (s) | Start task/source bytes | Check output bytes | Total visible payload bytes | Result |
|---:|---|---|---:|---:|---:|---:|---|
| 1 | 2026-12-22T17:50:41.1868612Z | 2026-12-22T17:50:55.8151676Z | 14.628306 | 2,362 | 270 | 2,632 | lint 2/2; checks 4/4 |
| 2 | 2026-12-22T17:51:05.5916824Z | 2026-12-22T17:51:18.9738799Z | 13.382198 | 2,362 | 270 | 2,632 | lint 2/2; checks 4/4 |
| 3 | 2026-12-22T17:51:26.8592512Z | 2026-12-22T17:51:39.4393019Z | 12.580051 | 2,362 | 270 | 2,632 | lint 2/2; checks 4/4 |
| **Median / min–max** | — | — | **13.382198 / 12.580051–14.628306** | **2,362 each** | **270 each** | **2,632 each** | — |

Compared with the locked WP-05 sample (12.411944 s median; 2,632 visible bytes), this WP-06 sample is **0.970254 s slower** at the median and records the same visible payload bytes. The task, source snippets, edit, checks, output format and cache policy were kept the same. Timing differences are descriptive for these three warm-session runs; cache fluctuations and tool-call latency remain uncontrolled. Hidden system/ambient context is excluded from both samples and not estimated. This sample supports comparison only for the stated task-time and visible-payload method.
