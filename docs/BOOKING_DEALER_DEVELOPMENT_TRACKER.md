# Booking & Dealer development tracker
2026-12-03 | Phase 02 in progress | NOTICE_LETTERHEAD on hold and untouched.
Baseline source: 98b6509537eef2a7c136f3e116deeb25011af9d2.
## Phase 00
- [x] P00-01 Booking model/controller and route source review (Blade file inventory only; detailed UI inspection P02).
- [x] P00-02 Baseline booking/detail/hold schema and lifecycle review.
- [x] P00-03 CRM Lead/Work relationship review (live schema/visibility pending).
- [x] P00-04 CV workflow, direct posting and numbering source review.
- [ ] P00-05 Confirm receipt/refund/reversal and dealer payment source evidence against runtime data; source review started.
- [x] P00-06 Proposed minimal schema design; final DDL deferred to phase gates.
- [x] P00-07 Historical compatibility and migration rehearsal plan.
- [x] P00-08 Proposed permission mapping and web/API bypass review.
- [x] P00-09 Architecture, database, tracker and acceptance documents.
- [x] P00-10 Owner baseline: 140 passed, 14 failed (154 tests across 15 suites); all listed migrations Ran; read-only posting audit clean across 8 projects. Repair retest at 4df9bfe8: 48/48 passed, 154 targeted baseline tests passed across runs; 8-project audit clean.
  - Repair batch: 4-decimal plot size expectations; current schema repair command and SQLite refusal test; realistic SV foreign keys and same-ID explicit price amendment assertions; file transfer active account and detail FK fixture; CV attribution fixture and actual approved correction ledger link/attribution fix. Runtime confirmation required. No application migrations or NOTICE_LETTERHEAD changes.
## Phase 01 batch A — implemented, validation pending
- Dealer master, registration fields, directory, add/edit/view modals, search/status, private uploads, project-specific CRM and permanent liability account linkage, duplicate guards and permissions implemented.
- Legacy broker untouched. Project-scoped identity selected; no automatic legacy mapping, no commission posting. Account and CRM link retained on edit.
- P00-05 historical receipt attribution remains open for eligibility work. Phase 01 remaining: searchable selectors, audit/history integration, local migration and automated/browser acceptance.
## Phases 01–11
| Phase | Batches / scope |
|---|---|
| 01 Dealer Definition | master CRUD, ID, identity/contact/NTN/docs, existing/new payable ledger, CRM, active/inactive, legacy broker mapping, permissions |
| 02 Unified Booking | create/edit shared form, global project, CRM search/autofill/new/sync/dedupe, plot filters/attributes, multiple dealer rows, declarations/witnesses, snapshots |
| 03 Pricing/Schedule | rate and charges, discount authorization, decimal server calculator, regular frequencies, additional rows, advance separation, reconcile, atomic save, paid history |
| 04 Draft/Approval | lifecycle, hold ownership, concurrency, submit/review/return/reject/finalize, numbering, sale posting, cancellation/refunds, revision lock, API enforcement |
| 05 Proposal | directory, number, shared form, validity/status/revisions, availability warning, accepted-version conversion once, no hold/accounting |
| 06 Printing | full/data-only, project settings/offsets, draft/proposal notices, continuation, declaration/signatures, immutable versions, customer/office copies, physical scale |
| 07 Eligibility | original/revised agreement, approval history, threshold, verified net receipts, pending reservation, locks, recalculation |
| 08 CV | sold customer/plot/dealer selection/history, agreement edit, amount/attachment, existing CV numbering, mandatory approval, direct posting, view/print/reverse |
| 09 Payments/CRM | existing cash/bank vouchers, allocations, partial/multiple, posted status, reversal, dealer ledger, internal idempotent CRM events |
| 10 Reports | eight summary metrics, dealer/customer/plot/sale/revisions/CV/payment/outstanding reports, filters/exports, permissions and modern UI |
| 11 Release | regression, concurrency, security, accounting, migration rehearsal, performance, PDF and owner/client acceptance |
Permissions by action: dealer view/create/edit/activate/link; proposal view/create/edit/print/revise/convert; draft view/create/edit/print/submit/cancel; approval review/approve/reject/return; final amend/cancel/reprint; special rate/charge/discount/schedule exception; CRM sync; agreement revise/approve; CV create/view/approve/reverse/print; existing payment permissions plus allocation; reports view/export; settings manage. Register exact names only after inspecting current catalog; no blanket grants.
Per-phase gate: source audit -> implementation -> automated checks -> commit -> owner local/browser validation -> tracker evidence -> next phase. Never mark a runtime test passed without output. No migration or feature code in Phase 00.

### Chart dependency verification (2026-12-03)
Owner output at 3b44c23a: migration already ran; default chart installed for 7 projects with 107 new project mappings, 5/5 contract tests (101 assertions), clean 7-project posting audit. This environment reported 7 projects, earlier baseline reported 8; do not conflate counts. Dealer liability selection now uses stable default_code, not mutable name; Manage Types copy updated. Retest and browser verification pending.

### Phase 01 batch B — source implementation complete; owner gate pending
- Remote searchable account/CRM pickers (30 results, server project scope), modal recovery after validation, explicit actor project authorization and archived-lead exclusion.
- Dealer permanent-account history and exact legacy broker child-account reference count; no conversion/rewriting of historical bookings, no inferred commissions. Existing activity audit reused, safe identity/status fields only, no extra tables.
- Added isolated SQLite integration tests for new/existing account, renamed category, duplicate phone, foreign project/CRM/account, NTN, immutable links and status. Local results pending.
- Chart replacement and NOTICE_LETTERHEAD on HOLD. Detailed dealer commission creation/paid/outstanding history belongs to later agreement/voucher/payment phases. Phase 01 source gate ready for local and browser acceptance, not marked runtime complete.

### Phase 01 browser repair
Owner terminal: 31/31 (362 assertions), 7 routes, migration and cache/lint PASS; 8-project posting audit clean. Browser screenshot shows clipped header. Reworked Dealer Definition to shared modern account/user directory, AJAX forms and options, and footer-safe layout. Add remains permission-gated; read-only explanation displayed. Browser acceptance still pending.

### Dealer save category repair
UI visibility accepted by screenshot/checklist. Save dependency patch reuses exact existing global payable category when stable identity absent; no category insert or reactivation. Missing/inactive/ambiguous setup blocks safely. Tests added, local execution pending. Chart replacement remains HOLD.

### Category regression retest
At 1f5f57d4 owner confirmed 9/10 tests passed; the remaining test failed before service execution due to SQLite fixture default_code NOT NULL. Fixture corrected to match nullable production column. Retest pending; 8-project posting audit clean. Browser registration remains unverified.

### Existing account clarification
New-account browser creation confirmed by screenshot (DLR-0000001). Existing mode now category-independent; new mode still liability only. Single-border Tom Select styles for both pickers. No schema or posting changes. Local and browser retest pending.

### Dealer editor layout follow-up
Single-field dropdown appearance confirmed by owner screenshot; widened shared Add/Edit editor to 1140px and compact three-column desktop layout. Small screen/validation overflow remains scrollable. Local UI test and browser acceptance pending.

### Phase 01 owner browser results
Owner confirms all other browser checks passed, including create/edit/linking/validation/attachments/permissions/project isolation and inactive filter; history data visible and attachments downloaded in screenshots. History presentation and Active filter remain two targeted retests. Source fixes committed: large AJAX history modal and exact dealer status matching. Phase 01 final acceptance pending those retests and latest automated evidence. Phase 02 not started.

### Phase 01 CLOSED
Owner at 07fa0b25: 17/17 tests, 105 assertions, Blade cache and clean 8-project posting audit; all browser tests including history modal and status filter confirmed PASS.
### Phase 02 A implemented
Global project selection, remote CRM search and shared current buyer preview, CRM creation link, plot size/unit/corner and type identity guard. Source verification only. Remaining P02 work: complete unified editor, authorized buyer edits/sync/duplicate workflow, email/WhatsApp and historical snapshots, multi-dealer agreement terms, token/employee/remarks/declaration/representative/witness fields. Existing broker retained until agreement persistence is implemented. Phase 03/04 not started. No schema or financial lifecycle change.

### Phase 02 A browser repair
Plot type selection failed due to retired sizeDefinition relation. Removed obsolete eager load/rate lookup from getPlots; current inventory and existing project charge rules retained. Regression test added. No migrations; retest pending. Suggested configured rate unavailable on retired schema, manual sale rate remains.

### Phase 02 A owner browser acceptance — 2026-12-03
Owner confirms customer switching/clearing, new CRM creation, residential/commercial availability, sale pricing calculation, existing booking edit and project isolation all PASS (6/6). Prior screenshot confirms buyer autofill and global project display. Latest automated endpoint regression and posting audit output not supplied; do not mark those passed. Next Batch B: authorized buyer editing, CRM synchronization and historical snapshots, followed by dealer and other booking fields. Existing sale lifecycle unchanged. Chart replacement and NOTICE_LETTERHEAD remain HOLD.

### Phase 02 B implementation — 2026-12-03
Reopened original requirements sections 5–7 and 11–13. Added permission-gated buyer edits, optional CRM sync with snapshot version check and exact duplicate checks, booking buyer snapshot, shared office/declaration/representative/witness fields, and multiple new-booking dealer agreements with decimal percentage/fixed calculation and before/after-discount basis. One new relational table, two nullable booking JSON fields and two nullable CRM contact fields. Existing audit and CRM activity reused. Existing sale posting and legacy broker references preserved. Pending: actual integration/browser verification, dealer attachment handling, authorized existing agreement revisions (Phase 07), normalized duplicate checking/new CRM auto-return, historical file transfer snapshot handling and printed signatures (Phase 06). Do not claim full Phase 02 closure. No chart replacement or correspondence changes.

### Phase 02 B UI follow-up — 2026-12-03
Owner confirms 23/23 targeted tests (248 assertions), migration, lint and Blade cache PASS; posting audit clean across 8 projects. Browser checks passed except excessive vertical scroll and delayed pricing/dealer amount refresh. Create/Edit now use shared six-tab navigation in one form; sale rate input and discount/charge changes flow through one calculation path and immediately update dealer previews. Existing fixed agreements remain unchanged. Hidden-tab validation reveals the relevant tab; edit confirmation allows buyer/office-only changes without classifying them as pricing amendments. No schema or posting changes. Targeted UI retest pending; previous Phase 02 residual tasks remain open.

### Phase 03 A — integrated new booking schedule
Owner confirms Phase 02 tab and live calculation browser retests PASS; latest UI contract execution not supplied. Phase 03 A adds Payment Schedule tab for new bookings, planned advance, frequency, first due date, generated regular rows (cent remainder to last row, month-end clamp), editable regular/additional rows, reconciliation and transactional persistence to existing booking_details plus agreement_details payment_plan metadata. No receipt generated; no new migration. Existing booking schedule editor retained pending safe amendment/paid-history integration. Legacy callers omitting payment_schedule still follow prior flow until lifecycle gate in Phase 04. Remaining: configured rate and advanced discount/other charges, approved exceptions, edit schedule/receipt protection, full integration tests, Phase 02 residuals. Do not mark Phase 03 complete.

### Phase 03 A owner acceptance and test repair
Owner confirms all browser checks PASS at 350a1499, including zero reconciliation and negative difference after pricing change. Terminal: 35/36 targeted tests passed; sole failure was associative key ordering in the validated additional payment row, before mismatch rejection assertion ran. Corrected test to normalize associative key order recursively while preserving strict scalar types and list order; no production code change. Migration not required, lint and Blade cache PASS, posting audit clean across 8 projects. Retest pending. Next Phase 03 B: configured pricing and authorized fixed/percentage discounts, additional charges and effective rate; integrated existing booking schedule editing and paid history protection remain open, as do earlier Phase 02 residuals.

### Phase 03 B pricing increment
Owner retest at 371f6570: integrated schedule 2/2 (5 assertions), completing prior 36-test gate. Added new-booking labeled pricing fields, fixed/percentage discount, live gross/effective rate, server percentage recomputation, mandatory reason and authenticated approver using existing update booking price permission. Saved pricing metadata in existing agreement_details; office updates preserve metadata. Existing price amendments for new metadata-bearing bookings deliberately fail closed until integrated amendment support is complete; legacy amendment path unchanged. No schema changes. Additional charges, configured rate administration, existing schedule amendments and approved reconciliation exceptions remain pending. Tests/browser verification pending. Phase 02 residuals remain open.

### Phase 03 B owner acceptance
At 972e575b owner confirms 35/35 targeted tests (197 assertions), PHP lint and Blade cache PASS, clean posting audit across 8 projects and all Batch B browser tests PASS. Screenshots corroborate 5% discount, final sale 4,389,000, before-discount commission 92,400 and zero schedule difference. End-to-end save not independently verified. Next: integrated edit schedule and safe pricing amendments, paid history protection, authorized reconciliation exceptions, configured rates and additional charges. Earlier Phase 02 residuals remain open; Phase 04 not started.

### Phase 03 C — guarded edit schedule increment
Existing Edit Booking now exposes Payment Schedule tab, actual saved rows and attributed received/outstanding summary. Explicit authorized schedule-only replacement requires reason, version hash and exact reconciliation; blocks all payment activity conservatively because installment-level receipt allocation is not verified. Combined pricing/schedule amendments remain blocked. Existing separate schedule write blocked for integrated plans. No new tables. Remaining: prepopulate editable replacement rows, integrated pricing amendments, safe allocation-aware partial amendment, old modal retirement for legacy, configured sale rates, other charges, approved exceptions, full runtime tests. Phase 03 not closed.

### Phase 03 C follow-up — 2026-12-03
Owner confirms existing schedule display and payment protection screenshots; remaining browser acceptance deferred to client. At 68ed67ec 22/23 tests passed, audit clean across 8 projects; failing static assertion prohibited even read-only BookingVoucher lookup. Corrected assertion to allow lookup and prohibit direct writes. Added prefilled replacement editor (legacy named rows preserved as additional payments) and atomic integrated pricing+schedule amendment for unpaid bookings without dealer agreements. Existing dealer agreements require revision workflow; paid/unattributed bookings remain protected. No schema changes. Local execution and actual save verification pending. Configured rates, additional charges, approved exceptions, allocation-aware paid schedule changes and legacy modal retirement remain open; Phase 03 not closed.

### Phase 03 C acceptance / current project sale rates
Owner confirms 22/22 targeted tests (233 assertions), 7/7 browser acceptance, PHP lint/Blade cache and clean posting audit across 8 projects at 381fb1fe. Added current residential/commercial rate per exact inventory unit in existing Project editor, nullable JSON column on projects, automatic matching rate lookup and server stale rate rejection. Manual fallback for unmatched units. Existing booking rate is preserved; no retired plot definition tables or new tables. Current rates are not historical effective-date revisions. Local migration/tests and browser verification pending. Additional property charges, authorized reconciliation exceptions, allocation-aware paid schedule amendments and legacy schedule retirement remain open.

### Phase 03 remaining controls — combined patch
Added other property charges to authoritative sale gross and discount basis, stored reason, displayed preserved charges in edit, unit labels, unified schedule action, legacy endpoint project scope/payment guard, and explicit permission-gated reconciliation exception with reason/actor/difference metadata. No new tables. Existing paid installment rows remain locked because no verified installment allocation exists; allocation-aware amendment remains unresolved and is not claimed complete. Existing other charge values are preserved in edit; editing the charge itself is not enabled. Legacy endpoint remains for compatible callers, guarded; standalone UI action replaced. Current project rates still require local migration/runtime verification. New permission migration required. All new runtime and browser gates pending.

### Phase 03 final patch local regression repair
Owner at 9a65d060 reports both migrations, Blade cache and PHP lint PASS; 47/48 targeted tests passed (273 assertions across suites), posting audit clean across 8 projects. Sole failure: isolated SQLite cross-flow fixture lacks booking_vouchers, now required by legacy schedule payment guard. Added fixture table and linked/legacy receipt rejection regression cases; production payment guard unchanged. Latest retest and final browser acceptance pending. Paid allocation-aware changes, other-charge amendments and historical rate revisions remain explicitly open.


### Phase 04 A — lifecycle foundation
Additive nullable booking lifecycle/draft/final identity columns and hold ownership column; existing bookings remain legacy finalized records. No draft creation route is enabled by this foundation. Owner migration and test execution pending. Phase 03 owner retest: 13 passed (77 assertions), 8-project audit clean; residuals remain open.


### Phase 04 A — inventory hold protection
Owner confirmed lifecycle migration Ran (batch 19), 13/13 cross-flow tests (77 assertions), clean 8-project audit. Manual hold and release now serialize on the project-scoped plot row, reject sold/inactive plots on hold, prevent duplicate holds, and reject release of booking-owned holds. New tests and owner browser checks pending. Draft creation remains disabled until legacy sale consumers and approval path are protected. No new migration.


### Phase 04 A–C — staged lifecycle implementation
Owner verified hold patch: 15 tests, 95 assertions; audit clean across 8 projects. Draft reserve, unique identity, submit/review/cancel transitions, shared sale posting and basic queue implemented behind config/booking.php lifecycle_enabled=false. Do not enable until all raw booking/report/receipt consumers, returned-draft editing, approval permission registration, receipt/refund handling and actual integration/browser tests are completed. Legacy flow remains default. No new tables or migration in this increment.


### Phase 04 — lifecycle service verification gate
Owner at d14967cf confirmed 24/24 legacy regression tests (243 assertions), lint, Blade cache, two routes, and clean eight-project posting audit. Added explicit approval permission registration (no role grants) and isolated lifecycle service integration tests for reserve, submit, return, reject, cancel, approval, invalid transition and rollback. Test execution pending. Lifecycle remains disabled; raw report/receipt consumers, returned draft edit, full HTTP/accounting integration and refund/reversal are still open. Do not enable for browser testing yet.


### Phase 04 — owner hold acceptance and UI parity
Owner confirmed 5/5 lifecycle service tests (24 assertions), approval permission migration and clean eight-project audit. Four manual hold browser scenarios accepted (A-14 hold, unavailable, release, selectable). Hold Plot directory now uses shared modern directory styles, filters, pagination, skeleton and scoped release action. Booking-owned holds display source and no manual release action. UI retest pending; lifecycle remains disabled and financial consumer audit remains open.


### Held Plots AJAX and universal same-page UI rule
Owner accepted modern Hold Plots visual design; reported full document reload on Save/Release. Both writes now use shared jQuery JSON submission and scoped table refresh, retaining filter/sort/page state (clamped when needed), duplicate-submit guard and modal feedback. Non-AJAX fallback retained. AGENTS.md explicitly requires every same-page action to use AJAX and update the current page without document navigation. No schema or financial changes. Runtime/browser retest pending.


### Phase 04 — staged finalized-only model isolation and draft corrections
Owner accepted Hold Plots AJAX 5/5 browser scenarios. Added finalized-only Booking model global scope (legacy null and approved), explicit lifecycle queries, seven BookingController join filters, draft/returned snapshot and office corrections with permissions, hold lock, stale fingerprint and audit. Queue writes use AJAX. Full raw SQL/report audit remains incomplete; pricing/dealer/schedule draft editing, actual draft receipts/refunds and finalized reversal integration remain open. Lifecycle stays disabled. Added isolation regression; local execution pending. No schema changes.


### Phase 04 — guarded draft pricing/schedule corrections and final cancellation checks
Owner confirmed prior 29/29 tests (266 assertions), three routes, lint, view cache and clean eight-project audit. New draft correction service supports fixed-discount manual rate changes, reconciled schedule replacement through API, and full before/after audit. Configured rates, percentage discounts and dealer-linked rate revisions fail closed. Approved lifecycle cancellation now requires reason, review permission, exact original BO/SV reconciliation and exclusive plot custody before existing reversal engine. No schema changes. Actual draft advance receipts/refunds and approval settlement remain unimplemented; full report audit and complete edit UI remain open. Lifecycle disabled. Runtime verification pending.


### Phase 04 — draft cash advance receipt/refund posting (staged)
Owner verified previous 26 tests/250 assertions, lint, Blade cache and eight-project audit. Added DraftAdvance service and AJAX endpoint/forms: existing CR/DR writer, project-scoped Cash & Bank / Cash In Hand and Other Payables / Booking Advances mappings (must exist, no automatic chart changes), exact source/batch custody, idempotency, refund cap and sale cap. No customer/plot reference on CR/DR sources to avoid treating them as finalized receipts; audit rows retain exact booking linkage. Funded cancellation requires refund first; funded approval deliberately blocked until settlement is implemented. Cash only, no bank/cheque flows. Generic voucher mutation protection, settlement, full report isolation and dedicated runtime tests remain pending; lifecycle remains disabled. No schema changes.


### Phase 04 — staged advance allocation and source protection
Added non-cash PPR allocation on approval, debit Booking Advances and credit booking receivable using existing writer; original cash movements are not repeated. Booking voucher linkage enables paid amount attribution. Added reserved DA source mutation guards to model, common cash correction, generic batch reversal and journal edit/archive boundaries. Remaining caveats: payment_type=1 compatibility classification requires cash report audit; protection coverage is not exhaustive; bank/cheque handling not implemented; integration tests pending. Lifecycle remains disabled. No schema changes.


### Phase 04 — voucher deletion regression repair
Owner terminal: 30 passed, 9 failed across five suites; eight-project posting audit clean. Generic ledger deactivation now rejects unsupported types and unverified historic single-leg sources, returns stable error keys, checks optional approval table and explicitly protects draft advances. Existing approved cash void and verified balanced standard path retained. Draft deletion test fixture now includes project ownership, archive columns, explicit permission and withTrashed assertion. No production schema changes. Local rerun pending.


### Phase 04 — verified online and cheque advance allocation
Owner verified deletion regression repair: 26 tests / 120 assertions and eight-project audit clean. Draft advance receipt/refund accepts cash or existing verified online/cleared cheque source. Existing project-locked instrument inspection, partial allocation claim, bank settlement and posting writers reused. Pending/returned/rejected instruments remain in Bank Management and cannot count as advances. Exact allocation, cleared event, direction and bank account custody checked when reading the balance. Bank movement and audit roll back together; source correction/release is blocked by existing DA guards. No schema changes. UI picker and dedicated end-to-end tests require verification; lifecycle remains disabled. Separate pending-instrument attribution to drafts and non-cash settlement report classification remain open.


### Phase 04 — expanded returned draft correction editor
Owner verified preceding bank batch: 38 tests / 207 assertions, eight-project audit clean. Editable drafts now expose buyer snapshot and agreement fields, fixed/percentage discount and other charges, manual-rate correction (configured historical rate locked), dealer agreement replacement, regular/additional schedule rows, advance and schedule exception reason. Server-side pricing, commission and schedule validators reused; before/after snapshots include dealer and schedule rows; project/plot/customer remain immutable, received advances cap price reductions. AJAX editor uses explicit replacement toggles. No new schema. Modern directory design and dedicated correction integration/browser tests remain pending; lifecycle disabled. Dealer proposal rows may be replaced only before final posting, with full snapshots retained in the audit.


### Phase 04 — cancellation liability and cash report isolation
Owner verified returned draft editor regression: 28 tests / 254 assertions, eight-project audit clean. OriginalCashReport excludes non-cash DA-SETTLE PPR and includes DR outflows. Approved booking cannot use archive; cancellation resolves attributed payments, blocks pending receipts, computes actual refund payable separately from full sale reversal, records exact cancellation SV/customer account and source IDs in audit, dates new cancellation at current date and retains customer mapping. Approval status is saved within the posting transaction before callback. Added cancellation amount unit tests. Actual refund disbursement, all remaining report query paths, cancellation posting polarity reconciliation, integration/browser acceptance remain pending; lifecycle disabled. No schema changes.


### Phase 04 — final refund disbursement (staged)
Owner verified prior 30 tests/255 assertions and eight-project audit. Added project-locked final refund endpoint and queue form using existing cash and verified bank posting writers, cancellation audit payable, original receipt attribution, balanced cancellation and refund source checks, idempotency and partial refund cap. Protected bank release boundary. No new schema. Refund polarity against historical sales ledger and real end-to-end posting must be validated before activation; remaining report isolation and pending bank attribution remain open. No local runtime test execution.


### Phase 04 — consolidated backend reconciliation
Owner verified 36 tests / 159 assertions at 14a0b22d, eight-project audit clean. New lifecycle sale/cancellation GL uses conventional receivable debit and cancellation credit; legacy sales retain prior convention. Original sale resolver distinguishes lifecycle polarity. Settlement preserves exact receivable ledger FK. Final refund verifies credit reversal. Project locks added to draft correction/transition; inactive approval-pending receipt detection and journal/source protection strengthened. Historical resale and ordinary receipt writers for new lifecycle bookings fail closed pending compatible receipt path; do not activate. Pending bank attribution and exhaustive report/API audit remain incomplete. No schema changes; no local runtime execution.


### Phase 04 — regular final receipts and pending instrument attribution
Owner verified 56 tests / 380 assertions at eb569525 and eight-project audit. Added project-locked conventional final PPR receipt writer used by existing deposit and typed deposit paths, with exact cash/bank custody, receipt cap, replay, legacy ledger link and audit. Paid resolver verifies posted customer credit for new lifecycle receipts. Draft version incorporates latest audit revision. Pending incoming online/cheque attribution uses existing audit storage; approval/cancellation blocked until explicitly resolved, shared bank claim refuses reserved instruments. No schema change. Pending link/release currently requires explicit release then verified allocation; atomic conversion, other typed bank claim paths, resale compatibility, exhaustive report/API audit and runtime verification remain open. Lifecycle disabled.


### B1-M01 — financial reporting isolation
Shared BookingRecoveryReport now supplies web project/customer recovery, detailed payment reports, receipt-print balances and mobile project/recovery summaries. Exact booking voucher links take precedence; historical unlinked receipts are accepted only for a unique customer/plot/project sale. Only active cash or cleared bank PPR count; refunds, charges and unrelated outflows excluded. New lifecycle receipts use the strict posting resolver. Dashboard raw booking counts exclude draft/deleted/foreign project rows; monthly recovery filters active settled PPR; noncash settlement remains excluded from typed cash documents. No schema changes. Local regression and browser comparisons pending; lifecycle remains disabled.


### B1-M02 — final sale, cancellation and refund reconciliation
Owner verified B1-M01 26 tests/250 assertions and clean eight-project audit at d66bb5e3. New lifecycle approval and cancellation now post exact SV source/detail through existing PostingGateway, reuse legacy ledger links, approve header and reconcile within transaction. Unpaid finalized sale reverses full principal with zero refund. Cancellation audit stores original and reversal journal/account/batch IDs, exact received source IDs, and adjustment mapping. Refund verifies original sale, reversal amount and source identity, journal totals, receipt identities, previous refund posting links and actual remaining customer GL credit before and after payment. Cancellation customer subledger credit now reduces original balance; refund DR identifies customer/plot. Added reversal calculation tests. Legacy booking flow retained; no schema changes. Runtime verification and full workflow tests remain B1-M07, resale B1-M05; lifecycle disabled.


## B2-M09 — HTTP acceptance increment (2026-12-05)
Owner confirms M08 browser PASS and 38 tests / 270 assertions at 2c0602e5; eight-project posting audit clean. Added BookingLifecycleHttpAuthorizationTest (8 methods, 12 request variants) against named web routes with encrypted selected-project cookie, isolated SQLite, real permission checks, guest/foreign/inactive/missing project and foreign booking rejection, independent action permissions and disabled lifecycle gates. Runtime not executed remotely. Run php artisan test --filter=BookingLifecycleHttpAuthorizationTest before claiming PASS. Combined browser scenarios M09-01 through M09-09 in CLIENT_BROWSER_TEST_CHECKLIST.md remain pending, including simultaneous application writes and actual refund. A-14/A-15 reconciliation remains open; no historical repair, schema change or production activation. Later phases remain pending. Maintain client checklist alongside every future implementation, retaining independent client results.


## Phase 05 A — proposal foundation
Owner at a81b002d verified M09 HTTP authorization 8/8 tests (96 assertions), lint and eight-project audit clean; combined browser acceptance remains pending. Owner authorized starting Phase 05. Added independent booking_proposals table, model, proposal-specific permission definitions (no grants), scoped snapshot writer, current configured rate check and exact base rate/discount/other-charge and schedule calculation. No hold, booking, receipt or posting created by proposal writer. Revision and conversion columns reserved, not implemented. No routes, directory, shared editor, park/corner charge parity, revision transitions, conversion or print yet; do not expose feature or claim phase complete. Migration and three terms tests require local verification. Client browser cases below BLOCKED until UI implemented.

| ID | Steps | Expected | Client status |
|---|---|---|---|
| P05-01 | Create two proposals for same plot | Independent numbers; no hold or accounting | BLOCKED |
| P05-02 | Create proposal with plan, discount and charges | Exact server price and reconciled schedule; no dealer or final signatures | BLOCKED |
| P05-03 | Select unavailable plot and foreign project buyer | Availability warning; foreign buyer rejected | BLOCKED |
| P05-04 | Revise, accept, expire and convert accepted version | Immutable revisions; conversion once to draft only if plot available | BLOCKED |
| P05-05 | Print proposal | Nonbinding notice; no dealer/private signature content | BLOCKED |


### P05-M02 — modern proposal directory (owner verification pending)
Owner verified M01 at 1eb5f29b: migration, lint, 11 tests / 101 assertions and clean eight-project audit. M02 adds read-only project-scoped proposal list and AJAX detail, independent read permission, active project guard, sidebar entry, shared directory skeleton, column filters, status/date filters, exports, internal scroll and bottom pagination. Stored snapshot and availability-at-creation displayed, not live availability. No create/edit/status/conversion or print-document action yet; shared table export Print is list-only. No migration or financial writes. New BookingProposalDirectoryTest covers guest, missing permission, foreign/inactive project and detail isolation; local PHP/Blade/browser verification pending. Client cases below can run on empty directory; populated tests require legitimate proposal fixtures or M03 create flow. M09 combined acceptance and A-14/A-15 reconciliation remain open.

| ID | Browser steps | Expected | Client status |
|---|---|---|---|
| P05-M02-01 | Grant read booking proposal, select assigned project, open Sales & Plot Management > Booking Proposals | Menu and directory visible, skeleton clears, empty state readable | Pending |
| P05-M02-02 | On populated staging list, sort/filter proposal/customer/status/date, reset, change page size, scroll | Exact status, matching rows, bottom pager and card-only scroll | Pending fixture |
| P05-M02-03 | Export filtered list, toggle columns | Correct filtered rows and selected columns, no foreign project data | Pending fixture |
| P05-M02-04 | Action (+) > View proposal, close and open another | AJAX modal with correct snapshot, nonbinding notice, schedule and historical availability warning; no page reload | Pending fixture |
| P05-M02-05 | Remove read permission or attempt foreign project/detail URL | Menu hidden, HTTP 403 or 404; no disclosure or mutation | Pending |


### P05-M03 — proposal create/edit modal (runtime pending)
Owner verified M02 at 0242678e: 6 tests / 17 assertions, lint, Blade cache, two routes and clean eight-project audit. Screenshot confirms empty directory, heading filter and bottom pager. New and Edit now use the same AJAX-loaded three-tab proposal editor, searchable project buyers/plots, configured rate, fixed/percentage discounts, other charges, dynamic regular/additional payment rows and live advisory reconciliation. Existing BookingPriceCalculator, BookingDiscount, IntegratedPaymentSchedule and ProjectBookingRates reused. Only unissued drafts editable, project lock and expected-version hash reject stale changes; no issued snapshot changes. No booking/hold/ledger writes or schema changes. Added independent write/editor permission and foreign identity tests. Local runtime and successful persistence integration still pending. Existing booking editor markup is not directly reused; park/corner charge parity, revisions, issuance/acceptance, conversion and document printing remain pending. Picker currently loads active project options in modal; large-project scalability not tested.

| ID | Browser steps | Expected | Client status |
|---|---|---|---|
| P05-M03-01 | Grant read/create proposal, open New Proposal | Three-tab modal, selected project, searchable buyers/plots | Pending |
| P05-M03-02 | Select buyer/plot, switch selection, select held/sold plot | Correct size/rate and availability warning; no hold | Pending |
| P05-M03-03 | Enter rate, authorized charges and fixed/percentage discount | Correct preview and server total; permission/reason enforced | Pending |
| P05-M03-04 | Set advance, frequency and count; generate installments, add named payment | Correct dates, rounding and difference; invalid plan rejected | Pending |
| P05-M03-05 | Save and reopen Edit; change plan, save | Prefills preserved, same draft identity, AJAX refresh | Pending |
| P05-M03-06 | Open two edit sessions, change one then save stale form | Stale write rejected; first change preserved | Pending |
| P05-M03-07 | Remove create/update permission and attempt direct requests | Actions hidden and server denies access | Pending |
| P05-M03-08 | Create two proposals for same plot; inspect inventory and ledger | Independent proposal numbers, no new hold, booking or posting | Pending |
| P05-M03-09 | Test populated M02 filters, exports and details | Correct rows, snapshot and schedule | Pending |


### P05-M03 — proposal modal UI follow-up
Owner screenshots confirm index parse repair and New Proposal editor opening. Owner requested centered fixed-height modal, skeleton and Tom Select instead of Select2. Both New/Edit now share centered responsive 600px shell (1140px maximum width), scrollable tab body, fixed tabs/footer, skeleton during AJAX, single-border 38px Tom Select controls and picker disposal on close. No pricing, validation, schema or posting changes. Source UI regression assertions added; runtime/browser retest pending.

| ID | Browser steps | Expected | Client status |
|---|---|---|---|
| P05-M03-UI01 | Open New and Edit on normal and small viewport; switch all tabs | Centered stable-height modal, internal scroll, visible footer | Pending |
| P05-M03-UI02 | Open modal with throttled network | Skeleton occupies same shell; form replaces skeleton without resize | Pending |
| P05-M03-UI03 | Search customer and plot; select discount and frequency; close and reopen | Tom Select single border, search and selection work, no duplicate dropdowns or orphan menus | Pending |


### P05-M04 — proposal validity, status and revision history
Owner approved centered modal visual appearance at f9ac1723; full M03 save/validation and latest automated results not supplied. Added ProposalLifecycle with project lock, expected version, latest revision guard, permission-specific issue/accept/reject/cancel/revise and required reason. Expiry is derived on read for draft/issued/accepted after validity date (no scheduled mutation). New revision copies snapshot, marks prior version superseded, and remains draft; accepted nonexpired proposals cannot be revised directly. Added append-only application event records in one new table booking_proposal_events, no role grants. Detail modal shows revision list, event history and AJAX actions, directory displays effective status. Existing issued terms remain locked by writer. Existing update permission controls issue/cancel/revise; acceptance permission controls accept/reject; revise additionally requires create permission. Conversion and print remain pending. Local migration, tests and browser verification pending. No booking, hold or posting mutations. Tests extend BookingProposalDirectoryTest; no real concurrency or full M03 persistence verification yet.

| ID | Browser steps | Expected | Client status |
|---|---|---|---|
| P05-M04-01 | Save draft, open View Proposal, issue with reason | Issued status and event; edit unavailable | Pending |
| P05-M04-02 | Record acceptance on issued valid proposal | Accepted with reason; repeat action blocked | Pending |
| P05-M04-03 | Reject separate issued proposal | Rejected status and reason in history | Pending |
| P05-M04-04 | Create revision of issued or rejected proposal with new validity, edit new draft | R2 created, R1 superseded; original terms unchanged and viewable | Pending |
| P05-M04-05 | Inspect expired test proposal, try acceptance | Expired display/filter; acceptance blocked; eligible revision available | Pending |
| P05-M04-06 | Open details in two sessions and change status in first; submit old action in second | Stale request rejected, no duplicate event/revision | Pending |
| P05-M04-07 | Cancel eligible proposal with reason; test missing permissions | Cancelled, audit retained; unauthorized actions blocked | Pending |
| P05-M04-08 | Inspect plot inventory and ledgers after all transitions | No hold, sold change, booking or financial posting | Pending |


### P05-M05 — accepted proposal conversion
Added transactional ProposalConversion, scoped HTTP endpoint and detail modal action. Requires enabled booking lifecycle plus read/create booking and read/convert proposal permissions. Locks project, latest proposal family and plot; rejects stale, expired, nonaccepted, previously converted, foreign, held/sold or changed inventory. Copies accepted rate/discount/other charges and reconciled payment plan, preserves recorded buyer name/contact, stores bidirectional proposal/booking references using existing fields, invokes existing DraftLifecycle reserve and writes conversion event. No sale posting, receipt, dealer agreement or CRM mutation. Missing buyer snapshot fields remain null; park/corner charge parity still pending and nonzero such charges rejected rather than silently discarded. Current converter must authorize schedule exceptions. No migration, no release flag change. Added BookingProposalConversionTest (four HTTP methods); local runtime and real concurrent MySQL/browser tests pending. M03 persistence and M04 verification not confirmed by owner logs.

| ID | Browser steps | Expected | Client status |
|---|---|---|---|
| P05-M05-01 | In disposable staging with booking lifecycle enabled, grant read/create booking and read/convert proposal; open valid accepted proposal | Convert to Draft Booking action visible | Pending |
| P05-M05-02 | Convert with reason; open Draft Bookings and Hold Plots | One linked draft, one booking-owned hold, proposal Converted, plot not sold | Pending |
| P05-M05-03 | Compare accepted snapshot, draft rate/discount/charges and schedule | Same financial terms and dates; no receipt for planned advance | Pending |
| P05-M05-04 | Repeat conversion from stale second session; attempt another proposal for same held plot | Conflict; no duplicate draft, hold or conversion event | Pending |
| P05-M05-05 | Try expired, rejected, foreign or changed inventory proposal | Conversion denied; original status and balances preserved | Pending |
| P05-M05-06 | Disable lifecycle or remove required permission | Action hidden and direct requests denied | Pending |
| P05-M05-07 | Inspect audit and source proposal reference; submit converted draft through normal approval workflow | Source preserved; sale posting only through existing approval, no duplicate | Pending |


### P05-M06 — combined proposal acceptance increment
Owner baseline 68f2ae30: migration already applied, eight routes, lint and Blade cache PASS, six suites 33 tests / 190 assertions PASS, all eight projects posting audit clean. M04/M05 individual automated verification accepted; client browser results remain pending. M06 adds shared effective property charge revision lookup (existing booking delegates to same lookup), configured/manual park and corner charges in proposal calculator and modal preview, accepted charge flags and amounts carried to draft without repricing, full new buyer snapshot and additional inventory identity checks. Older snapshots retain null for missing fields. No migration, release flag or accounting posting changes. Extended BookingProposalConversionTest with real HTTP create/edit/stale edit/issue/accept/convert, competing proposal hold rejection, CRM and charge revision changes, and injected event write failure rollback. New tests not executed remotely. Real MySQL simultaneous requests, browser acceptance and full converted draft approval with actual posting remain release gates; do not mark Phase 05 closed until evidence. A-14/A-15 and prior phase residuals unchanged.

| ID | Browser steps | Expected | Client status |
|---|---|---|---|
| P05-M06-01 | Create and edit proposal with configured/manual park and corner charges | Preview and saved total reconcile; correct flags and amounts | Pending |
| P05-M06-02 | Issue and accept, change CRM and configured rates, convert | Accepted buyer and price snapshot preserved | Pending |
| P05-M06-03 | Submit two accepted proposals for same plot simultaneously from independent sessions | One draft/hold/event, other conflict | Pending |
| P05-M06-04 | Submit converted draft through normal approval in disposable staging | Final booking and balanced sale posted once; hold released | Pending |
| P05-M06-05 | Run complete prior P05 checklist and posting audit | No unauthorized changes, all filters and modals work without reload | Pending |


### P05-M06 — available-only proposal inventory
Owner confirmed improved modal performance, successful creation/issue/accept and sold plot conversion rejection. Owner clarified sold/held/inactive inventory must not be offered for new proposals. Scoped AJAX plot lookup and edit prefill now exclude sold/held/inactive plots. Writer rechecks availability inside the existing transaction. Historical proposals retained; details display current plot status and disable conversion for unavailable plots. Existing conversion guards remain. Multiple proposals for a genuinely available plot remain permitted. Regression tests updated for lookup exclusions, save rejection and historical details. No schema or financial posting changes. New automated and browser retests pending; test available plot conversion and subsequent approval before closing P05.


### P05-M06 — owner verification at 164f9332 (2026-12-06)
Owner terminal confirms successful fast-forward, cache clear and Blade cache; BookingProposalBladeSyntaxTest 4/22, BookingProposalConversionTest 8/76, BookingProposalDirectoryTest 8/38 (20 tests, 136 assertions, all PASS). Read-only posting integrity audit clean across all eight projects. Owner screenshots confirm proposal PRP-3-00000003-R1 for A-15 at 8,250,000 converted, draft DRF-3-00000244 visible, subsequent approval moved booking to Plots Sale List with Active/Sold statuses and matching total. Historical sold proposal conversion warning and disabled button confirmed. Prior owner modal performance acceptance retained. Core Phase 05 implementation and owner end-to-end workflow accepted; remaining independent client checklist, real simultaneous MySQL requests, explicit hold-release and exact sale-voucher count reconciliation remain unverified release gates. Do not infer these from clean balance audit. Phase 06 printing may proceed while retaining outstanding acceptance items. Prior A-14/A-15 historical reconciliation remains separate and open; no data repair or release flag changes.


### Phase 06 — booking document printing core (2026-12-06)
Added scoped BookingDocumentController, standalone preview and project settings, immutable versioned payload storage, full proposal/draft/final and final data-only print modes, customer/office copy labels, schedule continuation and final signature spaces. Drafts always full with watermark/notice, proposals nonbinding, cancelled records full only. No dealer commission data in either copy. Existing receipt printing, accounting and Correspondence unchanged. Revised migration adds two nullable JSON columns to existing projects and booking_proposal_events, reuses booking_edit_audits, and registers print booking and manage booking print settings without grants; existing print booking proposal reused. Historical print is a stored data/layout-version snapshot, not archived PDF bytes. Generic 8.5 x 13 inch layout and offsets are provisional: original physical BOOKING FORM TEMPLATE alignment, long-content pagination, actual PDF and printer scale remain unverified. Legacy missing buyer snapshots are explicitly flagged, not invented. Added BookingDocumentPrintTest covering proposal snapshot/replay/stale/permissions; new tests and migration not executed remotely. Draft/final HTTP and physical print acceptance remain open.

| ID | Browser steps | Expected | Client status |
|---|---|---|---|
| P06-01 | Grant read/print proposal and print booking; open print actions on three directories | Scoped preview, no unauthorized access | Pending |
| P06-02 | Generate proposal and draft customer/office copies | Nonbinding notice / draft watermark on every sheet, no final proposal signatures | Pending |
| P06-03 | Generate approved final full print with long schedule | Correct terms, continuation and signature fields, no clipping or commission data | Pending |
| P06-04 | Set project print mode and offsets, print on physical 8.5 x 13 stationery at 100% | Align variable data, independently verify continuation sheets | Pending |
| P06-05 | Generate snapshot, edit permitted source fields, reprint old revision | Old data unchanged, new version distinct, stale preview blocked | Pending |
| P06-06 | Try foreign project and missing print permission; inspect accounting | Denied, no booking/ledger/hold changes | Pending |


### Phase 06 — owner-directed database minimization
Supersedes the initial unexecuted two-table print migration. No new tables: projects.booking_print_settings stores project defaults; booking_proposal_events.print_payload stores proposal print evidence; booking_edit_audits.new_values stores draft/final print evidence under dedicated operations. Historical routes include document kind to distinguish audit IDs. Existing source/project locks serialize snapshot creation; fingerprints preserve idempotency. No accounting mutations, no automatic deletion of old tables. Assumes the original Phase 06 migration has not been applied; if applied elsewhere, reconcile separately before deploying. New tests not executed remotely. Physical print acceptance remains pending. Future tables require owner review of reuse alternatives.


### P06 owner print UI refinement (2026-12-06)
Owner terminal at 84e91275: 4 print tests / 21 assertions PASS, eight-project posting audit clean. Earlier migration verification false,false,true,true confirms zero new tables. Owner browser evidence: proposal print and browser print dialog render, final data-only document renders, project settings and historical versions visible; owner rejects rough UI and proposal detail-modal print placement. Move proposal print to row actions; shared modern configuration/settings stylesheet, compact buyer/agreement fields, first-page schedule rows (8 proposal / 4 booking), continuation components and screen-only data alignment guides. Data-only continuation sheets remain full. No schema or finance changes. Exact physical stationery alignment, long-content overflow, historical visual layout fidelity and new browser/automated retests remain pending. Existing saved payloads are preserved; shared renderer styling changes apply on reprint.


### P06 compact print centre follow-up
Owner screenshots confirm draft full print borders/watermark and continuation, but configuration overflow and final data-only default rejected. Configuration now starts in full mode regardless of previously saved data-only default, removes decorative guide, places mode/copy side by side, embeds authorized project offset settings on same screen, limits history/card overflow internally, identifies history mode/copy, and provides back-to-configuration link on saved output. Explicit stationery mode remains available; historical snapshot mode preserved. Stronger shared print borders. No schema changes. Browser and automated retest pending; physical stationery alignment remains unverified.


### P06 remaining functional acceptance
Owner accepted latest two-card print centre layout. Added draft/final HTTP regression coverage for correct lifecycle scope, full-only draft, explicit final data-only, office copy, project offsets, snapshot replay, twenty schedule rows and nonmutation of source bookings/schedules/holds. All five Blade components included in compilation test. Added inactive final warning and remaining representative fields/remarks. No new tables or columns. Latest tests not executed remotely. Original BOOKING FORM TEMPLATE could not be retrieved in current project/library search; exact physical alignment, long-content page fit, independent client acceptance and visual historical fidelity remain release gates. Do not mark physical stationery or complete phase acceptance passed. Phase 07 can proceed after local regression verification while physical acceptance remains tracked.


### Phase 06 owner closure / Phase 07 M01 start (2026-12-06)
Owner terminal at 876bd19c: BookingDocumentPrintTest 5/61, BookingProposalConversionTest 8/76, BookingProposalDirectoryTest 8/38: 21 tests / 175 assertions PASS; eight-project posting integrity audit clean. Owner reports all browser tests PASS and delegates physical stationery alignment to client; physical acceptance remains unverified, not a development blocker. Phase 06 functional owner acceptance complete. P07-M01 started: DealerCommissionEligibility exact decimal proportional gross cap calculator with conservative cent truncation, approved/pending subtraction arithmetic, excess reporting and invalid policy guards. Read-only estimate checks approved active scoped booking, sale accounting reconciliation and strict linked posted receipt resolver; no spendable amount exposed and authorization_ready remains false until committed CV attribution is implemented. Threshold input is provisional, not persisted or authorized project policy. No new schema, routes, vouchers or postings. Unit tests committed, local execution pending. Next: project policy/denominator decision, verified CV linkage and reservation state, authorized agreement revision and eligibility directory. Existing CV workflow unchanged; no automatic reversal or payment. Future schema additions require reuse review, new tables require owner approval.


### P07-M02 project commission policy (2026-12-06)
Owner verified M01 at ffe4c9db: 6 tests / 13 assertions PASS, lint and eight-project finance audit clean. M02 implements project-scoped threshold >0 through 100%, four decimal places, reasoned version history, stale-write protection and read/update permissions with AJAX settings in Sales & Plot Management. One nullable projects.dealer_commission_policy JSON column via 2026_12_06_150000_add_dealer_commission_policy.php; duplicate unexecuted migration removed; existing bookings.agreement_details reused for approval-time threshold/revision snapshot. No new tables, automatic backfill or posting. Draft approval captures current policy (including explicit unconfigured snapshot); previously approved bookings without a policy are ineligible for automated estimate until authorized attribution. Estimate no longer accepts caller-supplied threshold. Chosen prospective policy applies to future approvals only. New tests committed but not executed; test project isolation, revision replay/stale conflict, validation, read-only role, freeze and Blade syntax. Browser: grant both policy permissions; save 20% then 30% with reasons, verify history, same value replay, invalid inputs, other project unaffected and read-only role. Approval snapshot and legacy attribution release gates remain tracked; no CV authorization yet.


### P07-M02 owner acceptance and directory UI correction
Owner terminal at 533c4494: policy 4/19, eligibility 6/13, draft lifecycle 11/52: 21 tests / 84 assertions PASS, migration and two routes verified, eight-project audit clean. Owner reports browser functional tests pass; screenshots confirm 20% and 30% history, 101% validation and separate unconfigured project. Owner rejected custom two-card UI. Replaced with AGENTS.md mandated /admin/user shared modern directory, compact project/current threshold summary, permission-gated same-page editor modal, shared heading filters, exports, skeleton, pagination and AJAX refresh preserving filters/page. No policy service, schema or posting changes. Recheck layout, modal validation, filtered exports, pagination and same-page save locally; updated browser acceptance pending.


### P07-M02 AJAX version and policy action correction
Owner screenshot shows successful third revision (50%) but a subsequent save returns stale-policy conflict. Canonical recursive object-key ordering removes false conflicts from MySQL JSON serialization; genuine concurrent changes remain guarded. Editor fetches latest state on open; conflict review fetches current policy without document reload, retains user input and requires explicit resubmission. Shared row actions support edit as a new prospective revision referencing its source, and delete as deactivation of the current policy only, with mandatory reason and append-only history. Historical policy rows and frozen approved booking snapshots are never physically deleted or rewritten. After deactivation future approvals have no configured threshold until a new policy is saved. Existing update permission gates both operations. No schema changes or financial posting. Added canonical hash and edit/deactivate regression coverage; local tests and browser acceptance pending.


### P07-M02 simplified policy workflow
Owner accepted prospective version-based policy flow, requested fresh New Policy modal, accurate duplicate validation and read-only historical detail. Current duplicate threshold returns 422 field validation (no revision or success message); previously used non-current threshold may be selected again with a fresh reason. New Policy inputs start blank, current threshold/effective date remain separately visible. Row View opens read-only details including original reason; current policy alone may be deactivated with reason. Existing frozen booking policies and history remain unchanged. AJAX conflict review retained; no schema changes. Added duplicate and historical reuse regression tests; runtime/browser retest pending.


### P07-M03 confirmed recovery and CV attribution foundation
Owner reports final M02 browser testing PASS; latest M02 automated output not supplied. M03 adds one nullable restrictive FK on existing commision_voucher_details to booking_dealer_agreements (2026_12_06_170000_link_commission_details_to_booking_agreements.php). No new tables. Read-only attribution uses exact agreement/dealer/project/account identity, verified CV header/details, approval status and posted batch/ledger evidence. Pending linked credits counted separately; rejected inactive unposted credits excluded; ambiguous legacy credits suppress available amount; reversed/invalid posting evidence fails closed. Eligibility estimate combines existing strict PPR recovery resolver and frozen policy with commitment evidence. No automatic legacy attribution, no CV writer changes, no authorization; reservation gate and authorized linking workflow remain future work. Four attribution tests added (pending, multiple dealer isolation, unattributed, rejected, invalid links/postings). Actual approved positive-path integration, refund/reversal reconciliation and MySQL/runtime verification remain pending. No browser page added in this backend batch.


### P07-M04 dealer agreement revision
Owner verified M03 at 03aa3abf: 21 tests / 123 assertions PASS, migration and lint PASS, eight-project financial audit clean. M04 uses existing booking_edit_audits append-only request/decision records and stable booking_dealer_agreements IDs. Fixed or percentage before/after discount terms, required reasons, private optional supporting documents, single pending request per agreement, project lock, stale terms/sale check, permission-based approval (including the requester when authorized) and existing CV commitment floor. Approved terms update only after approval; prior terms preserved; no posting, new table or column. New permission-only migration 2026_12_06_180000_register_dealer_agreement_revision_permissions.php. Shared directory and AJAX detail/request/decision modal under Sales & Plot Management. Owner must grant read/request/approve dealer agreement revision and test with an authorized requester and a user without approval permission. Local tests pending; actual HTTP authorization/attachment integration, combined recovery/excess and concurrency testing remain release gates. M03 legacy attribution and approved/reversal positive path remain tracked. On successful terminal output proceed to next milestone without separate start confirmation per owner.

P07-M04 owner clarification: approval/rejection depends on the existing approval permission, not actor inequality. Superadmin uses the existing global Gate. Same-user decisions retain audit evidence. Owner verified baseline a272f6eb: 27 tests / 136 assertions and eight-project audit clean; browser listing and percentage revision request #31 succeeded. Revised authorization flow awaits local tests/browser verification. No migration or posting changes.

### P07-M05 — CV reservation and excess protection
Owner browser evidence for M04: booking BK-3-00000245 / A-17, request #31 approved by requester #48 under permission-based flow; 165000 to 247500, original history preserved. Revised M04 terminal suite not supplied. M05 adds locked DealerCommissionReservation on typed CV create, draft edit, direct/central approval and approved correction; per-row booking agreement selection, exact project/dealer account, aggregate per agreement, subtract only verified own commitment for replacement, reject cent excess, block ambiguous legacy credits, exclude centrally rejected unposted drafts, reject direct replay of rejected draft. Existing detail FK reused, no migration/new table. General credits without approved dealer agreement remain compatible; credits to dealer accounts with approved agreements require explicit link. Legacy linked edit blocked; existing recovery decreases can expose excess, no auto reversal. Added arithmetic and central rejection regressions. Local lint/tests/browser, approved CV positive-path and concurrent MySQL reservation/recovery/reversal evidence still pending; do not mark release accepted. Browser: /admin/commision-voucher, create CV with matching dealer credit and booking agreement, test exact cap and excess, pending reservation, rejection/retry, approval and correction. M06 directory next after verification.

M05 owner baseline 07951bca: 33 tests / 152 assertions passed, lint/Blade and eight-project posting audit clean. CommissionDraftWorkflowTest and CommissionApprovedVoucherEditorTest filters returned no tests; not verified. Owner browser found full-page CV create, per-row agreement dropdown and debit linkage error. Corrected CV register embedded Add/Edit modal, single optional voucher-level agreement mapped exclusively to matching dealer credit rows, user-readable validation. Existing multi-agreement vouchers require reviewed correction rather than flattening historical links. Added mapping regressions; local/browser retest pending. No migration.

### P07-M06 — Modern dealer commission eligibility directory
Owner browser evidence: PPR-1653 Rs 100000 posted after zero recovery; CV-0000001 Rs 200 created and later Posted; CV edit opens with booking agreement selected after Blade correction 027900ec. Earlier zero-recovery excess block observed. Reservation release, exact positive attribution, concurrency and final revised terminal suite remain unverified. M06 adds read-only scoped eligibility directory and AJAX evidence modal, existing strict estimate reused, frozen threshold and exact PPR/CV evidence, unavailable values shown as dash, reconciliation blocker and excess surfaced. Shared directory filters/sort/pagination/export/skeleton and AJAX refresh; new read dealer commission eligibility permission-only migration 2026_12_06_190000_register_dealer_commission_eligibility_permission.php. No financial writes or new tables/columns. Directory computes each agreement individually and uses existing client-side pagination; large-project performance and actual authorization/browser integration remain acceptance gates. Added route contract and compiled Blade syntax tests, local execution pending. Browser /admin/booking/dealer-commission-eligibility: verify A-17 recovery/approved CV, pending/available/excess, detail evidence, filters/export, refresh and restricted user/project isolation. M07 combined integration and acceptance next; do not claim final phase release until verified.

### P07-M07 — Combined integration and acceptance
Owner reported all 14 M06 browser checks PASS, including A-17 confirmed recovery 100000, agreement 247500, approved CV 200, correct availability, evidence, exports and denied read permission. Added actual isolated receipt-to-CV integration test in BookingFinancialLifecycleIntegrationTest (zero recovery rejection, real posted PPR, two reservations, cent excess, draft cancellation, approval/replay, approved correction, rollback and foreign project). Added deleted draft and rejected-active-ledger attribution regressions. Reversal uses project-first lock order; reversed posted CV remains fail-closed for reconciliation, not automatically released. No migration. Local suite execution, MySQL concurrent transactions, actual recovery reversal/decrease and linked CV reversal/reconciliation remain release gates; SQLite sequential tests do not establish concurrent MySQL safety. M06 terminal results not supplied. Do not mark Phase 07 fully accepted until final evidence; no production test writes. Browser final: verify existing A-17 approved 200, create within available and check pending, attempt excess, cancel/reject pending and verify release, approve once and refresh evidence, audit all projects. Use only local test records. 

### P07-M07 owner browser acceptance
Owner explicitly reported final browser checklist 12/12 PASS: A-17 agreement, confirmed recovery 100000, existing approved CV 200, eligible CV creation, pending reservation visibility and capacity reduction, one-cent excess rejection, cancellation/rejection release, pending-to-approved conversion without double deduction, general CV compatibility and clean financial posting audit. M06 previously reported 14/14 PASS. Browser acceptance recorded; latest combined terminal regression output, concurrent MySQL evidence and recovery/posted CV reversal reconciliation remain outstanding. No production code or schema changes in this acceptance record. Phase 07 implementation 7/7 committed; full release acceptance remains conditional on outstanding evidence.

### P07 final terminal evidence and CV draft delete repair
Owner terminal: 41 tests / 192 assertions passed, including actual combined receipt-to-CV lifecycle; audit clean across eight projects. Owner reported draft CV Reverse silently reloads and does not delete. Corrected draft-first controller dispatch with JSON success/conflict, status-specific CV permissions/actions, AJAX confirmation, visible errors and stale draft-delete protection. Posted Reverse explicitly requests reversal and retains existing reverse permission/policy; pending centralized approval remains locked. No migration. New local/browser retest pending. Concurrent MySQL and recovery/posted reversal reconciliation remain outstanding.

### CV draft deletion and reversal browser retest
Owner reported 9/9 PASS: draft Delete action, confirmation modal without reversal fields, AJAX without page reload, success feedback, directory removal, commission reservation release, approved reversal action, and visible error feedback. Browser defect accepted. Post-repair automated rerun not supplied; concurrent MySQL and recovery decrease / reversed CV eligibility reconciliation remain technical closure gates. Approved reversal action PASS alone does not establish eligibility reconciliation.

### P08-M01 — Sold customer, plot and dealer selection
Owner states remaining P07-M08 technical checks passed; detailed concurrent MySQL and reversal evidence not supplied, recorded as owner confirmation only. Phase 08 M01 extends existing CV Add/Edit, not a duplicate module: shared searchable agreement selector includes booking number, plot, booked buyer snapshot (project-scoped CRM fallback), dealer, selected context panel and historical edit notice. New options restricted to active approved uncancelled sales with same-project dealer account; existing exact linked IDs retained for edit, not offered for new CV. Existing general CV and strict reservation/posting validation unchanged. No migration or new table. Tests added for scoped choices, cancelled/draft/deleted exclusion, foreign project exclusion, snapshot preference and historical retention, plus shared Blade compilation. Local/browser execution pending. Picker uses existing client-side Tom Select; large directory performance unverified. Browser: search A-17 by plot/customer/dealer/booking, select and clear, verify edit preselection and context, general CV, project switch, no cancelled/draft options, save within eligible amount. Next P08-M02 agreement details/history; attachments and mandatory approval review belong to later milestones.

### P08-M01 owner browser acceptance
Owner confirms 12/12 browser PASS following selector filter and single-border repair aebf5cc6: modal, searchable booking/customer/plot/dealer, context, clearing, edit preselection, cancelled/draft exclusion, project isolation and eligible CV save. Browser accepted; latest targeted automated terminal output not supplied. Next P08-M02 agreement details and commission history.

### P08-M02 agreement details and commission history
Implemented shared Add/Edit AJAX summary with current agreement terms, frozen threshold, verified recovery/eligibility/commitments, paginated exact linked CV credit history including archived/rejected/reversed status, no inferred legacy attribution, fail-closed missing amounts, and permission-gated link to selected agreement in existing revision directory. Requires CV view plus create/edit, selected active project; revision permissions remain independent. Refresh and stale response protection included. Existing voucher saves and financial posting unchanged; no schema change. Integration assertions added to actual receipt/reservation/posting/cancellation fixture and Blade compilation suite. Local execution pending. Browser: select agreement, compare directory amounts, refresh, inspect history and revision link, clear selection, rapid switch, edit preselection, verify unauthorized access. M01 browser accepted; latest terminal evidence not supplied. Next M03 amount and supporting attachment.

### P08-M02 on-demand detail modal UI correction
Owner reports remaining M02 tests pass except inline detail layout. Shared CV Add/Edit selector now has Show Detail at right of booking field, disabled without selection. Booking identity, live commission summary, history and revision link moved to separate Bootstrap modal inside editor document; detached from voucher form, loaded only on explicit click, scrollable body, request abort/reset on close or selection change. No financial changes or migration. UI retest pending; detailed terminal output not supplied.

### P08-M04 numbering and approval hardening
Owner terminal at e7a3a39f: 34 tests / 183 assertions PASS; syntax clean, all eight projects posting audit clean. Subsequent changes allocate CV source number under project lock using existing allocator; central decision and event must be persisted in same transaction before activation, pending/rejected key replay blocked, authenticated actor must hold granular CV approve permission, central reject permission enforced. Existing no-policy CVs still require explicit manual approval (not forced central policy); trusted internal service callers without authenticated session retain existing contract. Integration regression exercises stale preview, pending/rejected bypass and no posting; latest local tests and central approval browser acceptance pending. No migration or existing number rewrite. M03 dedicated attachment regression and compact available indicator remain outstanding; owner accepted layout only. Next P08-M05 direct financial posting after acceptance.

### P08-M04 owner browser acceptance
Owner confirms 10/10 browser PASS after d1e8c77d: unique numbers including stale concurrent previews, central queue, inactive pending ledgers, unauthorized approval denied, authorized approval and activation, rejected direct approval denied, rejection reservation release, explicit approval with policy OFF. Browser accepted. Latest automated regression output not supplied; prior e7a3a39f 34 tests/183 assertions and eight-project audit clean. M03 attachment regression and compact available indicator remain outstanding. Next P08-M05 direct financial posting verification and hardening.

### P08-M05 direct financial posting
Owner terminal at ff9ccaf7: 42 tests / 250 assertions PASS, PHP lint clean, all eight projects posting audit clean; CommissionPosting filter found no tests. Existing approval-to-posting transaction and exact CV detail/ledger projection reused. Source-level uniqueness now blocks alternative request keys, foreign/multiple batch identity and reversed replay. Added actual SQLite integration regression for draft posting denial, header imbalance rollback, successful approval, same-key idempotency, different-key denial and exact debit/credit, account and ledger FK reconciliation (da2784ec). No migration, account auto-selection or historical posting changes. Implementation batch complete; latest regression execution and browser ledger/report reconciliation pending. Run BookingFinancialLifecycleIntegrationTest and finance:audit-posting-balances. Reversal eligibility release remains fail-closed pending M06 reconciliation; M03 attachment regression and compact availability indicator remain separate outstanding items.

### P08-M05 owner browser acceptance
Owner confirms 10/10 browser PASS after cbf5a162: eligible CV creation, inactive pending ledger, expense debit and dealer credit after approval, balanced posting, no duplicate ledger entries, approved/available eligibility synchronization, matching general and dealer ledgers, stable numbering. Latest dedicated regression execution not supplied; previous ff9ccaf7 terminal 42 tests/250 assertions and eight-project audit clean. Next P08-M06 view/print/delete/reverse; reversal eligibility reconciliation remains fail-closed until verified. M03 outstanding attachment regression and compact availability indicator remain tracked.

### P08-M06 CV view, print, delete and reverse
Implementation committed: read-only View uses existing modal and print template without auto-print, shows lifecycle status and supporting documents; register labels reversed vouchers and suppresses edit/reverse actions; drafts cannot be reversed, posted CV requires explicit reversal with reason/date and reverse permission, legacy unverified posting fails closed. New reversal retains original active ledger entries with exact inverse REV legs so net balance is zero; strict read-only CommissionReversalEvidence checks both batches, exact detail/ledger links, inverse amounts and active row cardinality before releasing eligibility. Historical reversals whose originals were retired remain blocked for manual reconciliation; no automatic repair/backfill. Integration test extends actual booking commission lifecycle through reversal, restored capacity, zero net ledger, replay denial and tampered reversal detection. No migration. Local syntax/tests/browser and report reconciliation pending; no claim of executed latest tests. M03 dedicated attachment tests/compact indicator remain outstanding. Next P08-M07 combined acceptance.

### P08-M06 owner browser acceptance
Owner confirms 15/15 browser PASS after 51d7432c, including read-only view, attachment download, print, draft deletion and reservation release, approval lock, explicit reversal, reversed status/actions, preserved original and inverse ledger entries, zero net dealer effect, restored eligibility, replay prevention and project/permission isolation. Latest automated regression output not supplied. Historical reversal reconciliation remains fail-closed. Next P08-M07 combined integration, including outstanding M03 attachment regression and compact availability indicator.
