# BlueMarketing staging QA cycle — 2026-12-21

Branch: `upgrade/laravel-framework`. Baseline: `dc767a0fdab48f921d02d2212c39edffa01e3196`.
Source: Housing Scheme Software — Staging Test Report (21 Dec 2026), 20 pages; staging SQL snapshot (177 tables, 93 with INSERT data). QA project ID 8 / PRJ-000008. Raw SQL and secrets must never be committed.

Status: planning only; no fixes or runtime tests executed. Report checkpoint values are not necessarily final snapshot balances. CRM multiple-request complaint withdrawn on p15; excluded. Prioritize containment and authorization before financial changes; posting fixes before dependent report reconciliation. Independent fixes may proceed only with documented dependencies.

## P00 — Baseline and containment

### SB-P00-M01 (P0)
- Scope: Baseline: capture deployed SHA, full tests, logs, isolated DB restore; compare migrations/schema and report checkpoints.
- Report pages: 1–20.
- Acceptance: No production data writes; record baseline and red tests.

### SB-P00-M02 (P0)
- Scope: Restrict temporary QA elevated role; review test CAPTCHA keys securely; retain evidence before cleanup.
- Report pages: 13–14,20.
- Acceptance: Least privilege verified; no secret committed; cleanup separately approved.

## P01 — Authorization and project isolation

### SB-P01-M01 (P0)
- Scope: Employee task ownership and manager permission split; restrict reassignment, due date, priority, cancel/rework and repeat settings.
- Report pages: 5–6.
- Acceptance: Read+Update employee sees/changes own execution only; monitor/admin controls; direct endpoint denial.

### SB-P01-M02 (P0)
- Scope: Identity review manager-only access, decisions, sensitive fields and notifications.
- Report pages: 14.
- Acceptance: Employee cannot list/decide/receive review data; manager can.

### SB-P01-M03 (P0)
- Scope: Dashboard finance data authorization; project-scoped party/joint accounts and CRM counters.
- Report pages: 11–12,17.
- Acceptance: No unauthorized finance payload; confirm intended shared account rules before changing sharing.

### SB-P01-M04 (P1)
- Scope: CRM superadmin follow-up 404; delegation 403; ownership transfer workflow.
- Report pages: 14.
- Acceptance: Authorized admin can record activity and transfer with audit; observation/share boundaries preserved.

## P02 — Financial posting and balance integrity

### SB-P02-M01 (P0)
- Scope: CCR/CDR/BOR/BOP/EC direction including refund and online/cheque sources; CR/DR semantics decision.
- Report pages: 2–4,7–9,18–19.
- Acceptance: Receipt Dr cash/bank Cr counter; payment inverse; EC Dr receivable Cr income; preserve JV/BD/BW/PP/ECP; test both sides, edit/void/reversal/approval.

### SB-P02-M02 (P0)
- Scope: Cash/bank funds guard and active posted balance dropdown; CDR and BW overdraw.
- Report pages: 2–3,7,9.
- Acceptance: Exclude void/deactivated/pending; transaction locks; concurrent overspend rejected; confirm overdraft policy.

### SB-P02-M03 (P0)
- Scope: Historical wrong posting reconciliation.
- Report pages: 2–3,8–9,19.
- Acceptance: Read-only discrepancy report by source; approved auditable idempotent correction/reversal; no blanket sign flip.

### SB-P02-M04 (P1)
- Scope: Voucher settings labels/keys; duplicate SV/PP directory rows; draft voucher missing; JV sequence gap; general SV creation decision.
- Report pages: 3–4,7,10.
- Acceptance: Stable canonical voucher identity, one row per intended display unit, drafts visible; gaps explained without renumbering.

### SB-P02-M05 (P1)
- Scope: Extra charge names/status/voucher number/success feedback; duplicate account identity 640/648.
- Report pages: 4.
- Acceptance: Correct father name, lifecycle and number; distinguish master vs party child; no unsafe merge.

## P03 — Booking and bank instruments

### SB-P03-M01 (P0)
- Scope: PPR online/cheque source resolver, active project bank mapping, expense account exclusion, auto-fill bank, missing customers-byplot route and specific overpayment error.
- Report pages: 2–3,10–11,19.
- Acceptance: Confirmed IN source allocates atomically within outstanding/source limits; no extra env toggle; retain cash success.

### SB-P03-M02 (P0)
- Scope: File transfer failure and broker/dealer-only selection (booking and transfer).
- Report pages: 3–4,10.
- Acceptance: Old/new party modes reconcile and audit; authorized project dealer only.

### SB-P03-M03 (P0)
- Scope: ReSale cancellation profit/charge/none; refund payment and cancellation/delete UX.
- Report pages: 7–10.
- Acceptance: All three resale cases post balanced correct entries; refund payable clears; zero-payment rule explained; typed confirmation enforced.

### SB-P03-M04 (P1)
- Scope: Dealer commission missing frozen policy; audited remediation and approval policy decision.
- Report pages: 3,10,13.
- Acceptance: Policy snapshot preserved; legacy missing policy resolved only via authorized review; commission payment tested.

### SB-P03-M05 (P1)
- Scope: Booking validation retains all input; approve without advance decision; draft unit label.
- Report pages: 2,11–12.
- Acceptance: Invalid schedule preserves fields; rounding remains exact; approved policy enforced.

### SB-P03-M06 (P0)
- Scope: Post-dated cheque clearing and finalize date guards.
- Report pages: 19.
- Acceptance: Both API and UI deny premature transitions; preserve bounce/duplicate/split rules.

### SB-P03-M07 (P1)
- Scope: Online pending reject decision; completed history text; OUT cheque issue date and direction-specific messages; duplicate child options.
- Report pages: 4,18–19.
- Acceptance: Correct lifecycle labels and authorized actions; preserve source allocation/void behavior.

## P04 — Reports and dashboard

### SB-P04-M01 (P0)
- Scope: Trial Balance direction, Cash Book scope and NaN.
- Report pages: 1–2.
- Acceptance: Assets debit/sales credit; cash/bank only; numeric totals including empty results; reconcile to posting truth.

### SB-P04-M02 (P0)
- Scope: Cheque Report 500 and Party Ledger 500.
- Report pages: 2–3,19.
- Acceptance: Both reports return 200 for authorized project and multiple ranges; trace underlying exception.

### SB-P04-M03 (P1)
- Scope: Financial Summary and cheque/online counters.
- Report pages: 2,17–19.
- Acceptance: Project/date/permission-aware canonical posted balances and lifecycle counts; reconcile after P02/P03.

### SB-P04-M04 (P1)
- Scope: Plot inventory rate × size and actual sold agreement value; plot purchase rate label, amount and size display.
- Report pages: 2,4,11.
- Acceptance: Unit-aware totals; QA checkpoint inventory 62.4m and sold 2.875m at round 1; current snapshot recalculated.

### SB-P04-M05 (P1)
- Scope: CRM completed follow-ups counter and report parity.
- Report pages: 12,17.
- Acceptance: Count actual completed activity not create/edit; scoped report drilldown matches.

## P05 — Stock and labour

### SB-P05-M01 (P0)
- Scope: Stock IN/OUT and billing 1/100 posting; supplier vs Labour account; unified stock balances/value; bill number preview.
- Report pages: 3,8–9,17.
- Acceptance: 100×1400=140000; 30×1400=42000; 20×1400=28000; 90 units=126000 at report checkpoint; supplier credited; no duplicate movements.

### SB-P05-M02 (P1)
- Scope: Labour Add Site 500 and blocked attendance/site voucher/payment flow.
- Report pages: 3,13.
- Acceptance: Site create succeeds; authorized end-to-end attendance and financial lifecycle regression.

## P06 — Scheduler, tasks and CRM follow-up

### SB-P06-M01 (P1)
- Scope: Verify scheduler registration/cron/timezone and overdue jobs; recurrence daily/weekly/edit, catch-up and idempotency; CRM alerts.
- Report pages: 5–6,9,14.
- Acceptance: schedule:list plus actual cron heartbeat; exactly-once task per occurrence, correct next assignment and overdue/alerts; no assumption cron is root cause.

### SB-P06-M02 (P1)
- Scope: One active timer per employee; start moves task to In Progress.
- Report pages: 6–7.
- Acceptance: Concurrent starts serialized; completion evidence/delay checks preserved.

### SB-P06-M03 (P2)
- Scope: Recurring task labels/dates, confirmation text, history employee names, refresh menu, stuck schedule UX.
- Report pages: 6.
- Acceptance: Clear labels; no menu disruption; missed schedules visible and editable safely.

### SB-P06-M04 (P1)
- Scope: CRM PKT timestamps, browser timezone validation, overdue header/late days, latest report comment and priority.
- Report pages: 10,14–15.
- Acceptance: Server-authoritative time; consistent Asia/Karachi display; report matches current activity.

### SB-P06-M05 (P1)
- Scope: CRM assign eligible employees; Call Logs dependency/help; required field markers and optional office address.
- Report pages: 10–11,15–16.
- Acceptance: Eligible list matches backend policy; clear permission and validation messages.

### SB-P06-M06 (P1)
- Scope: CRM audit old/new values and names; normalized full-name comparison and repeat identity review deduplication.
- Report pages: 15.
- Acceptance: Audit preserves values safely; equivalent full names recognized; duplicate pending review suppressed.

## P07 — Other modules, deployment and UI

### SB-P07-M01 (P1)
- Scope: Correspondence category persistence/feedback and letterhead profile guidance; complete letters test.
- Report pages: 4,13.
- Acceptance: Category visible after reload; profile route and letter workflow verified.

### SB-P07-M02 (P1)
- Scope: Landing Page draft persistence/preview/publish.
- Report pages: 9,13.
- Acceptance: Draft survives reload, preview matches; public page unchanged until explicit publish.

### SB-P07-M03 (P1)
- Scope: File manager vendor assets, storage/logo/avatar/loading/favicon 404.
- Report pages: 10–11.
- Acceptance: Deployment manifest and asset requests 200; no local-only module gating.

### SB-P07-M04 (P2)
- Scope: Plot/hold/sector/role spellings, attendance project name, Indonesian popup/API locale, receipt debit label, Pakistani amount words and paisa.
- Report pages: 4,11,16.
- Acceptance: Correct labels and locale; decimal amount words; existing UI conventions preserved.

### SB-P07-M05 (P2)
- Scope: Dealer multi-word search, user updated timestamp/CNIC text/optional avatar, internal party phone requirement, project selector refresh, Customers title, permission page performance.
- Report pages: 11–12.
- Acceptance: Search and validation work; no destructive data rewrite; measure payload/load improvement.

### SB-P07-M06 (P1)
- Scope: Final regression, 97-menu smoke, blocked flows, QA cleanup and staging release.
- Report pages: 1,13–14,17–20.
- Acceptance: All applicable tests green; backup, verified deploy SHA, smoke and client retest; cleanup scoped and audited.

## Verified code evidence and investigation limits
- EmployeeTaskController::manager treats update permission as management; scope returns all project tasks for manager; update checks only update permission/project; status grants cancel/rework to update permission. This directly explains reported privilege escalation path.
- routes/web.php exposes employee task and CRM identity endpoints; controller/policy checks required, not merely hidden buttons.
- FinancialAccountMapping has 17 current roles and project-scoped posting options; bookingCash resolves active project cash settings. Trace PPR bank resolver separately.
- AccountingController::details_party_ledger and BookingController::fileTransfer, finalReceipt, cancel, buildPprLedgerDetail are investigation entry points, not proven root causes.
- routes/console.php defines CRM commands; scheduler registration and host cron remain unverified. Source scan is partial, not full repo audit.
- SQL activity_audits records lead creation 422 then 200, successful booking transitions, task timers/status/recurrence updates, identity decision and online/cheque lifecycle. HTTP success alone does not establish correct posting or authorization. No SQL restore or live execution performed.

## Decisions requiring business confirmation
1. Shared party masters versus project-scoped account visibility; default deny unauthorized project data.
2. CRM dashboard counters must use selected project unless explicit authorized all-project view.
3. Booking approval without advance; dealer policy missing approval versus controlled historical remediation.
4. CR/DR canonical meaning; general SV manual creation; JV gaps; pending online Reject versus Delete; overdraft policy. Do not silently change accounting/business policy.

## Definition of done
Reproduce with isolated QA data, inspect all related paths, add failing regression test then fix, run targeted and related integration tests, finance:audit-posting-balances for finance, view cache/browser smoke for UI, permission negative tests, git diff --check. Commit narrowly, record SHA/test output/remaining issues in tracker and handover. Local user verification required where execution unavailable. Never mark passed on code inspection alone. Existing UI rules: fixed table card scrolling, cell skeletons, single direct action/multiple floating actions, checkbox filters for reusable/static values and search for free-form; no new local-only or feature .env dependency.

## Daily release gate
Only verified commits to staging; record current deployed SHA, backup DB and files, review migrations and rollback, pull --ff-only or deploy exact verified artifact, install dependencies/build assets when needed, run reviewed migrations --force, clear/rebuild config/views as applicable, restart queues, verify scheduler, run safe finance audit and authorized smoke, record deployed SHA and outcome. Do not run destructive test suite on staging DB. No blanket QA deletion; preserve historical audit and get approval for scoped cleanup. Never expose secret values.

## Mandatory report-order execution (2026-12-21; supersedes phase-priority ordering)
Client's original report order is the primary execution and manual retest order, page 1 through 20, preserving within-page issue order. Existing SB milestones are technical work packages, not the execution queue. Before each fix, identify exact original page/heading/issue ordinal and map to SB milestone. Maintain a report occurrence ledger (one row per occurrence, including repeats) with original description, root cause ID, dependency IDs, fix commit, expected result, local test and client retest status. Populate from original report, not guessed page ranges. If an earlier symptom requires a later root-cause fix, implement that prerequisite first, record why, then return to the earlier occurrence; do not silently skip ahead. Repeated symptoms share one fix but each occurrence requires verification. Distinguish source posting defects, historical data defects, report calculation defects and display defects; never compensate for incorrect postings in reports. Retest dependent reports after source correction; no redundant changes if already resolved. Keep all three documents current after every verified change. Baseline/containment are prerequisites, not client report items.

## Local baseline evidence — 2026-12-21
User terminal at 30df0e9e: fast-forward successful, clean status/diff output, Laravel 13.38.0/PHP 8.3.33, MySQL, all listed migrations ran, cache clear and Blade cache successful. Read-only finance audit: 3 projects, no invalid/imbalanced active batches. Eight scheduled commands registered including tasks:generate-recurring; actual host cron execution not proven. Locale id and local queue sync noted. Full suite, isolated test DB, staging SHA/logs/cron and posting direction remain unverified. SB-P00-M01 remains in progress. Next client issue must be selected from original report page 1 in exact order, not automatically P01.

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


**ACC physical schema implementation update (2026-12-22):** active source scan is clear and the empty-database guarded canonical migration is enabled for fresh installs. See DEVELOPMENT_TRACKER.md for the exact verification scope, compatibility boundary, local acceptance, and populated-history refusal. Existing historical database conversion remains separate.

**Owner update:** convert the populated existing database in place. The row-checkpoint migration now replaces the fresh-only requirement; backup, maintenance, read-only conversion preflight and the post-rename audit are mandatory. See DEVELOPMENT_TRACKER.md for safety and retry instructions.


**Remaining QA batch (22 Dec 2026):** See DEVELOPMENT_TRACKER.md updated milestone matrix and closure evidence. Original file-transfer route already present and now verified in both payer modes; ReSale enum, dealer selection/policy, voucher lifecycle, cheque proof mapping, CRM timestamps/ownership/alerts, party/plot reports, and UI defects addressed. Existing local MySQL conversion passed at 7b79edb7. No staging deployment or historical data cleanup; policy/data reconciliation and browser acceptance remain separate.
