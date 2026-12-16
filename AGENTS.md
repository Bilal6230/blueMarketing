```md
# BlueMarketing — Codex Agent Instructions

## 1. Project Context

**ACTIVE HANDOFF:** Read `docs/README.md` before each task. The current work is a FIVE-milestone roadmap (01 loaders/skeleton, 02 per-action permissions, 03 relationship-safe voucher CRUD/logical deletion, 04 linked cheque/online cascades, 05 reversal setting and regression). Former 10 phases / V2-isolation reports are retired. Update the SAME `docs/README.md` after EVERY completed implementation batch; do not create further competing phase/handoff documents. Only the original client source requirements and README remain in active `docs/`. Never hard-code a database name; use the configured `.env` connection.


- Project: BlueMarketing ERP
- Framework: Laravel / PHP / MySQL
- Active development branch: `upgrade/laravel-framework`
- Development environment: Windows, Laragon, PowerShell
- Project directory: `C:\laragon\www\blueMarketing`
- This is an existing ERP with finance, accounting, booking, employee, attendance, and reporting modules.
- Preserve existing business logic and established workflows unless explicitly requested.

## 2. Primary Execution Rules

- Focus strictly on the user's requested task.
- Prefer implementing a working solution over repeatedly investigating.
- Do not restart an investigation without new evidence.
- Do not repeatedly inspect the same unchanged files.
- For small tasks, begin with the most relevant files.
- Expand investigation only when the actual problem requires it.
- Avoid unnecessary explanations, progress messages, and repeated planning.
- Do not modify unrelated code.
- Do not replace functional code with placeholders or mock implementations.
- Never claim a task is completed without appropriate verification.
- If blocked, explain the exact reason and evidence rather than repeating the same steps.

### Tracker-driven continuation (owner instruction, 2026-12-08)
- Before implementation, read `docs/README.md` and the active tracker. Use the latest confirmed checkpoint to select the next pending target; do not restart a completed project inspection or reopen unchanged/owner-accepted pages unless a relevant shared-component change creates a regression risk.
- If inventory is partial, inspect only the uninspected route/view scope needed to classify it. Record each confirmed missing UI rule, shared component, duplicate adapter, browser/runtime evidence and genuine blocker in the existing tracker. Never infer completion from a marker scan or syntax test.
- Follow this loop continuously without asking for page-by-page confirmation: select the next target, inspect only its relevant files, implement the missing behavior with shared components, run targeted checks, update `docs/README.md` and the existing tracker, commit the completed batch when the owner has requested commits, then continue to the next independent target.
- A blocker on one page does not stop independent work. Record browser acceptance as pending when browser access is unavailable. Run the combined regression only in the final batch; do not rerun the full suite after each page.
- Preserve finance rules, permissions, project scoping, database configuration and existing functionality. Never bypass security review or use a rejected egress route; continue safe local work while a push is blocked.

## 3. Task Classification

### Small Tasks

Examples:
- Button behavior
- Dropdown issues
- Modal loading
- Form visibility
- CSS fixes
- Blade template fixes
- Minor JavaScript bugs

Execution:
1. Identify the directly relevant files.
2. Inspect the affected function, component, or template.
3. Trace the actual failure.
4. Apply the smallest working patch.
5. Run targeted verification.
6. Report the result.

Do not perform a complete project audit for a small UI issue.

### Medium Tasks

Examples:
- Controller fixes
- API integrations
- Form submission bugs
- Validation problems
- Module-level changes

Execution:
1. Inspect the affected module.
2. Trace related controllers, services, routes, and views.
3. Identify the root cause.
4. Implement changes without breaking existing behavior.
5. Run relevant tests.
6. Summarize completed work.

### Large Tasks

Examples:
- Laravel framework upgrades
- Unified finance workflow modernization
- Ledger architecture changes
- Multiple milestone implementations
- Large database migrations

Execution:
1. Inspect existing architecture and dependencies.
2. Review relevant requirements and project documentation.
3. Plan implementation in logical milestones.
4. Implement the requested scope.
5. Run relevant automated checks.
6. Report completed, partial, pending, and blocked items.

Do not prematurely stop a large implementation merely because it involves multiple files.

## Frontend rule — jQuery only for application DOM and AJAX

- For all new or modified first-party frontend code, use jQuery `$(...)`, `.on(...)`, `.val()`, `.text()`, `.html()`, `.addClass()`, `.removeClass()`, `.toggleClass()`, and `$.ajax()` for DOM events, manipulation, and HTTP requests.
- Do not introduce raw `document.getElementById`, `document.querySelector`, `addEventListener`, `classList`, `innerHTML`, `createElement`, or native `fetch` in first-party Blade scripts and JS source.
- Plain JavaScript syntax for computation, arrays, objects, dates, and browser integrations without equivalent jQuery APIs (for example `postMessage`) may still be necessary. jQuery is a library built on JavaScript, not a different language.
- Do not rewrite vendor libraries, minified distributions, compiled bundles, bootstrap infrastructure, or third-party plugins. Edit their application-level integration instead.
- Preserve existing server-side validation, event behavior, modal lifecycle, accessibility, and finance posting safety; run regression and browser checks after each conversion batch.

## 4. Investigation and Performance

- Keep investigations proportional to task complexity.
- Prefer targeted searches using `rg` over opening entire large files.
- Avoid repeating searches that already returned sufficient results.
- Inspect only the necessary file ranges.
- Do not repeatedly run identical commands without a reason.
- Do not run full application test suites for minor changes.
- Do not repeatedly rebuild caches unless there is evidence of stale output.
- Avoid excessive context consumption.
- If context has been compacted, continue using confirmed findings rather than restarting from zero.
- For a small task, use a focused initial investigation budget of approximately 10 minutes. This is a guideline, not an automatic termination rule.
- If no progress is possible, stop the loop and provide a precise blocker report.

## 5. Existing Changes — Critical Safety

The working tree may contain important incomplete work from other milestones.

Before making changes:
- Run `git status --short`.
- Identify pre-existing staged, unstaged, and untracked files.
- Preserve all unrelated modifications.
- Do not overwrite another task's changes.
- Do not assume uncommitted files are disposable.
- Do not automatically stash changes.
- Do not reset or clean the working tree.

Never execute the following without explicit permission:
- `git reset --hard`
- `git clean -fd`
- `git restore .`
- Destructive database commands
- Force pushes
- Broad rollback commands

When editing an already-modified file, preserve unrelated edits.

## 6. Finance and Accounting Safety

BlueMarketing contains sensitive production accounting workflows.

Unless explicitly requested, do not modify:
- Ledger posting rules
- Voucher approval workflows
- Accounting balances
- Journal voucher relationships
- Transaction reversals
- Financial reconciliation logic
- Financial database schemas

For finance-related tasks:
- Preserve debit/credit correctness.
- Preserve voucher identity and relationships.
- Respect existing approval and permission checks.
- Do not introduce V2-isolated database restrictions. Preserve actual accounting consistency and authorization; align old code guards with the owner's currently authorized five-milestone rules when that milestone is implemented.
- Do not silently change transaction behavior.
- Avoid introducing duplicate ledger postings.
- Do not mutate production financial data during testing.
- Use disposable/test databases when database verification is necessary.

## 7. Database and Migration Safety

- Never run migrations against an unknown database.
- Confirm the configured database and environment before database modifications.
- Do not run `migrate:fresh`, `db:wipe`, `TRUNCATE`, or destructive SQL without explicit authorization.
- Do not modify production or staging data without explicit authorization.
- Prefer read-only queries for investigation.
- Preserve existing schema compatibility.

## 8. Laravel Development Standards

- Follow existing project architecture and naming conventions.
- Preserve routes, permissions, middleware, and authentication behavior.
- Prefer existing shared services over duplicate business logic.
- Keep controllers focused and changes minimal.
- Avoid unnecessary dependencies and package installations.
- Validate request input appropriately.
- Preserve existing Blade layouts and UI patterns.
- Use one normal application workflow across the configured database. Do not recreate former V2 namespaces, pilot-only code paths, or database-name restrictions.
- Do not introduce new architectural patterns for a small bug fix.


**Universal Add/Edit modal rule (owner reaffirmed 2026-12-05):** All application listing pages must open Add/Create and Edit forms in a modal on the current page, not navigate to a separate form page. Reuse existing working editor modal, validation, permission checks and AJAX save/refresh patterns. Keep modal header, scrollable body and footer usable; after successful save close the modal and refresh the relevant table without document reload, preserving filters/page where valid. Standalone URLs may remain for direct access or non-JavaScript fallback only. Include this rule in all future directory design and browser acceptance checks.

## Global list-page modernization contract (owner accepted design standard)

**Mandatory visual reference (owner reaffirmed 2026-12-02):** `/admin/user` and `resources/views/admin/user.blade.php` are the reference for every new or modified admin listing, including Correspondence. Before implementing, inspect that Blade, `public/css/modern-account-directory.css`, `public/css/modern-user-directory.css`, `public/js/modern-account-directory.js` and shared directory tools. Reuse actual shared components rather than approximating their appearance. Match export toolbar, caret heading filters, sort/clear, action speed-dial (+), alternating rows, borders, font sizes, modal header/body/footer, AJAX validation/SweetAlert2 feedback, cell skeletons, page-size selector, numbered pagination and footer-safe internal scrolling. Use established enhanced dropdown integration where applicable. No custom alternate listing design without explicit owner approval. Browser parity is an acceptance gate; do not mark complete on syntax tests alone.


When modernizing any **first-party admin listing** (Projects, Roles, CRM, or other modules), match the **CR/DR finance directory pattern**, not legacy DataTables or a generic CRUD table:
- **All search/filter/sort controls belong in their respective TABLE COLUMN HEADINGS**, using the shared `$.financeVoucherComponents.createFilter({kind:'heading', ...})` popup (date ranges, text search, selectable values, ascending/descending and clear). Do **not** create a top search/status/filter toolbar. Keep compact pagination controls in the bottom footer only.
- The directory table **card fills the available viewport height down to the application footer**, even when it contains only a few records. Use a full-height flex column shell, scrollable table area and pagination anchored at the bottom. Avoid content-height short cards.
- **Long lists scroll inside the card/table body, NOT the overall application page.** Keep the page/header/sidebar/footer stationary, sticky table headings, and bottom pagination visible; scope flex sizing to the directory layout only, never to nested modal or form `.row` elements. Create/Edit modals must have usable full-width fields, responsive columns and their own body overflow.
- Approved listing readability: **14px table data, 13px column headings**, **darker, slightly thicker ~1.5px horizontal and vertical borders**, and **alternating white/light-grey table rows** (odd white, even light-grey; blue-tinted hover). Apply scoped styles without altering other modules.
- Preserve per-page column permissions, shared `$.blueActionMenu.enhance`, AJAX forms, modern modals, consistent small typography, skeleton on initial load and SweetAlert2/inline errors. **Use jQuery only** for first-party frontend DOM/AJAX.
- **Never hide or remove existing Copy, CSV, Excel, PDF, Print or Column Visibility actions when modernizing a listing.** Use the shared `$.blueModernDirectoryTools.mount` export toolbar for modern client-rendered pages. Export the entire filtered/sorted result across pagination, respect column visibility, exclude action buttons from files, and preserve modal-specific exports. Keep this standard on all future listing redesigns.
- **Modern directory CRUD must be AJAX-only after initial page navigation:** Create, Edit, Delete, status changes and Reload operate through jQuery AJAX (including `FormData` for uploads); do not redirect or reload the document on success. Return JSON success/422 validation from the controller for AJAX requests, preserve existing redirect behavior only for non-AJAX fallback, refresh table data with an in-card skeleton, keep footer/pagination fixed, and show errors via SweetAlert2 plus inline form feedback and validation effects. Apply this pattern to every newly modernized listing; do not silently drop old AJAX workflows.
- **Universal same-page action rule (owner reaffirmed):** Any first-party page action that does not intentionally navigate to a different page must use jQuery AJAX, including save, edit, release/unhold, approve/reject, status toggles and delete. Update the affected row/list/counts from the successful server response or a scoped AJAX refresh immediately; preserve active filters, sorting, page size and current page where valid. Do not use document reload, redirect, or form navigation for these actions. Disable duplicate submissions; retain modal input and show inline/SweetAlert2 errors on failure. Only actual navigation or non-JavaScript fallback may use normal page requests. Browser acceptance must explicitly verify no document reload.
- **Skeleton loaders must only replace table-body data cells, both on initial navigation and after AJAX writes.** Render the toolbar, column headings, action controls and pagination in their final positions immediately (server-side placeholders when JavaScript is still initializing). Use per-column `bm-cell-skeleton-row` cells, never full-card overlays that hide the table header/buttons/footer. Preserve existing page scrollbar and sticky headers.
- Restrict each modernization to the selected page unless user authorizes others. Do not expose unsupported delete endpoints or alter financial workflows.
- This contract was explicitly reinforced by the owner after reviewing Project List on 2026-11-25; apply to all subsequent listing modernization tasks **without requiring repeated reminders**.

## Mandatory global action feedback and validation contract (owner approved 2026-12-07)

This rule applies immediately to every new or modified action/form in upcoming milestones, across all first-party modules, including modal and standalone forms. It supersedes older references to toastr-only action feedback in this file and historical README entries.

- SweetAlert2 (`Swal.fire`) is the mandatory shared action-feedback package: use consistent confirmation dialogs for Save/Create, Edit/Update, Delete, approve/reject, release/void/reverse, status changes and other consequential actions; use SweetAlert2 success, error, warning and information states for their outcomes. Non-mutating navigation, filtering, pagination and ordinary field changes do not require confirmation.
- Never introduce native alert/confirm/prompt or toastr-only feedback for these actions. Use the installed SweetAlert2 package and reusable application-level jQuery integration, not duplicated libraries or competing dialog stacks. Confirmation must precede mutation; cancellation makes no request; disable duplicate submits, show processing state, and show success only after confirmed server success. Preserve Bootstrap editor modal state and focus on failure; close editor and refresh affected content through AJAX on success.
- Every client-side and server-side field validation failure must mark the actual invalid input (or visible Tom Select/Select2 wrapper) with inline error and accessible invalid state, trigger the same field shake animation and error sound used by the existing DR voucher validation, and present a SweetAlert2 validation summary. Reuse/extract that working behavior into a shared helper, rather than copying different effects per page. Focus/scroll to the first invalid field where practical; clear error state on correction. Play the error sound once per failed validation attempt, not once per field. Respect reduced-motion, mute/audio restrictions and browser autoplay rejection; feedback must still work silently. Non-field errors use a meaningful Swal error without inventing invalid fields.
- Preserve backend validation, authorization, transactions, business rules and existing input values; never treat client effects as financial/security enforcement. Continue to use jQuery for first-party DOM/AJAX.
- Browser acceptance for every touched action must verify confirmation/cancel, successful response, failure response, actual invalid field shake, one error sound per validation attempt, retained input, no duplicate requests and no document reload. Test enhanced dropdowns and server 422 field mapping where relevant.
- Rollout scope: apply this contract prospectively to work in the remaining phases. Do not perform an unsolicited project-wide conversion now. Once all current phases are complete, schedule a dedicated global UI feedback/validation standardization pass across existing pages, with inventory, shared helper rollout and browser/regression checks. Existing untouched pages are explicitly deferred, not claimed compliant.

### Strict UI completion gate

Whenever work touches any existing module or page, inspect its current visual and interaction compliance and modernize the affected page(s) as part of that same change, even when the requested work is backend or financial. Include related create/edit/detail modals and action feedback, not merely the visible table. Do not defer an already touched page to the final global retrofit. Untouched legacy pages remain in the separate end-of-phases rollout. Explicitly report any outstanding compliance or browser verification rather than claiming completion.

All applicable page-design rules are mandatory together, not optional or selectively applied. A modern table alone is not acceptance. For each new or touched page, explicitly review page/card sizing, shared table components, filters, pagination, skeleton, actions, editor modal design, searchable controls, AJAX, permissions, SweetAlert2 dependency availability, confirmation/cancel and outcomes, client and server field validation, shake and one error sound per failed attempt. Missing dependencies must block mutations with visible feedback, never silently fail or fall back to native submission. Verify required field errors before confirmation, plus server 422 errors after submission. Use actual browser acceptance to confirm visual/audio behavior; automated syntax and source checks alone cannot certify it. Record any applicable rule not yet satisfied as pending, not complete. Existing untouched pages remain deferred until the dedicated global rollout.

## 9. UI, Forms, and Modal Fixes

For a UI bug:
1. Verify the actual user interaction.
2. Trace the button event and related JavaScript.
3. Verify the correct route and response.
4. Check permission and rendering conditions.
5. Identify frontend or backend errors.
6. Apply the smallest correct fix.
7. Verify the successful behavior and failure handling.

For iframe/AJAX modals:
- Do not assume a timeout or hidden spinner fixes the root cause.
- Confirm the form actually renders.
- Ensure the loading indicator terminates correctly.
- Display a meaningful error when the form cannot load.
- Preserve security and authorization checks.

## 10. Testing and Verification

Match tests to the change.

For Blade/UI changes:
- Verify syntax.
- Run relevant view compilation when appropriate.
- Check relevant routes and JavaScript behavior.
- Perform browser verification if browser access is available.

For backend changes:
- Run targeted PHP syntax checks where useful.
- Run directly related feature or unit tests.

For financial changes:
- Include relevant regression checks.
- Never use production data for destructive tests.

Do not claim browser verification when only source inspection or syntax checks were performed.

## 11. Git and Delivery Rules

- Work on the current intended branch.
- Do not switch branches without a clear reason or instruction.
- Do not automatically commit, push, merge, rebase, or force push unless requested.
- Preserve staged and unstaged changes.
- Use `git diff --check` to detect whitespace errors.
- Report any unverified changes or failed tests.
- When requested, provide the correct Git pull command.

## 12. Communication Rules

- Respond in concise Roman Urdu unless the user requests another language.
- Avoid repetitive progress narration.
- Do not repeatedly promise that the same issue is being fixed.
- State concrete findings and changes.
- Distinguish verified results from assumptions.
- Do not claim success without evidence.
- Ask questions only when essential information is unavailable.
- Do not waste time on unrelated improvements.

## 13. Final Task Report

For small tasks, provide:

**Status:** Completed / Partial / Blocked

**Root Cause:** Brief explanation.

**Files Changed:** Exact file paths.

**Fix:** What was changed.

**Verification:** Passed checks and unverified behavior.

**Remaining:** Only actual pending items.

For large milestones, additionally include:
- Completed work
- Partially completed work
- Pending work
- Blocked items
- Progress percentages based on verifiable evidence
- Relevant Git commands when requested

Never invent progress percentages or claim untested features are working.

## 14. Highest Priority

The user's requested task takes priority over optional refactoring, cleanup, documentation, and unrelated investigation.

Work efficiently, protect existing BlueMarketing functionality, complete the requested implementation, verify it, and return a clear result.

## 15. Strict Continuation, Inspection, and Delivery Rules (owner reaffirmed 2026-12-08)

- Use the existing `docs/PHASE11_UI_INVENTORY.md` as the implementation roadmap and `docs/README.md` as the active handoff. At the start of a continued task, use the tracker to identify the last completed batch and next pending target; do not restart a completed project-wide inspection.
- If a recorded audit is incomplete, inspect only the remaining uninspected scope. Record each page's confirmed missing UI rules, shared-component consumers, duplicate implementations and blockers in the existing tracker. Mark guesses as unverified; never inflate coverage counts.
- Follow this loop without asking for confirmation between pages or small corrections: select the next pending target, read only its directly relevant files, implement the missing behavior, run targeted checks, update the same README and inventory, commit the completed batch, and continue to the next independent target.
- Reuse working shared components and preserve accepted pages. Reinspect or retest an accepted page only when a changed shared dependency can affect it or final combined regression is due. Do not reread unchanged files or investigate unrelated controllers, services, schemas or business logic.
- Keep global UI centralization and the applicable shared SweetAlert2 confirmation/outcome and validation pack mandatory. Shared component changes require identifying consumers, recording impact, and targeted regression checks for affected consumers. Do not duplicate working behavior or silently alter finance, authorization, project isolation or established workflows.
- Keep tests proportional: run targeted tests for the current batch, not the full suite after each correction. Reserve combined regression for the final batch. Browser-only checks stay explicitly pending until performed; source and automated checks do not certify browser acceptance.
- Commit completed batches as requested; do not automatically push, merge or rewrite history. If push approval is denied, keep progressing locally and record the exact blocker without bypasses.
- When context is compacted or a new session starts, continue from the latest tracker/README entry and confirmed results. Do not repeat investigation already recorded there.

## Owner-approved row actions and filter semantics (2026-12-07)
- Zero authorized/applicable actions: no fake action; one action: show its original compact direct icon-only button with accessible label and hover title tooltip; two or more: shared floating + speed-dial. Read-only history/details may remain available on processed records when authorized; never re-enable forbidden mutations to fill a cell.
- Choose column filter by semantic data origin, not number of unique values: reusable master/reference values and controlled enums (customer/dealer/name, plot, account, bank, status, type, transaction type, project, assigned user) use searchable checkbox multi-select with select/unselect all matching choices, indeterminate state, exact OR within a column and AND across columns. Choices come from authorized scoped rows or authorized reference endpoints. Default all; none means zero results; reset restores all. All table column filters apply immediately on checkbox/select/date change or text input (debounce remote requests where needed); never show Apply or Cancel buttons for filters. Keep the checkbox popup open during changes, preserve choice-list scroll and search, and close only on dismissal or explicit sort/clear. Search within checkbox choices narrows the options live without changing selection; free-text search filters rows live. Refresh results, totals and pagination without document reload; keep Clear and Reset filters. This rule applies to all new or touched listings, not mutation confirmation dialogs. Unique per-record/free-text fields (note, description, reference, cheque number, phone, amount) use text search only; dates retain date range. Keep sorting/clear and filtered full-result exports. Use the shared semantic filterKind resolver for recognized column labels; explicit data-filter="choices|text|date|none" (one value) overrides automatic detection. Unknown or ambiguous columns default to text; inspect their business meaning and annotate exceptions. Choice options must cover the full authorized result, not only the current page. Server-side adapters need equivalent multi-value query support before switching; retrofit untouched pages when reviewed. Cheque Report pilot committed; browser acceptance pending. Shared action change affects other pages and needs regression testing.

## Owner-approved global shared UI architecture (2026-12-07)
- Centralize reusable behavior, not business rules. Use the admin master shell for shared assets; use blueUiFeedback for SweetAlert2 confirmation/outcomes, blueValidationFeedback for client validation and server field errors, blueTableSkeleton for body-cell placeholders, blueModernDirectoryTools for export/visibility and directory skeleton, financeVoucherComponents for semantic filters, and blueActionMenu for authorized direct/floating actions. Reuse these adapters instead of duplicating code in Blade pages.
- A mutation adapter must validate before confirmation, preserve existing Laravel validation and permission checks, prevent duplicate requests, perform no mutation on cancellation or missing confirmation dependency, preserve entered values on failure, and refresh only the authorized affected data after success. Use explicit adapter ownership to avoid double submission/confirmation on legacy forms. No blanket interception of arbitrary AJAX or forms. Skeleton rendering must leave headings, tools, and pagination stationary, restore rows on failed fetch, preserve hidden columns, and respect reduced motion. No financial or schema changes for UI-only work.
- Shared assets being loaded globally does not establish page-level compliance: classify and migrate independent adapters, then verify actual browser behavior and local Laravel tests. Keep held work excluded. Record partial coverage honestly.

- Shared validation must visibly mark native inputs and enhanced Select2/Tom Select controls red, preserve their original width, and display feedback below the field. SweetAlert2 action buttons must have visible spacing (shared 8px gap). Record owner acceptance by page and feature; do not repeatedly request accepted checks unless a subsequent change materially affects them or final combined regression is due.

- Before requesting page acceptance, inspect ALL applicable UI rules, including actual column labels and semantic filter types, not only the feature just changed. Record remaining exceptions and blockers per page; do not classify a partial implementation as accepted or ask the owner to retest already accepted unrelated pages. Specialized multi-card screens require an appropriate shared adapter rather than blindly applying a single-table layout.

## Permanent UI centralization rules (owner request 2026-12-08)
- One shared component is the source of truth for common UI behavior and styling. Do not add a competing page-level filter, skeleton, pagination, export, SweetAlert2, validation, action-menu, table, card, or modal implementation when an established shared component can be extended.
- Keep common colors, typography, spacing, borders, dimensions, and radii in shared CSS variables/design tokens. Page CSS may define layout or genuine workflow-specific presentation only; avoid duplicating shared visual rules with local overrides.
- Page adapters may configure columns, row data, permissions, actions, and real workflow differences. They must call the shared component APIs for common behavior and preserve the existing jQuery-only DOM/AJAX rule.
- Remove an existing page-specific implementation only after tracing and preserving every functional dependency, server-side rule, permission, and report-specific calculation it serves.
- A shared component change requires regression checks across more than one independent consuming page. Record which consumers were checked and leave browser acceptance pending when it was not run.
- New eligible pages must connect to the established shared UI architecture by default. Visual similarity without shared component integration does not count as centralization.

- After a successful owner test output, record scoped acceptance and immediately continue the next unaccepted implementation batch in the same turn where feasible; do not require redundant authorization. Do not claim unverified completion.

### Mandatory table skeleton design
- Initial page paint and AJAX record refresh must use canonical cell-based table skeletons (`blueTableSkeleton` and server-rendered `admin.partials.table-skeleton-rows`), matching the CR voucher design. Preserve real table headings, column grid, borders and footer; render one placeholder per visible cell with content-appropriate width, including status and actions. Default to ten rows, adapting to table size when necessary. Never use full-width paragraph bars, overlay lines or a separate content skeleton on table listings. Raw records/actions must not flash before initialization. Remove initial skeleton rows before directory mounting or replacing fetched records, and never include skeletons in filtering, exports or counts. No arbitrary artificial loading delay.

### UI scope clarification (owner, 2026-12-08)
Modernize existing export controls only; never add Copy/CSV/Excel/PDF/Print/Column Visibility where they did not exist. Preserve original Rows and Reset placement. Validate before confirmation; clear corrected field errors immediately; no error tone on valid confirmation. Prevent legacy loading flash. Preserve accepted pages and existing permissions, financial logic and HOLD scopes.

## Point 06 CRM continuation (owner instruction 2026-12-13)
For CRM work, the three authorized workstream docs in docs/ (CRM_DEVELOPMENT_ROADMAP.md, CRM_DEVELOPMENT_TRACKER.md, CRM_CHAT_SESSION.md) supplement the existing README handoff; this is an explicit exception to the old no-new-handoff-documents rule for this workstream only. Read all three and README on every new session, update all four each implementation batch, commit/push authorized branch, give exact safe local pull and focused terminal/browser acceptance. After owner PASS record evidence and implement next task in same turn, not just suggest it. No repeated broad audit; inspect only current task files and safety prerequisites. New tables are last resort only, document alternatives and obtain explicit owner approval before creation. Preserve prior HOLD, finance, data, UI, test and Git safety rules.

- CRM owner instruction 2026-12-13: give all terminal commands for each acceptance batch in one copyable PowerShell block; no fragmented command sections.

## CRM development scope correction (owner 2026-12-13)
Current local data is test data. Do not repeatedly audit or clean legacy test records or demand production backup confirmation for ordinary development. Implement actual feature batches; focused tests only. Production backup/restore and real-data reconciliation remain release gates. No destructive database operations or weakening authorization.

CRM-005 field feedback correction: owner screenshots at f06cdcaa showed duplicate summary text and all identity conflicts attached to first phone, even after changing it. Preserve submitted field keys across normalized cross-field matching, collect all matching fields, distinguish multiple matches and authorized name/CNIC mismatch; restricted matches never disclose existing customer values or mismatch details. Shared financeVoucherFeedback.error deduplicates 422 field messages and omits redundant Laravel summary; admin master asset version 13. Shared consumers include CRM, user/directory and voucher forms; no financial logic modified. Added field mapping regression and standalone JS formatter test; no schema changes. CRM-005 remains in progress; first batch automated results not supplied in this turn, browser retest pending, durable review/notifications/linking/idempotency still pending. Permanent rule: field-specific frontend/backend errors, no unrelated field highlight, no duplicate summary, non-field failures remain non-field.

CRM-005 modal follow-up: owner screenshot at 173f5a40 showed nested/double TS border. Existing finance-voucher-components.css already documents root cause: Tom Select inherits form-control on outer wrapper. Applied equivalent scoped wrapper reset and native-select hiding in CRM editors only, inner ts-control owns border; validation red border preserved, single dropdown caret added. Restored distinct Lead Information (including addresses) and CRM Profile (including notes) sections with maximum four normal fields per row and responsive fallback. No backend/schema changes. Browser and focused tests pending. Permanent rule for new TS controls: check single visible border/control, native hidden, wrapper transparent/unpadded, invalid/focus states and saved-value sync; use existing finance styling reference.

CRM-005 UI follow-up at 2fe03f69: owner screenshot shows compact sections and single TS border, but Assign To selected chips lacked individual removal. Enabled native Tom Select remove_button plugin through an explicit data-ts-removable opt-in on both authorized multi-assignment selects; scoped visible removal affordance, shared adapter cache version 14. Other dropdowns and existing assignment permission/required validation unchanged. No backend or schema changes. Local focused tests and browser removal/save/reopen acceptance pending. Remaining CRM-005 functional work unchanged.

- Tom Select multi-select editors must provide a visible per-item remove affordance when removal is permitted. Verify selection, removal, submitted values, edit reload, and required validation; use the shared adapter's explicit data-ts-removable opt-in.

- Maintain the existing docs/CLIENT_BROWSER_TEST_CHECKLIST.md cumulatively for every CRM batch. Preserve exact developer acceptance cases and evidence; keep client execution status blank until independently tested. Update roadmap, tracker, chat session and README in the same commit. Complete the entire current CRM task as a combined batch wherever safe; do not unnecessarily fragment functional work.

- Customer 360 and similar read-only profile modals: center the responsive dialog, keep a stable viewport-relative height across tabs, keep header/summary/tabs/footer usable and scroll overflowing content internally. Reuse the authorized server-side distinct checkbox pattern for names, types, statuses, sources and cities; never populate remote choices from only the displayed page.

- Read-only modal tables follow the same shared table typography, borders, heading filters, cell skeleton, numbered pagination and direct icon actions as full-page listings; retain existing export controls only, unless owner explicitly requests new exports.


## Mandatory real-time notification and approval contract (owner 2026-12-14)
For EVERY new or modified request, approval/rejection, return, assignment or other notification-worthy workflow, reuse existing durable Laravel notification inbox, NotificationRealtime private Pusher channels, shared bell shake/event sound/toast and Notification Center. Use existing voucher approval flow as reference. Persist authorized source-backed recipient notifications with deterministic event/recipient deduplication; emit only after committed business writes, never on rollback or duplicate replay. Recheck active project, current roles/permissions, record/assignment scope and independent decision authority both on delivery and inbox read. Pusher payload is opaque invalidation only; no sensitive records or secrets. Register ALL affected open module pages with existing blueModuleSync; requester and approver pages, queues, history and inbox must refresh authorized data via AJAX without manual reload, preserve filters/page/scroll and defer while editing. Keep reconnect/fallback, mute and browser audio restrictions. Verify two independent sessions for request, approve and reject, bell/count/tone, Notification Center, affected pages, replay/rollback/revoked access. Do not mark any workflow accepted before these checks; no parallel notification transport or polling-only substitute for available Pusher.


- Lead creation by any authorized assigning user must notify every currently authorized assigned employee and the explicit Monitoring By employee, with role-specific wording and one alert per recipient even if roles overlap. Self-created/self-assigned actions do not generate redundant self-alerts. Monitor-only notification does not grant lead record access; existing monitoring permissions remain authoritative. Use durable existing inbox and post-commit Pusher invalidation, not a second transport; verify live pages, tone, toast and bell in independent sessions.


Owner authority clarification 2026-12-14: canonical superadmin has full application permissions, including own CRM request approval/rejection, and should receive all authorized business notifications including own events. Other roles derive authority from permissions assigned by Super Admin; independent decisions remain mandatory for non-superadmin. Preserve active user/project validation, audit, mandatory reasons, transactions, idempotency and financial invariants. Current correction covers CRM discontinue decision eligibility, notification delivery/read eligibility, shared CRM approval and record access, and reopen eligibility; no global Gate override or finance changes, no historical notification backfill. Remaining workflow-specific permissions/notification recipients require separate verification; do not claim global implementation complete. Existing request #184 confirmed pending in owner screenshot; same-account queue was empty. Runtime and browser retest pending.


### CRM-039 — compact reporting UI (2026-12-16)
Owner rejected persistent top report filters and native multi-select. Question and report scope moved into same-page Ask a question modal; main card now has one-line result/scope summary, separate answer details modal and existing full-height directory with heading filters, exports and pagination. Searchable Bootstrap4 Select2 (existing local dependency) for scope and mentions, chip selection, multiline note height, modal-scoped dropdowns, AJAX success closes query modal; cancel retains last applied evidence. No backend/schema changes. Browser acceptance pending: no permanent top filters, internal table scrolling, searchable fields and multi-mention, cancel/reopen, ask success/error and scope summary, notes and targets regression. Permanent UI rule: report-wide parameters not represented by table columns belong in a compact report/query modal; actual table filters remain in column headings; never reserve persistent top panel space for report inputs.
