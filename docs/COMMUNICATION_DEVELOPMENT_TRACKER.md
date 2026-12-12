## W09 — combined acceptance preparation (2026-12-12)

- Owner terminal evidence at 798eb34d: W08 8/67, dispatcher 104/678, database 8/29, notice 7/60; total 127 tests / 834 assertions PASS, six PHP lints, two webhook routes, clean synchronized branch and disabled scheduler/cloud dry-runs. W07B included in that evidence. Owner reports application deployed and local CRM/finance checks complete; client acceptance remains separate. No independent live-server verification.
- W09 adds two isolated integration tests spanning real database queue + mocked Meta media/message calls + signed HTTP status callbacks + replay, and FREE bulk preparation + private individual PDF + explicit manual confirmation. Existing application behavior unchanged. New tests pending local execution. Expected combined count 129 (not yet PASS).
- Acceptance checklist: on isolated noncustomer fixtures only, verify FREE single and bulk preparation, individual PDFs, operator confirmation, revoked consent, duplicate click, foreign-project denial, no correspondence status mutation. Do not open fixture phone chats or send messages. For a separately authorized Meta sandbox, verify approved notice_issued/en document template and matching sender/account, HTTPS callback verification, exact signed callbacks, one explicit allowlisted test recipient and one release, compare accepted/sent/delivered/read with actual provider evidence. Record missing statuses as pending, not inferred. Do not publish credentials or recipient identifiers. Existing delivery release remains local/testing-only; production sending is not enabled. No automatic retry of uncertain outcomes; supervisor reconciliation for lost manual link or missing provider ID. Keep switches false on production; no generic queue retry, no schedule:run. F02 multiprocess MySQL/concurrency and provider-wide quota, F03 hosting/worker/HTTPS and QR/print/financial gates remain separate. Live sandbox and FREE browser bulk acceptance remain pending; W09 not closed. N01 can be considered separately only after owner accepts remaining gate plan.

## W08 — Meta webhook implementation (local acceptance pending)

- Added default-disabled inbound webhook at `/api/v1/whatsapp/webhook`, GET verify-token challenge and POST raw-body HMAC-SHA256. Existing API throttle applies. Bounded payload/list processing; account, sender, known unique message ID and recipient phone matching, row locks, monotonic delivery evidence and bounded sanitized audit. No migration, no outbound release, no correspondence/finance changes. Exact duplicate and lower-state callbacks do not mutate rows; no inferred timestamps. Failed callbacks never requeue. Early callback before message ID persistence returns 503 if a matching sending row exists; ambiguous/unknown IDs never auto-bind. Phone-shaped recipient IDs only; future opaque recipient identifiers and live provider acceptance require verification. Keep inbound and outbound disabled until authorized sandbox. Eight focused HTTP/SQLite tests added; runtime unexecuted. Owner reported W07B 119 tests / 767 assertions in previous checkpoint; original tracker evidence not independently rechecked. W09 and N01 remain pending.

# Central Communication — Development Tracker

Owner-authorized sequence 2026-12-09: A infrastructure → B WhatsApp → C real-time notifications → D acceptance.
Baseline source commit: 35f7d9492e294725c1bb29e3adfc512c4aad9f69. Requirements: [COMMUNICATION_REQUIREMENTS.md](COMMUNICATION_REQUIREMENTS.md).
Progress: 9/26 development-scope verified; W05 core browser flow passed; W06 verified; W07A mocked runtime verified, W07B integration acceptance pending.

## Development hold — 2026-12-10 (owner requested)

- Communication development paused at W07B implementation commit `4f2e9a3`; urgent Plot Management work takes priority. W08 Meta Webhooks has not started.
- Progress at pause: 11/26 reached (42.3%), including 9 development-scope verified and 2 partial acceptance; 15 pending. Do not treat reached milestones as verified.
- Resume with W07B local runtime acceptance: `php artisan test --filter=w07b` (7 expected), then `CommunicationDispatcherTest` (104 expected), `CommunicationDatabaseFoundationTest` (8 expected), and `NoticeDispatchTest` (7 expected), 119 unique expected tests. W07A owner evidence: 112 unique passed / 707 assertions. Check PHP lint, `php artisan schedule:list`, `php artisan whatsapp:schedule --dry-run`, `php artisan whatsapp:cloud --dry-run`, and clean synchronized Git state. Use isolated testing fixtures only.
- No mandatory new browser test for W07B; optional isolated FREE-mode smoke without real sends. W05 outstanding browser acceptance, live Meta sandbox/template/account verification, provider-wide quota and production concurrency gates remain open. Keep live sending disabled; no new communication implementation until owner resumes.

## W07B — API queue integration and request-boundary hardening (runtime pending)

- Owner verified e3bdf3d6: 6 W07 tests / 23 assertions; combined 112 unique tests / 707 assertions; eight PHP lints, all scheduler registrations, disabled dry-runs and synchronized branch passed. W07A mocked runtime verified.
- Cloud delivery now checks full API configuration snapshot after media upload and rechecks explicit release inside the existing locked request boundary. Print permission is rechecked alongside dispatch permission in existing eligibility. Shared-cache one-second sender pipeline pacing complements finite lock; not a guarantee of provider-wide rate limits. CLI rejects stray release arguments instead of enqueueing all work. Existing conservative 429/timeout/ambiguous message outcomes remain uncertain; media-only failures may retry within the existing cap.
- Seven added W07B integration/security tests: real database queue dispatch/worker with mocked HTTP, duplicate release/job replay, CLI confirmation/actor/permission checks, consent change during upload, sender configuration change, timeout, malformed success and expired claim recovery. Shared isolated SQLite queue fixture retained. No live HTTP or migration, no UI change. Full provider quota management, live template/account/sandbox acceptance and multiprocess deployment gates remain pending. W08 not started. W05 outstanding browser bulk/controlled-send acceptance remains open.
- Local gate: php artisan test --filter=w07b then focused dispatcher, database foundation, notice dispatch suites. No runtime available in connector session. Optional FREE mode browser smoke on isolated test notice only, no real send; no mandatory new browser steps because no UI changed.

## W07A — Official Meta Cloud API sandbox implementation (historical checkpoint)

- W06B owner evidence c0b12fc1: 4/4 real database queue tests, 77 assertions; combined 106 unique tests / 684 assertions; PHP lint, scheduler registration, default-disabled dry-run and synchronized branch verified. W06 development-scope accepted; production cron and multi-process MySQL concurrency remain final gates.
- Added local/testing-only, default-disabled Cloud delivery, explicit trusted CLI release of one already prepared API intent with same creator, active project, dispatch/print permissions, durable consent and immutable private PDF. Requires project API opt-in, configured account, approved document template attestation and explicit sandbox phone allowlist (max 10). CLI actor ID is trusted operator input, not authenticated HTTP; no public endpoint. Never use real customer records or credentials for fixtures. No automatic financial issuance or change to FREE mode.
- Official fixed graph.facebook.com endpoints: multipart /media PDF upload then /messages template notice_issued/en, document header media ID, one positional body serial parameter. Template must be approved in Meta Manager with exact matching body and header; local attestation is not live verification. No arbitrary URLs, raw response logging or auto HTTP retry. Existing lease, durable request boundary, provider acceptance and uncertain state reused. Upload failure before message request uses bounded existing retry; all non-success/ambiguous message outcomes including 429 are uncertain, not blindly resent. Per-phone-number cache lock serializes active pipelines; bounded cron scan (100) and dedicated whatsapp-delivery database queue. This is not provider-wide quota enforcement; verify Meta limits and pricing before live use. Ineligible queued rows may need operator reconciliation; no automatic cancellation.
- WHATSAPP_API_DELIVERY_ENABLED=false, WHATSAPP_API_DOCUMENT_TEMPLATE_APPROVED=false, WHATSAPP_SANDBOX_RECIPIENTS='[]' defaults. Commands: whatsapp:cloud --dry-run; trusted local sandbox only: whatsapp:cloud --release --project=ID --outbox=ID --actor=ID --confirm, whatsapp:cloud, queue:work database --queue=whatsapp-delivery --stop-when-empty --timeout=60. Keep switches disabled until authorized sandbox and template approval. Meta documentation: https://developers.facebook.com/documentation/business-messaging/whatsapp/overview/ and https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/message_templates .
- Six HTTP fake/policy tests added; runtime, database delivery queue integration, live Meta sandbox, template/account verification, rate-limit acceptance and production authorization remain pending. W07 not fully accepted. W08 webhook pending. No migration, no real sends.

## W06B — SQLite failed-job fixture compatibility fix (historical checkpoint)

- Owner output at 7b29c8d3: PHP lint passed, all four W06B tests failed during setup (20 assertions) with SQLite `near CHARACTER` because the existing failed_jobs baseline migration contains raw MySQL CHARACTER SET, InnoDB and ALTER statements. Worker execution was not reached; remaining suites were stopped by the PowerShell guard.
- Replace only the guarded in-memory test fixture's failed_jobs migration invocation with portable Schema Builder matching baseline columns, primary key, unique UUID and failed_at default. Keep actual database queue/worker tests and assertions unchanged. No production migration or application changes. Runtime retest pending; no W07 advance.

## W06B — Database queue integration acceptance tests (runtime pending)

- Owner verified f77860da: 87 dispatcher / 518 assertions, 8 database foundation / 29 assertions, 7 notice dispatch / 60 assertions (102 / 607 combined); six PHP lints passed, synchronized branch, schedule:list includes whatsapp:schedule every minute, disabled dry-run exits safely. W06A automated runtime passed.
- Four additional W06B tests exercise real Laravel database queue dispatch and queue:work --once in the existing guarded SQLite :memory: testing connection, not Queue::fake. Existing jobs and failed_jobs migrations applied only to isolated fixtures. Tests cover dry-run without writes, duplicate scheduler invocations, opaque payload, actual worker consumption, durable idempotent replay, config removal/disable and consent revocation after enqueue, exhausted reservations recorded in failed_jobs and rediscovery after uniqueness TTL. Exhaustion is simulated by setting fixture attempts, not by killing a real worker. No generic retry-all, no provider calls, no live data. No production source behavior changed.
- Local acceptance gate: php artisan test --filter=w06b then the three focused communication/notice suites. Connector session cannot execute Laravel runtime; W06B acceptance remains pending owner output. Separate-process MySQL concurrency, production cron/cache and worker deployment remain F02/F03 gates; W07 actual API release/consumer pending. W05 outstanding acceptance unchanged.

## W06A — Scheduler and queue preparation (historical checkpoint; automated runtime verified above)

- W05 owner evidence at 5c77b1dc: 95 focused tests / 563 assertions, nine PHP lints, JS and compiled Blade syntax passed, synchronized branch. Browser verified 403 resolved, consent recording, missing individual PDF rejection, preparation, chat link issuance and manual_confirmed while correspondence status remained Generated. Local FREE enabled and API disabled. Actual WhatsApp send/delivery, multiple-notice bulk browser, HTTP authorization acceptance and lost-link recovery remain open; do not mark W05 fully verified.
- New opt-in WHATSAPP_SCHEDULER_ENABLED (default false) and WHATSAPP_SCHEDULES (default []) define at most 100 explicit one-time already-issued notice reminders, each with project_id, notice_id, actor_id, timezone (IANA), at (ISO local datetime with offset). Invalid/duplicate source schedules fail closed. UTC conversion checks timezone/offset, job re-resolves config, active project/actor permissions, historical identity, current consent and individual private PDF. No financial notice auto-issuance. Existing immutable intent/idempotency reused; no overwrite of another actor's schedule or changed mode/time; no repeat after manual opening/confirmation.
- Artisan whatsapp:schedule --dry-run counts due candidates without mutations; enabled local/testing scheduler runs every minute withoutOverlapping(5), dispatches unique jobs to database connection and dedicated whatsapp-preparation queue, after commit. Job payload opaque schedule hash only, bounded 3 attempts/30,60 second backoff, sanitized failures. Database locks and durable intent marker protect repeat preparation; cache uniqueness alone is not relied upon. Expired API sending leases recovered in bounded batches as uncertain, never blind requeue. Free/API reminders remain prepared with delivery_blocked=true, no provider requests. W07 must implement approved API release and actual provider queue consumer; this is not API delivery. Noneligible configured candidates may be revisited on each cron; operator must remove/repair stale schedules. Production cron/worker/concurrency and recurring financial reminder policy remain pending. No public schedule editor or new table.
- Safe local example (replace IDs with authorized isolated test fixtures; do not reuse already-confirmed notice): WHATSAPP_SCHEDULER_ENABLED=true; WHATSAPP_SCHEDULES='[{"project_id":1,"notice_id":11,"actor_id":7,"timezone":"Asia/Karachi","at":"2026-12-10T10:00:00+05:00"}]'. First run whatsapp:schedule --dry-run; then explicitly run whatsapp:schedule and queue:work database --queue=whatsapp-preparation --stop-when-empty --timeout=60 only in authorized isolated local test data. Do not run generic queue:retry all or schedule:run (also executes unrelated tasks). Existing jobs/failed_jobs migrations reused. No live credentials or external sends.
- Seven focused tests added, runtime not executed in connector session. W06A implementation only; actual database queue execution and scheduler overlap acceptance pending. W06 not fully verified; W07 remains pending.

## W05B — Selected-project WhatsApp authorization alignment (historical checkpoint)

- Owner verified e2336500: 7 NoticeDispatch tests / 60 assertions, PHP/JS syntax, clean synchronized branch, both WhatsApp migrations already ran. Browser showed explicit HTTP 403 from whatsappProject; existing Notice Register permits superadmin selected-project access and AuthServiceProvider grants superadmin Gate permissions. Actual browser actor assignment/role not independently queried.
- Shared WhatsAppAccess now matches existing selected-project policy: active, nonarchived actor, same project or actual superadmin role, required Gate permissions. Locked actor recheck in transport, snapshot binding, consent, batch, manual and worker paths; controller and UI visibility use same policy. Active project and all source/outbox/customer/booking filters remain unchanged. No broad notification recipient policy change, no auto delivery or migration. Existing global Gate behavior unchanged.
- Five regression tests cover real Spatie role assignment in SQLite fixture, cross-project normal user, superadmin manual workflow, role removal, inactive actor and foreign source. PHP runtime/browser not executed in connector session. Legacy notices without captured identity still blocked, actual consent and individual PDF still required, master switch remains disabled by default. W05 acceptance pending; W06 not started.

## W05B — WhatsApp modal status failure handling (historical checkpoint)

- Owner screenshot confirms register renders after 0746801, but status AJAX fails and leaves Loading with consent form visible. Exact HTTP response is not supplied. State endpoint now gives explicit selected-project/permission denial and checks both communication tables before querying; no authorization bypass or migration. Frontend hides and guards consent until successful identity response, stops loading on failure, offers retry and shows HTTP status with sanitized server-error fallback. Cache-busted script. No layout change. Root cause of local HTTP failure remains unconfirmed; inspect actual HTTP status and local schema/log if persists. W05 acceptance pending.

## W05B — Notice Register Blade parse-error fix (browser retest pending)

- Owner reported browser ParseError `unexpected token endif` at notice-register.blade.php line 31 after d5267228, despite 105 tests / 630 assertions passing, PHP/JS checks, six registered routes and successful view:cache. Blade caching generates PHP but does not validate its grammar.
- Separated adjacent Blade control directives (notably `@endif@if`) onto distinct lines; no design, permission, route, JS, database or finance changes. Added a focused test that compiles the actual view and parses generated PHP via TOKEN_PARSE, without rendering or database access beyond the existing isolated test fixture. Local runtime/browser retest pending; W05 remains acceptance pending.

## W05B — Notice Register assisted WhatsApp integration (local acceptance pending)

- W05A owner evidence at 854d4b07: 104 tests / 603 assertions across seven focused suites, all nine PHP lints passed, clean synchronized branch. Browser regression not yet supplied.
- Owner clarified BlueMarketing global rules are AGENTS.md and existing shared directory/feedback components, not the separate BluePOS document. Existing user reference, modern directory CSS/JS, shared SweetAlert2 and validation helpers inspected and reused; no global CSS or new package.
- Register now has per-notice WhatsApp modal and bounded selection/bulk preparation, same-project authenticated state/prepare/open/private download/confirm/consent routes with dispatch/print permissions and update lead for consent. Server derives source and outbox identities, current historical customer identity, and validates explicit operator evidence attestation. No arbitrary phone/path, no public PDF, no auto send. Existing local/testing restriction retained; no production enablement. Consent evidence reference is operator-attested, not independent automated verification. Existing historical identity absence remains blocked.
- Shared confirmation/processing/outcome and validation feedback also applied to existing create PDF and dispatch status actions. No existing finance status changes. Manual link is explicitly clicked; no bulk opening. Lost-link recovery remains conservative supervisor reconciliation (no reissue/cancel transition). Browser parity, live consent evidence process, HTTP end-to-end authorization tests and lost-link recovery workflow remain acceptance gaps. Route contract test added; existing service regression covers cross-project/permissions/optout/duplicates/PDF. No runtime or browser executed here.
- W05B source implementation delivered; W05 not VERIFIED until local tests and browser acceptance. No migration, dependency or build. Keep W06 pending.

## W05A — Notice integration backend (historical checkpoint; automated verification above)

- W04 VERIFIED at 1fa72dfc: owner supplied 68 dispatcher tests / 430 assertions and 8 database tests / 29 assertions (76 / 459 combined), three PHP lints passed, local/remote synchronized and clean. No migration needed.
- W05A fixes the Issued mismatch using NoticeDispatch::STATES and captures immutable generation-time customer/booking/plot identity in existing notice_data; no retroactive guessing of historical identity. All WhatsApp intent preparation, binding, manual actions and API eligibility check the same source identity; current consent checks compare current booking owner and plot. Existing historical records/intents missing identity fail closed. No financial calculations, posting or correspondence status changes.
- Internal WhatsAppNoticeBatch prepares one or up to 150 distinct notices, enabled FREE mode, same-project dispatch/print permission, current consent, individual private snapshot integrity, sorted lock order and all-or-nothing rollback. It reuses transport and outbox, preserves schedules, does not open chats or send. No new migration/dependency.
- W05 is NOT complete: mandatory PROJECT_UI_DESIGN_SYSTEM.md is absent (404); AGENTS.md has actual directory/jQuery/SweetAlert2 rules, but the requested design-system source and browser acceptance are unavailable. No Blade/JS/routes changed, no public dispatch or consent-entry endpoints. W05B must wire authenticated individual/bulk preparation, same-operator open/download/confirmation, explicit consent evidence capture and abandoned-link recovery to the existing register with required design/feedback/browser checks. Existing notice register has toastr-first feedback and no confirmation for some actions; these must be addressed on UI integration. Live sends, QR acceptance and held financial reconciliation remain blocked. Older notices need independently verified historical identity before use; do not backfill from current owners.
- Seven W05A regression cases added; fixture uses real Generated status and explicit recipient identity. PHP lint/runtime not executed in connector session. Run dispatcher, database foundation and NoticeDispatchTest plus relevant notice variable/audience regression locally. W05 remains PARTIAL until UI and browser acceptance. No next milestone advance.

## W04 — FREE assisted WhatsApp mode (historical checkpoint; verified above)

- W03 VERIFIED at 80282434 by owner: dispatcher 59 passed / 375 assertions, database foundation 8 passed / 29 assertions (67 / 404 combined); three PHP lints passed, fast-forward synchronized and clean working tree. No migration needed.
- W04 internal WhatsAppManualDispatch opens a single server-derived wa.me link with encoded notice-specific text, returns verified individual private PDF bytes for a future authenticated download adapter, and records explicit same-operator attestation as manual_confirmed with UTC timestamp. manual_opened means link issued, not proof of opening WhatsApp. No provider sent/delivered/read timestamps or correspondence Hand/Courier changes.
- Each action checks active project and actor, dispatch plus print permission, effective enabled FREE mode, scoped outbox and notice, due schedule, canonical contact, template, live consent and immutable PDF hash. No API/queue release, external calls, public PDF URLs or client paths. The existing delivery_blocked marker stays true for automated delivery. No link issuance within an uncommitted outer transaction; exact confirmation replay preserves audit. Duplicate opening is denied conservatively; abandoned/lost-link reconciliation needs explicit later UX, not blind resend.
- Scope decision: internal service only; real notice lifecycle (existing Issued mismatch), historical recipient binding, authenticated controller/download/UI, operator instructions and real consent-entry path remain W05 integration. W04 cannot yet be exercised on actual notice pages; no production sends authorized. A link or downloaded file already disclosed cannot be revoked by the app; recheck before access/confirmation, and future UI must instruct operator to verify recipient/consent before sending. Manual attestation is not delivery evidence.
- Existing outbox helper returns the exact checksum-verified bytes; audit history includes manual_opened/manual_confirmed. No new tables, migrations, dependencies, UI or routes. Nine W04 regression cases added. PHP lint and Laravel runtime not executed in connector session; local gate: lint changed PHP files, CommunicationDispatcherTest, CommunicationDatabaseFoundationTest, git diff --check. Browser acceptance deferred to W05 when real UI is available. W04 verification pending owner output; W05 next.

## W03 — Persistent WhatsApp outbox (historical implementation checkpoint; verified above)

- W02 VERIFIED at faedbb5d by owner: CommunicationDispatcherTest 51 passed / 318 assertions; CommunicationDatabaseFoundationTest 8 passed / 29 assertions (59 / 347 combined). Targeted consent migration succeeded on confirmed previous local MySQL connection; table exists with zero records. No production changes.
- W03 reuses existing whatsapp_outbox columns/indexes and existing transport/worker rather than a second persistence flow. Internal WhatsAppOutbox::configurePrepared binds the source-owned first individual private PDF, verifies the existing PrintSnapshot checksum and private kind, stores derived path/hash, and accepts an optional timezone-aware schedule persisted in UTC. Exact replay is a no-op; snapshot replacement, combined/sample/missing/tampered PDFs, wrong project/permission and nonprepared edits are rejected. No caller-supplied path/hash, public URL, or queue release. W04/W05/W06 still own real assisted dispatch, notice lifecycle/recipient integration and scheduling execution.
- Worker claim and request boundary now require the bound PDF to match the source reference and private file checksum, in addition to existing consent/config/source checks. Existing Issued guard remains fail-closed pending W05; no live provider calls. Existing historical outbox rows without binding cannot be claimed. No changes to notice/finance status.
- Existing metadata stores a bounded last-32 server-defined transition history (prepared/configured/claim/request/retry/failure/acceptance/uncertain), UTC timestamps, attempt number, actor for preparation/configuration and allowlisted error codes; no raw provider response, token or message text in history. It is application-level bounded history, not an immutable database audit ledger. No new table, migration, dependency, UI or route.
- Eight W03 focused cases added to existing dispatcher suite; existing simulated queued fixtures bind individual private PDFs. Source reviewed; PHP runtime/lint not executed in connector session. Local gate: php artisan test --filter=CommunicationDispatcherTest; php artisan test --filter=CommunicationDatabaseFoundationTest; git diff --check. No migration or browser testing required for this backend-only batch. Real MySQL concurrency/hosting and provider checks remain later gates. W03 verified only after owner supplies output; W04 next.

## W02 — Central WhatsApp service (historical implementation checkpoint; verified above)

- Baseline W01 commit 4ebff66e. Central WhatsAppService normalizes structurally valid international numbers, 00-prefix input and unambiguous +92 local mobile numbers; other country-local formats require explicit international input. No claim of number ownership/provider reachability. Existing notice text is the only application-allowlisted template (notice_issued/en); actual Meta approval remains W07.
- Existing CRM Lead model/baseline schema has phone/mobile and project identity, but no durable consent evidence. One additive whatsapp_consent_events migration is justified instead of storing sensitive history in generic settings or overwriting outbox markers. Restrictive project/customer/recorder FKs, server UTC timestamp, latest-event index and unique scoped evidence reference; rollback refuses nonempty history. No backfill or implicit opt-in.
- Internal consent recording requires an active same-project actor with existing update lead permission and explicit evidence reference, independently verified by the trusted caller. Opt-in binds current preferred contact; opt-out applies to the project/customer even if contact changed. Evidence replay returns the original decision without regranting after withdrawal; conflicting evidence fails. No consent-entry UI/route or evidence acquisition integration yet; no real customer consent recorded.
- Existing transport now normalizes the persisted notice contact and renders only the allowlisted template; prepared intents remain delivery-blocked. Worker claim and one-use request boundary require live consent history, matching current booking/customer/phone and existing project, actor, provider configuration and outbox marker checks. No queue/provider sends, settings secrets, new dependencies or finance/UI changes.
- Integration discrepancy deliberately fail-closed: current NoticeDispatch uses Generated/Printed/Dispatched/Delivered, while the earlier transport/worker require Issued. W05 must reconcile real notice status, immutable historical recipient identity and accepted individual PDF before enabling actual notice delivery; no expansion of the old guard here. W07 must still validate provider template/language approval and actual external request boundary. MySQL concurrency, real permission integration and live provider acceptance remain F01/F02/W07/W08. No claims of production readiness.
- Verification: new service and migration PHP lint passed; 20 standalone policy smoke checks passed with configuration/event stubs (not Laravel runtime). Eleven new W02 feature cases and updated legacy worker fixtures require local execution. Apply only the targeted additive migration on the confirmed previous local MySQL database after tests; leave candidate/production and unrelated bootstrap migration untouched. No full seeding, broad migration or production deployment.
- Local gate: php artisan test --filter=CommunicationDispatcherTest; php artisan test --filter=CommunicationDatabaseFoundationTest. Confirm both PASS and review php artisan migrate:status before applying database/migrations/2026_12_09_190000_create_whatsapp_consent_events_table.php. Only mark W02 VERIFIED after owner supplies runtime/migration evidence; then W03.

## C03 evidence and resume checkpoint
- Owner supplied C02 evidence: 8 tests passed (29 assertions), both targeted migrations succeeded on the existing local MySQL database, both tables present and git diff --check clean. No new database.
- C03 adds CommunicationEvent, CommunicationDispatcher and CommunicationDispatcherTest. Initial/recurring task assignment event only; reuses existing EmployeeTaskNotification database channel, authoritative project/task/recipient checks and deterministic UUID. No existing writers changed to prevent double notifications before N08. No new tables or external sends.
- Eight focused dispatcher cases written; PHP syntax checked only. Run both communication suites locally; remaining event adapters, WhatsApp boundary/consent, source recovery, production concurrency and real RBAC integration remain pending. No claim of C03 acceptance.

## C02 evidence and resume checkpoint
- Baseline 8989e396; owner verified clean synchronized branch, existing notifications/settings/failed_jobs, missing jobs, sync queue, log broadcast, missing Pusher packages/routes, and configured recurring-task schedule. Actual scheduler execution unverified. Existing local database is owner-designated test/development data; no new persistent database requested.
- Source confirms MySQL unsigned BIGINT project/user keys, unique global settings key, and PHPUnit SQLite in-memory configuration. CRM lead phone fields exist; durable consent storage is not yet established. No consent assumption or sending permitted before W02.
- Add only jobs and whatsapp_outbox migrations, plus CommunicationDatabaseFoundationTest (eight cases). PHP syntax passed for all three source files; PHPUnit/MySQL runtime not executed. Queue driver unchanged; no jobs dispatched, no provider calls. Outbox uses project-scoped SHA256 idempotency, provider account/message pair, indexed due/retry/claim queries, restrictive parent foreign keys, attachment integrity hash and separate manual confirmation fields. Service must enforce source/project membership, paired provider identifiers, consent, normalized phones, status transitions, UTC dates, safe error text and lease recovery; schema alone does not enforce these behaviors.
- No credentials in settings, no new settings or consent tables, no UI changes. Existing pending bootstrap-admin migration is unrelated; use targeted migration paths only. Production/candidate and prior HOLD decisions remain unchanged.
- Run `php artisan test --filter=CommunicationDatabaseFoundationTest` using existing SQLite in-memory test configuration, then apply only the two named migrations on the confirmed local MySQL connection. Verify both tables and indexes, retain all existing records. Rollback down methods are for empty/unneeded new tables only; do not drop populated outbox or pending jobs. Record actual test counts and migration results before acceptance. Next C03 only after C02 validation.

| ID | Milestone | Status |
|---|---|---|
| C01 | Existing infrastructure audit | VERIFIED — owner supplied local infrastructure and migration evidence |
| C02 | Database foundation | VERIFIED — 8 tests / 29 assertions; both local MySQL migrations applied |
| C03 | Central dispatcher | VERIFIED - 15 tests / 70 assertions; C02 regression passed |
| C04 | Reliability and security | VERIFIED - infrastructure and focused tests passed |
| W01 | WhatsApp configuration | VERIFIED - configuration and focused tests passed |
| W02 | Central WhatsApp service | VERIFIED — 59 tests / 347 assertions including regression; local migration applied |
| W03 | WhatsApp outbox | VERIFIED — 67 tests / 404 assertions including regression |
| W04 | Free assisted mode | VERIFIED — 76 tests / 459 assertions including regression |
| W05 | Notice integration | CORE VERIFIED — 95 tests / 563 assertions and manual browser flow; remaining acceptance pending |
| W06 | Scheduler and queue | VERIFIED — 106 tests / 684 assertions; real database queue acceptance |
| W07 | Official Cloud API | LOCAL VERIFIED — W07B included in 127/834 W08 regression; live sandbox pending |
| W08 | Webhook and delivery tracking | VERIFIED locally — 8 tests / 67 assertions; live sandbox pending |
| W09 | WhatsApp acceptance | IN PROGRESS — combined integration tests added; runtime and live acceptance pending |
| N01 | Laravel notification core | Pending |
| N02 | Pusher private realtime | Pending |
| N03 | Navbar and floating button | Pending |
| N04 | Notification Center | Pending |
| N05 | Sound, shake, toast and mute | Pending |
| N06 | Voucher notifications | Pending |
| N07 | Attendance notifications | Pending |
| N08 | Task notifications | Pending |
| N09 | Notification acceptance | Pending |
| F01 | Combined security regression | Pending |
| F02 | Performance and concurrency | Pending |
| F03 | Hosting compatibility | Pending |
| F04 | Final owner acceptance | Pending |

## C01 — source inventory (2026-12-09)
Branch tree non-truncated; targeted files inspected:
- database/migrations/2026_11_02_000002_create_notifications_table.php: UUID char(36) PK, polymorphic recipient BIGINT, text data, read_at, timestamps, recipient index. Reuse. Consider composite unread/time index only after measurement. User model already uses Notifiable and Spatie HasRoles.
- app/Notifications/EmployeeTaskNotification.php: database-only legacy payload (task_id, project_id, title, message, type, channel, route URL). EmployeeTaskController store/update/status and readNotification plus RecurringTaskGenerator already notify; consolidate rather than duplicate. Recurrence inserts with insertOrIgnore and notifies after transaction; currently failure can lose notification. Controller excludes self, completion resolver uses hardcoded roles/update permission and adds creator; replace only after scoped tests. EmployeeTask supports staff profile and optional linked login, statuses completed/rework etc.; no distinct verified status shown. Verify permission catalog and review semantics in N08.
- DailyVoucherApprovalWorkflow::submitIfRequired inserts legacy notification directly into notifications for assigned approver; decide records domain audit events with multiple early-return branches and edit decisions. VoucherApproverAccess checks active status, project, assignment, self-approval and superadmin override; use existing record-level access rather than broadcast to every generic approver. CV has additional approve/reject gate. Map all submission and decision writers (including separate finance/legacy/mobile paths) in N06 before replacing hooks. MobileApprovalController handles PendingUpdate paths, not automatically equivalent to DailyVoucherApprovalWorkflow. Existing daily_voucher_approval_events provides durable source event identity.
- AttendanceController reads punches; mobile staffCheckIn/staffCheckOut writes and HikvisionCloudEventImporter::writeEvents uses transaction and insertOrIgnore device event evidence. Inspect SyncHikvisionAttendance and other punch writers during N07; distinguish actual live transitions from raw receipts, manual corrections and backfill. Existing route permission read attendance. OriginalAttendanceWorkflow is labour finance posting, not staff punch notification hook.
- Navbar uses latest five unread notifications, count of those five (not true total), task-only read route/form for all types; existing readNotification checks owner/project and redirects to task index. Replace centrally without losing history. Current UI is not realtime.
- config/broadcasting.php uses BROADCAST_DRIVER default null and Pusher env keys, TLS; routes/channels.php defines App.Models.User.{id} equality check, BroadcastServiceProvider exists but commented out in config/app.php. Add active/account scope checks and enable only in N02. resources/js/bootstrap.js Echo/Pusher imports commented; package.json uses Mix and lacks declared Echo/Pusher dependencies; composer.json lacks declared pusher/pusher-php-server. Actual installed/locked packages not established. No credential values inspected.
- config/queue.php defaults sync; database queue expects jobs, after_commit false. failed_jobs migration exists, no create_jobs_table migration in tree. Verify actual local schema and selected driver; never assume queue worker running. Console Kernel schedules tasks:generate-recurring every minute withoutOverlapping(5), reuse scheduler. routes/console.php only inspire.
- settings migration has unique key, text value, category enum; generic SettingController exposes/updates settings, so do not put secrets there. Non-secret namespaced config only with protected write/read path; project scope must be explicit. config/services.php has no WhatsApp provider. No WhatsApp-named app path found in targeted tree; not exhaustive content search.
- Correspondence NoticePrintBatch validates project/issued records and batch max 150. NoticeDispatch attaches PDF snapshot events and retains first individual snapshot, combined PDF identified by count. PrintSnapshot private local storage with SHA256 validation. Reuse issued individual snapshots; no public customer PDF links or bulk PDF cross-recipient leakage. Current Hand/Courier status flow separate from WhatsApp.
- Table decision: notifications existing (zero new); one proposed whatsapp_outbox application table, jobs infrastructure only if needed. Consent persistence and config scope must be verified before C02; do not force unsafe reuse. No schema or code changes in C01.
- Blockers: actual local schema/indexes, current queue/broadcast runtime, installed packages, scheduler/hosting evidence unverified. No local DB or browser access through connector. Named design-system file previously 404; inspect actual repository UI reference before UI phases. No secrets or personal records requested.

## C01 local read-only verification
Run against intended local development DB only, after pulling docs:
```powershell
php artisan tinker --execute="dump(DB::connection()->getDatabaseName()); foreach (['notifications','jobs','failed_jobs','settings','users','roles','permissions','correspondence_letters','daily_voucher_approval_events','employee_tasks','punches'] as `$t) { echo `$t.': '.(Schema::hasTable(`$t)?'YES':'NO').PHP_EOL; } dump(config('queue.default'),config('broadcasting.default'));"
php artisan schedule:list
php artisan route:list --path=broadcasting
composer show pusher/pusher-php-server
npm ls laravel-echo pusher-js --depth=0
```
Missing package/route output is diagnostic, not a reason to install yet. Do not share .env or credentials. No migration, seeding, provider send or queue start required.
Next C02 after local evidence: narrow schema/index and credential/consent storage proposal, migration and rollback tests. C01 acceptance requires recorded outputs; no claims of runtime PASS.

## Milestone evidence template
For every milestone record baseline/commit, exact files, scope, migrations/rollback, focused tests and assertions, browser/owner evidence, decisions, remaining blockers and next task. Keep README handoff synchronized.

## C03 - Implementation validation

- Central dispatcher and WhatsApp outbox boundary implemented.
- Database foundation and dispatcher focused tests passed.
- Existing notification hooks preserved.
- No new migrations or external provider sends.
- C04 reliability and security is the next milestone.

## C04 - Reliability and security

- C04 implementation and focused communication tests passed.
- Direct transport authorization and source validation hardened.
- Atomic worker claims and one-use request boundary implemented.
- Bounded pre-request retries and uncertain delivery recovery implemented.
- No new migrations, databases or dependencies.
- Provider sending remains disabled pending WhatsApp integration.
- Live MySQL concurrency and provider acceptance remain F02 and W07/W08 verification requirements.
- Next milestone: W01 WhatsApp configuration.

## Part A CLOSED - W01 WhatsApp configuration

- Part A completed at d454b592: 38 tests and 212 assertions passed.
- W01 server-side configuration implemented and focused tests passed.
- Free/API modes, global defaults and project overrides implemented.
- Master switch and explicit project API opt-in enforced.
- Credentials remain in protected server environment.
- Worker checks effective configuration and provider account binding.
- No new tables, migrations, databases or dependencies.
- Configuration readiness does not establish live provider connectivity.
- Live sending remains outside this milestone.
- Next milestone: W02 Central WhatsApp Service.
