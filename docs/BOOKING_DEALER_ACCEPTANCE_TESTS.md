# Acceptance and baseline tests
## Phase 00 owner baseline (PowerShell, local disposable test DB only)
Review phpunit.xml and .env.testing first; never run tests against production or valuable data. Pull branch, verify migration status (read-only), run targeted existing tests and record actual output.
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan migrate:status
php artisan test --filter=BookingPriceCalculatorTest
php artisan test --filter=BookingDomainFoundationTest
php artisan test --filter=BookingAmendmentIntegrationTest
php artisan test --filter=BookingCrossFlowLockingTest
php artisan test --filter=BookingCrossFlowStaleWriteTest
php artisan test --filter=BookingPlotCustomerIsolationTest
php artisan test --filter=BookingVoucherDisplayPrintTest
php artisan test --filter=CommissionVoucherSchemaGateTest
php artisan test --filter=CommissionVoucherNumberingBaselineTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=DailyVoucherApprovalWorkflowTest
php artisan test --filter=BookingReceiptCashEditorTest
php artisan test --filter=TypedPlotReceiptBankCustodyTest
php artisan test --filter=CashPostingWriterTest
php artisan test --filter=DefaultChartOfAccountsContractTest
php artisan finance:audit-posting-balances
```
Audit command only on confirmed local DB; report errors rather than repairing data. Baseline pending; no tests run remotely.
## Client booking acceptance (all pending)
B01 global project enforced; B02 CRM mobile/name search and audited update; B03 residential/commercial plot auto-fill and unavailable blocked; B04 multiple dealer agreements, private fields absent from print; B05 price/charges/discount; B06 frequency and dynamic additional payments; B07 schedule reconciliation and permission exception; B08 draft editable and hold not sold; B09 full draft print/watermark/notice every page despite data-only default; B10 reject/return vs final approval; B11 proposal no dealer/Mukhtarnama/hold; B12 accepted proposal converts once with full schedule; B13 conflicting hold blocks conversion; B14 actual receipt/slip and CRM, no duplicate accounting; B15 complete print; B16 data-only physical alignment; B17 exact 8.5 x 13 page and no clipping; B18 edit/reprint historical revision.
## Dealer commission acceptance (all pending)
D01 required dealer fields, conditional NTN, attachments, unique ID; D02 existing account reuse vs new appropriate payable ledger; D03 inactive dealer unavailable for new sale but history retained; D04 multiple dealers and immutable original terms, no automatic voucher; D05 threshold 20%, collections 5/10/15/20% yield 25/50/75/100%; D06 pending/cancelled/refunded/reversed/unattributed receipts excluded or fail closed; D07 revisions permission/approval/history; D08 pending reservation and concurrent creation cannot exceed cap; D09 mandatory approval, reject leaves no posting; D10 CV unique own serial, balanced expense/payable entries, no JV, replay safe; D11 view/print and attachment authorization; D12 existing payment voucher debit payable/credit cash-bank, no new expense; D13 partial/multiple allocation exact sum, no duplicate accounting; D14 reversals adjust payment status; D15 internal CRM events idempotent and scoped; D16 all report/filter/export totals reconcile to ledgers.
## Additional release gates
Cross-project tampering and direct API approval bypass; duplicate draft/proposal conversion, simultaneous manual hold/booking, cancel with receipts, stale revision approval; legacy sales/resale/file transfer and notices read contracts; immutable posted/printed history; precision and overflow; migration on clean and representative cloned data; no data loss or unbalanced posting; physical print at 100%. Document actual evidence and owner browser acceptance. 

## Phase 01 A local gate
Run targeted dealers migration and permission cache reset; verify route:list --name=dealers. Grant read dealer/create dealer/update dealer/dealer status/dealer link explicitly. Browser: Definitions & Settings > Plots & Inventory > Dealer Definition. Create with new ledger and with unused existing liability account; check CRM link, duplicate phone/CNIC/CRM rejection, NTN conditional validation, edit, document download, status filter, project isolation, view-only role. No commission posting expected. No runtime result yet.

### Chart dependency regression
On a disposable test database, rename the standard global LIABILITIES & PAYABLES category, register a dealer with new payable account and another with existing eligible payable account, and confirm original category ID is retained. Restore the label after testing. Run installer again and verify zero new mappings if no other changes occurred. Confirm six standard categories and retained referenced legacy categories in Manage Types.

## Phase 01 B gate
Run DealerDefinitionIntegrationTest plus DealerDefinitionContractTest, then booking legacy regression and finance audit. Browser: search account by head/name and CRM by name/phone/CNIC/ID; check validation modal recovery, old field values, view-only permission and cross-project access; check History exact ledger and legacy count and activity events. Read accounting permission required for history. Commission agreement/payment reports deferred until actual source records exist.

### UI repair gate
Compare `/admin/dealers` against `/admin/user`: title and Add visible below navbar, heading caret filters, export all filtered rows, column visibility, + actions, footer page size/pagination and internal scroll. Confirm create/edit/status use AJAX without document navigation and refreshed modals use latest values. Verify inline 422 and toast; role with read only cannot add. Test uploads and search dropdowns. No new migrations.

### Updated existing-account gate
Supersedes liability-only existing selection: link an unused active ordinary joint account under any category (or pending category), retain its original mapping/type, and verify no new ledger transaction. New mode must still create under liabilities. Account and CRM controls must show one border/field each.

### Wide dealer editor gate
Open Add and Edit at normal desktop viewport: three fields per row where applicable, no unnecessary vertical scroll, visible footer and usable searchable controls. Verify smaller viewport and validation overflow remain scrollable; no change to save/linking rules.

### Final targeted browser retest
Dealer Definition > Action (+) > History opens a large modal without navigation. Check balances, ledger and audit, pagination if multiple pages, Close and opening another dealer. Status heading > Active displays active only; Inactive displays inactive only; All/Reset displays both. Other browser checks owner-confirmed PASS; no need to repeat unless a regression appears.

### Phase 02 A gate
Plot Management > Bookings > New Booking: global selected project shown with no second selector. Search active CRM by name, phone, mobile, CNIC, ID; select and verify read-only current buyer fields. Open CRM link if authorized, create via existing interface, return and search. Residential/commercial available plots only; verify unit, corner and suggested rate. Edit historical booking shows same buyer preview and locked identity. Existing posting semantics unchanged: use disposable test project only for save. Cross-project buyer/plot and type mismatch must fail. Multi-dealer and draft lifecycle not yet available.

### Plot lookup retest
New Booking > Plot Type: select Residential and Commercial; expect available plots, no HTTP 500. Select a plot and verify size/unit/corner, enter sale rate manually when no configured rate exists. Inventory amount must not be interpreted as sale rate. Switch type and verify old values clear.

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
