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

## Locked DX `BEFORE` protocol disposition

Revision observed for this review: `041e65796adf7bdb167d956c927fcb25f83d7a6e` (`git rev-parse HEAD`). This is a recorded revision identifier only; it is not proof that the historical timed trials above ran against this revision. The worktree also had unrelated modifications in `evidence/WP-03/README.md`, `evidence/WP-03/system.html`, `plans/MASTER_PLAN.md`, and untracked `evidence/WP-04/` when reviewed; these were left untouched.

The existing three timed trials are retained unchanged. Their raw table records elapsed time and copied-file size delta, but omits the time spent reading the task/source and the actual context payload bytes for each repetition. The synthetic proxy measures script runtime, not task time. No new timing was recorded in this review because rerunning an already verified trial would not repair the missing historical start boundary or make its revision/environment comparable. No agent/tool ingestion log is exposed in this execution, so actual context bytes for those historical runs cannot be reconstructed from source-file sizes or estimated tokens.

Known captured conditions remain limited to the report above: same warm agent/workflow, PHP 8.3.14 `-n` for lint, three paired copied-file edits, and zero original application files changed. The report does not record a complete OS/tool/dependency/cache lock, a baseline revision for each run, per-run task/source context payload, or fixed cache state. DB seed/config and network are not applicable to this DB-free edit-and-lint proxy, but that does not resolve the missing context log or revision lock.

**Disposition:** the historical three trials remain incomplete for task-start timing and payload logging. The three agent repetitions below lock the bounded DX task-time and visible-context `BEFORE` sample only; they do not rewrite or backfill the historical trials.

## New instrumented isolated task/context trials

An initial scripted instrumentation attempt produced script-runtime timings. Its oversized source serialization was discarded and is not evidence; the actual agent edit-through-check repetitions below are the retained task-time sample.

## Agent edit-through-check repetitions

Three sequential agent task repetitions were timed separately after the discarded scripted attempt. Each start call read the task text and only the relevant catalog-form and stock-button source lines; each following call created fresh disposable copies, performed the two edits, linted both copies and checked the added accessible names plus existing filter/product bindings. Start payload files preserve the exact visible task and source snippets with UTF-8 byte counts; end files preserve completion output. No full source file was emitted into these task-context logs. PHP was 8.3.14 CLI with `-n`; original application files were not edited. The measured environment was Windows NT 10.0.26300.0 / PowerShell 7.6.9 on observed HEAD `041e65796adf7bdb167d956c927fcb25f83d7a6e`.

Locked task conditions for these repetitions: same agent/model `gpt-6-luna`, high reasoning; same combined catalog-form + stock-button task text; same two source files in one admin module; same start-read and edit/lint/check command sequence; same Windows/PowerShell/PHP setup; disposable copies and no DB/network interaction. Revision HEAD was `041e65796adf7bdb167d956c927fcb25f83d7a6e`; `composer.lock` SHA-256 was `6616BFCEB36EB9E8516761DADAD9634733B2E3C35CE61558DDF7FC9593DDA264`. Runtime source hashes at measurement: `manage_products.php` SHA-256 `07F8AFD1C5DD28C34AD7471829BF1BB13496F0D6AD1C45BB71971AEA9F108D1C`; `stock.php` SHA-256 `B0AFE7D086F109B5CB1AC5D5E00922846606EBE1EC604D84B2B9F1AE9132EEFB`. Task protocol: read `metrics-dx-before-task.txt` and the two recorded source snippets, add `aria-label="Lọc sản phẩm"` and `aria-label="<?= htmlspecialchars('Lưu tồn kho cho ' . $product['title'], ENT_QUOTES, 'UTF-8') ?>"`, then run `D:/wamp64/bin/php/php8.3.14/php.exe -n -l` on both copies and check both names plus `name="keyword"` and `data-product-id` binding. PM independently confirmed no runtime diff and no untracked files under app/public/data/tests at the measured HEAD.

| Trial | Start UTC | End UTC | Elapsed (s) | Start payload bytes | Check output bytes | Total visible task context bytes | Lint/check result |
|---:|---|---|---:|---:|---:|---:|---|
| 1 | 2026-12-22T15:20:15.1793986Z | 2026-12-22T15:20:49.7288945Z | 34.549496 | 2,362 | 270 | 2,632 | 2/2 lint; 4/4 checks |
| 2 | 2026-12-22T15:20:59.2429037Z | 2026-12-22T15:21:11.1713253Z | 11.928422 | 2,362 | 270 | 2,632 | 2/2 lint; 4/4 checks |
| 3 | 2026-12-22T15:21:19.9552114Z | 2026-12-22T15:21:32.3671549Z | 12.411944 | 2,362 | 270 | 2,632 | 2/2 lint; 4/4 checks |
| **Median / min–max** | — | — | **12.411944 / 11.928422–34.549496** | **2,362 each** | **270 each** | **2,632 each** | — |

Raw start payloads: [`trial 1`](metrics-dx-agent-trial-1-start.txt), [`trial 2`](metrics-dx-agent-trial-2-start.txt), [`trial 3`](metrics-dx-agent-trial-3-start.txt). Completion payloads: [`trial 1`](metrics-dx-agent-trial-1-end.txt), [`trial 2`](metrics-dx-agent-trial-2-end.txt), [`trial 3`](metrics-dx-agent-trial-3-end.txt). The first trial is substantially longer and is retained without exclusion. **Locked bounded `BEFORE` DX task-time/context sample:** median task time 12.411944 seconds, min–max 11.928422–34.549496; visible payload 2,632 UTF-8 bytes per run (2,362 task/source snippets + 270 check output), across two source files in one module. Same no-forced-purge cache policy; each CLI process was new, but OS/filesystem cache fluctuations were not controlled. Hidden system/ambient transcript bytes are outside this task payload and are not counted; no estimates are substituted. This locks only the stated task-time and visible-context sample for later WP-06/WP-09/WP-12 comparison under the same task, tooling, cache policy and payload-byte method. It does not lock or claim graph, CSS, test-duration, generalized productivity, hidden-context, or broader DX coverage.
