# BlueMarketing staging QA cycle — 2026-12-21

Branch: `upgrade/laravel-framework`. Baseline: `dc767a0fdab48f921d02d2212c39edffa01e3196`.
Source: Housing Scheme Software — Staging Test Report (21 Dec 2026), 20 pages; staging SQL snapshot (177 tables, 93 with INSERT data). QA project ID 8 / PRJ-000008. Raw SQL and secrets must never be committed.

Status: planning only; no fixes or runtime tests executed. Report checkpoint values are not necessarily final snapshot balances. CRM multiple-request complaint withdrawn on p15; excluded. Prioritize containment and authorization before financial changes; posting fixes before dependent report reconciliation. Independent fixes may proceed only with documented dependencies.

Total milestones: 37. Status values: Pending / In progress / Code committed / Local verified / Staging deployed / Client verified / Blocked. All start Pending except baseline In progress. P0 critical, P1 high, P2 polish. Grouped milestones consolidate repeat complaints; not a count of individual client bugs.

| ID | Priority | Status | Report pages | Scope | Commit | Test evidence | Staging |
|---|---|---|---|---|---|---|---|
| SB-P00-M01 | P0 | In progress | 1–20 | Baseline: capture deployed SHA, full tests, logs, isolated DB restore; compare migrations/schema and report checkpoints | — | Not run | Not deployed |
| SB-P00-M02 | P0 | Pending | 13–14,20 | Restrict temporary QA elevated role; review test CAPTCHA keys securely; retain evidence before cleanup | — | Not run | Not deployed |
| SB-P01-M01 | P0 | Client verified | 5–6 | Employee task ownership and manager permission split; restrict reassignment, due date, priority, cancel/rework and repeat settings | — | Not run | Not deployed |
| SB-P01-M02 | P0 | Code committed | 14 | Identity review manager-only access, decisions, sensitive fields and notifications | — | Not run | Not deployed |
| SB-P01-M03 | P0 | Code committed | 11–12,17 | Dashboard finance data authorization; project-scoped party/joint accounts and CRM counters | — | Not run | Not deployed |
| SB-P01-M04 | P1 | In progress | 14 | CRM superadmin follow-up 404; delegation 403; ownership transfer workflow | — | Not run | Not deployed |
| SB-P02-M01 | P0 | In progress | 2–4,7–9,18–19 | CCR/CDR/BOR/BOP/EC direction including refund and online/cheque sources; CR/DR semantics decision | — | Not run | Not deployed |
| SB-P02-M02 | P0 | Code committed | 2–3,7,9 | Cash/bank funds guard and active posted balance dropdown; CDR and BW overdraw | — | Not run | Not deployed |
| SB-P02-M03 | P0 | Blocked | 2–3,8–9,19 | Historical wrong posting reconciliation | — | Not run | Not deployed |
| SB-P02-M04 | P1 | Pending | 3–4,7,10 | Voucher settings labels/keys; duplicate SV/PP directory rows; draft voucher missing; JV sequence gap; general SV creation decision | — | Not run | Not deployed |
| SB-P02-M05 | P1 | Pending | 4 | Extra charge names/status/voucher number/success feedback; duplicate account identity 640/648 | — | Not run | Not deployed |
| SB-P03-M01 | P0 | In progress | 2–3,10–11,19 | PPR online/cheque source resolver, active project bank mapping, expense account exclusion, auto-fill bank, missing customers-byplot route and specific overpayment error | — | Not run | Not deployed |
| SB-P03-M02 | P0 | Pending | 3–4,10 | File transfer failure and broker/dealer-only selection (booking and transfer) | — | Not run | Not deployed |
| SB-P03-M03 | P0 | Pending | 7–10 | ReSale cancellation profit/charge/none; refund payment and cancellation/delete UX | — | Not run | Not deployed |
| SB-P03-M04 | P1 | Pending | 3,10,13 | Dealer commission missing frozen policy; audited remediation and approval policy decision | — | Not run | Not deployed |
| SB-P03-M05 | P1 | In progress | 2,11–12 | Booking validation retains all input; approve without advance decision; draft unit label | — | Not run | Not deployed |
| SB-P03-M06 | P0 | Code committed | 19 | Post-dated cheque clearing and finalize date guards | — | Not run | Not deployed |
| SB-P03-M07 | P1 | Pending | 4,18–19 | Online pending reject decision; completed history text; OUT cheque issue date and direction-specific messages; duplicate child options | — | Not run | Not deployed |
| SB-P04-M01 | P0 | Code committed | 1–2 | Trial Balance direction, Cash Book scope and NaN | — | Not run | Not deployed |
| SB-P04-M02 | P0 | In progress | 2–3,19 | Cheque Report 500 and Party Ledger 500 | — | Not run | Not deployed |
| SB-P04-M03 | P1 | Code committed | 2,17–19 | Financial Summary and cheque/online counters | — | Not run | Not deployed |
| SB-P04-M04 | P1 | Code committed | 2,4,11 | Plot inventory rate × size and actual sold agreement value; plot purchase rate label, amount and size display | — | Not run | Not deployed |
| SB-P04-M05 | P1 | Code committed | 12,17 | CRM completed follow-ups counter and report parity | — | Not run | Not deployed |
| SB-P05-M01 | P0 | Code committed | 3,8–9,17 | Stock IN/OUT and billing 1/100 posting; supplier vs Labour account; unified stock balances/value; bill number preview | — | Not run | Not deployed |
| SB-P05-M02 | P1 | Code committed | 3,13 | Labour Add Site 500 and blocked attendance/site voucher/payment flow | — | Not run | Not deployed |
| SB-P06-M01 | P1 | Client verified | 5–6,9,14 | Verify scheduler registration/cron/timezone and overdue jobs; recurrence daily/weekly/edit, catch-up and idempotency; CRM alerts | — | Not run | Not deployed |
| SB-P06-M02 | P1 | Client verified | 6–7 | One active timer per employee; start moves task to In Progress | — | Not run | Not deployed |
| SB-P06-M03 | P2 | Client verified | 6 | Recurring task labels/dates, confirmation text, history employee names, refresh menu, stuck schedule UX | — | Not run | Not deployed |
| SB-P06-M04 | P1 | Pending | 10,14–15 | CRM PKT timestamps, browser timezone validation, overdue header/late days, latest report comment and priority | — | Not run | Not deployed |
| SB-P06-M05 | P1 | In progress | 10–11,15–16 | CRM assign eligible employees; Call Logs dependency/help; required field markers and optional office address | — | Not run | Not deployed |
| SB-P06-M06 | P1 | In progress | 15 | CRM audit old/new values and names; normalized full-name comparison and repeat identity review deduplication | — | Not run | Not deployed |
| SB-P07-M01 | P1 | Pending | 4,13 | Correspondence category persistence/feedback and letterhead profile guidance; complete letters test | — | Not run | Not deployed |
| SB-P07-M02 | P1 | In progress | 9,13 | Landing Page draft persistence/preview/publish | — | Not run | Not deployed |
| SB-P07-M03 | P1 | In progress | 10–11 | File manager vendor assets, storage/logo/avatar/loading/favicon 404 | — | Not run | Not deployed |
| SB-P07-M04 | P2 | Pending | 4,11,16 | Plot/hold/sector/role spellings, attendance project name, Indonesian popup/API locale, receipt debit label, Pakistani amount words and paisa | — | Not run | Not deployed |
| SB-P07-M05 | P2 | Pending | 11–12 | Dealer multi-word search, user updated timestamp/CNIC text/optional avatar, internal party phone requirement, project selector refresh, Customers title, permission page performance | — | Not run | Not deployed |
| SB-P07-M06 | P1 | Pending | 1,13–14,17–20 | Final regression, 97-menu smoke, blocked flows, QA cleanup and staging release | — | Not run | Not deployed |

## Daily release log
| Date (PKT) | Verified SHA | Tasks | Backup | Migration | Smoke | Outcome |
|---|---|---|---|---|---|---|
| 2026-12-21 | — | Planning only | — | — | — | Not deployed |

## Mandatory report-order execution (2026-12-21; supersedes phase-priority ordering)
Client's original report order is the primary execution and manual retest order, page 1 through 20, preserving within-page issue order. Existing SB milestones are technical work packages, not the execution queue. Before each fix, identify exact original page/heading/issue ordinal and map to SB milestone. Maintain a report occurrence ledger (one row per occurrence, including repeats) with original description, root cause ID, dependency IDs, fix commit, expected result, local test and client retest status. Populate from original report, not guessed page ranges. If an earlier symptom requires a later root-cause fix, implement that prerequisite first, record why, then return to the earlier occurrence; do not silently skip ahead. Repeated symptoms share one fix but each occurrence requires verification. Distinguish source posting defects, historical data defects, report calculation defects and display defects; never compensate for incorrect postings in reports. Retest dependent reports after source correction; no redundant changes if already resolved. Keep all three documents current after every verified change. Baseline/containment are prerequisites, not client report items.

## Local baseline evidence — 2026-12-21
User terminal at 30df0e9e: fast-forward successful, clean status/diff output, Laravel 13.38.0/PHP 8.3.33, MySQL, all listed migrations ran, cache clear and Blade cache successful. Read-only finance audit: 3 projects, no invalid/imbalanced active batches. Eight scheduled commands registered including tasks:generate-recurring; actual host cron execution not proven. Locale id and local queue sync noted. Full suite, isolated test DB, staging SHA/logs/cron and posting direction remain unverified. SB-P00-M01 remains in progress. Next client issue must be selected from original report page 1 in exact order, not automatically P01.

### Report occurrence ledger (populate from original report before implementation)
| Original page / ordinal | Original issue | SB task | Root cause / dependencies | Fix SHA | Expected result | Local retest | Client retest |
|---|---|---|---|---|---|---|---|

### Report page 1 / urgent issue 1 — Trial Balance (SB-P04-M01)
Fix pushed: `bae69e16ccf208e3a9fc04dc2f5ec8ee90551029`. Legacy report aggregation mapped amount_out to debit and amount_in to credit; corrected both opening and period mappings. Closing, hierarchy and print consume the same service. No historical rows changed. Round 2 page 2 issue 1 posting direction remains a separate dependency for correct final balances. Status: implemented, awaiting local regression and manual report/print verification; not closed. Next occurrence: page 1 urgent issue 2 Cash Book.

### Page 1 verification and Cash Book implementation
Trial Balance report-level verification at e0c31229: 1 test / 27 assertions passed, finance audit clean for 3 projects, clean working tree. Screenshot confirms cash debit 2,100,000 and equal totals; sales/expense directions still require source posting investigation. Do not close source dependency. Page 1 issue 2 Cash Book: f9998ec1 corrects footer indexes (Detail was summed as cash), footer alignment and removes mutable render accumulator; c7cf06f5 scopes cash-book requests to project cash account mappings and computes chronological running balances including opening transactions. Historical inactive cash mappings retained for reporting. No database mutation. Await local syntax, regression and browser verification; no new automated Cash Book test yet. Footer totals represent filtered movement, not opening-inclusive closing balance. Existing shared endpoint permission remains in force. No staging deployment.

### Cash Book local verification at d30da01b
User restored staging DB locally and supplied before/after screenshots. 4 tests / 43 assertions passed; syntax, Blade cache, diff and three-project posting integrity audit passed. Cash Book 22 all-ledger rows reduced to 6 mapped cash rows; NaN gone; inflow 2,280,000, outflow 180,000, closing 2,100,000 matches Trial Balance. CR-1 100,000 cash out remains source-direction dependency. Date/pagination/new voucher end-to-end not independently verified. Cheque Report 500 skipped by user instruction as previously fixed; final smoke retest remains. Original report order remains mandatory.

### Original client report reference (authoritative sequence)
Source: Housing Scheme Software - Staging Test Report (21 Dec 2026).pdf, 20 pages, Mazhar Latif, staging.bluepos.pk, PRJ-000008. Original PDF reattached in BlueMarketing conversation; permanent Project attachment must be added via UI. Keep original unchanged until QA signoff. Reference each issue by page, section and original number; link duplicate symptoms and dependencies, do not silently reorder. Next: page 2 urgent #3 Dashboard Financial Summary zero (SB-P04-M03; repeated page 17, permission dependency SB-P01-M03). Then page 2 #4 Plot Inventory valuation, #5 PPR online/cheque, #6 Cheque Report (user-confirmed skip), #7 booking validation retention. Round 2 posting direction follows these, with dependency reconciliation of earlier reports. No PDF binary committed; connector supports UTF-8 text only. Remove temporary reference after signoff on user approval.

### Page 2 urgent #3 — Dashboard Financial Summary (implementation pending verification)
Commits c88cefc1, a32746d2, 532c96d4: replace all-ledger net and hardcoded bank head in widget with mapped project cash/bank balances, daily posted account movements regardless of voucher series, mapped receivable heads plus legacy classification fallback, mixed ledger reader and future-date cutoff. Added aggregation regression for new payment and unrelated account. No database changes. Payable classification fallback retained/extended to credit receivables; review with posting corrections. Page 17 repeated financial summary linked; permission exposure and instrument counters remain separate pending items. Runtime and browser verification pending. Next page 2 urgent #4 Plot Inventory valuation.

### Page 2 urgent #3 — local terminal verified; #4 inventory implemented
At 58f0f447: targeted 5 tests/72 assertions and regression 32 tests/323 assertions passed; 3-project finance audit, Blade cache and clean git status/diff passed. Dashboard browser reconciliation and other P04-M03 occurrences remain open. Page 2 urgent #4 (SB-P04-M04): 4100fef6 fixes raw rate summation in PlotController inventory, uses rate × stored size with decimal rounding, active finalized noncancelled booking total_price once per sold plot; 874fb4e3 labels current-rate total separately from agreement value and warns of missing agreements. Latest active agreement selected by descending ID if duplicates; no data mutation. Current-rate total may differ from chart segment sum because sold segment uses agreement price. Local syntax, regression and browser verification pending; no dedicated new automated test yet. Later plot purchase occurrences remain pending. Next original issue #5 PPR after #4 verification. Local-only work; server deployment once at day end, no intermediate server commands.


### Targeted finance regression verification — 2026-12-21
- Local HEAD `a9d21e74`: 25 passed, 295 assertions, zero failures across five targeted contract suites.
- Read-only posting audit: three projects, no invalid or imbalanced active batches. Git diff check clean; untracked regression-errors.txt only.
- Contract repairs verified; full suite and inventory browser verification remain unconfirmed. No staging deployment authorized by this result.
- Next report item: page 2 urgent #5, PPR online/cheque payment HTTP 422 (SB-P03-M01).


### SB-P03-M01 partial verification — 2026-12-21
- Online PPR-4, Rs 2,000, TX123 successfully posted locally after bank master schema fix `45f0feee`.
- Print identity fixes `c8aad609`, `99033f45`, test `7c8d09b0`: browser receipt opens linked customer ledger 5709, correct PPR number and amount.
- Local targeted tests: 9 passed, 85 assertions; view cache and diff check passed; clean working tree; three-project posting integrity audit passed.
- Still open: cheque end-to-end, source receiving-bank versus project bank profile mismatch, mapping 602 account classification and actual posting direction, full regression. Balanced audit alone does not establish correct accounts. No staging deployment.
- Next report item after closure: page 2 urgent #7 booking validation retention (#6 cheque report previously reported fixed, smoke pending).


### Cheque verification and booking retry implementation
- PPR-5 cheque 3655, Rs 20,000 posted and printed locally (ledger 5710). Online and cheque save/print verified; accounting mapping, receiving bank and direction reconciliation still open. Printed balances also require reconciliation.
- Page 2 urgent #7 SB-P03-M05 implementation pushed: `057e18c7`, `efb14a50`, `5ab0c196`. Restore flashed booking input, project-scoped plot options and schedule rows. Runtime/browser verification pending; no staging deployment.


### Modal feedback UI rule
- For Booking and PPR submission outcomes, use shared toaster + SweetAlert2 + distinct outcome sound; no top-of-form submission error banner. Keep field-level validation, preserve form and modal on error. Close and refresh only after success OK; prevent repeat save while awaiting acknowledgement.
- Implemented in commits 4cc243ad, dd6bafe4, a90f746c, 6215ecec, 57ea8b1f, 2b88ac88, eb81ed7a. Browser/audio and regression verification pending. Apply this rule to future modal workflows; other existing modals not audited in this change.


### SB-P03-M05 browser verification — 2026-12-21
- User confirmed entered booking data survives validation failure and editor stays open. Screenshot shows declaration/witness tab retained, schedule mismatch error toast, no top error banner. Original report page 2 urgent #7 functional issue browser verified.
- SweetAlert2 acknowledgement, sounds, successful save and latest regression output not independently confirmed; UI feedback verification remains open. No staging deployment.
- Next report item: page 2 Round 2 #1 reversed CCR/CDR/BOR/EC posting (SB-P02-M01), including outstanding PPR bank mapping reconciliation.


### Employee task QA update — 2026-12-21

Plot Management & Correspondence #4–9: user confirmed browser checks; PP database persistence remains on financial HOLD. Employee tasks #10–25: implementation commits abd0a67b, a78241c8, 4b0683c8, fd837962, 1d14a5ec, f448c843, 872905d0, edf5fb97; local regression and browser verification pending. Overdue is derived display, not a stored lifecycle state. Existing minute scheduler retained; live cron configuration/execution HOLD until deployment. Manager authorization uses admin/superadmin or combined create/update permissions; verify actual roles. No new tables or environment dependencies.


### 2026-12-21 — Employee Task Management staging browser sign-off
User confirmed all 16 browser checks (#10–25 in session checklist) passed, including final confirmation messages and task history. Earlier evidence: automatic scheduled assignment, overdue display, employee scope and recurrence access denial, cancel/rework, single running timer guard, weekly recurrence and English validation. Staging cron executed successfully. This records browser sign-off only; latest terminal regression results, development cron output and other scheduler commands are not independently verified in this turn. No application code or database changes in this sign-off.


### 2026-12-22 — Landing draft browser verification
User confirmed draft save works after explicit nested content validation (e3a5ff15), and confirmed the subsequent AJAX workflow works (b91d2ee2, 965b1335). Record browser confirmation for #26; individual preview/publish, upload, negative validation and terminal regression evidence not separately supplied. #27 remains final verification pending; #28 File Manager 404 is next, followed by #29 storage URLs and #30 assets. No new database schema or environment dependency introduced in these changes. Accounting remains on hold.


### 2026-12-22 — File Manager browser confirmation (#28)
User confirmed basic folder creation, image upload, preview and deletion after publishing missing assets. Composer asset publishing and managed media boundary tests previously passed. User confirmed latest UI fix (302864dd) working fine after popup layering fix (7a276935), covering unwanted spinner and page scrolling. Original blank interface and reported UI defects are browser-confirmed resolved. Individual rename/download, cancellation, invalid upload, permission denial and final regression suite are not separately evidenced; retain these as verification gaps. Next #29 storage URLs, then #30 application assets. Accounting remains on hold.


## ACC — canonical reporting, standard voucher integration and funding books (2026-12-22)

Owner verified 3ae72afa: 45 tests / 1,114 assertions and read-only integrity audit clear across 3 local projects. Cloud checkout of upgrade/laravel-framework used PHP 8.4 and locked Composer dependencies, isolated in-memory SQLite. This batch routes native standard and balanced bank voucher amount generation through the shared direction contract (preserving documented dealer exception). A shared legacy ledger projection distinguishes native credit-first CCR/CDR/BOR/BOP/EC and exact source-owned standard CR/DR/CP pairs from debit-first typed mirrors, using exact legacy ledger FK precedence and source-linked dealer exceptions. Cash balances/overdraft validation, dashboard, unified ledger, fallback account summaries and trial balance consume canonical debit/credit. Cash Book and new Bank Book use one shared project/permission-scoped report with funding account/date filtering, exact opening/running/closing balances, counterpart accounts grouped by exact typed batch or source/document FK, shared export/print columns, voucher allocation modal and original source links where identity is supported. Bank Book uses the existing party report permission (no grant changes). No live/staging database changes or deploy.

Cloud verification: focused 72 tests / 1,269 assertions PASS; Blade cache, PHP lint and JS syntax PASS. User browser acceptance, MySQL-specific validation, full production audit, actual migration and remaining accounting milestone work are NOT complete. The physical amount_in/amount_out rename remains intentionally staged; do not activate it while remaining callers and audit triggers rely on old columns. No blanket historical data rewrite. Pending: complete physical schema/callers and remove compatibility aliases, exact remaining writer/reader direction checks (booking/stock/reversal/other legacy reports), stock 1/100 issue, remaining report/API/print terminology, full regression and browser acceptance of funding books and vouchers. Existing source identities are not guessed where no FK is available; approval status for historical postings is not inferred. Further source conversion is required rather than treating this as full ACC-M01–M12 completion.

### ACC follow-up — active balances and overdraw protection (2026-12-22)
Account dropdowns (initial and AJAX) now use one exact project/date/active ledger balance, include canonical total debit/credit and Dr/Cr display, and avoid counting inactive vouchers or linked typed mirrors twice. Party Ledger detail and its printed output use canonical postings with decimal precision and opening/running balance. Cash withdrawal and BOP creation/approval, plus bank withdrawal creation, approval posting and manual edits, check available posted funds under the project lock, preserving idempotent replay. Added isolated regression covering opening/closing, deactivated and future rows, insufficient funds and exact-balance retry. Focused combined suite 93 tests / 1,415 assertions PASS; Blade cache and lint PASS. Full finance suite had existing source-contract failures and exhausted PHP default memory; not a full acceptance result. No migration activation, live deployment or historical data rewrite. Continue remaining independently tracked defects and coordinated schema conversion.

### Consolidated staging bug work — 2026-12-22 (cloud verification, not staging deployment)
Reviewed the original 20-page staging report, cash/bank reporting addendum, nine-page Developer Note, and the owner's explicit voice clarification paraphrase: physical naming must be credit/debit, while actual postings follow account nature. No staging DB or user records were imported or modified. Do not repeat previously verified PPR online/cheque save/print, booking input retention or Employee Task Management browser checks unless a shared change requires regression.

- SB-P02-M01/M02, SB-P04-M01/M03: canonical native vs typed posting projection, active dropdown and party ledger balances, exact Cash/Bank Book opening/running/closing balances, counterpart grouping and drill-down, actual cheque/online management counts, cash/bank overdraft checks (creation/approval and bank withdrawal edits), dashboard permission guard. Cloud automated verification; browser and MySQL acceptance pending. Physical schema rename not complete.
- SB-P05-M01: Stock rupee inputs converted to minor units once, exact project supplier mapping (no Labour fallback), stock and bill posting, shared preview numbering and dashboard value. Dedicated verified cases Rs 140,000 purchase, Rs 42,000 issue, Rs 28,000 bill and Rs 126,000 dashboard value. 48 focused tests / 114 assertions passed in isolated checkout; verify application screens locally.
- SB-P01-M02/M04, SB-P01-M03, SB-P06-M05/M06, SB-P04-M05: CRM review manager authorization, project-scoped superadmin activity and delegation, normalized full-name comparison, optional office address, completed follow-up activity counts, finance/approval/dasticash permission boundaries. SB-P03-M06: post-dated cheque guards under lock; SB-P05-M02: Labour Site validation and project mapping. Re-run integrated focused QA suite with configured APP_KEY: 17 tests / 87 assertions PASS. Historical staging labour 500 cause not independently reproduced. No browser sign-off.
- ACC schema conversion: exact typed ledger storage adapter and typed JV/CV/SV/BD/BW/PPR/REV, source FK parity/retirement, reversal and dealer ledger boundaries updated. `php artisan finance:direction-preflight --json` reports remaining mixed legacy source references and readiness; staged rename now refuses unsafe activation. Typed focused tests 170 / 954 assertions passed before integration. Still direct legacy SQL/field references in application, tests and tooling; **do not activate staged physical rename or claim ACC-M01 complete**. Despite the user's legacy label mapping, typed legacy mirrors use debit-first storage and native CCR/CDR/BOR/BOP/EC use credit-first; simple search/replace corrupts actual balances. Old disposable staging entries do not need correction; production historical conversion needs separate reviewed release plan.
- Remaining scope: complete physical database/source conversion safely, remaining voucher and report/API/print naming and source-family checks; file transfer and resale workflow browser/functional acceptance, outstanding funding/approval lifecycle edge cases, pending report occurrences and broad regression. Full finance suite cannot be called green: stale baseline source-contract errors and default PHP memory exhaustion on broad run, targeted isolated suites are separately verified. No staging deployment. Local owner should pull, run focused commands, read-only posting audit and direction preflight; do not run staged rename yet.

### ACC physical direction conversion — implementation and isolated regression, 2026-12-22

- Supersedes the previous hold on *source-code* conversion. Active application, views, APIs, reports, repair/audit commands, correspondence and live tools now use explicit debit/credit semantics. The compatibility boundary resolves legacy physical storage using each established source convention and does not swap already-canonical data. Immutable historical imported schema and existing custody hashes/snapshots remain readable without rewriting evidence. Active-source preflight scan reports **0** unconverted files.
- Normal fresh migrations now include the guarded debit/credit rename of `ledgers`, `customer_ledger`, and `draft_ledgers`. Journal and commission details already have canonical debit/credit and header totals. The rename first checks all three tables are empty and unambiguous, and in MySQL validates and recreates the owned row-audit triggers with the new names. Unknown triggers or any existing financial records cause refusal before rename. Existing local dummy database remains untouched. New canonical physical columns are tested in an isolated SQLite HTTP receipt/report workflow and booking sale/installment/cancellation/refund lifecycle; migration up/down and failure-before-DDL are covered. No production historical data conversion is implied.
- Source and report fixes: PPR source vs native mirror and typed ledger directions, EC/ECP, stock and bill posting, cash/bank approval and revision, dealer allocations, booking historical sale/transfer and cancellation compatibility, funding books, print/detail fields, recovery and dashboard totals. Canonical report output emits debit, credit, total_debit and total_credit rather than legacy amount aliases.
- Focused isolated regression: **373 passed / 3,269 assertions** (original QA/finance, canonical migration, HTTP routes, stock, balance, booking, audit and clearance). The older stock HTTP assertions expecting 30 from a Rs 3,000 input were updated to the correct major/minor-unit contract. No staging deployment, browser sign-off or end-to-end MySQL migration result is claimed.
- Local verification: pull branch, clear caches, run regression and read-only `finance:audit-posting-balances` / `finance:direction-preflight --json`. Existing legacy tables with rows correctly report migration_ready=false, even with zero source references. Use a separate empty local MySQL database for the canonical fresh install (do not run migrate:fresh against an existing database or bypass the guard); then `php artisan migrate --seed`, `php artisan finance:direction-preflight --json`, and `php artisan activity-audit:health --strict`. Verify the correct project mappings and receipt/payment/stock/booking reports in the browser before deployment. Historical populated production data requires a separately reviewed mapping and migration plan, not a mechanical rename.

### Owner-directed existing database conversion — 2026-12-22

The owner explicitly wants the **existing** local database converted, not a fresh database. The earlier empty-only restriction has been replaced with a guarded populated migration. Legacy ledger rows are projected using the same canonical accounting projection used by live reports; typed mirrors are checked against their exact typed posting-line FK, and customer sources use their documented series-specific conventions (including historical transfers, cancellations and stock). Drafts retain their credit-first layout, including null values. Unclassified nonzero sources, mismatched typed mirrors and unresolved layout-specific bank corrections block before any financial-column DDL.

The migration seals an exact row-ID/legacy/target decimal checkpoint before rename; it can resume after MySQL's nontransactional DDL and checks that each row and amount still match the checkpoint before applying. The renamed columns are verified per row, audit triggers rebuilt, and the temporary checkpoint removed only after success. No business rows or source links are removed; timestamps are preserved. The read-only preflight reports the number of rows whose sides must be swapped for each table, or an actionable blocker. A populated unknown/interrupted schema without a sealed checkpoint fails closed.

Local existing DB procedure: stop workers and other writes, confirm the selected database, run `php artisan finance:direction-preflight --json`, put the application into maintenance (`php artisan down`), take and verify a complete MySQL dump including triggers/routines, then run `php artisan migrate`. **Do not use migrate:fresh, delete rows or change the database name.** If any migration or verification fails, leave maintenance enabled; inspect the preflight/checkpoint and do not manually rename columns or restore service. After success, run `php artisan finance:direction-preflight --json`, `php artisan finance:audit-posting-balances`, `php artisan activity-audit:health --strict`, then clear caches, view cache and `php artisan up`. Browser acceptance remains the owner’s local verification. Historical data that cannot be classified from exact evidence is not silently guessed.

Verification of the populated migration: 379 targeted regression tests / 3,329 assertions passed in isolated SQLite (including populated data, mixed voucher direction, typed mirror parity, interrupted rename/retry, unknown source refusal and pending correction refusal). The final checkpoint/amount assertions also passed 11 tests / 89 assertions. The actual MySQL DDL and trigger behavior still require local verification; isolated SQL server socket creation was unavailable in the cloud.
