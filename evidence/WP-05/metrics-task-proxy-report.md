# WP-05 metrics — evidence-only task proxy

**Status:** partial evidence only; WP-05 remains `in_progress`. The three timed actual edit-through-check trials below supersede the earlier in-memory check as the task proxy. They are a bounded local agent warm-session timing sample, not an end-to-end benchmark or the locked `BEFORE` baseline required by the WP-05 protocol.

## Historical synthetic check (superseded for task timing)

- Command: `powershell -NoProfile -ExecutionPolicy Bypass -File evidence/WP-05/metrics-task-proxy.ps1`
- Repetitions: 3, same process/script invocation; script uses `Stopwatch` around reading the two listed source files and six deterministic string checks.
- Proxy task: simulate two small form changes in memory: add an accessible name to the catalog filter form and the admin stock-save button. Check anchors, retained filter/product binding, and source fingerprints. This is a mechanical synthetic diff check, not an actual code change or completed human/agent task.
- Files read per run: `app/View/admin/manage_products.php` and `app/View/admin/stock.php`; total bytes read across both per run: 15,076. The script reads both again to verify SHA-256 source fingerprints remain unchanged; `BytesRead` records the initial source pair only.
- Files changed by proxy: 0 app files; 0 app bytes. Simulated in-memory changes add 75 UTF-8 bytes across the two transformed strings. Checks passed: 7/7 each run.
- Raw rows: [metrics-task-proxy.csv](metrics-task-proxy.csv); runnable script: [metrics-task-proxy.ps1](metrics-task-proxy.ps1).

| Run | Elapsed (ms) | Bytes read | App files changed | Checks |
|---:|---:|---:|---:|---:|
| 1 | 19.661 | 15,076 | 0 | 7/7 pass |
| 2 | 1.574 | 15,076 | 0 | 7/7 pass |
| 3 | 0.783 | 15,076 | 0 | 7/7 pass |
| **Median / min–max** | **1.574 / 0.783–19.661** | — | — | — |

The first run includes process/JIT or filesystem warm-up effects; with only three runs the large spread is visible and should not be interpreted as task speed. This measures script execution, not task start-to-finished-diff time, tool/agent context bytes, correctness of an actual persisted diff, or user productivity. No app files are staged/edited by the measured checks; the script writes only this evidence CSV.

## CSS/browser sample supplied by PM

This is a bounded observation sample supplied by PM from Chrome **159.0.8154.108**, normal network, localhost QA, height 880 CSS px. Horizontal overflow observed was `0px` for widths 390, 600, 601, and 1440 on `/promotions`, `/products`, `/product?id=348`, and `/admin/login`. Reported H1 computed font sizes at those widths respectively:

| Route | 390 | 600 | 601 | 1440 |
|---|---:|---:|---:|---:|
| `/promotions` | 42px | 42px | 42px | 72px |
| `/products` | 34px | 34px | 34px | 48px |
| `/product?id=348` | 34px | 34px | 34px | 56px |
| `/admin/login` | 30px | 38px | 38px | 38px |

At 1440px, `/admin/stock` and `/public/admin/index.php?page=products` report main H1 `AdminRoboto 28.8px`; `.stock-save` 13px (noted utility/style difference at `admin-products.css:77`); `.catalog-primary` 16px. The sample notes `storefront-type.css:21` selector `body:has(.green-header) :is(h1,h2,h3)`. It does **not** provide enough selector/cascade/computed-style evidence to assign a global CSS conflict count; WP-05 conflict metric remains `unknown` pending full audit. WP-00 `/promotions` overflow 24px at 390px under CDN pending state remains a separate known observation, not erased by this later localhost sample.

## PM-supplied targeted/full test timing sample

PM supplied three paired runs from one warm QA session: PHP 8.3.14, Apache on port 18080, MySQL on 13307, database `muabandocu_guest_qa`, persistent test fixtures with no `ResetDb`. Command pattern used `D:/wamp64/bin/php/php8.3.14/php.exe -n -c .agents/remediation/.runtime/php-qa.ini tests/{AdminOperationsTest,run_all}.php`, environment loaded through the project-qa `run-qa.ps1`. Logs were transient at `$env:TEMP/wp05-{AdminOperationsTest,run_all}-{1,2,3}.log` and are not preserved artifacts.

| Suite | Three elapsed times (ms) | Median (ms) | Result |
|---|---|---:|---|
| `tests/AdminOperationsTest.php` | 3,754 / 3,801 / 3,825 | 3,801 | 69/69 each run |
| `tests/run_all.php` | 35,114 / 33,974 / 33,031 | 33,974 | 737 pass, 18/18 each run |

These are PM-reported measurements, not independently rerun here. Persistent fixtures accumulated; no controlled fixed seed/reset was used. Treat as a warm-session local timing sample, not a comparable baseline until environment/data reset and raw logs are retained.

## Pending evidence and limits

- No QA server or test suite was run by this worker; the PM-supplied suite timings above were not independently rerun.
- The timed proxy records one same-agent task sample and does not freeze a baseline revision/environment, controlled cache state, context bytes, or DB seed. It cannot establish general productivity or complete WP-05 task-time, graph, CSS-conflict, or test timing baselines.
- No app source, schema, assets, runtime configuration, or tests were changed.

## Historical unmeasured warmup trial (superseded by timed trials)

I completed one real edit-through-check trial on isolated copies under `%TEMP%\wp05-agent-835084633e3a4b738402a25ec1ef2b74`; repo runtime files were not edited. The task was to add an accessible name to the catalog filter form and a product-specific accessible name to each stock save button. The sample diffs are preserved in that unique temp directory. Source pair read: 15,076 bytes. Copy after edits: 15,204 bytes (delta +128 bytes). Both changed copy files passed PHP syntax checks with PHP 8.3.14; the CLI emitted startup warnings because extension paths were unavailable, but the linter completed. No targeted behavior test was identified or run. One attempted lint with `php` on PATH failed because PHP was not on PATH; rerunning the project PHP binary completed.

This earlier trial was unmeasured and is retained as the warmup sample only. It is superseded for task timing by the three measured repetitions below.
## Timed actual paired accessibility trials

Execution conditions: gpt-6-luna, high reasoning; same agent and tool workflow for all repetitions. Runtime used for lint: PHP 8.3.14 with `-n`.

Repeat recipe: prepare a fresh copy of `manage_products.php` and `stock.php`; start timestamp with PowerShell `Get-Date -Format o`; manually add `aria-label="Lọc sản phẩm"` to the catalog filter form and an escaped product title in the stock save button accessible name; run PHP lint on both files and check both names plus retained filter/product bindings; record end timestamp with `Get-Date -Format o`. The three measured trials below followed this recipe, after one unmeasured warmup trial. All six lint invocations and all three targeted checks passed. The first trial included a PowerShell parser error in the check command, which was corrected and rerun inside the same measured interval; its longer duration reflects this recovery. No test suite or browser check was run.

Timestamps were captured with Get-Date -Format o; elapsed values are end minus start in local time. These are warm-session repetitions after the unmeasured warmup. Timers start immediately before the edit operation and end after lint and targeted check. Source reading/copy preparation is excluded, so these timings are not end-to-end task times. Each source pair was 15,076 bytes (6,732 + 8,344); each trial changed 128 bytes total (+32 in the filter view, +96 in stock view), across two copied files. Original repo files changed: 0.

| Trial | Start (UTC+07) | End (UTC+07) | Elapsed ms | Result |
|---:|---|---|---:|---|
| 1 | 2026-12-22T20:33:33.2929801+07:00 | 2026-12-22T20:34:11.5560765+07:00 | 38,263.096 | lint 2/2; targeted check pass; corrected shell check syntax during trial |
| 2 | 2026-12-22T20:34:18.1442381+07:00 | 2026-12-22T20:34:44.5608255+07:00 | 26,416.587 | lint 2/2; targeted check pass |
| 3 | 2026-12-22T20:34:50.9647413+07:00 | 2026-12-22T20:35:17.0215092+07:00 | 26,056.768 | lint 2/2; targeted check pass |
| **Median / min–max** | — | — | **26,416.587 / 26,056.768–38,263.096** | — |

Source SHA-256: manage_products.php A8394938BB5703974E6E6F7D02881DE262912E1A77879DD71E0050DC61790A0E; stock.php B0AFE7D086F109B5CB1AC5D5E00922846606EBE1EC604D84B2B9F1AE9132EEFB. All three sample copies had the same changed-file hashes: manage_products.php A5C75CE31B804B2D44872DDB7648D7C2569AD0C1A96FC6E301191547F667FA43; stock.php 0F28895AFF5FA7AA9BB1CA0DA2E088B2D18413D408819858AAA53B2FA3288162. Scratch diffs and start/end timestamp files are preserved at %TEMP%\wp05-agent-835084633e3a4b738402a25ec1ef2b74\trial-{1,2,3}.

This is a small same-agent local task sample, not a general productivity benchmark. Tool-call latency, filesystem cache, and the one recovered command error affect timing; copies were prepared outside measured intervals. The 128 changed bytes are exact file-size deltas, not a measure of all tool context or reasoning cost. WP-05 remains in_progress; other baseline evidence remains pending.
