# BlueMarketing — Notice & Letterhead Development Tracker

Baseline: 2026-12-01. Branch: upgrade/laravel-framework.
Progress: 0/45 verified tasks, 0/7 accepted phases. P01 in progress.
Estimate: 14–23 working days (planning only).
Tick tasks only after acceptance evidence; record commit, tests, browser approval and blockers after each batch.

## P01 Architecture and ledger analysis (0/5)
- [ ] P01-01 Inspect routes, controllers, models, migrations, UI, permissions and print libraries — source inspection started.
- [ ] P01-02 Reconcile sold ownership, schedule, payments, aging and fine against sample ledgers — source findings below; runtime reconciliation pending.
- [ ] P01-03 Finalize minimal shared schema, project isolation, indexes, FKs and archives — proposed below.
- [ ] P01-04 Finalize serial/year, manual reference, locking, due date and QR disclosure policy — proposed below.
- [ ] P01-05 Verify Word paste licensing, Urdu shaping/embedding and hosting-compatible PDF proof of concept.
Gate: source review, sample reconciliation, agreed schema/policies and working editor/PDF feasibility.

## P02 Shared editor and templates (0/6)
- [ ] P02-01 Rich text editor, tables, lists, formatting, undo/redo, Word paste.
- [ ] P02-02 Urdu RTL/Nastaleeq, English LTR, mixed paragraphs and alignment.
- [ ] P02-03 Template CRUD, categories, save as template and picker.
- [ ] P02-04 All 14 notice tags, insertion, validation and preview.
- [ ] P02-05 HTML sanitization and unsafe paste protection.
- [ ] P02-06 Seed both default Urdu notices and test.
Gate: Word paste, mixed language, tag insertion and template persistence.

## P03 Letterhead, PDF and QR (0/7)
- [ ] P03-01 Named profiles, A4/Legal/Letter/Executive/custom dimensions.
- [ ] P03-02 Four margins, unit conversion, font, line height and safe area.
- [ ] P03-03 Preview/test print, profile selection and serial/date toggle.
- [ ] P03-04 Urdu/English PDF, tables and multipage overflow.
- [ ] P03-05 Single bulk PDF, fresh page per recipient, 100+ load test.
- [ ] P03-06 Authenticated plot QR and privacy-safe letter verification QR.
- [ ] P03-07 Immutable content/layout snapshots and reproducible reprint tests.
Gate: three profiles, Urdu PDF, margins, QR and bulk PDF verified.

## P04 General Letterhead and Dispatch (0/8)
- [ ] P04-01 Routes, menu, permissions, modern UI.
- [ ] P04-02 Eight categories and custom category management.
- [ ] P04-03 Create/edit draft with recipient, optional contact/address, subject, date, template.
- [ ] P04-04 Atomic system serial and manual printed reference validation.
- [ ] P04-05 Profile selection, preview, issue/print, snapshot.
- [ ] P04-06 Register columns, filters, search and pagination.
- [ ] P04-07 Draft/Printed/Hand Delivered/Couriered, tracking, audit and reprint.
- [ ] P04-08 Mobile verification, invalid/revoked handling, privacy and tests.
Gate: complete draft-to-dispatch flow, unique serial, historical reprint.

## P05 Automatic Notice and Circular (0/9)
- [ ] P05-01 Routes/menu, project-scoped sold audience and modern UI.
- [ ] P05-02 Overdue 30/60/90/custom, partial payment aging and boundary tests.
- [ ] P05-03 Upcoming 7/10 days, all sold/block filters, exclude cancelled/unsold.
- [ ] P05-04 Select all across pages, individual selection, reset, server validation.
- [ ] P05-05 All customer/plot/financial tags, due date and missing-data handling.
- [ ] P05-06 Template, preview, atomic numbering, idempotent bulk issue and snapshot.
- [ ] P05-07 Bulk PDF, print profile, optional plot QR and failure reporting.
- [ ] P05-08 Dashboard, Generated/Printed/Dispatched/Delivered, courier and audit.
- [ ] P05-09 Plot history, exact view/reprint, workflow and ledger tests.
Gate: reconciled figures, correct audience, bulk issue and history.

## P06 Permissions, integrity and integration (0/5)
- [ ] P06-01 Granular permissions and role editor integration.
- [ ] P06-02 Project isolation and direct endpoint authorization.
- [ ] P06-03 Concurrency, idempotency, immutable history and privacy tests.
- [ ] P06-04 Performance, pagination, indexes and bulk resource limits.
- [ ] P06-05 Regression and migration safety tests.
Gate: automated tests and existing module regressions verified.

## P07 Browser and physical print acceptance (0/5)
- [ ] P07-01 General letter browser workflow.
- [ ] P07-02 Notice audience and generation browser workflow.
- [ ] P07-03 Physical letterhead alignment, Urdu/English and QR scan.
- [ ] P07-04 Permission, history and delivery browser verification.
- [ ] P07-05 Fix remaining defects, final regression and owner acceptance.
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
