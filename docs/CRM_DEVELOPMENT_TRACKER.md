# Point 06 CRM — Development tracker
Read CRM_DEVELOPMENT_ROADMAP.md and CRM_CHAT_SESSION.md. Update this file on every batch. Status: PENDING / IMPLEMENTED (owner tests pending) / ACCEPTED / BLOCKED / HOLD. Never infer PASS. 2026-12-13 current state: 4/42 foundation/task checkpoints accepted (CRM-003 linking deferred to CRM-005); optional portal excluded.
| ID | Task | Status |
|---|---|---|
| CRM-001 | Lead access hardening | ACCEPTED |
| CRM-002 | Schema/migration contract | ACCEPTED (production backup gate CRM-041) |
| CRM-003 | Central identity foundation | ACCEPTED (persistent linking carried into CRM-005) |
| CRM-004 | Business/source/customer settings | ACCEPTED |
| CRM-005 | Duplicate intake/merge | IMPLEMENTED (first batch; remaining scope pending) |
| CRM-006 | Customer list/360 profile | PENDING |
| CRM-007 | Lead fields/status | PENDING |
| CRM-008 | Structured activities | PENDING |
| CRM-009 | Sales pipeline | PENDING |
| CRM-010 | Dashboard | PENDING |
| CRM-011 | Primary owner | PENDING |
| CRM-012 | Observer/collaborator | PENDING |
| CRM-013 | Transfer/access requests | PENDING |
| CRM-014 | Delegation | PENDING |
| CRM-015 | Discontinue approval | PENDING |
| CRM-016 | Manager observation | PENDING |
| CRM-017 | Meta/website capture | PENDING |
| CRM-018 | Distribution | PENDING |
| CRM-019 | Skill routing | PENDING |
| CRM-020 | SLA | PENDING |
| CRM-021 | WhatsApp outbound | HOLD (provider scope) |
| CRM-022 | Incoming inbox | HOLD (provider scope) |
| CRM-023 | Email | PENDING |
| CRM-024 | Proposals/calls | PENDING |
| CRM-025 | Purchase summary | PENDING |
| CRM-026 | Recovery read model | PENDING |
| CRM-027 | Reminders/commitments | PENDING |
| CRM-028 | Payment confirmation | HOLD (provider scope) |
| CRM-029 | Agency project | PENDING |
| CRM-030 | Delivery Kanban | PENDING |
| CRM-031 | Tasks/time | PENDING |
| CRM-032 | Role dashboards | PENDING |
| CRM-033 | Tickets | PENDING |
| CRM-034 | Campaigns/segments | PENDING |
| CRM-035 | Automation | PENDING |
| CRM-036 | Recurring billing | PENDING |
| CRM-037 | Reports | PENDING |
| CRM-038 | AI monitoring | PENDING |
| CRM-039 | Management Q&A | PENDING |
| CRM-040 | Integration contract | PENDING |
| CRM-041 | Migration/regression | PENDING |
| CRM-042 | Release | PENDING |
| CRM-043 | Optional client portal | HOLD (separate approval) |

## Current checkpoint
- Owner confirmed current local data is test data, not real customer data. Do not spend further development turns investigating, cleaning, matching or reviewing individual legacy test records, or requiring backup confirmation before ordinary development. No repeated aggregate preview commands unless needed to diagnose a concrete failure. Keep production migration safeguards, non-destructive commands and isolated automated test rules. Production backup/restore, real-data reconciliation, historical assignment reset and default-project mapping belong to CRM-041/042 release gates, not ordinary local feature acceptance.
- CRM-002 accepted for technical schema contract: local preflight passed at 6d784652, ten checked references zero orphans. CRM-003 foundation accepted at 535423a5: 7 tests/22 assertions, lint PASS, 94 groups/187 candidate test records, zero links changed. Do not treat test-data duplicates as production facts. Keep leads.id as identity anchor, no separate customer table. Persistent explicit identity linking/review decisions and repeat inquiry intake are carried forward into CRM-005 as functional requirements, not dropped or claimed implemented. Next CRM-004 actual business/source/customer functionality; implement without a further database audit. Initial production profile remains one default project, two users and one superadmin, unassigned pool; no hard-coded IDs.
- Owner verified 77984c71: lint PASS, 3 tests/15 assertions PASS, identity-preview PASS; 13400 active anchors, 10986 without active same-project assignment, 8 active projects, 15 active users, 625 unsupported nonempty mobile field values, 85 normalized mobile groups (18 cross/missing-project groups), 9 formatted CNIC groups (2 cross/missing-project groups), 187 distinct candidates, zero merged. Counts are not verified unique customers. Backup/restore confirmation still outstanding.
- Implemented IdentityReview deterministic candidate service, local-only crm:identity-review command and focused unit tests. Candidate groups retain original lead IDs, do not expose contact values, do not infer transitive merges; missing project requires review even if all members lack project. Default output aggregate group sizes; optional --show-ids only for authorized local maintenance, not to be pasted into chat. No DB writes, no new table/column, no financial or UI changes. Source scope must be authorized before any future web use; CLI is not an employee access policy.
- Decision: retain each legacy lead ID as separate identity anchor for now, no persistent canonical links until authorized match review and recoverable backup. Candidate review is implemented but canonical linking and durable review decisions remain pending; CRM-003 not fully accepted. CRM-002 backup gate remains open; no persistent changes permitted. Next acceptance: lint, CrmLegacyIdentityTest|CrmIdentityReviewTest, crm:identity-review; expected 94 groups and 187 distinct candidates if data unchanged. Review locally; do not automatically merge. Single-project launch remains configured, not hard-coded, and no historical assignment reset yet.
- CRM-002 technical PASS; backup gate pending. CRM-003 dry-run foundation implemented; no persistent mapping yet. Owner launch profile and exact preflight counts recorded in roadmap. Next: lint, CrmLegacyIdentityTest and crm:identity-preview, then review candidates. No schema or business data writes.
- CRM-001 ACCEPTED at f7b2355d1267a5fde37304a97afcd17950ea60ee: owner terminal 54 passed / 248 assertions, PHP lint and Blade cache PASS, clean Git; all 11 combined browser checks passed including final assigned employee Add Call Log and AJAX timeline refresh. Create Calllog exists in separate Call Logs role category (search calllog); no automatic grants. MySQL concurrency remains release verification, not claimed tested.
- CRM-002 implemented; local preflight output and backup status pending. Next CRM-003 after acceptance. See roadmap contract. Changed app/Console/Commands/CrmSchemaPreflight.php and four CRM handoff docs. No schema changes.
- Current acceptance gate CRM-001; next after PASS CRM-002. Owner verified clean synchronized 53cc7424 and three documentation files (22264, 2975, 3210 bytes). New permanent rule: provide all terminal commands in one copyable PowerShell block, with fail-fast guards; browser steps separately.
- CRM-001 source changes prepared: web lead read/write/assignment/search scoped to authorized active project and existing assignment policy; same-project restricted search retains request ID but hides identity and assignment metadata; ordinary edit preserves joint assignments; legacy form-token API binds verified actor; mobile write rechecks scope under lock and denies inactive actors. No migration/new table/UI changes. Existing admin/mobile role distinction retained; CRM-015 mandatory discontinue approval still pending (legacy delete permission remains). Runtime, MySQL concurrency and browser acceptance pending. Focused command: php artisan test --filter='LeadTest|CrmLeadHistoryAccessTest|CrmLeadDirectoryPaginationTest|LeadPendingApprovalTest'.
- Changed: app/Http/Controllers/LeadController.php, app/Http/Controllers/Api/V1/Mobile/MobileCrmController.php, app/Http/Controllers/Api/LeadController.php, tests/Feature/LeadTest.php, AGENTS.md, docs/README.md, docs/CRM_DEVELOPMENT_ROADMAP.md, docs/CRM_DEVELOPMENT_TRACKER.md, docs/CRM_CHAT_SESSION.md.
- Prior ERP regression failures and provider HOLD: see docs/README.md and NOTIFICATION_ACCEPTANCE_HANDOFF.md; do not waive.
- For each task append: date, task ID, exact commit, changed files, schema/new-table decision, local checks actually run, terminal commands, browser steps, owner output, remaining risks, next task. Update existing rows and counts; do not create new tracker per phase.
- Owner response PASS -> accept scoped task and implement next pending task immediately in same turn. Failure -> fix current task; HOLD -> record reason and continue independent task only if safe and authorized.

CRM-001 follow-up source review: preserved missing-ID non-AJAX validation response; use validated ID for uniqueness exclusion; protect hidden self-assignment even for non-superadmin with assignment permission; mobile excludes archived/inactive projects using existing project access contract; added mobile direct-record regression. Local runtime remains pending. Initial implementation commit afdc0d561ae50d92d964752c17838cfe82f53098.

2026-12-13 CRM-001 correction: owner at af7e9bbe reported 44 passed/9 failed/188 assertions, PHP lint clean, browser 5/9 passed. Approval fixtures lacked selected active project, actor resolver and updated finance permission; role-permission pivot archive field missing in LeadTest. Fixed fixture context, not production guard. Call-log route now requires dedicated create calllog plus read lead, active assigned record; all active assignees eligible, not just first; form hidden if unauthorized. Dashboard preserves explicit lead search permission, displays missing-permission hint, uses server can_read and scoped history link, restores Request Access with existing approval route/shared confirmation. Owner must grant Data Operator existing create calllog and lead search permissions via Roles & Permissions if absent; no automatic role mutation. No migrations/new tables. Rerun focused suite and four pending browser checks; CRM-002 remains pending.

## CRM-004 — Functional CRM profile and configurable catalogs
Implementation: one additive migration adds eight nullable columns to existing leads (business type, lead source, category, email, WhatsApp, registration, city, notes); no new table. Existing type/business/address/CNIC/status/actor/assignment fields unchanged. Catalog choices use existing settings rows with stable namespaced keys, active/inactive status, labels and default choices; only authorized superadmin with update setting may manage through CRM Settings on Lead Setup. No physical deletion. Generic settings editor excludes catalog rows. Existing references can retain inactive values; new manual creation requires active source, and integrated source codes reserved/immutable if already set. No claim of actual provider capture yet. Web and mobile API share validation, profile persistence, mobile GET crm/catalog; mobile client must send source on creation after this API change (native application not modified). Existing UI modal workflow and shared AJAX feedback retained. No data audit, no backfill, no new tables. Local migration execution, automated tests and browser acceptance pending. CRM-005 remains next after PASS. Owner correction: no further information-only turn after accepted tests; implement next functional task directly.

2026-12-13 CRM-004 correction: owner at 21545a67 reported lint PASS, migration failed MySQL 1060 duplicate existing leads.email; partial ALTER possible, tests not reached. Browser 6/12 PASS. Migration now adds only missing fields individually; retains legacy fields/data, rerun safe; down refuses ambiguous destructive removal. Web schema readiness guard returns actionable 503; save errors map safe DB categories and log reference/type/SQLSTATE/driver code, no SQL/customer payload. Catalog uses novalidate, precise shared inline validation, sound/shake, Swal summary, dependency gate, processing state and confirmed success. Added partial migration/email preservation, missing schema and validation wiring tests. No new tables or cleanup. Runtime/browser pending; other possible save causes not verified. CRM-005 pending.

CRM-004 ACCEPTED at 6cd2cc15: migration DONE, lint and Blade cache PASS, 61 tests/269 assertions, all 12 correction browser checks PASS. CRM-005 first functional batch: shared manual web/mobile intake matches normalized phone/alternate/WhatsApp, exact fallback digits, normalized email and CNIC across legacy records; serialized manual creation by ordered project row locks, repeat only for one active same-project readable match with matching names and no conflicting valid CNIC; append source/business type and actual actor to existing Work, preserve original profile/assignment, otherwise reject with generic identity-review field error without disclosure. No table or migration. Durable manager review queue/decisions, notification, request replay idempotency, campaign/product metadata and authorized canonical linking still pending within CRM-005; no automatic merge or claim of completion. All-project scan and lock are initial correctness-first approach; MySQL contention and concurrent edits need verification before release. Native mobile client unchanged. Owner local tests/browser pending.

CRM-005 field feedback correction: owner screenshots at f06cdcaa showed duplicate summary text and all identity conflicts attached to first phone, even after changing it. Preserve submitted field keys across normalized cross-field matching, collect all matching fields, distinguish multiple matches and authorized name/CNIC mismatch; restricted matches never disclose existing customer values or mismatch details. Shared financeVoucherFeedback.error deduplicates 422 field messages and omits redundant Laravel summary; admin master asset version 13. Shared consumers include CRM, user/directory and voucher forms; no financial logic modified. Added field mapping regression and standalone JS formatter test; no schema changes. CRM-005 remains in progress; first batch automated results not supplied in this turn, browser retest pending, durable review/notifications/linking/idempotency still pending. Permanent rule: field-specific frontend/backend errors, no unrelated field highlight, no duplicate summary, non-field failures remain non-field.

CRM-005 first intake/validation batch owner PASS at 45224756: 72 PHP tests/319 assertions, 4 JS checks, Blade cache and all 10 browser checks. Owner requested intervening Add/Edit UI refinement: identical four-column desktop grid, all editor dropdowns via existing shared Tom Select adapter, addresses half-width and notes full-width, responsive two/one column fallback and safe overflow for short viewports or errors. Native field names, permissions, validation, AJAX unchanged; synchronize Tom Select after edit, reset and catalog changes. No schema changes. UI acceptance pending; CRM-005 durable review, linking, notifications and idempotency remain pending, do not mark complete. Next after UI PASS resume remaining CRM-005.

CRM-005 modal follow-up: owner screenshot at 173f5a40 showed nested/double TS border. Existing finance-voucher-components.css already documents root cause: Tom Select inherits form-control on outer wrapper. Applied equivalent scoped wrapper reset and native-select hiding in CRM editors only, inner ts-control owns border; validation red border preserved, single dropdown caret added. Restored distinct Lead Information (including addresses) and CRM Profile (including notes) sections with maximum four normal fields per row and responsive fallback. No backend/schema changes. Browser and focused tests pending. Permanent rule for new TS controls: check single visible border/control, native hidden, wrapper transparent/unpadded, invalid/focus states and saved-value sync; use existing finance styling reference.

CRM-005 UI follow-up at 2fe03f69: owner screenshot shows compact sections and single TS border, but Assign To selected chips lacked individual removal. Enabled native Tom Select remove_button plugin through an explicit data-ts-removable opt-in on both authorized multi-assignment selects; scoped visible removal affordance, shared adapter cache version 14. Other dropdowns and existing assignment permission/required validation unchanged. No backend or schema changes. Local focused tests and browser removal/save/reopen acceptance pending. Remaining CRM-005 functional work unchanged.
