# BlueMarketing — Notice & Letterhead Development Tracker

Baseline: 2026-12-01. Branch: upgrade/laravel-framework.
Progress: 39/45 locally accepted tasks, 4/7 locally accepted phases. P01: 4/5 (financial reconciliation remains P05 release gate); P02: 6/6; P03: 7/7 local development acceptance (sample scope). Live hosting verification deferred to deployment.
Estimate: 14–23 working days (planning only).
Tick tasks only after acceptance evidence; record commit, tests, browser approval and blockers after each batch.

## P01 Architecture and ledger analysis (4/5)
- [x] P01-01 Inspect routes, controllers, models, migrations, UI, permissions and print libraries — source inspection complete for planning.
- [ ] P01-02 Reconcile sold ownership, schedule, payments, aging and fine against sample ledgers — source findings below; runtime reconciliation pending.
- [x] P01-03 Finalize minimal shared schema, project isolation, indexes, FKs and archives — design baseline documented; physical schema verification in implementation.
- [x] P01-04 Finalize serial/year, manual reference, locking, due date and QR disclosure policy — design baseline documented; implementation tests pending.
- [x] P01-05 Editor and PDF feasibility in development — owner browser PASS, prior isolated Chromium/Playwright PDF proof reported PASS; live hosting and production dependency/font checks deferred explicitly to deployment.
Gate: source review, sample reconciliation, agreed schema/policies and working editor/PDF feasibility.

## P02 Shared editor and templates (6/6)
- [x] P02-01 Rich text editor, tables, lists, formatting, undo/redo, Word paste.
- [x] P02-02 Urdu RTL/Nastaleeq, English LTR, mixed paragraphs and alignment.
- [x] P02-03 Template CRUD, categories, save as template and picker.
- [x] P02-04 All 15 notice tags, insertion, validation and preview.
- [x] P02-05 HTML sanitization and unsafe paste protection.
- [x] P02-06 Seed both default Urdu notices and test.
Gate: Word paste, mixed language, tag insertion and template persistence.

## P03 Letterhead, PDF and QR (7/7)
- [x] P03-01 Named profiles, A4/Legal/Letter/Executive/custom dimensions.
- [x] P03-02 Four margins, unit conversion, font, line height and safe area.
- [x] P03-03 Preview/test print, profile selection and serial/date toggle.
- [x] P03-04 Urdu/English PDF, tables and multipage overflow.
- [x] P03-05 Single bulk PDF, fresh page per recipient, 100+ load test.
- [x] P03-06 Authenticated plot QR and privacy-safe letter verification QR.
- [x] P03-07 Immutable content/layout snapshots and reproducible reprint tests.
Gate: three profiles, Urdu PDF, margins, QR and bulk PDF verified.

## P04 General Letterhead and Dispatch (8/8 local functional acceptance)
- [x] P04-01 Routes, menu, permissions, modern UI.
- [x] P04-02 Eight categories and custom category management.
- [x] P04-03 Create/edit draft with recipient, optional contact/address, subject, date, template.
- [x] P04-04 Atomic system serial and manual printed reference validation.
- [x] P04-05 Profile selection, preview, issue/print, snapshot.
- [x] P04-06 Register columns, filters, search and pagination.
- [x] P04-07 Draft/Printed/Hand Delivered/Couriered, tracking, audit and reprint.
- [x] P04-08 Mobile verification, invalid/revoked handling, privacy and tests.
Gate: complete draft-to-dispatch flow, unique serial, historical reprint.

## P05 Automatic Notice and Circular (9/9 local functional acceptance; financial release gate open)
- [x] P05-01 Routes/menu, project-scoped sold audience and modern UI — owner browser acceptance and 3/3 tests, 15 assertions.
- [x] P05-02 Overdue 30/60/90/custom, partial payment aging and boundary tests — owner browser PASS and 3/3 tests (20 assertions), 20/20 fixtures; actual legacy ledger reconciliation remains P01-02 and financial issuance gate.
- [x] P05-03 Upcoming 7/10 days, all sold/block filters, exclude cancelled/unsold — owner browser PASS and 2/2 tests (12 assertions); actual block mapping remains configuration gate.
- [x] P05-04 Select all across pages, individual selection, reset, server validation — owner browser PASS and 3/3 tests (10 assertions).
- [x] P05-05 All customer/plot/financial tags, due date and missing-data handling — owner confirmed preview and due date; report-only values remain unverified; reconciliation remains P01-02.
- [x] P05-06 Template, preview, atomic numbering, idempotent bulk issue and snapshot — owner demonstrated single and 3-recipient generation, NTC-2026-0005–0008; UI refinement through adce74a8 owner approved; reduced modal height requested and implemented. Dedicated replay/concurrency integration tests remain open.
- [x] P05-07 Bulk PDF, print profile, optional plot QR and failure reporting — owner reports browser PASS; 3/3 tests (19 assertions), combined three-page PDF and QR visible; actual QR destination scan not independently evidenced.
- [x] P05-08 Dashboard, Generated/Printed/Dispatched/Delivered, courier and audit — owner reports browser PASS; NoticeDispatchTest 5/5 (28 assertions), 11 routes, prior print and letter integration suites PASS.
- [x] P05-09 Plot history, exact view/reprint — owner browser PASS and 4/4 tests (21 assertions) after fixture correction; financial reconciliation remains separate release gate.
Gate: reconciled figures, correct audience, bulk issue and history.

## P06 Permissions, integrity and integration (5/5 local acceptance)
- [x] P06-01 Granular permissions and role editor integration — owner confirms permissions save correctly; migration and 3/3 permission contract tests (73 assertions), 9/9 role regression tests (494 assertions) PASS.
- [x] P06-02 Project isolation and direct endpoint authorization — owner runtime PASS 5/5 (54 assertions) at 5facf221; scoped acceptance of tested authorization scenarios.
- [x] P06-03 Concurrency, idempotency, immutable history and privacy tests — 28/28 automated tests (183 assertions) PASS; owner confirms previous issuance browser smoke test already passed. Parallel MySQL and post-snapshot rollback remain release gates.
- [x] P06-04 Performance, pagination, indexes and bulk resource limits — owner 21/21 tests (148 assertions), migration and 5/5 browser checks PASS.
- [x] P06-05 Regression and migration safety tests — owner 80 unique tests (981 assertions) PASS; eight-project posting audit clean.
Gate: automated tests and existing module regressions verified.

## P07 Browser and physical print acceptance (0/5)
- [ ] P07-01 General letter browser workflow.
- [ ] P07-02 Notice audience and generation browser workflow.
- [ ] P07-03 Physical letterhead alignment, Urdu/English and QR scan.
- [ ] P07-04 Permission, history and delivery browser verification.
- [ ] P07-05 Fix remaining defects, final regression and owner acceptance; verify actual hosting renderer, sandbox, font licensing/embedding, production editor security and deployment compatibility.
Gate: owner acceptance and all required tests pass.

## P01 batch 01 — verified source findings
Reviewed branch tree 527e82dcfb191f8e89a65b5206b2ed1208d286ae (not a commit SHA).
- composer.json declares Laravel 13, PHP ^8.3, Spatie permission ^7.3; no dedicated server PDF dependency declared there. Browser print views and bundled pdfmake exist; file-manager editor integration views do not establish editor licensing or actual paste support.
- Booking connects project/customer/plot; Lead stores names, father name, NIC, phone and address; BookingDetail stores amount and due_date; Plot stores name, size, unit, project and sold.
- BookingPaidAmountResolver uses booking voucher links for PPR, counts active cash or confirmed bank receipts, excludes pending/returned/bounced and rejects ambiguous unlinked receipts. It is an amendment resolver, not yet a complete notice balance service; approval, reversals, custom methods and date cutoff need reconciliation.
- AppHelper getSumRecovery sums active rows by plot without explicit project/type/clearance restrictions. BookingController recovery_report_details reads active PPR without explicit clearance/date cutoff. Do not copy these queries for notices.
- ExtraChargeBalance verifies EC/ECP posting and reversal links and separates pending from outstanding. Fine classification and legacy coverage remain unverified.
- Reuse voucher-table-card, voucher-column-filters, voucher-skeleton-rows, pagination and feedback JS patterns. RolePermissionCatalog requires explicit module grouping for new actions.
- ProjectVoucherPrefixCounter demonstrates transactional project locking and immutable numbering; do not mix correspondence counters with accounting counters.

## Proposed architecture — not yet approved or migrated
Shared correspondence categories, templates, letterhead profiles, documents and append-only delivery events; consider a separate counter only if necessary after concurrency design. Keep document type discriminator, project_id, optional booking/plot/recipient IDs, immutable issue-time resolved HTML and financial/layout snapshot, private PDF storage and audit metadata. Index project/type/date/status and project/plot/date, unique system serial and verification token. Preserve issued records; draft edits only, corrections via audited replacement. Never duplicate customer/plot/ledger records.
Proposed short amount = max(0, scheduled amount due through cutoff minus verified attributable payment through cutoff); keep total remaining and fine separate. Allocate verified payments oldest installment first for aging, subject to actual ledger reconciliation. Upcoming window excludes today by default; notice payment deadline is separately entered, not inferred from schedule. Block generation for unresolved attribution rather than guess.
Proposed serial SYS-YYYY-NNNN unique globally, notice separate series; project permissions still apply. Manual printed number stored separately, duplicate/reuse rules require confirmation for multiple books and multipage printing. Public QR exposes minimal validity/identity only, full letter requires authorization; plot QR requires authenticated project access.
No finance behavior changes in this batch. No migrations. No runtime tests run.
Next: inspect ownership/block mapping, approval/custom/reversal/fine logic and run sample reconciliation; validate editor/PDF proof of concept and hosting constraints.

## P01 batch 02 — executable prototypes (2026-12-01)
Commits: 71c6b87 (pure notice balance calculator), 75f2b2e (20 deterministic fixture assertions), 5402547 (local read-only evidence audit), 8cfd4bc (offline editor/print prototype).
- Payment approval source inspected: SourceApprovalReadiness requires active approved PPR, and bank clearance plus bank_post_at for bank methods. PostingReportReader verifies exact reversal legs and typed source links; PostedVoucherLedgerGate verifies physical ledger links. OriginalBookingDepositWorkflow links PPR to booking and EC to booking/charge type. Legacy/unlinked/unsupported payment evidence must block calculation, not silently count as zero. Prototype audit is intentionally conservative and cash-source focused; alternate typed source, custom method and legacy coverage must be checked against real data before production.
- Block mapping: plots.road_id links to roads, which has no zone/block FK; projects.zones is project-level, not per-plot ownership. Do not treat road, customer zone or name prefix as block. Proposed explicit nullable block/zone FK on plots using existing project_zones with project validation, only if owner confirms zones mean blocks; otherwise dedicated block master. No migration yet.
- Fine: finance_extra_charge_sources explicitly maps booking and charge_type_id; ExtraChargeBalance verifies EC/ECP settlement and reversals. Fine type IDs require explicit admin confirmation; other charges remain separate. No automatic fine accrual introduced.
- Pure calculator uses integer minor units and FIFO allocation; due today included in short, upcoming excludes today, days measured from oldest unpaid due installment; short, pending, advance, remaining, fine and other charges separately reported. Schedule total mismatch, duplicates, overpaid/unclassified charges and unresolved receipts fail closed.
- Local HTML prototype uses native rich-text editing and whitelisted clipboard HTML, tables/lists/basic formatting, RTL/LTR, local Nastaleeq font and adjustable A4 print margins. No production routes or persistence, no third-party editor license dependency. Actual Word clipboard fidelity, Nastaleeq rendering/embedding, server-side PDF and bulk generation remain acceptance checks; browser print is not a server PDF engine.
- Proposed schema remains five correspondence tables, conditional numbering counter, no duplication of existing finance data. Global serial uniqueness and transactional allocation; manual printed reference uniqueness depends on book/profile policy; QR public minimal verification only.
- No migrations or production finance changes. Local runtime and browser acceptance not yet run against owner's environment.

### Local verification
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php -l app/Services/Correspondence/NoticeBalanceCalculator.php
php -l tools/correspondence/phase01_audit.php
php tools/correspondence/phase01_fixture_check.php
php tools/correspondence/phase01_audit.php 3 10
Start-Process (Resolve-Path "tools/correspondence/phase01_editor_print.html")
```
Project 3 is an example from prior testing; select the intended project. Audit only local/testing and reports amounts in cents. If FINE_TYPE_MAPPING_REQUIRED, confirm charge type IDs from printed list, then set `$env:NOTICE_FINE_TYPE_IDS = "actual comma-separated IDs"` and rerun; remove environment variable afterward. Do not guess IDs.
Compare several booking IDs to actual ledger (cash, bank cleared/pending, returned, reversal, fine). For editor paste a non-sensitive real Word table, bold text, bullet list and Urdu paragraph, test RTL/LTR, change margins and Save as PDF at 100% with browser headers/footers off. Confirm font is Nastaleeq, text isn't clipped and pages align. No task checked until acceptance evidence.

## P01 batch 03 — owner local test evidence (2026-12-01)
- Pull through 43ebc19 successful; PHP lint calculator and audit PASS; fixture check 20/20 PASS.
- Owner screenshot confirms offline editor loads, Urdu RTL sample visibly rendered, Jameel Noori Nastaleeq candidate detected. Actual Word paste, PDF embedding and physical print still unverified.
- Project 3: 33 sold plots grouped by roads (3 Main Front Road, 30 55ft Road); charge type list empty; zero selected bookings, no actual ledger verified.
- Source inspection confirms bookings.cancel_status is MySQL ENUM('0','1'). Audit incorrectly compared numeric 0, which can select enum index zero rather than string '0'. Fixed both filters to string '0', also require active status, added booking-state and project counts, explicit no-eligible-booking failure. Commit 21c945e. Runtime retest required; other data discrepancies may remain.
- No migrations or data writes. Phase 01 remains in progress, 0/5 fully accepted tasks (20/20 fixture checks independently passed).

## P01 batch 04 — booking selection retest (2026-12-01)
- Owner confirmed 20/20 fixture checks again. Project 3: 34 non-archived active bookings, 33 sold plots; ten selected, all blocked by UNATTRIBUTED_PPR. No actual balance verified.
- Existing BookingController::syncBookingVoucherRecord links current receipt to booking; BookingPaidAmountResolver explicitly blocks unlinked legacy receipts. Do not bypass or rewrite ownership automatically.
- Commit 6b013f9 adds read-only per-receipt evidence: existing voucher links, historical candidate booking IDs, exact physical ledger links, approval/clearance, typed cash posting batches. Labels are diagnostic candidates, not verified attributions. No DB writes. Next use evidence output to determine safe legacy handling and verify real amounts.
- Editor did not open because last command block omitted Start-Process. Reopen offline prototype separately. Word paste and PDF still pending.

## P01 batch 05 — integrated editor workspace
- Owner requested editor within ERP instead of file://. Added master-layout view (e95c1f2), improved toolbar and Urdu font size (9a2ca3f), authenticated local/testing-only routes with update setting permission and sandboxed print frame (55720e9), and Correspondence navigation (1d78e52).
- Route: /admin/correspondence/editor; sample content only; no persistence, no migrations, no production exposure. Browser acceptance and print dialog in sandbox remain untested. Temporary settings permission to be replaced by dedicated correspondence permission in implementation phase.
- Owner diagnostic report: ten sample bookings still blocked; old PPR sources generally approval=0, no explicit booking voucher links or typed batches; some have matching physical CR ledger legs, others none. Unique candidate ownership alone does not prove financial posting. No legacy payment modification or balance verification in this batch.
- Local checks: php artisan optimize:clear; php artisan view:cache; php artisan route:list --path=correspondence; open Correspondence > Letterhead Editor from existing logged-in project. Verify paste and print. Phase remains in progress.

## P01 batch 06 — modern native editor workspace
Owner screenshot confirms integrated navigation and editor opened successfully; requested modern editor rather than basic HTML controls. Replaced editing iframe with native Summernote Lite (existing bundled v0.8.18 MIT license notice), page canvas, full toolbar, Urdu/English direction, paper presets/custom size, margin and typography controls, print area diagram and isolated print preview dialog. Commits 3e211cd, 17d1ab1, 3566e8d. No new dependencies or migrations. Sanitized clipboard subset; real Word paste fidelity, RTL selection, print/PDF and browser acceptance still pending. Bundled editor version is old; security and supported version review required before production. No persistence or production access enabled. Legacy PPR reconciliation remains blocked; no finance changes. Phase 01 remains in progress.

## P01 batch 07 — editor viewport refinement
Owner screenshot confirms Summernote workspace and page setup render; requested taller equal-height cards and no main-page scrollbar. Added measured viewport/footer height, page-scoped overflow containment, compact settings spacing and asset cache versions (39bf2c0, 847c597, d12f779). Small-screen fallback scrolls inside workspace. Local browser recheck pending; no database changes, no phase acceptance change.

## P01 batch 08 — design baseline and remaining runtime gates
- Owner screenshot and feedback approve taller equal-height cards, page setup without visible scrollbar and document internal scrolling at tested resolution.
- Architecture baseline: docs/NOTICE_LETTERHEAD_ARCHITECTURE.md (4145f25). Six shared tables including independent atomic sequence counter; project scoping, immutable issued documents, reference namespaces, QR privacy, block mapping and fine policy defined. Block/sector semantics and actual mappings still require data confirmation before P05; no schema changes yet.
- Legacy comparison script tools/correspondence/phase01_legacy_comparison.php (15fa9ac) reports provisional customer-ledger totals independently of strict posting evidence, never authorizes issuance or modifies data. Owner must compare actual statements; prior ten strict samples remain blocked. No claims of reconciliation.
- P01-01, P01-03 and P01-04 complete as planning deliverables; P01-02 and P01-05 remain open. Browser editor rendering verified but Word paste, PDF and server renderer feasibility not verified. No new migration or finance writes.
- Run php tools/correspondence/phase01_legacy_comparison.php 3 and compare with customer ledger; test Word paste and PDF in integrated editor. Phase 01 remains 3/5, not accepted.

## P01 batch 09 — owner browser acceptance and legacy comparison
- Owner reports all browser checklist tests PASS, including Word paste, RTL/LTR, margins, preview and browser PDF. This is owner-reported acceptance; server-side PDF hosting feasibility and font deployment/embedding licensing remain open.
- Local pull/lint successful, calculation fixtures 20/20 PASS, legacy comparison emitted 33 provisional booking rows for project 3. All issue_allowed=false. Some receipts precede booking dates; some active PPR totals exceed cleared/cash candidates (e.g. bookings 191, 192, 196, 197). Actual statement and source reconciliation remains unverified. No finance writes or migrations.
- P01 remains 3/5 fully accepted planning tasks; P01-05 browser sub-gate passed but server renderer feasibility open; P01-02 remains blocked. Independent P02 editor/template work may proceed without enabling financial notices or bypassing these release gates.

## P01 batch 10 — deployment deferral and financial reconciliation
- Owner explicitly deferred live server testing until all modules are complete. Record it as a mandatory P07 deployment gate, not as a passed hosting test. Prior isolated PDF proof and owner browser acceptance cover development feasibility; owner latest PHP CLI lint and 20/20 fixture tests PASS. The PHP renderer itself has not been executed on owner's system.
- Strict audit correction fa4a8b4: include pre-booking active receipt candidates through cutoff, check typed PPR series, do not classify unapproved cash as merely pending, fail closed on uncertain inactive receipts. No finance writes.
- New statement reconciliation aa728ff: exact decimal comparison against existing report's due + active PPR debits - active PPR credits formula; separate cash/cleared candidate totals, date and evidence discrepancies, sector definitions, ambiguous ownership and charge flags. Project-scoped, read-only, all issue_allowed=false. Run php tools/correspondence/phase01_statement_reconciliation.php 3. Matching totals are not independent proof of payment. No actual sector assignments inferred.
- P01 is 4/5 after owner-approved deferral; P01-02 remains open until actual ledger reconciliation, including historical evidence and fine classification, is verified. Phase 02 not started. No migrations or data modifications.

## P01 batch 11 — owner acceptance of transition
- Owner supplied six detailed Customer Recovery Report screenshots. Existing statement balances confirmed for bookings 188 (250000), 191 (276572), 192 (-59000), 196 (65000), 197 (-35000), 239 (150839). Prior booking 121 due 1647677, received 850000, balance 797677 also confirmed. This verifies report parity, not independent receipt certification or candidate notice balance correctness.
- PPR debit rows visible in 188 (62500, CP Clear narrative) and 239 (10000); other candidate differences remain subject to clearance/source verification. No finance data changed.
- Owner explicitly requested moving to P02 and ending repetitive browser testing. P01 transition authorized with P01-02 still open (4/5 tasks accepted); carry financial reconciliation, schedule completeness, fine classification and actual block mapping as mandatory P05 release gates. Live hosting checks remain P07. Do not issue financial notices with unresolved evidence. P02 authorized, implementation not yet started in this tracker update.

## P02 batch 01 — implementation and owner browser acceptance
- Implementation through 654f631: one shared correspondence_templates migration, project-scoped CRUD with existing update setting permission and local/testing restriction, soft archive, default Urdu templates, native editor, variable insertion and synthetic preview, AJAX manager, search/pagination, server and client HTML allowlists. All 15 requested variables included (original tracker count corrected).
- Owner reports all 8 browser checklist items PASS. Screenshots show installed default templates, saved custom templates, Urdu content loading, insertion at cursor, and resolved sample preview. No repeat browser test requested.
- P02-01/02/03/06 accepted for development; P02-04/05 remain open until executable phase02_fixture_check.php results verify unknown/split tags and unsafe HTML. Local PHP runtime available to assistant lacks DOM extension; no automated PASS claimed. Production dependency/security, dedicated permissions and cross-project integration verification remain mandatory before release.
- No finance changes. P01-02 remains open as P05 release gate. P03 not started.

## P02 batch 02 — final local acceptance
- Owner terminal output confirms 14/14 phase02_fixture_check.php PASS (HTML sanitization, formatting, Urdu, all 15 tags, invalid/split tags and both default notices). Owner earlier reported 8/8 browser checks PASS. P02 accepted 6/6 for development. Production editor dependency/security and granular permissions remain P06/P07 release gates.

## P03 batch 01 — shared print engine implementation
- Added project-scoped letterhead_profiles migration 2026_12_01_231000, profile CRUD with current settings permission and local/testing restriction, A4/Legal/Letter/Executive/custom sizes, validated four margins in mm with inch conversion in UI, base font and line height, serial/date/QR switches, named profiles, test print and page preview.
- Shared PrintLayout, PdfRenderer, PrintQr and PrintSnapshot services: sanitized recipient-specific HTML, CSS print page breaks, max 150 recipients, bounded input/output, sandboxed headless Chromium via Playwright, no external page requests, private snapshot PDF with SHA-256, saved PDF list and exact-byte reprint. Sample-only workflow; no production documents or finance records issued. Snapshot test file uses isolated fake storage.
- QR: random 256-bit sample token, hash-indexed private verification record bound to original saved PDF integrity; public local test endpoint returns sample status only; authenticated plot QR requires project, plot and customer scope plus read plot and view booking report permissions, opens scoped ledger. Actual issued-letter serial/manual-reference verification and revoke lifecycle depend on P04 issuance; no fabricated official verification. Actual notice recipient selection and financial amounts remain P05.
- Added Windows renderer setup helper, pinned Python dependencies, layout/QR fixtures and PDF preflight script. No Composer changes. No finance changes. Existing editor maintained.
- Isolated development evidence: synthetic HTML rendered with sandboxed Chromium as non-root (installed Playwright 1.57.0, system Chromium, qrcode 8.2, pypdf 5.9.0). 100 unique numbered recipients in one 100-page A4 PDF, ordered references and A4 dimensions independently checked, Noto Nastaliq Urdu embedded, first page visually inspected, standalone QR decoded successfully. Separate 110-row overflow test yielded seven pages; final recipient starts on fresh page with preceding table complete. This is renderer/layout proof with independently assembled synthetic HTML, not full Laravel integration or exact pinned Windows package test. PHP DOM missing in assistant environment; repository PHP fixture and Laravel snapshot tests not executed here.
- P03-01–07 implementation delivered for development/sample scope; acceptance boxes remain open pending owner local migration, profile CRUD, renderer, PDF, QR, reprint and tests. Live hosting/font deployment verification remains P07. P04 not started. Latest implementation through 199fbee.

## P03 batch 02 — local acceptance and renderer failure
- Owner terminal evidence: Phase 02 fixtures 14/14, Phase 03 fixtures 20/20, snapshot tests 4/4, migration and 19 routes PASS. Renderer dependencies installed on both Windows workstations. Owner screenshots confirm three named profiles and switching dimensions/margins, test print preview and browser PDF saved (browser headers/footers were enabled; turn off for letterhead). Inch conversion/update not independently confirmed.
- Single PDF with QR and bulk PDF without QR both returned HTTP 503. Underlying exception not supplied; machine-specific executable paths and renderer launch/render failure are candidates, not established causes. Added configuration-only repair mode (no downloads), explicit safe stage codes and logged process errors, retained Chromium sandbox. Retest required; no claim of resolved renderer. QR, bulk, saved PDF browser acceptance remain open. No migrations, no finance changes, no Phase 04.

## P03 batch 03 — Windows subprocess fix
- Owner log confirms Python import asyncio / _overlapped fails with WinError 10106 before Chromium launch. Python CPython issue #118234 documents the same failure when SystemRoot is absent. Targeted fix 646b84c explicitly preserves Windows SystemRoot/WINDIR and available user/temp/path variables in Symfony Process; sandbox retained. Missing SystemRoot is the leading hypothesis, not independently confirmed on workstation. No dependency reinstall or DB changes. Single PDF retest first, then bulk, QR and snapshot reprint. P03 acceptance remains open; P04 not started.

## P03 batch 04 — local acceptance
- Owner screenshots confirm single PDF with/without QR, serial/date controls, 100-page bulk PDF after Windows subprocess fix, mobile QR decoding and correct authorized plot ledger for ID 669. Owner reports sample QR verification, saved PDF reprint and Urdu PDF PASS; screenshots confirm sample verification message, Urdu two-page PDF and margin conversion/update persistence (40 mm after refresh).
- Minor open polish: unit round-trip produces 35.0012/25.0012 mm instead of exact original 35/25; preserve canonical mm values in future UI refinement. Not a material print alignment blocker. Urdu default template spans two pages; physical alignment remains P07.
- P03 accepted 7/7 for shared local sample workflow. Official issued-letter verification remains P04, financial recipient data P05, unauthorized/cross-project endpoint verification P06, actual hosting and physical print P07. P04 not started. No application code or database changes in this acceptance commit.

## P04 batch 01 — initial integrated register
- Added correspondence_categories, correspondence_letters and append-only correspondence_letter_events migration; project-scoped draft CRUD, global annual serial with transaction lock and unique constraints, project-scoped manual reference uniqueness, immutable issued PDF, delivery transitions, courier tracking, revocation and privacy-limited QR verification. Existing local/testing restriction and update setting permission retained; granular permissions remain P06.
- Added dispatch register sidebar entry, AJAX column filters, pagination, draft editor, profile/template selection, draft preview, issuance, audit view and reprint. Added serial and state fixtures. No finance changes.
- P04 acceptance pending actual migration, PHP tests and browser workflow. Known follow-up: official QR currently encodes opaque verification URL (serial/manual reference displayed on verification page rather than encoded separately); issuance holds DB transaction during rendering, storage orphan cleanup on failed commit and concurrency/integration tests remain open. P05 not started. Latest code through c99b77b.

## P04 batch 02 — minimal schema revision before migration
- Owner confirmed original P04 migration has not been run and requested fewer tables. Revised the same pending migration to create only correspondence_letters (including events JSON), plus nullable correspondence_categories JSON on existing projects. Existing settings schema is global and has no project_id; project-owned JSON avoids a new lookup table and global setting UI exposure.
- Controller now serializes category updates under project row lock and appends letter events under letter row lock in transactions; existing API and UI remain unchanged. JSON history is application-level audit, not independently immutable storage. No separate correspondence_categories or correspondence_letter_events table is created. Do not run revised migration against a database that already ran original version without reconciliation.
- Local migration and runtime acceptance pending. P05 not started.

## P04 batch 03 — local functional and navigation acceptance
- Owner terminal evidence confirms revised single-table migration, PHP lint, Blade cache, 16/16 fixtures and 31 correspondence routes. Browser evidence confirms draft create/edit/preview, issuance with sequential serials, PDF generation/view, Printed transition and JSON audit history, duplicate manual reference rejection and custom category availability.
- Owner confirms modern register filters, action menu and modal operation; screenshots confirm shared listing layout. Dashboard navigation fix through 4ad9ad7 accepted by owner; explicit tab click opens sidebar without navigating away. AGENTS.md records User directory as mandatory UI reference.
- Outstanding P04 gates: Couriered tracking persistence, official QR destination verification, concurrent issuance and failed-PDF cleanup/integration checks. Exact reprint integrity and cross-project authorization remain to be verified; P06/P07 release gates unchanged. No new schema required for this acceptance update. P04 not fully closed; P05 not started.

## P04 batch 04 — remaining browser evidence
- Owner screenshots confirm Couriered status and persisted TCS / TEST-123456 for SYS-2026-0001; latest audit entry below visible area. Official QR verification for SYS-2026-0002 displays correct serial, LH-002, issue date and category without recipient details. Two-window issuance smoke test confirms unique SYS-2026-0003 (LH-004) and SYS-2026-0004 (LH-003), both Issued. Exact overlapping backend requests and both new PDF reads not evidenced.
- Failed PDF cleanup, transaction/concurrency integration verification and remaining release/security gates still open. P04 not formally closed. No schema changes.

## P04 batch 05 — local integration evidence
- Owner terminal confirms 6/6 integration tests (29 assertions) and 16/16 fixtures PASS through 1a20aba1. Renderer failure, checksum rejection, targeted discard, cross-project controller read denial, existing issuance retry and duplicate global sequence tested. Actual simultaneous MySQL requests and post-snapshot rollback remain P06 verification gates; full production permission/hosting gates unchanged.

## P05 batch 01 — audience directory implementation
- Added NoticeAudience query, CorrespondenceNoticeController, two authorized routes and Correspondence sidebar entry, shared modern directory Blade and jQuery adapter. Sold, active plot + active non-cancelled/non-archived booking + active project-matched lead required; ambiguous current owners excluded. No road-to-block assumption; no finance writes or new schema. Server-side pagination, heading filters/sort, full filtered exports, refresh, skeleton and internal card scroll. Existing settings, read plot and view booking report permissions required; local/testing only.
- Added NoticeAudienceTest for eligibility, ambiguity, filtering and presentation on isolated SQLite. JS syntax checked; PHP runtime and browser parity not executed by assistant. P05-01 implementation delivered through 292eba64, acceptance pending. P05-02–09 not marked complete; strict evidence reader previously added 24e4376. Financial reconciliation and actual block mapping remain mandatory gates.

## P05 batch 02 — sidebar compilation repair
- Owner reported shared sidebar Blade ParseError after P05-01. Replaced adjacent nested permission directives with one explicit combined permission condition, preserving both required abilities (76da4251). Browser and compiled PHP verification pending on owner workstation. No schema or financial changes; P05-01 acceptance remains open.

## P05 batch 03 — browser acceptance and test helper repair
- Owner screenshots confirm 33 eligible sold audience records, modern directory layout, fixed pagination footer and internal scroll. Owner confirms column filters and exports working; Plot No filter A shows 27 records. Sidebar ParseError resolved in browser. Project switching not independently evidenced.
- Automated test initially failed at class declaration because private seed() collided with Laravel TestCase public seed(); renamed fixture helper to seedAudienceFixture() and all calls (e6fe7e75). No business logic or schema changes. P05-01 automated rerun pending; not marked fully accepted until test result.

## P05 batch 04 — P05-01 acceptance and financial audience implementation
- Owner terminal confirms NoticeAudienceTest 3/3 PASS (15 assertions); earlier browser confirms audience, filters, exports and internal scroll. P05-01 locally accepted; full permission integration remains P06.
- P05-02 adds verified financial audience, actual active PPR statement parity gate, current-date FIFO aging, 30/60/90/custom minimum overdue days, due date and exact money filters, outstanding fine, pending payment and explicit evidence status/reason. Unverified rows retain null financial amounts and cannot enter overdue selection. Existing shared filter UI and exports retained. Config adds NOTICE_FINE_TYPE_IDS for explicit classification; no inferred fine mapping. Added PPR link context and unattributed ECP checks. No schema or finance writes.
- Bounded at 2,000 matching bookings per computation; repeated export pagination recalculates, performance gate remains P06. JS syntax PASS; new PHP tests not run by assistant. Actual ledger reconciliation remains a release gate; strict evidence may block legacy rows. No issue endpoint enabled. P05-02 acceptance pending owner terminal and actual ledger report. P05-03 not started.

## P05 batch 05 — upcoming and circular audience
- Owner confirms P05-02 browser PASS, NoticeAudienceTest 3/3 (15 assertions), NoticeFinancialAudienceTest 3/3 (20 assertions), phase01 fixtures 20/20. Screenshot confirms unresolved legacy receipts still excluded from financial selection; no claim that P01-02 reconciliation is complete.
- Added upcoming 7/10/custom 1–365 day filters, inclusive final day and exclusive today, remaining unpaid upcoming amount after FIFO allocation, next unpaid date within selected window, general circular mode independent of financial evidence, explicit project/plot block mapping and shared heading filters. General mode clears financial filters and does not calculate financial values. Existing audience eligibility remains unchanged. No database migration or finance write.
- NOTICE_BLOCK_MAP configuration accepts JSON of project IDs to plot ID/name maps; defaults empty, never guesses from plot number or road. Actual block assignments not supplied or verified. Added NoticeCircularFilterTest for boundary calculations and project-scoped block mapping. JS syntax checked; PHP runtime and browser acceptance pending. General circular generation itself belongs to later milestones. No financial issuance enabled.

## P05 batch 06 — recipient selection
- P05-03 owner reports browser PASS and 28/28 automated checks (2 circular, 3 financial, 3 audience, 20 fixtures). Screenshots show upcoming amount/date and general mode; real block assignments remain unconfigured. P05-03 locally accepted for implemented scope.
- P05-04 adds per-booking checkboxes, server-provided eligible IDs for the whole filtered audience, cross-page select all, count, clear, selection reset on filters/mode, retention on paging/refresh with eligibility intersection, fresh POST validation using the same authorized project and filters. Financial selection requires Verified; general selection requires Not required. No issuance, persistence or schema writes. Added NoticeRecipientSelectionTest. JS syntax checked; PHP and browser tests not executed here. Actual issuance must revalidate independently; legacy ledger reconciliation and block mapping still open.

## P05 batch 07 — actual notice variables
- Owner confirms P05-04 browser PASS, cross-page 33/33 selection, individual deselection, clear and validation success for 29 recipients. RecipientSelectionTest 3/3 (10 assertions), CircularFilterTest 2/2 (12), FinancialAudienceTest 3/3 (20), AudienceTest 3/3 (15). P05-04 locally accepted.
- P05-05 adds NoticeVariables service using freshly authorized audience, actual lead name/father/NIC/contact/address, plot information and verified cents. General mode never supplies financial tags. Missing fields remain null; referenced missing tags reject rendering. Explicit payment deadline (not oldest installment), notice number reserved only at issuance, preview serial clearly nonofficial. Total_Fine maps outstanding fine; Short_Amount maps current short, not upcoming amount. Added single-recipient variable preview modal and protected POST route, no-store response; output escaped. No new schema or financial writes. Added NoticeVariablesTest, JS syntax checked; PHP runtime/browser tests pending. P05-06 template/editor integration and issuance not yet implemented. Block mapping and legacy financial reconciliation remain open gates.

## P05 batch 08 — legacy receipt reconciliation repair
- Owner confirms NoticeVariablesTest 4/4 (23 assertions), all prior audience suites PASS (15 total tests, 80 assertions). General circular preview intentionally suppresses financial amounts; booking 240 financial mode remained unresolved. P05-05 acceptance remains open pending real financial preview.
- Legacy PPR attribution now permits unlinked receipts only for a unique historical customer/plot booking with no conflicting voucher link. LegacyNoticeReceipt checks approval, active status, bank clearance, exact balanced linked accounting legs and matching customer/plot receivable credit. Existing typed posting checks retained. Statement parity now excludes future, unapproved and uncleared receipts. No financial writes or migrations.
- Added LegacyNoticeReceiptTest including booking 240 screenshot-derived reference schedule/receipt amounts (sale 4,125,000; paid 804,000; due 877,600; short 73,600; upcoming 75,520). This is a synthetic regression fixture, not proof of actual DB reconciliation. Owner runtime verification pending. Legacy reversals with ambiguous source identity, missing bank posting timestamps, unclassified charges and actual block mapping still require review. General circular financial tags remain intentionally unavailable.

## P05 batch 09 — actual due date and report comparison
- Owner screenshots confirm booking 194 verified variables but missing default due date; only one verified plot. General circular B-34 still had missing financial values. Default Due_Date now oldest unpaid installment, otherwise next unpaid future installment beyond the filter window; explicit deadline overrides. General preview rechecks selected booking financial evidence independently; verified amounts populate normally. Unverified amounts from active PPR customer payment report calculation appear separately labelled report-only in preview, not as template values or eligible for issuance. Fine remains unavailable without verified evidence. Selection rules unchanged. Updated variable regression tests and modal text. JS syntax checked, PHP/browser runtime pending. Actual receipt evidence reconciliation remains unresolved; P05-05 acceptance open. No migration or financial writes.

## P05 batch 10 — actual notice composition and generation
- Owner confirms P05-05 actual variable preview and due date fix; B-34 report-only amounts match screenshot, not verified for issuance. P05-05 locally accepted for preview scope; reconciliation gate retained.
- P05-06 adds Summernote compose modal, existing template picker, variable insertion, RTL/LTR, actual recipient previews, single/bulk generation (maximum 150), global annual NTC serials sharing existing sequence lock, request-key replay protection, transactionally saved rendered content and variable/financial snapshots. Reuses correspondence_letters with three nullable columns and two indexes; no new table. Official dispatch query excludes notices. General circular without financial tags works for eligible sold plots; missing referenced variables block generation. PDF/layout selection and QR remain P05-07; generated register/history remain P05-08/09. JS syntax checked; PHP runtime, database migration and browser acceptance pending. No finance writes.

## P05 batch 11 — compose modal refinement
- Owner terminal confirms notice identity migration, Blade cache, controller PHP syntax, 5/5 variable tests (26 assertions), 3/3 selection tests (10 assertions) and five notice routes. Browser confirms single generation NTC-2026-0005 and three-recipient batch NTC-2026-0006–0008. Functional browser scope accepted; dedicated generation/replay/concurrency integration evidence is still outstanding.
- Owner requested improved modal layout. Compose now uses a wide responsive two-pane editor/preview, independent scrolling, fixed header/footer, individual recipient picker and previous/next controls. Generated response and idempotent replay return saved rendered HTML and actual serials; successful generation switches preview to stored content and locks editing. Variables modal widened with sticky table header. No new migration or accounting changes. JS syntax checked; updated visual layout and generated preview awaiting browser retest. P05-07 PDF/print work not yet implemented. Financial reconciliation remains open.

## P05 batch 12 — saved notice PDF and modal sizing
- Owner approved side-by-side compose UI and generated content with NTC-2026-0009 visible; requested shorter modal. Desktop height now min(82dvh,820px), capped to leave viewport clearance, with centered layout and responsive independent scrolling.
- P05-07 adds saved notice batch selection (1–150 distinct IDs, current project, generated notices only with permitted statuses), paper preview, current PDF and combined PDF using existing PrintLayout/PdfRenderer/PrintSnapshot; named letterhead profiles, paper sizes/custom dimensions, four margins in mm, font/line spacing, serial/date toggles and optional authenticated plot-ledger QR. Rendered saved body, not refreshed financial data. Separate page starts per recipient; long content may span multiple pages. PDF failure returns error without changing notice status. PDF opens via existing private snapshot route. Physical printing does not automatically mark Printed. No schema or financial writes. Added NoticePrintBatchTest; JS syntax checked, PHP tests and actual Chromium rendering not executed by assistant. Durable notice-to-PDF register links, status actions and exact historical reprint remain P05-08/09. Current UI exposes PDF actions immediately after generation; register-based retrieval follows P05-08. Existing ledger reconciliation, block mapping, concurrency and production gates retained.

## P05 batch 13 — notice register and dispatch
- Owner confirms P05-07 browser acceptance, reduced modal height, actual three-page combined PDF and QR rendering, PHP syntax and Blade cache, NoticePrintBatchTest 3/3 (19 assertions), NoticeVariablesTest 5/5 (26), NoticeRecipientSelectionTest 3/3 (10), six routes. QR destination scan and physical print not independently evidenced.
- P05-08 adds Notice Register navigation, five project-scoped summary cards with status filters, modern directory columns, sorting, pagination, exports, details/audit modal and snapshot financial amounts. Strict Generated → Printed → Dispatched → Delivered transitions under row lock, explicit Hand/Courier method, required courier/tracking, actor/time/notes audit, no automatic Printed on PDF creation. Newly generated PDFs linked in existing events JSON, first individual snapshot preserved, combined PDFs identified as such; private notice-specific PDF endpoint validates membership, generic sample snapshot endpoints exclude linked notice files. Existing pre-P05-08 PDFs cannot be reliably associated automatically; users may recreate them from stored notice content. No schema changes. NoticeDispatchTest added; existing phase04 fixture updated for existing notice identity migration. JS syntax checked; PHP/browser execution pending. Register currently loads paginated metadata for client filters; server-side scalability remains P06. Plot profile history and exact reprint verification remain P05-09; financial reconciliation and production gates remain open.

## P05 batch 14 — dispatch controller compatibility
- Owner terminal: NoticeDispatchTest 4/4 (23 assertions), NoticePrintBatchTest 3/3 (19), CorrespondencePhase04IntegrationTest 6/6 (29); Blade cache and syntax checks passed. Route listing exposed inherited Controller::dispatch($job) signature collision, so P05-08 remains awaiting runtime/browser acceptance.
- Renamed notice controller action to updateDispatchStatus and updated route binding without changing URL/name or payload. Added regression test loading controller and asserting route action. No migration or data changes. New regression execution and route listing pending owner verification.

## P05 batch 15 — plot notice history and historical reprint
- Owner confirms P05-08 browser PASS; screenshots show register, column filter, details, status modal, saved individual PDF link. Terminal NoticeDispatchTest 5/5 (28 assertions), all 11 routes, earlier NoticePrintBatchTest 3/3 (19) and phase04 integration 6/6 (29). Full delivery transition browser evidence relies on owner's acceptance.
- P05-09 adds Notice History entry in existing Plot Booking History, opening a plot-scoped reuse of the modern notice register. Server filters by immutable saved plot ID in notice_data.financial, not display name or current booking, preserving historical notices across owners. Current project and non-deleted plot required; existing correspondence permissions/local environment gate retained. Scoped summaries, filters, pagination and audit/detail actions reused. Reprint saved PDF opens first individual snapshot without rendering or modifying history; separate Create new PDF action remains available. Combined PDFs remain explicitly labelled in audit history. Pre-link PDFs require creation of a new individual snapshot; no automatic association. Added NoticePlotHistoryTest for same-name plots, historical bookings, cross-project/missing/archived plots, preserved snapshot bytes/content/financial values and route binding. JS syntax checked; PHP/browser tests pending. No new tables, migrations or finance writes. Full financial reconciliation, block mapping, dedicated generation concurrency, production gates and P04 formal checklist reconciliation remain outstanding; do not declare production readiness or P05 fully accepted yet.

## P05 batch 16 — history acceptance and header polish
- Owner reports all P05-09 browser tests PASS: A-4 (plot 594) three notices, B-34 (plot 681) four, A-9 (plot 600) empty, saved PDF audit visible. Requested heading left and Plot Booking History / All Notices buttons right in same header row. Implemented responsive flex header in shared notice register view (6b7dfd52).
- Owner terminal: 3/4 NoticePlotHistoryTest passed; original PDF preservation test failed because fixture omitted required margin measurements, not because of snapshot behavior. Fixed fixture to supply complete A4 and Legal layout (6e2bcab6), retaining original byte/content/status assertions and production validation. Seven other notice suites passed (24 tests, 130 assertions); 12 routes, syntax and Blade cache passed. Corrected test runtime and header visual verification pending. No schema/data changes. P05-09 remains awaiting final terminal acceptance; ledger reconciliation and other recorded release gates unchanged.

## P06 batch 01 — granular correspondence permissions
- P05-09 owner terminal 4/4 (21 assertions), previous browser acceptance retained; header visual recheck not independently supplied. Financial release gate unchanged.
- Added 21 web permissions in five existing role-editor groups, idempotent registration migration, no automatic role grants, no new tables. Replaced update setting middleware on correspondence routes, retained local/testing and existing plot/report prerequisites. Letter dispatch/revoke separately checked by requested status, plot history requires notice view plus history. Updated sidebar, plot history and main correspondence action visibility, optional template/profile requests, and script versions. JS syntax checked on changed scripts. Added route/catalog contract tests. PHP runtime, migration and role browser testing pending; complete authenticated denial matrix, project isolation and shared snapshot authorization remain P06-02. Assign new permissions explicitly to intended roles, including existing administrators if required. Letter creation requires profile view to select saved layout. No finance data writes.

## P06-02 authorization batch
- Owner terminal at 8a66f7ac: RoleManagementModernizationTest 9/9 (494 assertions), CorrespondencePermissionContractTest 3/3 (73), CorrespondencePhase04IntegrationTest 6/6 (29). P06-01 accepted locally.
- 1a4f60d adds CorrespondenceAuthorizationIntegrationTest: real authenticated permission denial, view prerequisite, foreign document/project denial, generic snapshot isolation and separate dispatch/revoke authorization. SQLite memory and fake storage only. New suite not yet executed in owner environment. No schema changes or production rollout. Financial reconciliation and production gate remain open.

- P06-02 owner terminal at 5facf221: CorrespondenceAuthorizationIntegrationTest 5/5 PASS (54 assertions), with valid layout fixture and JSON project cookie credentials; no production guard bypass. P06-02 locally accepted for tested scope. P06-03 remains pending, financial reconciliation and production release gates unchanged.

## P06-03 — correspondence integrity
- Shared global serial lock and locking sequence reads for notices/letters; batch UUID retained in existing notice JSON, exact request replay returns saved records, conflicting recipient sets or content rejected. Older batches without UUID retain overlapping-recipient replay protection only. No migration.
- PDF metadata explicitly distinguishes sample from private snapshots; generic sample endpoints reject unclassified legacy files and orphan private files. Previously saved official PDFs remain accessible through their authorized record routes. Old samples must be regenerated; no files deleted. Internal request identifiers removed from detail responses.
- Added CorrespondenceIntegrityTest and extended authenticated authorization tests. Runtime verification pending; SQLite tests do not prove simultaneous MySQL locking. Actual parallel issuance and post-save rollback testing remain required before production acceptance. Financial reconciliation unchanged.

- P06-03 owner terminal at 7615c3c4: 28/28 tests PASS (183 assertions), four PHP syntax checks and Blade cache PASS. Owner confirmed previous browser workflows already accepted; do not repeat them. Only new simultaneous Notice/Letter issuance smoke check remains for local browser acceptance; genuine parallel MySQL and post-snapshot rollback evidence remain release gates. Future milestone browser instructions must cover only newly changed behavior, not previously accepted workflows.

## P04 formal acceptance reconciliation (2026-12-02)
- Owner explicitly confirms all eight P04 milestones were previously completed. Recorded local functional acceptance (8/8), supported by P04 batches 03–05 browser and terminal evidence and subsequent P06 authorization/integrity tests. No repeat browser testing required for previously accepted workflows.
- Overall locally accepted tasks: 36/45 (80%); phases: 3/7. P06-03 remains pending its new simultaneous issuance smoke check. Existing parallel MySQL, post-snapshot rollback, financial reconciliation, physical print and production deployment gates remain open. This is a documentation correction, not new implementation or independent execution of tests.

## P06-03 local acceptance reconciliation (2026-12-02)
- Owner confirms the previously requested issuance browser smoke test has already passed; no additional browser test required for local acceptance. Prior P04 evidence covers two-window letter issuance, not independently verified mixed Notice/Letter concurrency. P06-03 local acceptance relies on owner confirmation and 28/28 automated tests (183 assertions) at 7615c3c4. Actual concurrent MySQL mixed-document issuance and post-snapshot rollback remain release gates. Overall 37/45 locally accepted; P06 3/5. Next P06-04. No application or database changes.


## P06-04 — performance, pagination, indexes and bulk limits (2026-12-02)
- Notice Register, Official Dispatch Register and plot notice history now fetch only the requested server-side page. Shared RegisterPage validates sort/filter/size inputs, scopes all queries to the authorized project and document type, preserves immutable snapshot variables, uses numeric amount ordering and returns global scoped summary/category metadata. Client text filters debounce by 250ms and discard stale responses.
- Filtered export fetches matching records on demand, not on initial page load. Explicit maximum 5,000 exported records; larger sets require narrower filters. Existing shared export controls accept asynchronous row sources. SQL text sorting uses database collation rather than browser natural sorting.
- Added additive migration 2026_12_02_210000_add_correspondence_register_indexes.php: three indexes on existing correspondence_letters, no new tables or data rewrite. Plot history retains saved JSON plot identity; actual MySQL EXPLAIN and timings are not yet measured.
- Notice compose revalidates selected booking IDs only, batches general-circular financial reads, skips financial evidence reads for the general audience listing, scopes block filters before materialization, and aggregates independent approved/cleared PPR parity totals once per candidate batch. Per-booking financial evidence verification remains fail-closed and the 2,000-candidate bound remains; actual legacy ledger reconciliation unchanged.
- Retained maximum 150 notices per generation/print request; 10 MB cumulative body limit, 20 MB PDF input limit, existing 50 MB output and 120-second renderer timeout. QR booking/plot lookup now uses two scoped queries per batch. Historical PDF bytes/content unchanged. No production data changes.
- Added CorrespondenceRegisterPerformanceTest (8 tests), expanded NoticeAudienceTest and NoticePrintBatchTest. Three modified JavaScript files syntax checked; PHP runtime, index migration, actual MySQL timings and newly changed browser behavior require owner verification. No claim of measured speedup or full local acceptance yet.
- Local commands: git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework; php artisan optimize:clear; php artisan migrate --path=database/migrations/2026_12_02_210000_add_correspondence_register_indexes.php; php artisan view:cache; php artisan test --filter=CorrespondenceRegisterPerformanceTest; php artisan test --filter=NoticeAudienceTest; php artisan test --filter=NoticePrintBatchTest; php artisan test --filter=CorrespondenceAuthorizationIntegrationTest.
- Targeted browser checks only: initial register page and page change request (Network: one page, selected page size), server filters/reset/sort/status summary, plot history scope, filtered export across pages (including print/copy popup behavior). Previous issuance, dispatch and QR workflows need not be repeated. P06-04 remains unchecked until owner evidence. Next P06-05 regression and migration safety; financial reconciliation and production gates remain unchanged.

## P06-05 local acceptance (2026-12-02)
- Owner terminal at b37f4062: migration safety 5/5 (47 assertions), phase04 integration 8/8 (45 assertions), complete correspondence regression 71/71 (487 assertions, includes preceding suites), role management 9/9 (494 assertions). Unique total 80 tests, 981 assertions. Four PHP lints and Blade cache PASS. Read-only finance posting audit across eight projects reports no invalid or imbalanced active batches.
- Added migration preservation and rollback guards for notice identity with existing history; injected post-snapshot letter and notice batch failures on SQLite demonstrate rollback, orphan cleanup, preserved existing snapshots and retry. No new migration, table or columns. No new browser behavior; no repeat browser tests required.
- P06-04 owner terminal at 08a28e55: 21/21 (148 assertions), migration, six PHP lints and Blade cache PASS; owner confirms all five targeted browser checks PASS. Both P06-04 and P06-05 locally accepted. P06 5/5; overall 39/45 (86.7%), phases 4/7. Actual parallel MySQL concurrency, financial reconciliation, production deployment and physical print acceptance remain open. SQLite rollback evidence does not establish MySQL failure behavior. Next P07; reconcile existing browser evidence rather than repeat accepted workflows.

## Development hold / resume checkpoint — 2026-12-03

**Owner decision: ON HOLD.** Stop correspondence development here; prioritize separate new requirements in another chat. Resume from Batch 01 below, not from a new architecture or repeated accepted browser tests.

Baseline branch: `upgrade/laravel-framework`; last code commit before hold: `09795317`. Local tracker remains 39/45 (86.7%), P06 5/5 locally accepted, P01-02 open and P07 not closed. This percentage is not client requirement completion.

### Remaining development batches (client requirements audit)
| Batch | Scope | Status |
|---|---|---|
| 01 | Ledger reconciliation, historical PPR compatibility, fine classification | Partial; HOLD at historical compatibility |
| 02 | Actual plot-to-block association, block filters, Block_Name | HOLD — client must confirm Sector vs Block |
| 03 | First Notice / Final Warning / Payment Notice / General Circular classification, selection and register filtering | Locally accepted — owner confirmation |
| 04 | Official QR payload (serial, manual reference, verification link), draft QR placement preview | Pending |
| 05 | Editor security review, production enablement, PDF renderer and fonts | Pending |

### Batch 01 evidence and exact resume point
- Delivered project-specific fine-type classification with explicit validated mapping, receipt link conflict checks, bank clearance effective-date handling, charge approval/date checks, shared statement reconciliation, read-only reconciliation CLI, and legacy receipt diagnostic integration. No new tables/columns/migrations or finance writes.
- Owner at 819480b4: 24 tests / 147 assertions PASS, five PHP lints PASS, read-only posting audit clean across eight projects. At 35a9efc2: LegacyNoticeReceiptTest 3/3 (20 assertions) PASS. At 09795317: reconciliation CLI lint and execution PASS.
- Actual 2026-12-02 reconciliation: 192 eligible bookings, 5 verified, 187 review required, 96 report differences. Reasons: NOTICE_UNRESOLVED_RECEIPT 184, PPR_CONTEXT_MISMATCH 2, NOTICE_SCHEDULE_TOTAL_MISMATCH 1. Receipt diagnostic flags (overlapping, not distinct receipt counts): PHYSICAL_LEDGER_LEGS_MISSING 1527, APPROVAL_MISSING 377, PHYSICAL_OR_PAYMENT_CONTEXT_MISMATCH 44, BANK_CLEARANCE_MISSING 6. charge_types returned empty.
- Example booking 240: scheduled due 877600.00, report receipts 804000.00, report short 73600.00, approved/cleared receipts 0.00. This is a diagnostic discrepancy, not verified debt.
- Next action on resume: inspect existing customer ledger/report and historical receipt semantics; establish a justified compatibility policy for legacy PPR versus modern postings; distinguish pending/rejected/unapproved and genuinely ambiguous records, preserve ownership boundaries, never guess or silently override approval/clearance, never alter actual finance balances just to make notices eligible. Implement compatibility with targeted regression tests, rerun reconciliation, investigate two context and one schedule mismatches, confirm fine charge types with accounts as needed. Do not mark Batch 01 or P01-02 accepted until evidence supports it. No compatibility fix after 09795317 has been pushed.
- Reproduction: `php tools/correspondence/reconcile_notices.php --all --receipts > notice-reconciliation.txt`; `Get-Content notice-reconciliation.txt -Tail 3`. Full receipt-level output remains on owner's local machine; only aggregate diagnostic summary supplied after 09795317.
- Separate acceptance gates (not development batches): physical print alignment, actual plot QR scan, parallel MySQL issuance, production hosting/security/font verification, final client acceptance. Reuse prior browser PASS evidence; only test changed workflows.


## Correspondence resume — Batch 03 (2026-12-09)
Owner authorizes Batch 03 while Batch 01 historical reconciliation remains HOLD pending fresh-database decision and Batch 02 remains HOLD pending client confirmation whether sectors are blocks. Added four notice types in existing compose flow: Payment Notice, First Notice, Final Warning for verified financial audiences; General Circular only in existing general audience mode. Server validates mode/category, defaults omitted category for backwards compatibility, preserves legacy default request hashes and binds nondefault category to replay identity. Existing category column, register exact filter, detail and export reused; no existing notice relabeling, schema or finance changes. Category change invalidates preview; generation locks selector. Added focused category/replay and scoped filter/export regression cases. Runtime and browser acceptance pending; 39/45 local accepted unchanged. Production enablement and chart replacement remain HOLD. PROJECT_UI_DESIGN_SYSTEM.md unavailable (404); used repository AGENTS.md and existing shared directory references. No layout redesign. Next Batch 04 after targeted verification.


### Batch 03 browser correction (2026-12-09)
Owner terminal at 580a5e32: Integrity 6/6 (52 assertions), RegisterPerformance 9/9 (64 assertions), Blade cache PASS. Browser confirms dropdown visible but general mode incorrectly allows financial types. Source reinspection found initial commit omitted three intended JS changes: category payload, selector lock, and mode initialization. Corrected actual JS: rebuild options from original Blade options per captured audience mode on each modal open, default appropriate type, lock general-only selection and lock during requests/after issuance, send category in preview/issue payload, preserve preview invalidation and synchronize footer. Asset v101. JS parse and source checks PASS; focused browser retest pending. Backend unchanged; no DB changes. Batch 03 remains pending browser acceptance.


### Batch 03 owner acceptance and communication handoff (2026-12-09)
Owner confirms browser fix at 35f7d949 working fine; prior Integrity 6/6 and RegisterPerformance 9/9 (116 assertions total) and Blade cache PASS retained. Batch 03 locally accepted by owner; overall original 39/45 unchanged (separate backlog batches). Batch 01 historical reconciliation and Batch 02 block/sector remain HOLD. Batch 04 QR and Batch 05 production compatibility remain pending; new centralized communication roadmap starts C01 with WhatsApp before real-time notifications. See COMMUNICATION_REQUIREMENTS.md and COMMUNICATION_DEVELOPMENT_TRACKER.md. No production approval.

## 27 Dec client retest — fine type configuration

A financial notice with verified extra-charge evidence requires an explicit fine-type classification per project. The Review required status now explains this in plain language. Confirm actual charge type IDs in Definitions → Charge Types for each project. Set NOTICE_PROJECT_FINE_TYPES to a JSON map of actual project IDs to arrays of confirmed fine charge type IDs in the environment, then clear and rebuild configuration cache. An explicitly empty project array means the administrator confirms no fines; it is not an automatic default. Never assume a type is a fine from its name or silently count other charges as penalties. Reopen affected notice rows and verify against ledger before issuing.
