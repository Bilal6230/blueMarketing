## App customization and mobile profile parity — 2026-12-25

- Superadmin System Settings → App Customization retains bundled launcher icon selection and adds per-slot preview/upload/reset for the app's internal PNG logo (2 MB / 2048 px), shared High/Urgent, Medium, Normal notification sounds and error sound (MP3/OGG Vorbis/Opus ≤1 MB/15 s). Dedicated role + permission and reserved keys; media content-addressed on private managed-media disk, fixed MIME/no-sniff public route only for current version. No new tables, columns, dependencies or migrations. Upload only media intended for all users. Superseded content-addressed objects may remain privately stored; only active matching files are advertised or served.
- GET `/api/v1/mobile/app-branding` retains launcher_icon and exposes only logo/sounds descriptors (same-origin URL and SHA256 version, nullable defaults). Web shared inbox and validation load/check exact same uploaded sound bytes; existing built-in sounds are fallback, browser autoplay/device mute settings apply. Existing authenticated POST devices sends optional sound_channels map with priority's current installed digest-specific channel ID; existing mobile_push_state JSON stores readiness without replaying previous alerts. FCM uses the custom channel only when a device reports matching readiness; reset, missing asset, older client and stale registration safely fall back to existing channels. Android controls permission, volume, importance and sound settings.
- Mobile self-profile matches actual web editable fields (name, gender male/female/other, phone_number, avatar, separate secure password change). Email/identity/roles/project remain read-only. Login/me/profile response exposes contact fields; older mobile requests omitting new fields retain values. Web and mobile avatar limits 5 MB, max dimensions 4096 × 4096; actual host PHP/FPM multipart limits must allow this. Existing self-only media serving, auth and password-token revocation retained.
- Isolated SQLite endpoint/behavior and fixture tests passed; PHP/JS syntax and shared media cache/fallback contract passed. Physical Android and browser audio/preview/error/permission and profile acceptance remain pending. No live deployment or server URL / Remote Config change.

## Mobile profile self-service and project supervision — 2026-12-24

- Mobile auth/login and auth/me expose `can_switch_project` and `supervision:{tasks,attendance,crm}` based on the existing web roles and grants; the seeded canonical superadmin can select any active, non-archived project. Other users remain restricted to their own active project. No cross-project aggregate on missing selection. The new `GET /api/v1/mobile/employees?project_id=...` returns only minimal active project user ID/name/linked active staff-profile ID (search/pagination), available only to authorized supervisors.
- GET tasks/list-summary-detail, attendance staff/today-history-summary, CRM lead/list-summary-detail-history and dashboard accept optional `employee_id` (ERP user ID). A supervisor defaults to the selected project's permitted overview and may filter an active employee from that project. Task manager authority follows the web EmployeeTask policy; attendance requires admin/superadmin plus read attendance, stays machine-recorded read-only and includes valid standalone staff in project overview. CRM superadmin sees selected project's leads; admin filtering intersects existing actor RecordAccess/delegation visibility. Ordinary users remain own/authorized-assignment only and cannot supply employee filters. Task timer controls and actions require the actual assigned actor, managers may only execute permitted status changes as themselves, and CRM action authorization is unchanged. Mixed-permission dashboard returns null for modules the actor cannot inspect under a selected employee; unread notifications remain actor's own project inbox.
- `POST /api/v1/mobile/profile` multipart name plus optional image (JPG/PNG/WebP, <= 2 MB, <= 4096px) validates and writes only authenticated user's existing name/avatar fields, rejects markup/control characters, and stores in the existing managed avatar directory. The response and login/me include authenticated self avatar URL with cache version; `GET /profile/avatar` reuses web MIME/path protection. No role/email/ID/project/password changes through this route. Profile image cleanup is limited to unreferenced managed files.
- `POST /api/v1/mobile/profile/password` requires matching current password, new password/confirmation (8+ characters, bcrypt byte limit), rate limits attempts separately, hashes under user-row lock, and preserves current authenticated bearer. Revokes other employee PATs (explicit mobile capability, known legacy mobile names, or push-bound legacy token), clears their push bindings, and leaves unrelated integration/generic tokens intact. Mobile and legacy mobile login credential/token creation serialize on the same lock, preventing old-password racing token creation; client must clear or refresh its biometric credential. Existing web profile and web session rules unchanged.
- No new table, migration, dependency or production mutation. Focused cloud Laravel suite: 45 tests / 629 assertions PASS, including real two-project supervision/ordinary and mixed-grant boundaries, actor-only timer, task manager status history, read-only punches, profile image/MIME/size/name tampering, password/confirmation/current-token and other-device logout, old/new login credentials, existing notification lifecycle. Browser/device acceptance pending: superadmin select different projects/users, ordinary account no selector, verify dashboard/list/filter/action and profile name/photo/password (new credentials/fingerprint). Existing Sanctum logout fixture updated to model required active status, not weaken middleware.

## Employee task live clocks and Android priority tray — 2026-12-24

- Employee Task Management list, view and Work Timer modal independently show running accumulated work duration and the reverse deadline clock. Date-only due dates remain inclusive in configured Asia/Karachi timezone; countdown is visible during the final 24 hours, reaches 00:00:00 / Overdue at next midnight, disappears for completed/cancelled/unscheduled tasks. A single browser ticker anchors to server time and monotonic elapsed time; no request per second. Existing module invalidation refreshes visible list/detail without interrupting editing, while page render/pagination keep filters and exports. Timer action authorization, backend evidence/late completion rules, single timer, idempotency and recorded seconds remain unchanged. Staff profile assignment must match the task project, like mobile.
- GET task list/detail and POST timer/PATCH status include UTC ISO `server_now` and `deadline_at`, existing `timer_started_at`, `tracked_seconds`, `elapsed_seconds`, plus `remaining_seconds` (null for final/no deadline, otherwise clamped) and `overdue`. Same snapshot across each list response; clients can progress local display without extra API calls and must resynchronize after refresh/actions.
- Optional `notification_channel_version: 2` on existing mobile device registration opts into high/medium/normal Android channels; urgent/high map to `smart_developer_erp_priority_high`, medium to `smart_developer_erp_priority_medium`, low to `smart_developer_erp_priority_normal`. Same-token upgrade preserves registered-at and deduplication watermark; legacy APKs retain generic alert channel/body. Only reauthorized inbox display title/body (plain text bounded 100/220 characters) travel on opted-in devices, with PRIVATE visibility and opaque lookup IDs plus allowlisted priority; no raw notification row or unrelated metadata. Android controls secure lock-screen visibility and channel behavior. No new table, column, migration, cron or dependency.
- Isolated actual Laravel route + Blade body and API, timer lifecycle, cross-project, sanitized tray payload and deduplication regression passed, plus Node clock contract, PHP/JS lint and Blade cache. Owner browser/device checks remain pending: verify both list and detail/timer modal clocks tick every second; start/pause/resume/stop and page refresh; final 24 hours then midnight; completed and no deadline; test second session/mobile change; new push foreground/background, actual title/body, priority and privacy, logout. No staging deployment performed.

## Super Admin Employee App Icon selection — 2026-12-24

System Settings → Employee App Icon exposes the four approved, APK-bundled launcher icon variants (default, erp_dashboard, smart_buildings, erp_network), with original artwork previews and shared confirmation/feedback. Only superadmin with update setting permission can save. A reserved global settings row employee_app_launcher_icon stores only the allowlisted ID, without project scope, new tables or schema changes. Generic settings show/update/delete cannot bypass it. GET /api/v1/mobile/app-branding is deliberately public, throttled and no-store; data contains only launcher_icon with default fallback for missing/invalid/archived rows. Native Android client selects the pre-installed launcher alias on successful sync; existing website branding, projects and other settings are untouched. Browser/device acceptance remains separate.

## Dashboard on-time task metric portability — 2026-12-24

Replaced MySQL-specific CONCAT in the employee performance metric with DATE(completed_at) <= DATE(due_date), supported by SQLite and MySQL. Completed tasks on or before the due calendar date count as on time; next-day, unscheduled and missing-completion tasks do not. Regression simulates SQLite without CONCAT and verifies cutoff, project and staff identity. No schema migration.

## Machine-only attendance and Android notification channel — 2026-12-24

Staff attendance is read-only in both mobile and browser dashboard. Legacy `POST /api/v1/mobile/attendance/staff/check-in` and `staff/check-out` reject all callers with HTTP 403 and error_key attendance_machine_only; `POST /admin/punch` rejects with HTTP 403. Existing staff today/history/summary and project/identity authorization remain unchanged; no historical records are altered. Dedicated authorized machine import and labour attendance operations remain intact.

FCM generic notification title/body use Android channel smart_developer_erp_alerts, high delivery priority, PRIORITY_HIGH for pre-channel notifications, default notification sound and stable tag sde-inbox-{notification_id}-{revision} for dedupe. Android app must create the corresponding high-importance channel and users must grant OS notifications permission; OS sound/DND settings still govern sound. No migration or new tables.

## Smart Developer ERP branding and mobile CRM list scopes — 2026-12-24

Central product identity is `Smart Developer ERP`. Login, standard layout, footer, file-manager pages, stock product tooltip, and mobile push title use that name. Existing global app_name/app_short_name setting rows that exactly match obsolete generic product labels (ERP, ERP System, Waqas ERP, Laravel) are renamed by data-only migration `2026_12_24_140000_update_legacy_erp_display_names`; custom names, archived rows, logos, project/company identity, database schema and environment routing/cache/session identifiers remain untouched. New installation defaults use the new product name. Existing config cache must be cleared/rebuilt after deployment.

Mobile CRM list `GET /api/v1/mobile/crm/leads` accepts optional `follow_up_scope=due_today|overdue`, intersected with existing search, status, dates and authorization filters before pagination. Both scopes require active leads with open follow-up status; due_today is the current PKT calendar date (including earlier today), overdue is a non-null timestamp strictly earlier than now. They intentionally overlap for earlier-today leads, matching the existing mobile CRM summary counts. List/detail include canonical follow_status and follow_status_label, computed follow_up_status and the actual nullable crm_priority code. No additional table or schema change. Browser/device acceptance and live push configuration remain pending.

## Employee App API integration — 2026-12-24

Backend first, active branch `upgrade/laravel-framework`. Existing project, identity, CRM, employee task, attendance and notification services are the sources of truth. No new tables; migration `2026_12_24_130000_add_mobile_push_registration_to_access_tokens` adds three nullable columns and one unique token-hash index to existing `personal_access_tokens`. Existing business data and finance untouched. New app login tokens have `mobile:employee`; legacy wildcard app tokens remain accepted, explicit CRM integration tokens and inactive users are denied.

API root: `/api/v1/mobile`, Authorization Bearer Sanctum, Accept application/json. Send selected `project_id` on scoped requests; ordinary employees only have their active project. Responses use status/message/data/meta (Pusher channel auth returns provider's top-level auth). Do not expose arbitrary employee or recipient IDs for self attendance, tasks, or private notification mutations.

- Tasks: GET tasks, tasks/summary, tasks/{id}; PATCH tasks/{id}/status (status, completion_note, proof, delay_reason); POST tasks/{id}/timer (action=start/pause/stop/manual, stable UUID request_key, minutes/note for manual). Assigned employee (including linked staff profile) only; no new mobile task writer. Web and mobile call the same locked TaskEnforcement transitions, status/proof/delay rules, timer and notification handlers. List paginates/filter status/priority/search/dates; detail includes permitted actions, timer, history and actor names. Manager-only transitions retain existing permissions on own assignments.
- Attendance: existing GET attendance/staff/today, history, staff/summary (date_from/date_to). Exact current project and authenticated identity; read existing linked staff-profile/device punches only. Legacy mobile POST staff/check-in and staff/check-out now return HTTP 403 attendance_machine_only; browser POST /admin/punch likewise returns HTTP 403. Both are machine-only read surfaces; can_check_in/out are always false. Existing authorized machine import remains the attendance writer. Do not fabricate absence totals without schedule rules.
- Leads: existing GET crm/catalog, summary, leads, leads/{id}, history; POST leads, follow-up, activities, pipeline transitions/decisions, assign/share/access requests; PUT leads/{id}. Recheck selected project and actor/record permissions, use canonical structured activity, prevent past mobile follow-up, refresh web private module channel after committed action. Mobile dashboard counts the same own/authorized task/CRM records, attendance and unread inbox (not project-wide leads for ordinary users).
- Notifications: GET notifications, notifications/{uuid}, notifications/unread-count, notifications/realtime; PATCH notifications/{uuid}/read with read=true/false; POST notifications/read-all and notifications/channel-auth (socket_id, channel_name); same authoritative web NotificationInbox, source access rechecked, including revoked assignments. Link target is only an app navigation hint: always fetch target under current session. Pusher private channel event inbox.changed plus module.changed, with polling fallback; read state synchronized both directions. App business actions trigger existing web notifications, not an unrestricted notify-user endpoint.
- Android push: POST devices {token,platform:android}; DELETE devices/current; binding encrypted on current access token, unique hash moves installation between sessions, logout/revoke clears or disables binding. Existing inbox.changed notification writers schedule after commit, not read-state changes. FCM job rechecks active account, unexpired token and source authorization; sends generic title/body plus notification ID, project ID, revision, never lead names/task content; cursor suppresses repeated delivery, OS/network can still retry so app refetches inbox and deduplicates. No new FCM dependency on Laravel. Provider disabled by default; set MOBILE_PUSH_ENABLED=true and MOBILE_PUSH_SERVICE_ACCOUNT_FILE to an absolute service-account JSON path outside public_html (restricted filesystem permissions), use Firebase HTTP v1-enabled project and actual queue worker. Never commit service-account credentials. Validate actual Android foreground/background/closed-app delivery, token rotation, logout, account switching, permissions and failure recovery separately; provider calls in tests are mocked, no live message sent.

Cloud verification: isolated SQLite HTTP lifecycle (real web assignment -> mobile inbox, employee status -> manager inbox, timer idempotency, attendance identity, CRM follow-up/activity/access, inactive/integration denial, encrypted token lifecycle and fake FCM dispatch); targeted related regressions. Actual Hostinger/MySQL migration, queue/provider configuration, Flutter SDK/native Android build and device tests pending; no deployment performed by agent. Local command: `php artisan test --filter="MobileEmployeeWorkflowTest|MobileAuthenticationTest|NotificationInboxTest|CrmTaskEnforcementTest|EmployeeTaskStaffAssigneeContractTest|ActivityAuditAuthenticatedApiTest|DashboardPendingEmployeeTasksTest|CrmOverdueFollowUpNotificationsTest"`.

## Project 2 client browser QA — 2026-12-24
Reviewed 10-page client report (21 numbered bugs); integrated fixes in upgrade/laravel-framework. See existing [QA tracker](staging-qa-2026-12-21/DEVELOPMENT_TRACKER.md) for bug-by-bug implementation and scope. Current-owner transfer recovery and Notices, residential/commercial mapping, initial dealer agreement, labour/project membership, project serials, exact PPR/ECP picker, charge types, dashboard/tasks, validation and UI fixes. New transfer settlement supports pending refund/direct credit/mixed with affidavit, immutable source receipts and EC transfer policy; credit is not new cash collection. Owner confirmed no prior Project 2 pull or migrations, requested no new tables. Superseded six-table proposal before installation: four additive column-only migrations (2026-12-24), document numbering reuses ledger_voucher_counters, membership and transfer evidence live in existing tables; existing IDs and balances retained. Configure Commercial Property Sales mapping and explicitly assign workers/types where historic evidence is absent. Historical commercial misclassification/old EC balances are not silently rewritten. Combined no-new-table targeted 336 tests / 3,269 assertions passed, plus 20 focused tests / 134 assertions after hiding metadata. Exact before/after table inventory unchanged in disposable migration test; Blade/JS/PHP checks passed; MySQL migrations and browser acceptance pending. New setup wizard and chart restructuring separately tracked suggestions. No live deployment from cloud.

### Consolidated staging bug work — 2026-12-22 (cloud verification, not staging deployment)
Reviewed the original 20-page staging report, cash/bank reporting addendum, nine-page Developer Note, and the owner's explicit voice clarification paraphrase: physical naming must be credit/debit, while actual postings follow account nature. No staging DB or user records were imported or modified. Do not repeat previously verified PPR online/cheque save/print, booking input retention or Employee Task Management browser checks unless a shared change requires regression.

- SB-P02-M01/M02, SB-P04-M01/M03: canonical native vs typed posting projection, active dropdown and party ledger balances, exact Cash/Bank Book opening/running/closing balances, counterpart grouping and drill-down, actual cheque/online management counts, cash/bank overdraft checks (creation/approval and bank withdrawal edits), dashboard permission guard. Cloud automated verification; browser and MySQL acceptance pending. Physical schema rename not complete.
- SB-P05-M01: Stock rupee inputs converted to minor units once, exact project supplier mapping (no Labour fallback), stock and bill posting, shared preview numbering and dashboard value. Dedicated verified cases Rs 140,000 purchase, Rs 42,000 issue, Rs 28,000 bill and Rs 126,000 dashboard value. 48 focused tests / 114 assertions passed in isolated checkout; verify application screens locally.
- SB-P01-M02/M04, SB-P01-M03, SB-P06-M05/M06, SB-P04-M05: CRM review manager authorization, project-scoped superadmin activity and delegation, normalized full-name comparison, optional office address, completed follow-up activity counts, finance/approval/dasticash permission boundaries. SB-P03-M06: post-dated cheque guards under lock; SB-P05-M02: Labour Site validation and project mapping. Re-run integrated focused QA suite with configured APP_KEY: 17 tests / 87 assertions PASS. Historical staging labour 500 cause not independently reproduced. No browser sign-off.
- ACC schema conversion: exact typed ledger storage adapter and typed JV/CV/SV/BD/BW/PPR/REV, source FK parity/retirement, reversal and dealer ledger boundaries updated. `php artisan finance:direction-preflight --json` reports remaining mixed legacy source references and readiness; staged rename now refuses unsafe activation. Typed focused tests 170 / 954 assertions passed before integration. Still direct legacy SQL/field references in application, tests and tooling; **do not activate staged physical rename or claim ACC-M01 complete**. Despite the user's legacy label mapping, typed legacy mirrors use debit-first storage and native CCR/CDR/BOR/BOP/EC use credit-first; simple search/replace corrupts actual balances. Old disposable staging entries do not need correction; production historical conversion needs separate reviewed release plan.
- Remaining scope: complete physical database/source conversion safely, remaining voucher and report/API/print naming and source-family checks; file transfer and resale workflow browser/functional acceptance, outstanding funding/approval lifecycle edge cases, pending report occurrences and broad regression. Full finance suite cannot be called green: stale baseline source-contract errors and default PHP memory exhaustion on broad run, targeted isolated suites are separately verified. No staging deployment. Local owner should pull, run focused commands, read-only posting audit and direction preflight; do not run staged rename yet.

### ACC follow-up — active balances and overdraw protection (2026-12-22)
Account dropdowns (initial and AJAX) now use one exact project/date/active ledger balance, include canonical total debit/credit and Dr/Cr display, and avoid counting inactive vouchers or linked typed mirrors twice. Party Ledger detail and its printed output use canonical postings with decimal precision and opening/running balance. Cash withdrawal and BOP creation/approval, plus bank withdrawal creation, approval posting and manual edits, check available posted funds under the project lock, preserving idempotent replay. Added isolated regression covering opening/closing, deactivated and future rows, insufficient funds and exact-balance retry. Focused combined suite 93 tests / 1,415 assertions PASS; Blade cache and lint PASS. Full finance suite had existing source-contract failures and exhausted PHP default memory; not a full acceptance result. No migration activation, live deployment or historical data rewrite. Continue remaining independently tracked defects and coordinated schema conversion.
## ACC — canonical reporting, standard voucher integration and funding books (2026-12-22)

Owner verified 3ae72afa: 45 tests / 1,114 assertions and read-only integrity audit clear across 3 local projects. Cloud checkout of upgrade/laravel-framework used PHP 8.4 and locked Composer dependencies, isolated in-memory SQLite. This batch routes native standard and balanced bank voucher amount generation through the shared direction contract (preserving documented dealer exception). A shared legacy ledger projection distinguishes native credit-first CCR/CDR/BOR/BOP/EC and exact source-owned standard CR/DR/CP pairs from debit-first typed mirrors, using exact legacy ledger FK precedence and source-linked dealer exceptions. Cash balances/overdraft validation, dashboard, unified ledger, fallback account summaries and trial balance consume canonical debit/credit. Cash Book and new Bank Book use one shared project/permission-scoped report with funding account/date filtering, exact opening/running/closing balances, counterpart accounts grouped by exact typed batch or source/document FK, shared export/print columns, voucher allocation modal and original source links where identity is supported. Bank Book uses the existing party report permission (no grant changes). No live/staging database changes or deploy.

Cloud verification: focused 72 tests / 1,269 assertions PASS; Blade cache, PHP lint and JS syntax PASS. User browser acceptance, MySQL-specific validation, full production audit, actual migration and remaining accounting milestone work are NOT complete. The physical amount_in/amount_out rename remains intentionally staged; do not activate it while remaining callers and audit triggers rely on old columns. No blanket historical data rewrite. Pending: complete physical schema/callers and remove compatibility aliases, exact remaining writer/reader direction checks (booking/stock/reversal/other legacy reports), stock 1/100 issue, remaining report/API/print terminology, full regression and browser acceptance of funding books and vouchers. Existing source identities are not guessed where no FK is available; approval status for historical postings is not inferred. Further source conversion is required rather than treating this as full ACC-M01–M12 completion.
## CRM-033 — directory compliance and live synchronization (2026-12-16)
Owner terminal evidence at fe5947ea: 28 tests / 189 assertions PASS; PHP lint, JS syntax and Blade cache PASS; clean synchronized branch. This validates previous batch only. Owner screenshots show two sessions with differing ticket lists; requested shared directory parity and automatic assignment/status refresh. Through 979a4020: shared export/visibility toolbar, server-scoped text heading filters/sort across entire authorized result before pagination, initial cell skeleton, modal CSS, silent AJAX refresh with page/filter/scroll retention, existing blueModuleSync registration, private post-commit module invalidation for creator/current and former assignee/actor/eligible supervisors. Existing inbox retained. No schema change. Root PROJECT_UI_DESIGN_SYSTEM.md unavailable (404); AGENTS.md and /admin/user reference used. Pending client checks: all export formats and filtered full-result export; visibility; heading filter/sort/clear; modal geometry and validation sound/shake; two sessions assignment/status/note/reassignment and open detail refresh; old assignee revocation; no reload; edit deferral; reconnect/fallback; rollback/no duplicate signals. New changes not runtime tested. Text heading filters are not full semantic multiselect/date parity. Attachments, general edit, dedicated monitoring permission and ticket-specific integration/concurrency tests remain pending.

## Financial mapping — mobile stock and booking amendment (2026-12-16)
Mobile stock inventory posting now uses the same project `stock.inventory` mapping as web stock. Booking amendment broker validation uses the existing `booking.broker` head mapping only when selecting a changed non-null broker; unchanged historical brokers and explicit removal retain existing behavior. No new roles or schema; dynamic party accounts unchanged. Runtime verification pending.

## Dealer mapping regression fixture correction (2026-12-16)
Updated isolated dealer test schema and fixtures to explicitly configure the group anchor, preserve account-count assertions and verify unconfigured creation fails without writes. No production fallback or permission bypass. Stock schema and UI contract failures remain separate; runtime rerun pending.

## Financial mapping — labour, stock and dealer group (2026-12-16)
Replaced direct labour account name lookup at all three controller call sites, both Stock Khata system calls, and dealer auto-created parent head name lookup with explicit project financial roles. Existing contractor, stock party and manually selected dealer accounts remain dynamic; dealer liability category checks retained. No database schema change. Runtime regression and wider workflow audit pending.

## Financial mapping integration fixture correction (2026-12-16)
Owner reported six BookingFinancialLifecycleIntegrationTest failures due to unmapped accounts in isolated SQLite fixtures. Added the existing project JSON column to test schema and explicit fixture mapping IDs, plus missing-mapping rollback and renamed/cross-project mapping checks. No production fallback, schema or business logic changes. Runtime rerun pending.

## Financial mapping — legacy booking and extra charges (2026-12-16)
Added broker and previous buyer head anchors and four extra charge roles; legacy cash receipt validation uses configured project cash profiles. No new schema. Broker dropdown remains empty for new selections until mapped; existing selected broker retained. Remaining project-wide finance dependency audit and runtime acceptance pending.

## Financial mapping — booking sales and adjustments (2026-12-16)
Added explicit booking sales, receivable head anchor, deduction, resale/party profit and transfer fee roles. Original sale reconciliation uses original voucher account IDs rather than current settings; draft settlement uses the original customer mapping. Legacy receipt, broker and old-sale head paths and other modules still require audit/integration. No schema change. Runtime acceptance pending.

## Financial mapping UI correction (2026-12-16)
Opted out of generic Settings form wrapper; explicit mapping directory and modal, separate bidirectional searchable Head/Sub Head pickers using existing Tom Select and feedback conventions. Final booking cash receipt/refund now use the same mapped cash role. No schema change. Other hardcoded roles and runtime/browser verification still pending.

## Owner correction — financial mapping storage (2026-12-16)
No new table authorized. Store explicit financial role mappings in existing projects.financial_account_mappings JSON column. Supersede initial table migration before use; installations that already ran it must run the follow-up migration, which copies mappings and removes the obsolete table after conflict checks. No production migration run by agent. Sales and other roles, audit history, category checks and runtime acceptance remain pending.

## Financial account mapping — initial batch (2026-12-16)
Explicit project mapping for draft advance liability and cash, Settings tab and missing configuration errors. No legacy fallback. Remaining: sales and other financial roles, category validation, audit history and runtime/browser verification. Not a complete finance fix.

## Owner correction — test data is disposable development evidence (2026-12-13)
Owner confirmed current local data is test data, not real customer data. Do not spend further development turns investigating, cleaning, matching or reviewing individual legacy test records, or requiring backup confirmation before ordinary development. No repeated aggregate preview commands unless needed to diagnose a concrete failure. Keep production migration safeguards, non-destructive commands and isolated automated test rules. Production backup/restore, real-data reconciliation, historical assignment reset and default-project mapping belong to CRM-041/042 release gates, not ordinary local feature acceptance.
CRM-002 accepted for technical schema contract: local preflight passed at 6d784652, ten checked references zero orphans. CRM-003 foundation accepted at 535423a5: 7 tests/22 assertions, lint PASS, 94 groups/187 candidate test records, zero links changed. Do not treat test-data duplicates as production facts. Keep leads.id as identity anchor, no separate customer table. Persistent explicit identity linking/review decisions and repeat inquiry intake are carried forward into CRM-005 as functional requirements, not dropped or claimed implemented. Next CRM-004 actual business/source/customer functionality; implement without a further database audit. Initial production profile remains one default project, two users and one superadmin, unassigned pool; no hard-coded IDs.

## CRM-003 — duplicate review foundation, second batch
Owner verified 77984c71: lint PASS, 3 tests/15 assertions PASS, identity-preview PASS; 13400 active anchors, 10986 without active same-project assignment, 8 active projects, 15 active users, 625 unsupported nonempty mobile field values, 85 normalized mobile groups (18 cross/missing-project groups), 9 formatted CNIC groups (2 cross/missing-project groups), 187 distinct candidates, zero merged. Counts are not verified unique customers. Backup/restore confirmation still outstanding.
Implemented IdentityReview deterministic candidate service, local-only crm:identity-review command and focused unit tests. Candidate groups retain original lead IDs, do not expose contact values, do not infer transitive merges; missing project requires review even if all members lack project. Default output aggregate group sizes; optional --show-ids only for authorized local maintenance, not to be pasted into chat. No DB writes, no new table/column, no financial or UI changes. Source scope must be authorized before any future web use; CLI is not an employee access policy.
Decision: retain each legacy lead ID as separate identity anchor for now, no persistent canonical links until authorized match review and recoverable backup. Candidate review is implemented but canonical linking and durable review decisions remain pending; CRM-003 not fully accepted. CRM-002 backup gate remains open; no persistent changes permitted. Next acceptance: lint, CrmLegacyIdentityTest|CrmIdentityReviewTest, crm:identity-review; expected 94 groups and 187 distinct candidates if data unchanged. Review locally; do not automatically merge. Single-project launch remains configured, not hard-coded, and no historical assignment reset yet.

## CRM-003 — identity preview and launch profile

## CRM-003 — identity foundation and launch profile (2026-12-13)
CRM-002 local preflight and lint PASS at 6d784652dab1d9417988bf03f8858ca6ef4d1d73. Owner output: leads 13400; users 55; projects 8; lead_user 13385; works 53417; bookings 206; booking_details 4054; booking_vouchers 85; customer_ledger 5770; pending_updates 160. All ten checked references zero orphans, no missing FK report. Exact duplicate groups phone 2, mobile 5, CNIC 27; primary-secondary overlap 73 lead rows; five leads missing project; zero active leads in inactive/archived projects, duplicated active assignment pairs or booking/lead project mismatch. Backup/restore confirmation still pending, blocks any persistent data migration. CRM-002 read-only technical verification passed; backup gate remains open, not counted fully accepted.

Owner launch requirement: one active/default project, two ordinary users and one superadmin; remaining lead assignments to be cleared at deployment. Do not hard-code IDs or relax multi-project authorization. Unassigned is a valid CRM state, visible to authorized superadmin; employees receive assigned leads only (restricted same-project search and access requests retain policy). Distribution should use configured eligible employees, not historical counts. No automatic assigning all leads to superadmin. Historical users/projects must be retained for FK, actor, booking and financial history; deactivate/archive access rather than delete. One default operating project does not authorize moving historical bookings/ledgers or foreign-project leads. Before launch, explicit dry-run scope and owner-approved mapping of five missing-project leads, other projects, historical data and which assignments to archive; reconcile counts and verify backup. No production reset or data change in this batch.

CRM-003 first implementation: existing leads.id remains stable canonical identity anchor, no new tables/columns. Added pure conservative Pakistan mobile and CNIC comparison helpers, aggregate-only dry-run command and unit tests. Same-record primary/secondary values deduplicated, duplicate groups across projects counted without exposing identifiers. No auto-merge, link or rewrite; ambiguous records remain independent pending authorized review. Unsupported mobile formats are not treated as a match; other phone/email matching belongs to later intake work. Preview unassigned count specifically measures active same-project employees (not universal superadmin access); no employee permissions changed. This is a dry-run foundation, not completed persistent canonical mapping or review UI. Next review actual output and decide whether a nullable canonical link is necessary; backup required before persistent writes. CRM-004 not yet started.

## CRM-002 — schema/migration contract (2026-12-13)

CRM-001 ACCEPTED at f7b2355d1267a5fde37304a97afcd17950ea60ee: owner terminal 54 passed / 248 assertions, PHP lint and Blade cache PASS, clean Git; all 11 combined browser checks passed including final assigned employee Add Call Log and AJAX timeline refresh. Create Calllog exists in separate Call Logs role category (search calllog); no automatic grants. MySQL concurrency remains release verification, not claimed tested.

Implemented read-only `crm:schema-preflight`; source migration mapping in CRM roadmap. Local preflight counts and backup confirmation pending. No migration/new table. Next CRM-003 after acceptance.

## CRM-001 — lead access hardening (2026-12-13)

Owner verified clean synchronized 53cc7424 and three documentation files (22264, 2975, 3210 bytes). New permanent rule: provide all terminal commands in one copyable PowerShell block, with fail-fast guards; browser steps separately.

CRM-001 source changes prepared: web lead read/write/assignment/search scoped to authorized active project and existing assignment policy; same-project restricted search retains request ID but hides identity and assignment metadata; ordinary edit preserves joint assignments; legacy form-token API binds verified actor; mobile write rechecks scope under lock and denies inactive actors. No migration/new table/UI changes. Existing admin/mobile role distinction retained; CRM-015 mandatory discontinue approval still pending (legacy delete permission remains). Runtime, MySQL concurrency and browser acceptance pending. Focused command: php artisan test --filter='LeadTest|CrmLeadHistoryAccessTest|CrmLeadDirectoryPaginationTest|LeadPendingApprovalTest'.

Next: owner acceptance of CRM-001, then CRM-002.

## Point 06 CRM active workstream — owner instruction (2026-12-13)

Read [CRM roadmap](CRM_DEVELOPMENT_ROADMAP.md), [CRM tracker](CRM_DEVELOPMENT_TRACKER.md), and [CRM chat session](CRM_CHAT_SESSION.md) for this authorized workstream. Next CRM-001. Documentation initialization only. Update all three and this README per implementation batch; after owner PASS immediately implement next task. Minimum-table rule: new table only as last resort with documented necessity and explicit owner approval. Existing notification regression deferral and WhatsApp/Correspondence HOLD remain unchanged. This does not close earlier workstreams.

## Notification acceptance deferred — owner decision (2026-12-12)

- N11B owner terminal/browser PASS at e1b7d53b: 23 tests / 143 assertions; PHP syntax, Blade cache, clean synchronized Git.
- N09 recovery and combined regressions committed at cb209a45; focused 25-test result unconfirmed. Full ERP suite reported 1899 passed, 415 failed, 1 warning, 1 skipped, 15742 assertions. Final acceptance/testing deferred by owner, not waived.
- Complete delivered scope and repeatable browser checklist: [Notification acceptance handoff](NOTIFICATION_ACCEPTANCE_HANDOFF.md). Resume remaining regression and release gates later. WhatsApp and Correspondence/Notice/Letterhead remain HOLD. No new business module authorized by this record.

## N11B — Remaining ERP integrations (2026-12-12)

- Owner confirms N11A terminal/browser PASS at a086d59d: 22 tests / 132 assertions, PHP/JS syntax, Blade cache, clean synchronized Git.
- Legacy finance source ownership resolved from persisted customer/draft ledger project or ledger account mapping and linked customer ledger, with conflicting/missing ownership denied. Queue and both decision paths check selected active project and current finance action permissions. Existing financial pending-change guard and posting logic retained.
- Eloquent pending finance creation hooks, explicit committed decisions, deterministic event-specific UUIDs, source-authorized history and shared private module refresh. Requests go to eligible queue reviewers; decisions to original requester with current voucher view access. Raw SQL pending writers are not covered by the model hook. Result navigation uses Notification Center, not an unauthorized approval page.
- Proposal creation/edit send silent module invalidation, conversion uses persisted event ID and existing draft reserve sync. Payroll detail status/slips refresh on approval and payment linkage, deferring open modal and edited inputs. Legacy finance queue refresh preserves DataTables state.
- Focused source ownership test added (including conflicting account/source ownership and spoofed pending payload). Local syntax, isolated test suite, legacy finance workflow regression, browser and production-scale verification pending. No migrations or dependencies. Root UI design file absent; existing layout retained. Durable delivery recovery and broad legacy write-path inventory remain final acceptance risks. WhatsApp/Correspondence HOLD.

## N11 — ERP approval notifications and live synchronization (2026-12-12)

- Owner confirms N10 terminal/browser PASS at 5d2acac1: 21 tests / 125 assertions, PHP/JS syntax, Blade cache and clean synchronized Git.
- Source-backed notification hooks for booking draft submission/decision, proposal lifecycle, dealer agreement revision request/decision and payroll snapshot creation/approval. Reuse immutable audit IDs for deterministic event-recipient UUIDs, current project/read/review permissions, after-commit transport and source rechecks at inbox read time. Booking and payroll module filters added. Existing financial posting and review rules unchanged.
- Silent shared directory adapters for booking drafts/proposals/dealer revisions and scoped payroll history refresh; open modal protection and existing fallback. ERP request/positive/negative melodies and existing event colors reused.
- Focused payroll inbox rollback, dedupe, isolation and revocation regression added. Local runtime, domain regression and browser acceptance pending. Legacy finance pending changes lack verified project ownership resolution across all source types; intentionally not wired in this batch rather than exposing cross-project records. Proposal creation/edit/conversion and other non-transition writes, payroll slip detail refresh and durable delivery retry remain outside this batch. N11 therefore partial until remaining legacy paths are resolved. No migration/dependency changes. WhatsApp/Correspondence HOLD.

## N10 — CRM lead approval notifications and live synchronization (2026-12-12)

- Owner confirms N08 terminal/browser PASS at 6ed0f4a9: 20 tests / 119 assertions, PHP/JS syntax, Blade cache and clean synchronized Git.
- CRM approval request creation, queue, approve and reject now use selected active project and existing approval permissions. Request creation serializes on the lead row to avoid duplicate pending requests. Approval verifies requester active project access. Existing lead assignment remains additive, not ownership replacement.
- N10 sends after-commit deterministic request notifications to authorized approvers and decision notifications to the original requester with current lead-search access. Source/project and permissions rechecked in inbox; existing lead event colors/melodies reused. Independent private module invalidation targets authorized approvers, assigned readers and requester; shared CRM lead directory and approval queue adapters silently refresh current filters/page/scroll, defer active modal and decision operations, and use existing fallback reconciliation.
- Focused inbox regression added for cross-project and wrong-recipient decision history, status and revoked permission. Local syntax, existing CRM workflow regression, concurrent request and browser acceptance pending. Other CRM pages (search result and work detail) are not wired for live refresh; approval queue and lead directory are the N10 live targets. No schema/dependencies changed. Root UI design file absent; existing components preserved. WhatsApp/Correspondence HOLD.

## N08 — Task lifecycle, recurring assignments and live synchronization (2026-12-12)

- Owner confirms N07 browser and terminal PASS at 57cf52fe: 19 tests / 111 assertions, six PHP lints, JS syntax, Blade compilation and clean synchronized Git.
- N08 reuses private Pusher module.changed and shared $.blueModuleSync for task creation, changed edits, reassignment (including former owners), status transitions, completion, rework, archive and generated recurring occurrences. Existing task permissions, recurrence schedule and dedupe unchanged. Completion recipients include active global Super Admins and same-project update-authorized users, subject to existing read/source checks and self-notification suppression. No invented verified status. Standalone staff trigger manager synchronization but cannot receive login notifications.
- Existing task/repeat directory adapter uses silent authorized HTML AJAX refresh, current URL, shared directory row replacement retaining filters/sort/page where valid, scroll restoration and deferral for modals, filters and busy saves. Recurring generation triggers module sync independently of notification availability. Direct repeat schedule management changes reconcile via the existing 30-second fallback; immediate independent signals for schedule edits are not certified.
- Added transport regression for recipient scope, inactive/revoked users, rollback and opaque payload. Local tests, recurring runtime and browser acceptance pending. Existing post-commit delivery failure gap and concurrent status-write behavior remain; no schema or dependency changes. Root UI design file absent; existing page layout preserved. WhatsApp/Correspondence HOLD. N10 next after N08 acceptance.

## N07 — Attendance notifications and live synchronization (2026-12-12)

- Owner confirms N06A/N06B browser acceptance and terminal PASS at dbbe0512: 18 tests / 103 assertions, JS syntax, three PHP lints, Blade cache and clean synchronized Git.
- Permanent notification rollout flow: accepted business transition -> after-commit scoped notification plus independent opaque module invalidation -> existing private Pusher channel -> shared $.blueModuleSync registered page adapter -> authorized silent AJAX refresh preserving filters, pagination, scroll and open forms; reconnect/focus/online and 30-second visible fallback. Reuse for N08 tasks, CRM and other ERP modules; no parallel realtime stack.
- N07 adds mobile check-in/out and opted-in live Hikvision cloud punch transitions, source-scoped inbox visibility matching AttendanceController (read attendance plus admin/superadmin or own record; cross-project only existing superadmin role). Deterministic UUID per punch/direction/recipient; existing sounds and event colors; live attendance records page registered with shared sync. Historical explicit imports do not alert. Existing device first/last daily aggregation means first recorded out alerts once; later last-time changes synchronize without further sound. No final departure inferred. No finance, payroll snapshot, schema or dependency changes.
- Added isolated inbox regression for rollback, dedupe and read permission revocation; local PHP/Blade/runtime, actual device and browser tests pending. Existing mobile check-in race and historical device reconciliation are unchanged; live duplicate receipts do not create notifications. Other attendance write paths and payroll snapshot refresh not certified. After-commit delivery remains best effort without durable replay. Root UI design file absent; existing page patterns preserved. WhatsApp/Correspondence HOLD. N08 next after acceptance.

## N06A / N06B — Voucher live module synchronization (2026-12-12)

- Owner confirms N06 terminal/browser acceptance after global Super Admin recipient correction at 0230a1e1 (exact test counts not supplied).
- Shared jQuery module refresh registry debounces opaque private Pusher invalidations, reconciles on reconnect/focus/online and every 30 seconds while visible. Independent module.changed event delivered after commit to active authorized voucher viewers and global Super Admins, using existing private user channels, bounded batches of 100, no record data in payload. Existing inbox and notification sounds unchanged. No new subscription or dependency.
- Approval dashboard uses existing authorized HTML AJAX fragment refresh for counters, pending queues and history; directory uses existing authorized JSON query with current filters, sort and pagination. Silent updates preserve scroll where possible, defer while modals/confirmation are open or a request is active. No financial rules, database schema or layout changes. Root PROJECT_UI_DESIGN_SYSTEM.md absent; existing AGENTS and existing page components used.
- N06A transport regression added for rollback, project isolation and opaque payload without inbox rows. Local PHP/Blade/JS validation, actual provider and two-session browser acceptance pending. Other voucher writers outside approval workflow rely on visible-page reconciliation; global sync does not yet cover task/attendance/CRM. Broad opaque signals may refresh a registered voucher view even if its records are unaffected; production load and revocation behavior need review. WhatsApp/Correspondence HOLD. N07 next after acceptance.

## N06 — Voucher notification integration and N04 footer spacing (2026-12-12)

- Owner confirms N04 internal scrolling fixed; expand scoped center viewport height to reduce excessive lower gap, no global footer change. Visual recheck pending.
- N06 hooks existing DailyVoucherApprovalWorkflow submission and both decision branches, including same-source edit resubmission. After-commit database notification insert with deterministic UUID per approval event/recipient, active same-project assigned approver and eligible Super Admin request recipients, active submitter decision recipient; existing Pusher opaque invalidation and event melodies/colors reused. Decision history verifies original submitter and project, does not require approver permission; authorized finance directory link or notification center fallback. No financial posting/approval rules, schema or dependencies changed. Failure is logged generically, no rollback of committed financial transaction; no durable retry/outbox for failed post-commit delivery. Legacy approval paths outside inspected workflow not certified. Focused inbox test added; actual workflow, rollback, finance regression, provider and browser tests pending. WhatsApp HOLD. N07 next after N06 acceptance.

## N04 — Notification Center scroll correction (2026-12-12)

- Owner confirms remaining N04 browser tests passed, except screenshot shows clipped table and missing pagination footer. Scope flex shrink/height constraints to Notification Center ancestors, card and scroll wrapper; keep sticky headings and nonshrinking pagination footer. No notification behavior, shared CSS, database or permissions changes. Visual scroll/footer recheck pending. Next N06 voucher approval notifications; WhatsApp remains HOLD.

## N04 — Notification Center (2026-12-12)

- Owner confirms nine browser checks for task revision, sound and highlighting passed; remove Test Sound button only, retain mute and audio recovery. N04 adds authenticated complete history page linked from both bells, server-side pagination and heading filters (activity date UTC, message search, module, priority, status), newest activity first, read/unread/open and mark-all using existing scoped endpoints. Shared heading filter, pagination, action menu and directory CSS reused. No new export feature introduced on this new private inbox. No new tables, dependencies or business hooks. N04 automated filter regression added; runtime/visual acceptance pending; production scan performance and max page 1000 remain existing limits. N06 voucher hooks next; N07 attendance, N08 recurring tasks and CRM remain pending. Root design file absent, AGENTS reference used. WhatsApp HOLD.

## Notification fixes — sound and task revisions (2026-12-12)

- Owner reports audio silent after melody update. Added explicit Test sound, gesture recovery, pending sound and higher bounded gain; browser runtime cause not independently confirmed. Task controller updates newest existing matching owner/project/task notification, resets unread, records revision and activity timestamp, emits opaque refresh; unchanged saves suppressed, active read-authorized recipient/source checked. Old duplicates retained for history; recurring dispatcher not modified. Revision-aware browser dedupe and latest activity sort; task link highlights authorized row and orders it first, no auto-modal. Existing task transaction semantics preserved; focused inbox revision test added, MySQL JSON lookup and write concurrency/runtime/browser tests pending. N04 and remaining module hooks still pending. No schema or dependency changes. Root UI design file absent; existing AGENTS patterns retained.

## Notification expansion — batch A (2026-12-12)

- Owner requests genuinely distinct event melodies and colors, clickable toast, newest-first history, dedicated full center, all applicable ERP modules. Batch A adds independent original motifs with distinct rhythms/durations/timbres, event palette, safe clickable toast using existing authorized mark-read mutation before module navigation, allowlisted task completion/legacy voucher request event mapping and chronological regression. Same-second legacy timestamps use deterministic UUID tie-break, not guaranteed insertion chronology. No new producer hooks; reserved event motifs/colors do not imply delivery implemented. Floating color remains highest unread priority, not event-specific. N04 full center, N06 vouchers, N07 attendance, N08 task lifecycle, CRM lead approvals (new N08B candidate; inspect source and recipient rules) and N09 final acceptance remain pending. No new DB or finance writes. Actual UI document absent; existing AGENTS/shared bell retained. Runtime and browser acceptance pending; WhatsApp HOLD.

## Employee Task — read-only task details (2026-12-12)

- Owner reports N05 priority feedback working; detailed automated/multi-tab evidence not supplied. Employee task directory now has View task for every already authorized row using existing shared speed dial; existing status/edit/archive permissions unchanged. Read-only modal shows full title, description, completion/rework note, assignee, priority, status, dates, creator and task number. Uses escaped existing scoped row data and jQuery text rendering, no extra endpoint or query; previews compact, original description retained for search/export. Existing repeat settings behavior preserved. No DB or business logic changes. Local JS syntax, Blade compilation and employee/manager browser acceptance pending. Root PROJECT_UI_DESIGN_SYSTEM.md absent; existing AGENTS and shared task/user directory patterns used. N04 remains pending.

## N05 — priority notification feedback (2026-12-12)

- Owner reported Employee–User browser tests passed, and two-session task assignment notification received; screenshot shows recipient inbox and both badges with one unread. Pusher Debug Console evidence, remaining N03 action/reconnect checks and StaffLoginLinkTest terminal evidence not supplied; do not claim full acceptance.
- Owner requested N05 before N04: task notification priority snapshot, legacy task source fallback, medium default for existing finance notifications, highest authorized unread priority across all pages. Both bells shake on newly observed unread notifications; low green, medium amber, high red, urgent purple toast and floating bell; navy when zero unread. Four original Web Audio tones; highest priority tone per refresh burst, sound toggle scoped to user/project, silent first load, reduced-motion support, text-safe toast, browser-local bounded ID dedupe with Web Locks where supported. Browser gesture required for audio; tab storage/lock restrictions may allow duplicate alerts. Recent alert window capped at 100; larger bursts may skip individual toasts but remain in inbox. Polling now reads authorized listing rather than count only; production scan/load review remains pending. No Pusher payload changes, schema, finance, dependency or unrelated UI changes. Two focused backend tests added; runtime/browser pending. N04 remains pending; WhatsApp/Correspondence HOLD.
- Actual PROJECT_UI_DESIGN_SYSTEM.md absent; existing AGENTS and scoped notification styles preserved. Local gate: node --check public/js/bm-notification-inbox.js; PHP lint changed PHP files; php artisan view:cache; php artisan test --filter=NotificationInboxTest; two-session priority, mute, reload, read/unread, multi-tab and reconnect checks.

## Employee login linkage — N03 prerequisite (2026-12-12)

- Owner changed the manual staff registration rule: select an active unlinked ERP user in the selected project, derive name server-side, persist existing user_id; existing unlinked staff may link through Edit or remain standalone. Existing links cannot be changed here. Existing project/user row locks and duplicate check protect manual concurrent links; DB FK/unique index not independently verified, no schema changes. No bulk backfill of historical tasks, no machine import, salary, attendance or login permission changes. AJAX modal refresh includes current eligible users. Five focused resolver tests added, runtime/browser pending. N03 bell contrast owner accepted; actual two-session delivery pending. WhatsApp/Correspondence HOLD. Actual root UI design document absent; existing staff modal/AGENTS retained.

## N03 — navbar bell contrast correction (2026-12-12)

- Owner screenshot confirms floating bell visible, navbar bell dark against navy header. Scope explicit light foreground and hover/focus to the existing navbar button; bump stylesheet cache version. No geometry, behavior or database changes. Browser visual recheck pending.

## N03 — shared navbar and floating notification bell (2026-12-12)

- N02 owner verified 5/26 focused, 11/58 combined tests, five PHP lints, seven routes, clean synchronized branch and browser API checks. Owner also configured local Pusher keys and verified bootstrap; actual subscription/delivery not yet proven.
- Replace old unscoped five-row task bell with one shared authorized inbox panel, exact count, red badges, all/unread, read/unread and mark-all AJAX, safe local record navigation, same floating trigger, scoped styles and existing shared action feedback. Pinned Pusher JS 8.4.0 from official CDN loads only for enabled configuration; private CSRF subscription, invalidation refresh, subscription reconnect backfill, visible fallback 30s / connected reconciliation 60s / hidden 120s, no payload trust. No changes to producer/business rules, dependencies, DB or finance. N04 full center and N05 sound/toast deferred. CDN availability, local two-session browser acceptance, scale and multi-tab/project-switch edge cases pending.
- PROJECT_UI_DESIGN_SYSTEM.md absent in actual repository; followed AGENTS.md, existing navbar/master and blue-design-system.css; exact visual compliance not certified. WhatsApp/Correspondence remain HOLD.
- Local acceptance: node --check public/js/bm-notification-inbox.js, NotificationInboxTest, browser dashboard bell/floating count, all/unread and mark-all confirm/cancel, two same-project test users with linked staff profile and read employee task permission, assign from admin while recipient stays on dashboard; verify Pusher subscription and update without reload, test offline/reconnect and disabled polling. No production data writes.

## N02 — Pusher private notification transport (2026-12-12)

- N01 owner evidence at 9fafdadf: 6 tests / 32 assertions, five PHP lints, five routes, clean synchronized Git and all three browser API checks passed.
- N02 uses existing Laravel HTTP client and documented Pusher Channels signed REST protocol, no new SDK/lock dependency. Enabled only by BROADCAST_DRIVER=pusher with validated existing PUSHER_APP_ID/KEY/SECRET/CLUSTER. Authenticated selected-project bootstrap and POST channel-auth routes, opaque per-user private channel HMAC, strict socket validation, no secret or source data in payload, after-commit invalidation on Laravel database NotificationSent and central read-state actions. Raw finance SQL insert is not a Laravel notification event; its realtime hook belongs to N06. Legacy read route and missed signals rely on future authorized refresh. Provider failure is nonfatal; synchronous bounded two-second timeout per signal, production load review pending.
- Five new isolated service/transport tests (11 inbox tests total expected); no actual provider call, no UI, no migration. Browser bootstrap disabled check now; Pusher JS subscription, reconnect/backfill and polling fallback are N03 application integration, live two-session acceptance pending. No claim of full realtime acceptance. Keep default null until sandbox credentials supplied privately; never disclose secret. WhatsApp/Correspondence remain HOLD.
- Protocol references: https://pusher.com/docs/channels/library_auth_reference/rest-api/ and https://pusher.com/docs/channels/library_auth_reference/auth-signatures/ .

## N01 — notification inbox foundation; WhatsApp/Correspondence HOLD (2026-12-12)

- Owner explicitly paused WhatsApp/Notice/Letterhead pending client discussion: intended workflow save template/page settings, select one or multiple recipients, select saved settings and send; retain existing implementation, no deletion or live delivery. W09 owner verified 129 unique tests / 870 assertions at ad589438 (106 dispatcher/714, 8 foundation/29, 8 webhook/67, 7 notice/60). Browser screenshots show consent recording, individual/bulk preparation, prepared/manual_opened and unchanged correspondence status. Actual send/PDF content/opt-out/live Meta acceptance not established. No further WhatsApp work authorized.
- N01 reuses notifications table and current task/approval source authorization. Adds selected-project owner-scoped JSON history, true authorized unread count, read/unread and mark-all; ignores unknown notification types and unavailable source records, preserves historical rows; generates allowlisted local module URLs, never trusts stored URLs. Existing task read route now uses same authorization. No navbar, Pusher, producer hooks, migrations or dependencies. Legacy TEXT payload scan with per-source lookups prioritizes correctness; production scale and query optimization require F02 review before polling rollout. N01 focused tests pending local runtime; N02 next after acceptance. Chart replacement and Start Work redesign remain held.

## W09 — combined acceptance preparation (2026-12-12)

- Owner terminal evidence at 798eb34d: W08 8/67, dispatcher 104/678, database 8/29, notice 7/60; total 127 tests / 834 assertions PASS, six PHP lints, two webhook routes, clean synchronized branch and disabled scheduler/cloud dry-runs. W07B included in that evidence. Owner reports application deployed and local CRM/finance checks complete; client acceptance remains separate. No independent live-server verification.
- W09 adds two isolated integration tests spanning real database queue + mocked Meta media/message calls + signed HTTP status callbacks + replay, and FREE bulk preparation + private individual PDF + explicit manual confirmation. Existing application behavior unchanged. New tests pending local execution. Expected combined count 129 (not yet PASS).
- Acceptance checklist: on isolated noncustomer fixtures only, verify FREE single and bulk preparation, individual PDFs, operator confirmation, revoked consent, duplicate click, foreign-project denial, no correspondence status mutation. Do not open fixture phone chats or send messages. For a separately authorized Meta sandbox, verify approved notice_issued/en document template and matching sender/account, HTTPS callback verification, exact signed callbacks, one explicit allowlisted test recipient and one release, compare accepted/sent/delivered/read with actual provider evidence. Record missing statuses as pending, not inferred. Do not publish credentials or recipient identifiers. Existing delivery release remains local/testing-only; production sending is not enabled. No automatic retry of uncertain outcomes; supervisor reconciliation for lost manual link or missing provider ID. Keep switches false on production; no generic queue retry, no schedule:run. F02 multiprocess MySQL/concurrency and provider-wide quota, F03 hosting/worker/HTTPS and QR/print/financial gates remain separate. Live sandbox and FREE browser bulk acceptance remain pending; W09 not closed. N01 can be considered separately only after owner accepts remaining gate plan.

## W08 — Meta webhook implementation (local acceptance pending)

- Added default-disabled inbound webhook at `/api/v1/whatsapp/webhook`, GET verify-token challenge and POST raw-body HMAC-SHA256. Existing API throttle applies. Bounded payload/list processing; account, sender, known unique message ID and recipient phone matching, row locks, monotonic delivery evidence and bounded sanitized audit. No migration, no outbound release, no correspondence/finance changes. Exact duplicate and lower-state callbacks do not mutate rows; no inferred timestamps. Failed callbacks never requeue. Early callback before message ID persistence returns 503 if a matching sending row exists; ambiguous/unknown IDs never auto-bind. Phone-shaped recipient IDs only; future opaque recipient identifiers and live provider acceptance require verification. Keep inbound and outbound disabled until authorized sandbox. Eight focused HTTP/SQLite tests added; runtime unexecuted. Owner reported W07B 119 tests / 767 assertions in previous checkpoint; original tracker evidence not independently rechecked. W09 and N01 remain pending.

## Production CRM validation — Start Work queue (2026-12-12)

- Owner confirmed direct lead history opens; bare Start Work still returned No More Leads because the superadmin queue required a personal assignment. Include unassigned active leads due in the selected project for the superadmin's default queue, retaining explicit employee filters and normal employee assignment restrictions. No automatic claim, no call-log write permission change, no database changes. Focused queue scope tests extended; local execution and browser acceptance pending.

## Production CRM validation — direct lead history access (2026-12-12)

- Direct lead details now resolve active leads inside the selected active project. Superadmin can inspect unassigned history; employees retain their own assignment restriction and cannot impersonate a user through the query string. Queue requests retain assignment scope; call-log writer untouched. No database changes. Focused SQLite scope test and browser acceptance pending.

## Production CRM validation — missing application defaults (2026-12-12)

- Seed missing loading image, print status and seven receipt-header toggles using firstOrCreate; existing values and branding remain untouched. Defaults for six receipt headers are enabled; SV disabled, matching reference configuration. Default Project imported outside project creation has a null code; initialize only that record using the existing PRJ-%06d rule after checking uniqueness in the validation database. No financial posting, migrations or CRM mutations. Local tests and print acceptance pending.

## Production CRM validation — repeat-safe master seeders (2026-12-12)

- Owner verified 6 account types, 32 heads, 16 children, 32 project head types and 16 project mappings after running the existing DefaultChartOfAccountsService for Default Project. Preserve this chart; no replacement or ledger posting. Setting, Road and Facing seeders now reuse existing keys/names, including archived rows, without overwriting values or reactivating records. Sequential rerun safety only; no new unique constraints. Local regression execution pending. Do not run full seeding against production merely to verify this fix.

## Branded proposal — footer pagination correction

- Owner reported A5 footer moving to page two after spacing increase. Reduced branded-only row and validity gaps and allowed 1mm page rounding tolerance, retaining normal-flow bottom footer and all content. Isolated Chromium HTML/CSS fixture using representative 13 rows and validity/contact text produced one PDF page with footer on A5, A4, Legal and 160×240mm; Laravel/browser acceptance still pending. Long content is not clipped. Draft/Final and heading-off unchanged.

## Proposal letterhead — screen/print width correction

- Fixed viewport-relative horizontal padding on the fixed-mm branded proposal sheet (caused one-character-wide screen preview). Use physical paper-relative mm padding, explicit content width, normal word wrapping, larger reference-proportion heading, adjusted waves and row spacing. Draft/Final and heading-off styles unchanged. Browser acceptance pending; original artwork still recreated.

## Branded proposal — full-sheet letterhead geometry

- Owner accepted Draft and Plot Sale print layouts. Corrected branded proposal only: proportional header/logo, centered watermark, larger content typography and spacing, bottom-aligned footer with reference contact text and blue waves. Heading-off content and agreement styles unchanged. Selected paper dimensions retained; long content is not clipped. Existing v3 snapshots use corrected presentation. Original digital artwork not available; browser/physical print validation pending.

## Booking print — compact labels and independent stationery heading settings

- Shorter agreement labels and smaller buyer/father name typography, shared Draft/Final. Remove numbered blue section headings. Project settings independently toggle Proposal branding (default off) and Agreement headings (default on). Proposal on reuses existing logo, watermark and recreated stationery art. Agreement off reserves header and bar space without printing them; Draft watermark and status safeguards remain. Full v3 snapshot captures heading preference; legacy data-only mode unchanged. Existing snapshots without preference use previous default. No migration. Browser and focused PHP tests pending.

## Shared Draft and Plot Sale agreement — reference proportions and summary-only print

- Owner requested identical agreement geometry for Draft and Plot Sale, and no separate installment pages for either. Shared v3 layout now restores reference-like section heights, spacing, writing lines and signature room on Legal, with compact styles on smaller sizes. Draft watermark and existing status/receipt safeguards retained. Payment plan summary and additional payment remarks remain; remove full installment continuation from v3 full agreement only. Proposal, legacy snapshots/data-only modes and persisted schedules unchanged. Focused print regression updated; local PHP and Chrome verification pending. Long values may still require more space; no truncation.

## Agreement print — client reference layout refinement

- Owner reports prior compact draft still spans two pages. Refined shared v3 agreement typography, consistent margins, compact section and row spacing, property column proportions, continuous blank representative/signature lines and grouped witnesses. Responsive paper dimensions retained; print removes minimum sheet height. Proposal, final schedule continuation and stored data unchanged. No clipping or forced truncation. Actual Chrome pagination and physical output remain pending; unusually long content can overflow.

## Draft agreement — compact print pagination correction

- Compact v3 Draft-only spacing, header/section gaps, signature rows and print minimum height to prevent witness overflow on normal selected paper sizes. Smaller paper receives compact typography. All data, watermark and signature lines retained; no clipping or hidden overflow. Existing v3 snapshots receive the presentation correction without changing stored payloads. Exceptionally long content or printer constraints can still require another page; browser print acceptance pending. Proposal and final sale styles unchanged.

## Draft Booking — browser tab title correction

- Set the Draft Booking & Approval Queue Blade title explicitly to avoid the master layout Dashboard fallback. No business logic or layout changes. Owner reports remaining print tests passed; title browser retest pending.

## Print correction — content-only proposal, selectable paper and draft watermark (owner reports tests passed)

Proposal v3 prints only summary content on preprinted stationery. A4/A5/Legal/Folio and named project custom dimensions are selectable; dimensions are frozen into issued snapshots. Draft v3 omits installment continuation sheets, retains summary, restores diagonal DRAFT and leaves missing representative/witness values blank. Existing v1/v2 snapshots and final data-only mode retained. No migration. Owner reports all other tests passed; detailed counts and physical printer calibration were not supplied.

## Plot Management — print template v2 (2026-12-10; local/browser verification pending)

- Owner accepted payment plan commit 3eddeb11: 6 tests / 32 assertions, JS distribution checks and browser passed. Full proposal print now uses compact Blue Marketing letterhead-inspired summary; full draft/final uses supplied Legal 8.5 × 14 agreement reference with five sections, NON for missing values, additional schedule remarks and full schedule continuation. Existing document number, saved pricing, validity, advance, frequency and regular amounts used; differing installment amounts are disclosed. Existing repository logo reused; original letterhead artwork unavailable, digital recreation is not pixel-exact. Draft remains nonbinding and unsigned. Existing full snapshot v1 and calibrated data-only stationery retained, with template version routing. No financial posting, permission, schema or data migration changes. New proposal and booking creation capture block/sector labels; historical records lacking snapshots may use current scoped plot location at print issuance; this is not proof of historical assignment. Print snapshot is immutable once issued.
- Verify BookingDocumentPrintTest, BookingProposalConversionTest, BookingProposalTermsTest, BookingLifecycleHttpAuthorizationTest and BookingAgreementFieldsTest; browser full print preview on all three listing pages, Legal paper, scale 100%, backgrounds enabled, long remarks and schedule continuation; exact layout parity remains pending real browser/PDF validation. Existing 8.5 × 13 data-only mode unchanged. WhatsApp W07B remains on hold.

## Plot Management — live new-booking payment plan (2026-12-10; local/browser retest pending)

- Prior 0533bd5c owner output: 25 tests / 191 assertions passed, PHP lint, JS syntax and Blade cache passed. Owner reports improved pricing behavior. New Draft Booking and New Booking shared schedule: rename Planned Advance to Initial Advance; live regular amount/period preview before generation; remove manual regular Add Row; redistribute generated rows on sale/advance/additional changes using integer cents, preserving dates on monetary changes and allocating rounding remainder to final installment. Regular amount fields generated/read-only; removing regular rows adjusts count, count/frequency/first-date changes update generated plan. Invalid/nonpositive remaining installment allocation clears generated amounts rather than silently retaining stale values. Additional rows remain editable. Existing explicit historical amendment workflow retains its manual rows and calculations; separate proposal editor unchanged. Server reconciliation, permissions and posting unchanged; no migration.
- Validation: connector JavaScript parse and 14 distribution cases passed; local `node tests/js/booking-payment-plan.test.js`, `IntegratedPaymentScheduleContractTest`, `IntegratedScheduleAmendmentContractTest`, `IntegratedSchedulePricingContractTest`, `BookingEditorTabsContractTest` and browser retest pending. Use isolated records. Verify default 12-month preview, generate, modify advance and add/edit/remove additional payments, sale price changes, count/frequency, exact final rounding, invalid balance, and unchanged existing amendment data.

## Plot Management — dynamic front-facing charges (2026-12-10; retest pending)

- Prior fa728e36 local acceptance: 56 tests / 297 assertions passed, PHP lint, JS syntax and Blade cache successful; owner reports remaining browser issue is non-Park facing visibility. New proposal, draft and sale retain existing layouts and reciprocal discount behavior. All named facings except Nothing use the single existing is_park / park_facing legacy charge slot, with the actual master name as label. Existing configured facing percentage remains the default, overrides retain permission checks. New proposal snapshot and booking metadata retain facing charge name; accepted historical proposal conversion preserves original amounts. No migration.
- Verify InventoryBookingPricingTest, BookingAvailablePlotsTest, BookingProposalConversionTest, BookingProposalBladeSyntaxTest, BookingEditorTabsContractTest, BookingDiscountTest. Browser retest all three forms, including switching from Mosque/School to Nothing and fixed/percentage discount. Historical report/PDF labels are outside this editor correction.

## Plot Management — inventory-driven new booking pricing (2026-12-10; local/browser verification pending)

- New Proposal, New Draft Booking and New Booking use the selected plot's positive `amount` as the default per-inventory-unit rate; zero/unset amount falls back to a compatible configured project rate, otherwise manual entry remains available. A user with `update booking price` can override an existing rate and applicable charges; no change to permissions. Configured charge percentages are initial defaults; manual charge edits are retained until the plot changes. Corner uses `plots.is_corner`; Park Facing resolves `plots.facing_id` to the existing `facings.name` (trimmed, case-insensitive exact Park Facing; no fixed ID). Hide nonapplicable charge fields and reset to zero; no Yes/No selectors.
- Server derives both flags from locked inventory, validates decimal inputs and eligibility, checks override permission and recomputes with existing BookingPriceCalculator and BookingDiscount. Fixed discount derives equivalent percentage to four decimals; percentage derives money to two decimals; the selected discount type is authoritative. Existing accepted proposal conversion and historical booking amendment/correction behavior remain unchanged. No schema changes or financial posting changes. Communication W07B remains on hold.
- Focused regression: InventoryBookingPricingTest, BookingAvailablePlotsTest, BookingDiscountTest, BookingPriceCalculatorTest, BookingProposalTermsTest, BookingProposalConversionTest, BookingProposalBladeSyntaxTest, BookingEditorTabsContractTest, UnifiedBookingFormContractTest, BookingLifecycleHttpAuthorizationTest. New fixtures use isolated SQLite memory. Connector JS parse checks only (including sale inline script with Blade placeholders substituted); PHP runtime and browser acceptance remain pending.
- Browser URLs: `/admin/booking/proposals`, `/admin/booking/drafts`, `/admin/booking/plot`. Verify plot with neither property, corner only, park only and both; selection change resets charges, saved rate appears/editable with permission, calculated defaults and manual charges survive rate changes, fixed/percentage discount reciprocals, final total, schedule reconciliation, and restricted actor cannot override. Use isolated test data; no live posting or conversion of customer records.

## Plot classification — browser correction (2026-12-10; owner accepted)

- Owner verified f7bed0dd: 21 focused tests / 206 assertions, nine PHP lints and JS syntax passed. Browser confirms both enabled fields render and Block management opens; owner reports five existing sectors and one newly created block but both dropdowns show no results. Exact local option DOM/database state not independently inspected.
- Move Manage Blocks to the main Plot toolbar immediately after Interactive Plot Map and before Add; preserve setting and permission visibility. Remove modal-to-modal switching. Preserve native server-rendered dropdown options on initialization, use the same native select presentation as Corner/Road, and explicitly rebuild values/text only on edit or block refresh; avoid Select2 option caching. Existing server eligibility, FK and settings unchanged. No new migration. Owner reports browser testing passed on 1a34a54f; the six-item correction checklist was completed (toolbar position, active sectors, existing/new blocks, refresh and edit selections). Local output confirms 10 tests / 148 assertions, JS syntax, view clear/cache and clean synchronized branch. Prior 21 tests / 206 assertions remain the original combined regression evidence. No new migration required for the correction.

## Plot Management — optional Sector and Block assignments (2026-12-10; owner accepted)

- Owner requested urgent Plot Management work while Communication remains on hold at W07B. Add/Edit Plot now supports two optional independent classifications: `plots.sector_id` references the existing global `zones` (Projects > Sectors) master; `plots.block_id` references a new project-scoped `blocks` master. Do not create a parallel Sector master or require the existing project_zones pivot to populate the dropdown. New project settings default OFF; existing plots and assignments are never automatically rewritten or cleared.
- Migration `2026_12_10_120000_add_plot_classifications.php` adds nullable plot keys, project-scoped name uniqueness and a composite Block/project FK; referenced masters cannot be deleted. Existing inactive assignments may be retained or cleared, but inactive/archived/unknown sectors and inactive/foreign blocks cannot be newly assigned. Disabled fields are ignored when omitted/blank and reject nonempty submitted assignments.
- Settings > Plot Settings contains separate Sector and Block Name On/Off controls for the selected project (existing admin/superadmin + update setting authorization). Block CRUD is managed from the main Plot toolbar via a Main Account Manage Types-style modal, using existing plot read/create/update/delete permissions and selected-project checks. Shared confirmation/validation/outcomes, native dropdowns, AJAX and dropdown refresh; existing listing, booking, amount and map/tag workflow unchanged. No new communication changes or live delivery.
- Local acceptance: confirm the configured local database, run the single additive migration, PHP lint, JS syntax, `php artisan test --filter=PlotClassificationTest` (10 new cases, expected only), then focused `ProjectPlotMapAssignmentContractTest`, `BookingAvailablePlotsTest`, `BookingPlotCustomerIsolationTest` and `NoticePlotHistoryTest`. New tests explicitly use SQLite :memory: and cover schema, optional/hidden values, independent flags, invalid and cross-project assignments, inactive retention, safe deletion, route permissions, Blade parsing and rollback. No runtime or MySQL migration executed in connector session.
- Mandatory browser gate: `/admin/setting?tab=plot-settings`, `/admin/plot` on isolated local test records. Verify both OFF, each ON independently, both ON, create/edit/clear optional values, Manage Blocks CRUD, duplicate validation, confirmation/cancel, no document reload, retained unsaved plot input and dropdown refresh, OFF/ON retains historical assignment, assigned deletion blocked and project isolation. Source uses existing AGENTS.md/shared directory and Main Account manager pattern; standalone BluePOS design document is absent in this BlueMarketing repository. Owner-reported browser acceptance recorded above; no independent production or browser execution in connector session.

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

## W07A — Official Meta Cloud API sandbox implementation (runtime pending)

- W06B owner evidence c0b12fc1: 4/4 real database queue tests, 77 assertions; combined 106 unique tests / 684 assertions; PHP lint, scheduler registration, default-disabled dry-run and synchronized branch verified. W06 development-scope accepted; production cron and multi-process MySQL concurrency remain final gates.
- Added local/testing-only, default-disabled Cloud delivery, explicit trusted CLI release of one already prepared API intent with same creator, active project, dispatch/print permissions, durable consent and immutable private PDF. Requires project API opt-in, configured account, approved document template attestation and explicit sandbox phone allowlist (max 10). CLI actor ID is trusted operator input, not authenticated HTTP; no public endpoint. Never use real customer records or credentials for fixtures. No automatic financial issuance or change to FREE mode.
- Official fixed graph.facebook.com endpoints: multipart /media PDF upload then /messages template notice_issued/en, document header media ID, one positional body serial parameter. Template must be approved in Meta Manager with exact matching body and header; local attestation is not live verification. No arbitrary URLs, raw response logging or auto HTTP retry. Existing lease, durable request boundary, provider acceptance and uncertain state reused. Upload failure before message request uses bounded existing retry; all non-success/ambiguous message outcomes including 429 are uncertain, not blindly resent. Per-phone-number cache lock serializes active pipelines; bounded cron scan (100) and dedicated whatsapp-delivery database queue. This is not provider-wide quota enforcement; verify Meta limits and pricing before live use. Ineligible queued rows may need operator reconciliation; no automatic cancellation.
- WHATSAPP_API_DELIVERY_ENABLED=false, WHATSAPP_API_DOCUMENT_TEMPLATE_APPROVED=false, WHATSAPP_SANDBOX_RECIPIENTS='[]' defaults. Commands: whatsapp:cloud --dry-run; trusted local sandbox only: whatsapp:cloud --release --project=ID --outbox=ID --actor=ID --confirm, whatsapp:cloud, queue:work database --queue=whatsapp-delivery --stop-when-empty --timeout=60. Keep switches disabled until authorized sandbox and template approval. Meta documentation: https://developers.facebook.com/documentation/business-messaging/whatsapp/overview/ and https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/message_templates .
- Six HTTP fake/policy tests added; runtime, database delivery queue integration, live Meta sandbox, template/account verification, rate-limit acceptance and production authorization remain pending. W07 not fully accepted. W08 webhook pending. No migration, no real sends.

## W06B — SQLite failed-job fixture compatibility fix (retest pending)

- Owner output at 7b29c8d3: PHP lint passed, all four W06B tests failed during setup (20 assertions) with SQLite `near CHARACTER` because the existing failed_jobs baseline migration contains raw MySQL CHARACTER SET, InnoDB and ALTER statements. Worker execution was not reached; remaining suites were stopped by the PowerShell guard.
- Replace only the guarded in-memory test fixture's failed_jobs migration invocation with portable Schema Builder matching baseline columns, primary key, unique UUID and failed_at default. Keep actual database queue/worker tests and assertions unchanged. No production migration or application changes. Runtime retest pending; no W07 advance.

## W06B — Database queue integration acceptance tests (runtime pending)

- Owner verified f77860da: 87 dispatcher / 518 assertions, 8 database foundation / 29 assertions, 7 notice dispatch / 60 assertions (102 / 607 combined); six PHP lints passed, synchronized branch, schedule:list includes whatsapp:schedule every minute, disabled dry-run exits safely. W06A automated runtime passed.
- Four additional W06B tests exercise real Laravel database queue dispatch and queue:work --once in the existing guarded SQLite :memory: testing connection, not Queue::fake. Existing jobs and failed_jobs migrations applied only to isolated fixtures. Tests cover dry-run without writes, duplicate scheduler invocations, opaque payload, actual worker consumption, durable idempotent replay, config removal/disable and consent revocation after enqueue, exhausted reservations recorded in failed_jobs and rediscovery after uniqueness TTL. Exhaustion is simulated by setting fixture attempts, not by killing a real worker. No generic retry-all, no provider calls, no live data. No production source behavior changed.
- Local acceptance gate: php artisan test --filter=w06b then the three focused communication/notice suites. Connector session cannot execute Laravel runtime; W06B acceptance remains pending owner output. Separate-process MySQL concurrency, production cron/cache and worker deployment remain F02/F03 gates; W07 actual API release/consumer pending. W05 outstanding acceptance unchanged.

## W06A — Scheduler and queue preparation (implementation checkpoint; acceptance pending)

- W05 owner evidence at 5c77b1dc: 95 focused tests / 563 assertions, nine PHP lints, JS and compiled Blade syntax passed, synchronized branch. Browser verified 403 resolved, consent recording, missing individual PDF rejection, preparation, chat link issuance and manual_confirmed while correspondence status remained Generated. Local FREE enabled and API disabled. Actual WhatsApp send/delivery, multiple-notice bulk browser, HTTP authorization acceptance and lost-link recovery remain open; do not mark W05 fully verified.
- New opt-in WHATSAPP_SCHEDULER_ENABLED (default false) and WHATSAPP_SCHEDULES (default []) define at most 100 explicit one-time already-issued notice reminders, each with project_id, notice_id, actor_id, timezone (IANA), at (ISO local datetime with offset). Invalid/duplicate source schedules fail closed. UTC conversion checks timezone/offset, job re-resolves config, active project/actor permissions, historical identity, current consent and individual private PDF. No financial notice auto-issuance. Existing immutable intent/idempotency reused; no overwrite of another actor's schedule or changed mode/time; no repeat after manual opening/confirmation.
- Artisan whatsapp:schedule --dry-run counts due candidates without mutations; enabled local/testing scheduler runs every minute withoutOverlapping(5), dispatches unique jobs to database connection and dedicated whatsapp-preparation queue, after commit. Job payload opaque schedule hash only, bounded 3 attempts/30,60 second backoff, sanitized failures. Database locks and durable intent marker protect repeat preparation; cache uniqueness alone is not relied upon. Expired API sending leases recovered in bounded batches as uncertain, never blind requeue. Free/API reminders remain prepared with delivery_blocked=true, no provider requests. W07 must implement approved API release and actual provider queue consumer; this is not API delivery. Noneligible configured candidates may be revisited on each cron; operator must remove/repair stale schedules. Production cron/worker/concurrency and recurring financial reminder policy remain pending. No public schedule editor or new table.
- Safe local example (replace IDs with authorized isolated test fixtures; do not reuse already-confirmed notice): WHATSAPP_SCHEDULER_ENABLED=true; WHATSAPP_SCHEDULES='[{"project_id":1,"notice_id":11,"actor_id":7,"timezone":"Asia/Karachi","at":"2026-12-10T10:00:00+05:00"}]'. First run whatsapp:schedule --dry-run; then explicitly run whatsapp:schedule and queue:work database --queue=whatsapp-preparation --stop-when-empty --timeout=60 only in authorized isolated local test data. Do not run generic queue:retry all or schedule:run (also executes unrelated tasks). Existing jobs/failed_jobs migrations reused. No live credentials or external sends.
- Seven focused tests added, runtime not executed in connector session. W06A implementation only; actual database queue execution and scheduler overlap acceptance pending. W06 not fully verified; W07 remains pending.

## W05B — Selected-project WhatsApp authorization alignment (acceptance pending)

- Owner verified e2336500: 7 NoticeDispatch tests / 60 assertions, PHP/JS syntax, clean synchronized branch, both WhatsApp migrations already ran. Browser showed explicit HTTP 403 from whatsappProject; existing Notice Register permits superadmin selected-project access and AuthServiceProvider grants superadmin Gate permissions. Actual browser actor assignment/role not independently queried.
- Shared WhatsAppAccess now matches existing selected-project policy: active, nonarchived actor, same project or actual superadmin role, required Gate permissions. Locked actor recheck in transport, snapshot binding, consent, batch, manual and worker paths; controller and UI visibility use same policy. Active project and all source/outbox/customer/booking filters remain unchanged. No broad notification recipient policy change, no auto delivery or migration. Existing global Gate behavior unchanged.
- Five regression tests cover real Spatie role assignment in SQLite fixture, cross-project normal user, superadmin manual workflow, role removal, inactive actor and foreign source. PHP runtime/browser not executed in connector session. Legacy notices without captured identity still blocked, actual consent and individual PDF still required, master switch remains disabled by default. W05 acceptance pending; W06 not started.

## W05B — WhatsApp modal status failure handling (diagnosis pending)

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

## W02 — Central WhatsApp service (implementation delivered; local verification pending)

- Baseline W01 commit 4ebff66e. Central WhatsAppService normalizes structurally valid international numbers, 00-prefix input and unambiguous +92 local mobile numbers; other country-local formats require explicit international input. No claim of number ownership/provider reachability. Existing notice text is the only application-allowlisted template (notice_issued/en); actual Meta approval remains W07.
- Existing CRM Lead model/baseline schema has phone/mobile and project identity, but no durable consent evidence. One additive whatsapp_consent_events migration is justified instead of storing sensitive history in generic settings or overwriting outbox markers. Restrictive project/customer/recorder FKs, server UTC timestamp, latest-event index and unique scoped evidence reference; rollback refuses nonempty history. No backfill or implicit opt-in.
- Internal consent recording requires an active same-project actor with existing update lead permission and explicit evidence reference, independently verified by the trusted caller. Opt-in binds current preferred contact; opt-out applies to the project/customer even if contact changed. Evidence replay returns the original decision without regranting after withdrawal; conflicting evidence fails. No consent-entry UI/route or evidence acquisition integration yet; no real customer consent recorded.
- Existing transport now normalizes the persisted notice contact and renders only the allowlisted template; prepared intents remain delivery-blocked. Worker claim and one-use request boundary require live consent history, matching current booking/customer/phone and existing project, actor, provider configuration and outbox marker checks. No queue/provider sends, settings secrets, new dependencies or finance/UI changes.
- Integration discrepancy deliberately fail-closed: current NoticeDispatch uses Generated/Printed/Dispatched/Delivered, while the earlier transport/worker require Issued. W05 must reconcile real notice status, immutable historical recipient identity and accepted individual PDF before enabling actual notice delivery; no expansion of the old guard here. W07 must still validate provider template/language approval and actual external request boundary. MySQL concurrency, real permission integration and live provider acceptance remain F01/F02/W07/W08. No claims of production readiness.
- Verification: new service and migration PHP lint passed; 20 standalone policy smoke checks passed with configuration/event stubs (not Laravel runtime). Eleven new W02 feature cases and updated legacy worker fixtures require local execution. Apply only the targeted additive migration on the confirmed previous local MySQL database after tests; leave candidate/production and unrelated bootstrap migration untouched. No full seeding, broad migration or production deployment.
- Local gate: php artisan test --filter=CommunicationDispatcherTest; php artisan test --filter=CommunicationDatabaseFoundationTest. Confirm both PASS and review php artisan migrate:status before applying database/migrations/2026_12_09_190000_create_whatsapp_consent_events_table.php. Only mark W02 VERIFIED after owner supplies runtime/migration evidence; then W03.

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

## C04 - Reliability and security

- C04 implementation and focused communication tests passed.
- Direct transport authorization and source validation hardened.
- Atomic worker claims and one-use request boundary implemented.
- Bounded pre-request retries and uncertain delivery recovery implemented.
- No new migrations, databases or dependencies.
- Provider sending remains disabled pending WhatsApp integration.
- Live MySQL concurrency and provider acceptance remain F02 and W07/W08 verification requirements.
- Next milestone: W01 WhatsApp configuration.

## Central Communication — C03 first dispatcher event (2026-12-09)

- C02 verified by owner: 8 tests / 29 assertions and both migrations applied on existing local MySQL.
- C03 introduces typed initial/recurring task assignment dispatcher using the existing Laravel notification channel; eight focused cases written, runtime pending. Legacy hooks unchanged, no external sends, no migrations. Remaining event adapters and WhatsApp boundary pending. See tracker.

## Central Communication — C02 source implementation (2026-12-09)

- Owner-approved order: infrastructure, WhatsApp, real-time notifications, final acceptance. See [Communication tracker](COMMUNICATION_DEVELOPMENT_TRACKER.md) and [requirements](COMMUNICATION_REQUIREMENTS.md).
- C01 local verification supplied; C02 adds standard jobs and project-scoped whatsapp_outbox migrations plus eight focused schema test cases. PHP syntax passed; runtime validation and owner acceptance pending. No queue-driver change or external send. Reuse existing local database; PHPUnit uses its existing in-memory SQLite configuration.
- Apply only C02 migrations after focused tests and local connection confirmation. Unrelated pending bootstrap-admin migration, production/candidate database, and existing HOLD decisions remain untouched. Next C03 after evidence.

## Active checkpoint — production database preparation HOLD (owner decision, 2026-12-09)

**HOLD until client consultation and owner approval.** Do not continue CRM import, fresh database provisioning, production export or cutover automatically. Owner is returning to the previous local development database for other work, potentially Notice / Letterhead; correspondence scope is to be selected separately, Chart Replacement remains HOLD. This checkpoint supersedes older database preparation next-step instructions.

- Separate local candidate `bluemarketing_production` successfully migrated and seeded after commit `67ffff366d59efdccc9f6379bd39d7388daeffb6`. Owner supplied successful terminal output for all seven seeders and read-only counts: permissions 521, roles 9, users 1, projects 0, account_types 6, head_accountings 32, subhead_accountings 16, leads 0, works 0, lead_user 0. These are verified initialization counts only, not full production acceptance.
- Preserve candidate and both original backups untouched. Owner-supplied sources: `u429032065_bluemarketing.sql` (live server, CRM only) and `uupdate_blue (5).sql` (current local, permission catalog only). Keep dumps private/outside Git. Approved accounting chart remains in code. No CRM data has been imported and no production cutover has occurred.
- Proposed CRM scope for client review: projects, necessary historical users, areas, zones, project-zone links, leads, work/follow-up history, lead assignments and CRM-only pending updates. Prior inspection reported 6 projects, 41 related users, 20 areas, 6 zones, 13,396 leads (5 without project), 53,405 works, 13,380 lead assignments and 156 CRM requests; revalidate against the final source snapshot and dependency closure before import. User identity collisions, project-less records, customer flags, old credentials/activation policy, grant mapping, pending request payload references and project account initialization need explicit handling. Old financial records and local test data are outside the proposed import.
- Remaining: client decision, controlled import utility, dry run and transactional restore, reconciliation, login and project isolation, focused security and regression tests, final backup/export, deployment/rollback plan. Do not infer runtime security test success from seed counts.
- Before resuming ordinary development verify the configured connection points to the intended previous LOCAL development database, not the live server or candidate. Preserve candidate credentials securely and remove bootstrap secrets from ordinary development configuration. Do not rerun full DatabaseSeeder on existing databases; check migration status separately and review any pending migration before applying. No destructive reset, database deletion or FK bypass.

## Current status — Phase 11 COMPLETE (owner-approved implementation closure, 2026-12-09)

The owner explicitly closed Phase 11 after the shared UI rollout across modules and pages, including shared validation, SweetAlert2, filters, pagination, skeletons and the latest Labour/Attendance corrections. **Phase 11 implementation status: COMPLETE / CLOSED.** M02–M04 are closed for rollout tracking by owner decision; M01 was previously delivered. Earlier partial/open labels and page-level findings below are historical checkpoints, not the current phase status. Do not reopen Phase 11 for ordinary incremental maintenance.

This is an owner-directed scope closure, not a newly executed comprehensive test or a certification that every historical defect is resolved. Carry outstanding M05–M10 verification and release evidence forward as independent ongoing work: role/project permissions, financial integrity and performance, concurrency/security, combined regression and residual client requirements, physical print acceptance, staging migration/backup/restore and deployment smoke/rollback checks. Retain all earlier unresolved findings and test evidence; do not infer PASS for untested scenarios. Notice/Letterhead, Labour Payment CP and Chart Replacement remain HOLD unless separately authorized. Production go-live remains a separate decision.


## P06-03 — correspondence integrity
- Shared global serial lock and locking sequence reads for notices/letters; batch UUID retained in existing notice JSON, exact request replay returns saved records, conflicting recipient sets or content rejected. Older batches without UUID retain overlapping-recipient replay protection only. No migration.
- PDF metadata explicitly distinguishes sample from private snapshots; generic sample endpoints reject unclassified legacy files and orphan private files. Previously saved official PDFs remain accessible through their authorized record routes. Old samples must be regenerated; no files deleted. Internal request identifiers removed from detail responses.
- Added CorrespondenceIntegrityTest and extended authenticated authorization tests. Runtime verification pending; SQLite tests do not prove simultaneous MySQL locking. Actual parallel issuance and post-save rollback testing remain required before production acceptance. Financial reconciliation unchanged.

# 2026-11-25 — Accounting card scroll CLIPPING FIX (owner browser gate pending)

**New owner screenshots:** Area directory already has working **internal card scrollbar + visible footer pager**, while Main Account directory previously clipped table rows at the viewport's bottom and hid the card pagination altogether. The previous attempted fix locked document scrolling but left `height:100%!important` on the internal `.bm-account-table-wrap`, making that flex child consume the card's entire height instead of leaving space for the pager. A hard-coded `calc(100dvh - 171px)` shell also extended below the app's footer area.

**Fix delivered (Main, Party, Joint Account only):** `public/css/modern-account-directory.css` now allocates footer-safe directory height (`calc(100dvh - 225px)` fallback) and **distributes available card space**: `.bm-account-table-wrap` gets `flex:1 1 0%`, `height:0`, `min-height:0` and `overflow-y:scroll` with stable scrollbar gutter; card is a shrinkable flex child and bottom pager is fixed as a non-shrinking card footer. The table header remains sticky. No rows are omitted; rows beyond the viewport are reachable by **scrolling inside the table**. The overall page remains stationary. Updated `ModernAccountingModalScrollContractTest` and `ModernAccountingDirectoryContractTest` assertions to enforce the corrected layout and reject the former 100%-height overflow. **No finance business logic, modal fields, DB schema or data changed.**

**Focused owner gate (new source changes not yet owner verified):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ModernAccountingModalScrollContractTest
php artisan test --filter=ModernAccountingDirectoryContractTest
```
Browser: Ctrl+F5 Main, Party, Joint Accounts; the **vertical scrollbar must be visible at the right edge of the card's table**, scrolling to later rows while **both the column headers and bottom pagination stay visible**, with application header/footer stationary (Area page is the visual reference). No finance edits needed. Do not claim this browser test PASS until owner confirms it. Labour CP remains ON HOLD.

---

# 2026-11-25 — Accounting directories card-only scroll + New/Edit modal layout repair (owner gate pending)

**Owner screenshots:** Main Account and Party Account listings scrolled the entire browser page instead of scrolling within the card; New Main and New Party modals displayed tiny/collapsed text fields and selects. Owner also requested Edit modal consistency. This is a visual-layout regression from the generic `.bm-modern-accounts .content .row{flex:1 1 auto}` rule which inadvertently stretched **nested form grids**.

**Fix delivered:**
- `public/css/modern-account-directory.css`: constrained the accounting page to its viewport space, with an overflow-hidden directory shell, internal `.bm-account-table-wrap` `overflow-y:auto`, sticky table headings and bottom pagination always at the card footer. `public/js/modern-account-directory.js` adds a page-only body class to suppress whole-page scroll. The rule applies to all **Main, Party and Joint Account** directories, not other modules.
- Scoped flex `.row` sizing to direct layout rows (never modal form rows). New Account modal fields now occupy their proper Bootstrap grid columns with full-size 38px inputs/selects, correct label widths, optional input-group prefixes, responsive single-column mobile layout, and modal-body scrolling on shorter screens. Existing original form inputs, routes, AJAX handling and validations are kept.
- Main and Party **Edit** modal forms receive matching widths, field alignment, spacing, scrollable modal bodies and consistent button/footer chrome; corrected Main Edit label to **Main Account Name**. Joint mapping Edit modal now uses the same style and correct **Edit Joint Account Mapping** title. Also corrected invalid nested Main/Party Delete form markup so the submit button is inside its actual form.
- Added `tests/Unit/ModernAccountingModalScrollContractTest.php`: four focused tests for card-only scroll and footer, modal grid, status reason/financial field preservation and valid Delete form nesting. `AGENTS.md` records permanent card-scroll and modal-width rules for all future listing modernizations.
- **No migrations, schema or finance posting/ledger logic changes.** M03 Labour CP remains ON HOLD. New code and tests are pushed; PHP suite and browser verification are **NOT yet owner executed**. JavaScript parse and source checks passed during authoring.

**Owner focused gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=ModernAccountingModalScrollContractTest
```
Browser: Ctrl+F5 Main Account and Party Account; scrolling long lists should move rows inside the card while application header and card footer/pagination stay still. New Main/Party modal inputs should fill the correct columns (including Type, Status, CNIC/Phone). Test Edit of a disposable local definition, confirming Account Name and the **Status change reason** field are readable and not forced to microscopic widths. Check Joint Account Edit modal appearance and table scroll too. Test Cancel; no need to modify historical finance accounts or rerun old milestone suites. If the previously repaired `ModernAccountingDirectoryContractTest` has not yet been owner-confirmed PASS, it remains a separate pending gate, not presumed accepted.

---

# 2026-11-25 — Accounting directory finishing details

Main Account and Party Account now additionally display **Status** (Active/Inactive badges with header dropdown choices) and **Created** (header date-range filter) to match modern master directory conventions. `public/js/modern-account-directory.js` has been syntax-checked using a JavaScript parser; shared CSS and all three Blade views passed targeted static presence checks. **These are source-level checks, not a substitute for the local PHP/Blade and browser gates noted below.** No new migration, table or business-data change. Main/Party Delete still fail closed by design; Joint mapping Delete remains guarded and enabled. Labour CP remains ON HOLD.

---

# 2026-11-25 — Darker table grid + Main / Party / Joint Account modernization (owner verification PENDING)

**Owner scope:** Slightly darker, thicker horizontal/vertical borders on existing modern Project, Sectors and Area lists, then modernize three specified accounting master pages: **Main Account**, **Party Account** and **Joint Account**.

**Delivered:**
- `resources/views/admin/projects/index.blade.php`, `resources/views/admin/zone/index.blade.php`, `resources/views/admin/area/index.blade.php`: border separators now **1.5px** with darker `#b6c7da` headers and `#c5d2e2` body cells and row dividers; approved 14px data/13px heading font, alternating white/light-grey rows, footer-height cards and CR/DR heading filters preserved. Updated three existing source tests accordingly.
- Main: `resources/views/admin/finance/accounting/head_accounts.blade.php` (`GET /admin/finance/accounting/head_account`); Party: `resources/views/admin/finance/accounting/child_accounts.blade.php` (`GET /admin/finance/accounting/child_account`); Joint: `resources/views/admin/finance/accounting/category_index.blade.php` (`GET /admin/finance/accounting/category`) now use shared `public/css/modern-account-directory.css` and `public/js/modern-account-directory.js`. The existing master table rows are initially concealed behind a lightweight skeleton, then jQuery displays a full-height modern card, 14px table/13px heading fonts, 1.5px visible grid borders, alternating row colors, header sort/search popovers (shared CR/DR `$.financeVoucherComponents.createFilter`), bottom-only `$.blueVoucherPagination`, and modern `+` actions via `$.blueActionMenu.enhance`. No top DataTables export/search toolbar. Common New Account modal built from the original underlying create form, preserving form inputs and validation.
- Main/Party view authorization typo fixed: replaced legacy Lead permission checks with **create/update/delete accounting**, exactly matching existing route permissions. Joint create/edit/delete buttons now also respect accounting permissions.
- `app/Http/Controllers/AccountingController.php`: Added `expectsJson()` response branches for Main/Party store and update, and Joint mapping create, without altering financial data mapping, lock/transaction/status audit, or project scoping rules. The shared jQuery UI saves these forms by AJAX, shows inline 422 errors and toast, and refreshes table rows from a read-only server-rendered GET without full-page reload. Joint mapping update/delete also triggers in-place refresh; existing `AccountMappingHistoryGuard`, row locks and active-account rules remain intact.
- **Important deletion limitation**: Main and Party Account `head_destroy`/`subhead_destroy` were previously empty, and deleting such definitions without verified lifecycle could corrupt historical finance. They now return an explicit **409 protected response** instead of a misleading successful no-op. Their role-gated Delete action is still shown in the modern `+` menu, but actual deletion remains blocked pending a separately approved finance-safe deletion workflow. Joint Account mapping delete remains supported only through its existing financial-history guard; its delete/reassign modal is preserved.
- `AGENTS.md` now records darker 1.5px borders permanently. `tests/Unit/ModernAccountingDirectoryContractTest.php` adds six focused static regression tests for design, permissions and finance safety. **No migrations, new tables, or data deletion.** Local PHP tests/browser checks are **NOT YET owner verified**. M03 Labour CP remains ON HOLD.

**Focused local gates:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=ModernAccountingDirectoryContractTest
php artisan test --filter=AreaDirectoryModernizationContractTest
```
The Area contract check covers changed Project/Sector/Area border expectations; if it passes, no need to repeat the previously accepted Project/Sector full suites solely for border changes.

**Browser:** First verify thicker visible borders on Project/Sectors/Area, then hard-refresh Main Account, Party Account and Joint Account. Confirm skeleton→striped full-height table, header popovers, bottom pagination, role-permitted `+` actions, New/Edit AJAX forms and inline validation. Use **disposable local accounting names and mappings only**, avoid editing financial history or existing linked account definitions. Test Joint mapping Delete *Cancel*; actual delete only of a known unused disposable mapping. For Main/Party Delete, expect 409 protected notification and no record loss. Status flips require a written status-change reason and must preserve audit history. No browser or automated check is claimed PASS yet.

---

# 2026-11-25 — Project/Sectors typography + stripes; Area List modernization (OWNER GATE PENDING)

**Owner request:** Increase font slightly on both already-modernized Project and Sectors lists; preserve the legacy Area List's alternating shaded rows across all three; modernize `/admin/area` to the accepted directory standard.

**Implemented and pushed:**
- `resources/views/admin/projects/index.blade.php`, `resources/views/admin/zone/index.blade.php`: both now use **14px table data / 13px header labels**, alternating white/light-grey table rows with matching blue hover; existing column-header CR/DR popup filters, vertical/horizontal cell borders, full-height card, bottom pagination and independent Edit/Delete permissions remain.
- `resources/views/admin/area/index.blade.php`: replaced old DataTables/export toolbar with the same modern **full-height**, vertically bordered, **14px/13px striped** BlueMarketing list with heading filters (ID/text, Area Name/text, Status/select, Created/date-range), shared CR/DR popover Sort/Filter/Clear, initial skeleton, bottom pagination, modern + menu, AJAX Add/Edit/Delete confirmation modals and inline errors/toasts. No top filter toolbar.
- `app/Http/Controllers/AreaController.php`: read-only JSON refresh and validated AJAX create/update/delete; existing PUT/DELETE routes have no bound model ID, so resolve validated posted ID; preserve original `create_by` on edits, properly ignore own name on unique validation, avoid `DB::rollback()` without a transaction. Delete is permission-gated and uses locked row plus the existing fail-closed `SafeMasterRecordDeletion` guard expanded to `areas/area_id`, protecting linked business records. Previous legacy Delete modal pointed incorrectly to `user.destroy`; no such route is exposed now.
- `tests/Unit/AreaDirectoryModernizationContractTest.php`: three focused source contracts including Area controls and font/stripe parity on other two pages. New tests have **not yet been executed locally**.
- `AGENTS.md`: permanent directory style standard now explicitly includes **14px data, 13px headings, striped rows**, cell borders, column-heading filters, footer-height card, modern modals/action menu.
- **No migrations, new tables, unrelated page changes, test-data deletions or production acceptance claimed**. M03 Labour CP remains ON HOLD. Older Project, Sector, master-deletion contract tests are owner PASS; these scoped visual changes do not require repeating them unless the new test identifies a regression.

**Owner focused gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=AreaDirectoryModernizationContractTest
```
Target **3 tests PASS**, pending owner verification. Browser: hard-refresh `/admin/project` and `/admin/zone` only for **font and row striping**; then test `/admin/area` column-heading filters, alternating rows, table borders, card height, bottom pagination, Add/Edit modal and confirmation Cancel. Perform actual area create/update/delete **only on disposable local records**; linked area delete must return error without removing data. The separate Project/Sector Delete browser acceptance remains pending. Labour CP ON HOLD.

---

# 2026-11-25 — Project / Sector modernization contract tests OWNER PASS

**Owner-confirmed terminal results after pull to `6da60d37`:** `ProjectDirectoryModernizationContractTest` **4 PASS / 67 assertions**; `SectorDirectoryModernizationContractTest` **2 PASS / 43 assertions**. Previously verified `SafeMasterDeletionContractTest` **2 PASS / 36 assertions** and `php artisan view:cache` **PASS**. No repeat of these accepted checks is required without relevant source changes.

**Remaining focused browser acceptance:** On `/admin/project` and `/admin/zone`, confirm shared modern `+` row menu shows Edit and Delete only with the corresponding permission; Delete confirmation/cancel works, AJAX failure leaves row intact, known linked record is rejected without losing any linked data, and only genuinely unlinked **disposable local test** records can be deleted and refreshed. Visual acceptance includes CR/DR-style heading filters, full-height card to footer, vertical cell borders, 13px data / 12px column headings, and bottom pagination. **This browser acceptance has not been supplied yet**; do not claim it PASS. No actual records were deleted by the verification results.

**Other scope:** M03 Labour CP remains ON HOLD; previously closed milestones remain closed.

---

# 2026-11-25 — Project/Sector modernization contract assertion-only repair

**Owner terminal:** `php artisan view:cache` PASS; `SafeMasterDeletionContractTest` **2 PASS / 36 assertions**. `ProjectDirectoryModernizationContractTest` 2 PASS, 1 FAIL and 1 warning; `SectorDirectoryModernizationContractTest` 1 PASS, 1 FAIL. Both failures came from double-quoted PHP test expectation strings interpolating `$id` to empty, not from the Delete controller implementations. Project test also emitted an undefined `$control` warning in its jQuery source assertion. All three expectations are now single-quoted with escaped interior delimiters where required. **No application code, permissions, migrations or data changed.**

**Only tests needing a rerun:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ProjectDirectoryModernizationContractTest
php artisan test --filter=SectorDirectoryModernizationContractTest
```
Expected **4/4 Project** and **2/2 Sector** contract tests; new revision pending owner verification. `view:cache` and `SafeMasterDeletionContractTest` already PASS; do not repeat. Browser Delete permission/confirmation/linked-record safety checks remain pending using **only disposable local test records**. M03 Labour CP ON HOLD.

---

# 2026-11-25 — Project & Sector Delete actions restored with dependency safety (OWNER VERIFICATION PENDING)

Owner noticed **Delete disappeared** from both modern `/admin/project` and `/admin/zone` listings. Historical Delete buttons used the wrong `user.destroy` route, while both master controllers had nonfunctional Delete stubs; previous modernization hid these actions instead of replacing them. Owner requires normal permission-scoped actions.

**Implementation delivered:**
- Both listings now include **Edit and Delete inside the existing shared modern `+` action menu**. Delete is visible only under its independent `delete project` / `delete sector` role permission; Edit remains independent. Confirmation modals name the selected record, use jQuery AJAX, show server-side errors in the modal/toast and refresh the current directory without full page reload after successful deletion.
- `ProjectController::destroy(Request $request)` and `ZoneController::destroy(Request $request)` now validate an actual posted positive ID (routes have no model-bound `{project}`/`{zone}` segment), lock that master row inside a transaction and call `App\Support\SafeMasterRecordDeletion::assertUnreferenced`. Only then is the **single unreferenced master row** deleted. Referentially linked rows remain untouched.
- The guard examines the current configured MySQL `information_schema.COLUMNS` for historical `project_id`/`town_id` or `zone_id`/`sector_id` references and `information_schema.KEY_COLUMN_USAGE` for explicitly declared foreign keys with alternate column names. Every discovered table is checked for actual referencing records; if any is linked, deletion fails **409** with a clear message. Unknown database drivers, missing metadata/verification, unexpected DB failures and unrecognized target tables fail closed, without cascade or detaching relationships. SQL/driver exception details are not displayed to users. No DB schema change or migration.
- Focused tests updated: `ProjectDirectoryModernizationContractTest`, `SectorDirectoryModernizationContractTest` now expect permission-gated Delete; new `SafeMasterDeletionContractTest` guards no cross-user deletion, parent row locks, dependency check and safe UI. **Tests not yet owner run.** No existing data deleted by this implementation task.

**Owner local gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=ProjectDirectoryModernizationContractTest
php artisan test --filter=SectorDirectoryModernizationContractTest
php artisan test --filter=SafeMasterDeletionContractTest
```
**Targeted browser:** Open Project/Sector list with a role having Delete access; open each row's `+` menu and confirm Edit + Delete display. Cancel confirmation without a write. Try deleting a **known linked disposable test record** and verify 409 with record still present, then delete a genuinely unlinked disposable Sector to verify success/list refresh. Avoid deleting the six working Projects or any populated Sector. If required, a genuinely unlinked Project can be tested only in a disposable local database. No other milestone tests should be rerun. M03 Labour CP remains ON HOLD.

---

# 2026-11-25 — Sectors List modernization delivered (owner verification pending)

**Owner requested:** Modernize \`/admin/zone\` Sectors List using the **approved latest Project List / CR-DR directory standard** without repeating old generic top search or short-height table.

**Implementation:** 
- Replaced \`resources/views/admin/zone/index.blade.php\` legacy DataTables/export/header buttons/stripe styling with blue-accent full-height card, **13px body / 12px column heading** typography, horizontal and vertical cell borders, first-paint skeleton rows, and **only per-column heading filters** (ID/name text, Status dropdown, Created date range, all headings Sort Asc/Desc/Clear via shared \`$.financeVoucherComponents.createFilter({kind:'heading'})\`). No top search toolbar. Scrollable table area and **bottom-anchored pagination and reset** use shared \`$.blueVoucherPagination\`.
- Modern \`+\` row action menu via \`$.blueActionMenu.enhance\` for permitted Edit only. Add/Edit modal uses jQuery AJAX, inline 422 validation + toast and list JSON refresh without full reload. Existing \`read/create/update sector\` permissions are retained.
- \`app/Http/Controllers/ZoneController.php\` now resolves the real sector by posted ID on \`PUT /admin/zone\` (route has no \`{zone}\` segment); validates name uniqueness with own-record ignore, status, preserves original \`create_by\`, and provides safe JSON success/errors. Previous code tried invalid \`DB::rollback()\` without starting a transaction.
- **Safety**: Removed legacy Delete button: it was pointing to \`user.destroy\` and \`ZoneController::destroy\` was a no-op. The remaining DELETE route fails closed with 409; no physical deletion, new table, schema change, permission grant or data cleanup. A real deletion workflow would require separate explicit approval.
- Added \`tests/Unit/SectorDirectoryModernizationContractTest.php\` with 2 focused guards for approved design, exact permission routes, safe form behavior and no accidental deletion. **Not yet run on owner's local machine.** Previous Project List and milestone tests are not reopened. M03 Labour CP remains ON HOLD.

**Only new local gate:**
\`\`\`powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=SectorDirectoryModernizationContractTest
\`\`\`

**Browser:** Ctrl+F5 \`/admin/zone\`; verify heading filter popup on Sector Name, Status, Created; vertical borders; card reaches footer; 13px table font; bottom pagination; plus/Edit menu; Add/Edit AJAX modal validation and save on **disposable test sector**. New code/browser not yet owner accepted. No migrations.

---
# 2026-11-25 — Project List column borders corrected (owner verification pending)

Owner identified missing vertical column borders in the modern Project List table. Added **Project-only** scoped CSS in `resources/views/admin/projects/index.blade.php`: subtle right-side borders for header cells and body cells, retained horizontal row borders, and omitted outermost duplicate edge. Explicit `!important` prevents global finance/table styles from removing these separators. All CR/DR-style heading filters, full-height card and bottom pagination remain unchanged. Added targeted regression `test_project_table_has_visible_column_separators_without_changing_other_pages` to `ProjectDirectoryModernizationContractTest.php`. No business logic, data, permissions or migrations changed.

**Owner gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=ProjectDirectoryModernizationContractTest
```
Browser: Ctrl+F5 `/admin/project`; confirm subtle vertical lines across all header/body columns while heading filters, + action and full-height card remain intact. New test now expected **4 PASS**, pending owner execution. M03 Labour CP ON HOLD.

---

# 2026-11-25 — Project List CR/DR UI parity correction (owner browser pending)

**Owner screenshot/feedback:** The first Project List modernization still used a top-level search/status toolbar, and its table card stopped directly under six rows rather than reaching the application footer. The explicitly required standard is CR/DR-style **per-column heading filters** and a **full-height directory card**, and applies to all subsequently modernized listing pages.

**Correction implemented:** `resources/views/admin/projects/index.blade.php` removes the top filter/search toolbar. Every actual data heading (`#`, Project, Code, Address/Location, Project Dates, Corner/Facing, Status and Created) now has its own trigger opening the **existing shared** `$.financeVoucherComponents.createFilter({kind:'heading'})` popup. Text fields have live search, Status has Active/Inactive selector, date columns have From/To range, every heading has ascending/descending sorting and Clear. Filters can be combined; reset and page-size controls remain in the **bottom pagination footer only**. The table card is a flex child filling the viewport between heading and footer, with internal scrolling and pagination anchored at the bottom. Kept first-paint skeleton and shared plus action menu, AJAX project form, permission checks and project charge history unchanged. No new tables, migrations or business data changes.

**Regression:** Updated `tests/Unit/ProjectDirectoryModernizationContractTest.php` to require heading filters, shared popover and full-height card and to reject the former top toolbar. `AGENTS.md` now explicitly locks this CR/DR directory design rule for **future** pages so this regression is not repeated. New batch is **not yet locally verified**.

**Focused owner gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=ProjectDirectoryModernizationContractTest
```
Browser: hard-refresh `/admin/project`, confirm no top filters; clicking Project, Code, Status and Created heading arrows opens CR/DR-style search/selection/date-range popover with sort/clear; card/table bottom pagination sits directly above the app footer even with six records; modern plus/Edit and AJAX form work as before. Do not rerun unrelated milestones. **M03 Labour CP ON HOLD**.

---

# 2026-11-25 — Project modernization contract assertion repair

**Owner verification:** \`php artisan view:cache\` PASS. \`ProjectDirectoryModernizationContractTest\`: **2 PASS / 1 FAIL (35 assertions)**; failed case \`project_index_provides_authorized_read_only_json_refresh\`. Root cause is test-source comparison only: PHP double-quoted string interpolated \`$rows\` to empty before comparison, despite controller containing the correct \`'data' => $rows\` expression. Repaired both the JSON-response and \`'projectRows' => $rows\` checks using PHP single-quoted strings with escaped delimiters. **No application, database, migration, project records, permissions or UI changes** in this repair.

**Only pending terminal gate:**
\`\`\`powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ProjectDirectoryModernizationContractTest
\`\`\`
Target **3 PASS**; not yet owner verified. \`view:cache\` already PASS and does not need repeating. Focused Project List browser acceptance remains pending. M03 Labour CP ON HOLD.

---

# 2026-11-25 — Project List modern UI delivered (OWNER VERIFICATION PENDING)

**Owner request:** Modernize only the legacy \`/admin/project\` Project List, one page at a time. User screenshot showed old DataTables export toolbar, legacy table/striped styles and direct Edit/Delete buttons. Labour Payment CP remains explicitly ON HOLD.

**Implementation:**
- \`resources/views/admin/projects/index.blade.php\`: replaced legacy DataTables page with the same compact BlueMarketing voucher-directory visual grammar used by Role/Finance: blue-accent card, small heading, quick search, independent active/inactive and rows-per-page filters, column sort, summary and shared \`$.blueVoucherPagination\`, first-paint skeleton, blue badges, and shared \`$.blueActionMenu.enhance\` on per-row Edit.
- Replaced legacy add/edit modal UI with a responsive modern form, jQuery AJAX + FormData (optional logo), inline validation, toast notifications, submit loading state, and same-table JSON refresh without page reload. Existing project setup fields, permission-scoped Create/Edit, project code, location, opening/closing dates, corner/facing percent and effective-dated charge revision are preserved.
- **Safety:** Removed the old Project listing's Delete button because its modal erroneously submitted to \`user.destroy\`, while \`ProjectController::destroy()\` is empty. Do not expose an inoperative/destructive project Delete action until an explicit safe project lifecycle and approval is designed. No actual project delete implemented.
- \`app/Http/Controllers/ProjectController.php\`: added read-permission-protected JSON list response for same-page reload and AJAX success/validation responses. Fixed actual Project Edit resolution: existing \`PUT /admin/project\` route has no \`{project}\` segment, so the prior \`Project $project\` signature was not an actual bound entity. Explicitly validate request ID and \`findOrFail\`; **retain existing row lock, revision history and accounting safety**.
- \`tests/Unit/ProjectDirectoryModernizationContractTest.php\`: three narrowly targeted source contract cases covering first paint, shared components, AJAX form and charge revision safety, exact CRUD rights and disabled unsafe deletion. New tests **not yet owner-executed**.
- **No migrations, tables, background jobs, project data updates, actual Delete implementation or changes to other pages.** Previous M01/M02/M04/M05/M06 acceptance remains closed; M03 Labour CP ON HOLD.

**Owner focused verification (only newly changed Project page):**
\`\`\`powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=ProjectDirectoryModernizationContractTest
\`\`\`
**Browser:** Hard-refresh \`/admin/project\`: skeleton -> modern table and action '+'; Search/status filter/page size and pagination work; Edit opens populated modal and **save unchanged** refreshes list via AJAX; verify editing address/status with disposable local project. Test changed corner/facing rate only on disposable local project with legitimate effective date; do not alter real accounting rates for UI smoke. New Project Create requires existing system account mappings, so do not create on live data. Inspect a validation failure (required project name/address) -> inline/toast not full page. No need to rerun previous milestone browser tests.

---
# 2026-11-25 — Role list first-paint legacy action flicker FIX (browser gate pending)

**Owner screenshots** of `/admin/role` show server-rendered legacy **Edit / Archive** buttons before jQuery initialization, which later rewrites the table and `$.blueActionMenu.enhance` converts them into the correct modern action button. This was a first-paint SSR→jQuery visual flash, **not a permission backend failure**.

**Fix delivered:** `resources/views/admin/role.blade.php` no longer renders the legacy action buttons/role records in the initial `roleRows` tbody. It renders 5 compact field-shaped skeleton rows while the page initializes, then the existing jQuery `render()` replaces them with the same final client table, pagination, guard filters and `$.blueActionMenu.enhance`. `aria-busy` becomes false when rendering completes. Skeleton animation respects reduced-motion. No permissions, data, DB tables, migrations, role controller, role action endpoints or non-role UI behavior changed.

**Regression:** `RoleManagementModernizationTest` has a new test ensuring initial skeleton rather than legacy server-side row actions, and the modern action menu enhancement remains. Not yet owner-verified.

**Only new gates:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan view:cache
php artisan test --filter=RoleManagementModernizationTest
```
**One focused browser test:** Hard-refresh `/admin/role` (Ctrl+F5), preferably with DevTools Network throttled. From first paint through page ready, only table skeleton→modern menu should appear; no transient Edit/Archive pair. Check action menu still opens Edit and Archive as permitted. Previously accepted M02/M06 suites are not reopened. **M03 Labour CP stays ON HOLD**.

---

# 2026-11-25 — M02 Roles & Permissions ACCEPTED / CLOSED

**Final owner confirmation:** `Milestone02BookingLabourPermissionsContractTest` **6 PASS / 95 assertions** on `upgrade/laravel-framework` after pull to `d6e52f16`. Owner also explicitly confirmed all five M02 cross-module browser permission matrices PASS: Booking independent CRUD / Price Update; Leads independent CRUD / assignment; Labour Master vs Attendance; Accounting read-only Create/Update denial; and Role Management toggles affecting sidebar, buttons and direct endpoints. Earlier M02 Stock, Employee Tasks, Users and finance permission tests and browser checks were previously accepted. **M02 scope is ACCEPTED/CLOSED for the locally verified owner workflow; do not repeat browser or automated tests without related changes.**

**Scope qualification:** The owner has not separately pasted migration status of the three M02 permission-only migrations in this close-out response. This local acceptance does not establish production deployment or universal endpoint exhaustiveness. No code or database migration has been changed in this acceptance commit.

**Current roadmap:** M01 CLOSED; M02 CLOSED; M04 CLOSED; M05 CLOSED; M06 CLOSED. **M03 Labour Payment CP browser acceptance remains ON HOLD**; all other reported M03 browser gates accepted. Do not remove or bypass this hold.

---

# 2026-11-25 — M02 permission browser acceptance OWNER PASS

Owner explicitly confirms **all final M02 browser matrices PASS**: independent Booking CRUD vs Price Update; Lead CRUD vs Assign Lead; Labour Master vs Attendance; Accounting read-only Create/Update denial; and Roles ON/OFF controlling sidebar, action buttons and direct API endpoints. These browser checks are **accepted and must not be repeated** without a relevant regression.

The latest M02 Booking/Labour/Attendance/Lead permission migration + targeted terminal suite in `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md` was previously recorded as pending; no corresponding terminal results are in the owner's current thread, so **M02 browser acceptance CLOSED; terminal sign-off remains unverified**. M01/M04/M05/M06 remain CLOSED; M03 Labour CP remains ON HOLD. Do not conflate accepted browser results with terminal results or add redundant browser gates.

---

# 2026-11-25 — MILESTONE 06 ACTIVITY AUDIT: ACCEPTED / CLOSED

**Final owner sign-off:** `Milestone06CloseoutScopeTest` **4 PASS / 29 assertions**. All four release invariants passed: authenticated admin/mobile/finance HTTP middleware scope, no mandatory/automatic cron or background auditing, read-only retention diagnostics without automatic deletion, and presence of CRM/transaction rollback regression coverage.

**Previously owner-verified M06 acceptance (do not re-run without a related change):**
- `ActivityAuditAuthenticatedApiTest`: **4 PASS / 29 assertions**, including the real `MobileCrmController::store` action, actor attribution and lead+assignment creation in isolated test SQLite.
- `Milestone06ActivityAuditContractTest`: **20 PASS / 232 assertions**.
- `ActivityAuditTransactionBoundaryTest`: **8 PASS / 25 assertions**.
- `ActivityAuditMysqlTriggerRollbackTest`: **2 PASS / 10 assertions** on existing local MySQL, including committed/rolled-back trigger impacts.
- `BackgroundActivityAuditTest`: **5 PASS / 15 assertions** for the opt-in utility, **not required for M06 release**.
- `activity-audit:health --strict`: **PASS**, 129/129 applicable triggers; 0 missing/invalid/skipped/nontransactional, 0 missing audit query indexes, and 0 orphan/stale impacts.
- All requested M06 browser tests: **owner-confirmed PASS**.

**Release scope decision:** Milestone 06 covers **authenticated user-driven HTTP mutations** (admin, mobile and finance) with actor/route/transaction-linked audit evidence. `BackgroundActivityAudit` remains an optional unactivated utility; no cron or queue integration is required, scheduled or enabled. Retention output is observation-only; **no automated deletion or archival**. Any new background scope or retention policy is a separate future decision. No further M06 tests, migrations, UI changes or implementation are required to mark the agreed local milestone accepted.

**Status:** M06 **CLOSED / ACCEPTED (local owner acceptance)** on 2026-11-25. This records local tests and browser approval, **not a production-deployment or independent live-server verification claim**. M03 Labour CP remains ON HOLD.

---

# 2026-11-25 — M06 scope finalized: authenticated user actions only; close-out regression pending

**Owner-verified acceptance:** `ActivityAuditAuthenticatedApiTest` **4 PASS / 29 assertions**, including real `MobileCrmController::store` using in-memory SQLite, actor identity, lead assignment and row/SQL impacts. `Milestone06ActivityAuditContractTest` **20 PASS / 232 assertions**; `ActivityAuditTransactionBoundaryTest` 8 PASS / 25 assertions; `BackgroundActivityAuditTest` 5 PASS / 15 assertions (utility only, not required); real MySQL trigger rollback/commit 2 PASS / 10 assertions; strict MySQL audit health PASS with 129/129 triggers, 0 missing/invalid/nontransactional/skipped, 0 missing query indexes and 0 stale/orphan impacts. Owner confirmed all requested browser tests PASS.

**Agreed M06 release scope:** User-driven authenticated admin, mobile and finance HTTP writes recorded by `RecordActivityAudit` and transactional triggers. **Cron, scheduled jobs, queue processing and background/CLI attribution are NOT M06 requirements.** No scheduled jobs have been activated, and optional `BackgroundActivityAudit` remains unreferenced/unused (not integrated with existing commands). Do not install or activate cron jobs in the name of M06. Health's 90-day counters are **observation only**; no auto-prune, no deletion, no archive and no retention schedule. Any future background integration or deletion/archival policy must be a separate approved requirement, not an M06 blocker. M03 Labour CP ON HOLD.

**New permanent regression guard:** `tests/Unit/Milestone06CloseoutScopeTest.php` checks four release invariants: admin/Sanctum-finance-mobile audit middleware, no required or scheduled background audit, no automated retention deletion, and retention of CRM/rollback integration tests. **New test not yet owner-verified.** No production application logic, persistent DB schema/migrations, finance posting, UI or installed job schedule changed.

**Final owner gate (only new suite):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=Milestone06CloseoutScopeTest
```
Expected **4 PASS**. On PASS, mark M06 **ACCEPTED/CLOSED** without rerunning previously verified gates. If one test fails, repair the narrow source-assertion or real scope drift before closure. This scoped M06 acceptance is not a claim that every possible future background job is audited or that production deployment/regression has been performed.

---

# 2026-11-25 — M06 real CRM audit: assert both non-trigger observation types (owner gate pending)

**Owner results:** `Milestone06ActivityAuditContractTest` **20 PASS / 232 assertions**. `ActivityAuditAuthenticatedApiTest` **3 PASS, 1 FAIL / 26 assertions**. The real `MobileCrmController::store` request returned success, created one lead and one lead-user assignment, and its actor ID, route and action checks passed. The final assertion expected only one `leads` impact but there were **two**. On isolated SQLite (no installed MySQL triggers), `ActivityAuditCapture` records both `eloquent_row` (model identity/allowlisted values) and `sql_statement` (table-level observed write) for one lead insert. These are distinct capture evidence, not two lead rows. Updated test to require **exactly one of each**, verify the Eloquent record ID and SQL statement count. No production controller, business data, local database or migrations changed.

**Only failed-suite retest:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditAuthenticatedApiTest
```
Target 4 PASS; new assertion is not yet locally verified. Do not repeat accepted contract, strict health, browser or background gates. This tests real CRM controller logic in SQLite but uses mocked permission decision; genuine permission/project browser acceptance remains separate.

---

# 2026-11-25 — M06 real CRM controller test: complete isolated leads fixture columns

**Owner result:** `ActivityAuditAuthenticatedApiTest` **3 PASS, 1 FAIL (17 assertions)**. The failing real `MobileCrmController::store` case returned 500 because its in-memory SQLite `leads` fixture did not have the `gender` field. The controller always inserts explicit nullable values for `gender`, `area_id`, `type`, `business`, `designation`, `zone_id`, `home_address`, and `office_address` even when not provided in the POST body. All eight columns have now been added to the isolated fixture so the next run doesn't uncover the same missing-column error one field at a time. The production CRM controller and permanent MySQL schema were not changed.

`Milestone06ActivityAuditContractTest` **20 PASS / 232 assertions** on this owner gate; strict audit health and previously accepted tests remain PASS.

**Owner gate — only failed feature suite:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditAuthenticatedApiTest
```
Target **4 PASS**, pending owner execution. No migrations, MySQL data updates, or browser retesting required.

---

# 2026-11-25 — M06 20/20 contract gate owner PASS; real CRM controller audit test added

**Owner-verified:** `Milestone06ActivityAuditContractTest` **20 PASS / 229 assertions**; read-only strict audit-health PASS with 129/129 valid triggers, 0 missing audit indexes, 0 orphan impacts and 0 older-than-90-days events/impacts. Owner previously accepted browser UI, 3/3 Sanctum API middleware tests, 5/5 background audit tests, 8/8 transaction-boundary tests, and 2/2 real local MySQL rollback/commit tests. These gates should not be unnecessarily rerun.

**New verification code:** `tests/Feature/ActivityAuditAuthenticatedApiTest.php` now adds a **fourth case** that invokes the real `MobileCrmController::store` action behind the exact same Sanctum auth + Activity Audit middleware chain using an isolated in-memory SQLite fixture. It creates a test-only project and actor, mocks only the actor's authorization/role checks, sends a legitimate CRM lead creation payload and checks actual `leads` and `lead_user` records, creator ID and corresponding `activity_audits` / `activity_audit_impacts` row. No actual local MySQL CRM data, database migration, or persistent tables touched. This tests the actual business controller, not a mocked handler; the permission decision itself is isolated and is already covered separately by authorization gates. New structural assertions guard the case. This test change is **not yet locally verified**.

**Owner new gate only:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditAuthenticatedApiTest
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Expected **4 API feature tests** and **20 contract tests** (with additional assertions). Any new failure should be fixed in code without touching live/persistent business data. No schema or browser changes.

**Remaining M06:** selection/integration of any real background jobs with proven initiating user ID (generic opt-in runner already accepted), explicit non-destructive retention policy decision, and final regression/close-out. Labour CP stays ON HOLD.

---

# 2026-11-25 — M06 retention/index health PASS; assertion quote repair pending local test

**Owner verification:** `activity-audit:health --strict` **PASS** on existing MySQL DB. Missing audit query indexes **0**; expected triggers **129**, missing **0**, invalid definitions **0**, nontransactional engines **0**, skipped tables **0**, old unlinked snapshots **0**, missing-parent references **0**; older-than-90-days event/impact counts both **0**. This health gate is accepted and does not need to be rerun. `Milestone06ActivityAuditContractTest`: **19 PASS, 1 FAIL (218 assertions)** solely because a test expectation for `'SEQ_IN_INDEX'` included literal backslashes (`"\\'SEQ_IN_INDEX\\'"`). Actual code contains normal single quotes. Changed the expectation to `"'SEQ_IN_INDEX'"`. No application logic, migration, audit evidence or database changes.

**Only local follow-up gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Expected **20 PASS**, but not yet owner verified. Do not rerun already accepted health, API, UI, MySQL rollback, or background tests for this assertion-only change.

**Remaining M06:** Real CRM controller end-to-end API audit test (existing safe local data only), explicit integration of selected background jobs only with real actor attribution, and retention decision (no automatic deletion); final release acceptance. Labour CP ON HOLD.

---

# 2026-11-25 — M06 API audit 3/3 PASS; read-only retention and index diagnostics batch

**Owner-verified:** `ActivityAuditAuthenticatedApiTest` **3 PASS / 16 assertions**. Earlier M06 contract suite **19 PASS / 216 assertions**, background audit suite 5 PASS / 15 assertions, real MySQL rollback/commit 2 PASS / 10 assertions, SQLite transaction suite 8 PASS / 25 assertions, strict MySQL trigger health 129/129 and owner-confirmed browser tests PASS. Accepted gates should not be repeated unless their underlying implementation changes.

**New implementation:** Extended the existing read-only `activity-audit:health` command, without new tables or migrations. It now counts activity events and impact rows older than 90 days **for planning purposes only**, never deleting or archiving evidence. On MySQL, it inspects `information_schema.STATISTICS` and validates the six index leading-column sequences needed for actor/route/date audit lookups, row impact correlation, source record lookup and request-token linking. It checks real metadata rather than assuming migration filenames imply indexes were installed. `--strict` fails if required indexes are absent, while non-strict warns; output includes `Missing audit query indexes: N`. Added a focused source-contract unit test to catch loss of these checks or introduction of automatic deletes. No controller changes, live business writes, schema updates or retention policy implementation.

**Owner new gate (no migrations):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health --strict
```
Expected 20 contract tests and strict health PASS with `Missing audit query indexes: 0`. **Not yet owner-verified.** If index issues appear, investigate first; do not run automatic migrations/DDL. Retention must be decided explicitly before any deletion or archival action. Real mobile CRM lead-write through production controller and onboarding specific actor-attributed background jobs still pending. M06 stays IN PROGRESS; Labour CP remains ON HOLD.

---

# 2026-11-25 — M06 authenticated API test fixture timestamps repair (owner re-test pending)

**Owner verification:** `Milestone06ActivityAuditContractTest` **19 PASS / 216 assertions**. `ActivityAuditAuthenticatedApiTest` had **1 PASS / 2 FAIL**: unauthorized API mutation correctly rejected, but two authenticated cases failed during setup because the temporary SQLite `users` fixture lacked `created_at` and `updated_at` columns automatically written by the actual `App\\Models\\User` Eloquent model. This is a **test-only schema fixture error**, not evidence that application MySQL users schema is incorrect.

**Fix pushed:** Added `$table->timestamps()` to the in-memory SQLite user fixture. No application model, API route, permission, MySQL table, migration, or persistent database changes. Existing 19 contract tests already PASS; only the failed API feature suite requires repeat:

```powershell
cd C:\\laragon\\www\\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditAuthenticatedApiTest
```
Expected **3 PASS** (pending owner's local execution). If a new failure is exposed after timestamp insert succeeds, fix precisely that failure. Existing background, finance, browser and MySQL rollback acceptance remain complete; do not retest them. M06 stays IN PROGRESS.

---

# 2026-11-25 — M06 background batch accepted; Sanctum API audit middleware integration gate added (pending local execution)

**Owner-verified:** `Milestone06ActivityAuditContractTest` **18 PASS / 208 assertions**; `BackgroundActivityAuditTest` **5 PASS / 15 assertions**; earlier `ActivityAuditTransactionBoundaryTest` 8 PASS / 25 assertions, real MySQL rollback/commit 2 PASS / 10 assertions, strict audit-health 129/129 valid installed triggers, and owner confirms browser tests PASS. These established checks do not need repeated regression unless new code changes affect them.

**This batch:** Added `tests/Feature/ActivityAuditAuthenticatedApiTest.php`, an isolated SQLite/HTTP request-level integration test. It uses a test-only API handler protected by the **same `api` + `auth:sanctum` + `RecordActivityAudit` middleware pipeline** as mobile authenticated routes. Three cases: Sanctum-authenticated mutation records the actual initiating user ID and SQL table impact; anonymous mutation is rejected (401) with no business write or audit; authenticated read-only POST returns success without generating an audit record. The fake test handler is intentionally **not** a claim that real Mobile CRM lead creation/validation has passed; actual `/api/v1/mobile/crm/leads` controller write still needs a dedicated acceptance/smoke on a testing account. Unit `Milestone06ActivityAuditContractTest` adds a source-level guard for this API feature test. This is testing-only code; no main application code, local database/table/migration, finance logic, or permission grants changed.

**Owner new local gate only:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditAuthenticatedApiTest
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Expected 3 new API feature tests and 19 contract tests; **not yet owner-verified**.

**Remaining M06:** actual mobile CRM end-to-end write with existing permission/project constraints, opt-in job integrations where initiating actor ID is proven, data-retention/performance policy without destructive default, final regression. Labour CP remains ON HOLD.

---

# 2026-11-25 — M06 background audit 5/5 PASS; contract string interpolation fixed

**Owner test results:** `BackgroundActivityAuditTest` **5 PASS / 15 assertions**. `Milestone06ActivityAuditContractTest` had **17 PASS, 1 FAIL (196 assertions)**. The only failed assertion was source comparison incorrectly written as PHP double-quoted string containing `$actorId`, which PHP interpolated into an empty string. Same method also had `$token` in a double-quoted assertion, so both expectations were converted to literal single-quoted PHP strings. No application/finance/audit runner change, no migration, no new table. Owner follow-up gate is contract-only.

```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=Milestone06ActivityAuditContractTest
```

Expected 18 PASS; unverified until owner runs. Background integration 5/5 PASS is already accepted; do not rerun. M06 remains IN PROGRESS for actual job opt-in integration, authenticated mobile API acceptance, retention/performance.

---

# 2026-11-25 — M06 terminal/browser owner PASS; explicit background mutation auditing implementation (local verification pending)

**Owner acceptance:** `ActivityAuditTransactionBoundaryTest` 8 PASS / 25 assertions, `Milestone06ActivityAuditContractTest` 17 PASS / 195 assertions; owner additionally reports all requested M06 browser tests PASS. Previously accepted `ActivityAuditMysqlTriggerRollbackTest` 2 PASS / 10 assertions and strict audit-health 129/129 installed valid InnoDB triggers with no missing/skipped tables. Do not repeat accepted tests or browser gates.

**New implementation:** `app/Support/Audit/BackgroundActivityAudit.php` adds an *opt-in* service for manually selected queue jobs, workers and Artisan operations, requiring explicit authenticated initiating **user ID** and a short allowlisted source identifier. It verifies the user exists and requires ownership of the outer database transaction; failed jobs rollback transaction and database trigger impacts together. For success, it logs `action=JOB`, `route_name=background:<source>`, and correlated allowlisted SQL/Eloquent/transactional-trigger impacts to **existing** `activity_audits` and `activity_audit_impacts` tables. Read-only work creates no audit event; unknown actors and already-open outer transactions fail closed. The original job exception is never swallowed or retried by the recorder. Audit persistence errors are logged without rerunning a committed business mutation. It clears the MySQL session token in `finally`. **No automatic attribution of anonymous cron jobs and no globally enabled write hooks.** Existing jobs must explicitly opt in only once an initiating actor is known; no job was silently changed. No new database/table/migration and no changes to finance posting, roles, permissions, or Labour CP.

**New regression:** `tests/Feature/BackgroundActivityAuditTest.php` covers five isolated SQLite scenarios: explicit actor attribution after commit, complete rollback with exception, read-only no-op, rejected unknown actor, and refused nesting in existing transactions. `Milestone06ActivityAuditContractTest.php` adds a source-level guard for the opt-in runner.

**Owner local verification:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=BackgroundActivityAuditTest
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Target 5 new integration tests and 18 contract tests; **not yet owner-verified**. No migration or browser UI testing for this batch.

**Still pending M06:** a real authenticated mobile API mutation with actor visible in the audit view (owner browser acceptance was reported generically, but not explicitly as this route); explicit selection/onboarding of specific asynchronous jobs when initiating user identity can be proven; audit retention/performance policy, no delete-by-default, and full regression sign-off. Labour CP remains ON HOLD. M06 remains IN PROGRESS.

---

# 2026-11-25 — M06 real MySQL rollback owner PASS; exception-after-commit audit fix (new local gate pending)

**Owner-verified acceptance:** Existing local MySQL trigger `ActivityAuditMysqlTriggerRollbackTest` **2 PASS, 10 assertions**, showing rollback removes its trigger impact and commit retains its trigger impact until the test's token-scoped cleanup. `Milestone06ActivityAuditContractTest` **16 PASS, 189 assertions**. Earlier strict health also PASS: 129/129 installed, 0 invalid, 0 nontransactional engines, 0 missing, 0 skipped. No new database/table/trigger was required. These passed gates should not be re-requested.

**New implementation:** `RecordActivityAudit` previously let an uncaught controller exception bypass activity finalization entirely, even where an earlier transaction in the request had already committed. Middleware now catches that exception temporarily, finalizes audit observation using HTTP status 500, and **rethrows the identical original exception** after recording (so existing Laravel exception handling remains authoritative). If no business write was observed, the exception is still rethrown but no audit record is created. If all observed writes rolled back, no false audit record is created. It continues to clear MySQL audit session tokens and stop request listeners. Three isolated in-memory SQLite integration cases and one structural contract case were added. No business-table schema, finance posting, approval or Labour CP changes.

**New local verification:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditTransactionBoundaryTest
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Expected 8 feature tests and 17 contract tests. These new tests are **not yet owner-verified**, so do not claim them PASS. No migrations, new tables, MySQL probe re-run or browser UI tests required for this batch.

**Remaining M06:** Authenticated mobile app write end-to-end with actor identity; background/CLI job audit attribution and controlled scope; evidence retention/performance; full regression signoff. M03 Labour CP remains ON HOLD.

---

# 2026-11-25 — M06 MySQL rollback probe: fix PHPUnit missing connection configuration

**Owner result:** `Milestone06ActivityAuditContractTest` **16 PASS / 186 assertions**. Real MySQL rollback probe **2 SKIPPED / 0 assertions** with reason `Laravel MySQL driver configuration is missing`. The prior strict MySQL Audit Health verification remained fully PASS (129/129 valid triggers). Skipped tests are not accepted as rollback evidence.

**Root cause:** `phpunit.xml` forces SQLite and the PHPUnit bootstrapped test configuration can omit `database.connections.mysql` entirely, even though the normal app has a valid local MySQL connection. Reading local `.env` was successful; the extra assumption that the MySQL config entry must exist was wrong.

**Implemented fix:** `ActivityAuditMysqlTriggerRollbackTest` now assembles its **own named MySQL connection** directly from existing local `.env` (host, port, configured database, username, password, socket), and supplies standard Laravel charset/collation/prefix/strict/options defaults. It does not read or mutate the global default SQLite connection and requires an existing loopback local database, installed users trigger, users/status_id column, and impact table. Same-value status UPDATE is used for rollback/commit; only token-scoped unlinked test impact is deleted on teardown. No new DB, table, migration or trigger. Contract test extended for explicit connection setup. The new change has not been executed locally yet.

**Next owner command:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditMysqlTriggerRollbackTest
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Expected: 2 MySQL integration tests PASS (not skipped), 16 contract tests PASS. If connection errors occur, paste the exact error. Avoid rerunning previously accepted health/UI tests. M06 IN PROGRESS; mobile API end-to-end, background/CLI writes and retention/performance remain pending.

---

# 2026-11-25 — M06 fix: MySQL trigger integration test skipped due PHPUnit SQLite override

**Owner verified:** `Milestone06ActivityAuditContractTest` 16 tests PASS, 181 assertions. `activity-audit:health --strict` PASS: existing MySQL DB has 129 applicable triggers, 0 missing, 0 invalid definitions, 0 nontransactional engines, 0 skipped tables and 0 stale/unlinked audit snapshots. `ActivityAuditMysqlTriggerRollbackTest` had **2 SKIPPED / 0 assertions**, *not* PASS.

**Root cause:** `phpunit.xml` forces `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` for all tests; the first local MySQL probe attempted to use the PHPUnit-overridden connection configuration. Repaired the probe to read the **existing local `.env`** with `Dotenv::parse` and configure a separate named Laravel connection pointed to that same local MySQL database for just the probe; never alters the global PHPUnit database connection or the .env file. It checks a named DB and loopback host, forbids a DATABASE_URL shortcut, verifies the installed users trigger and existing audit table, does a same-value user status UPDATE, and deletes only its uniquely token-matched audit evidence. No new database, no new table, no migration, no trigger installation and no user status alteration. Explicit connection is disconnected after the test. Updated contract assertion guards the connection behavior.

**Owner local gate — no migration, existing local database only:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditMysqlTriggerRollbackTest
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Expected MySQL rollback **2 PASS** (not SKIPPED), and contract tests **16 PASS**. If MySQL tests still skip or fail, provide exact output. Continue to use `php artisan activity-audit:health --strict` for integrity checks; previous health gate was already accepted and need not be repeated for this test-only fix. M06 remains IN PROGRESS: authenticated mobile API end-to-end, background/CLI actor scope and retention/performance.

---

# 2026-11-25 — M06: owner-approved same-local-DB MySQL rollback test, no extra DB/table

**Owner instruction:** This development database is local testing data. Do not require a new test database or create any additional table. Replaced the previous opt-in fixture-based `ActivityAuditMysqlTriggerRollbackTest` with an in-place test of the **already-installed** `bm_audit_users_au` trigger against the configured local `mysql` connection. It refuses non-loopback database hosts. The existing lowest-ID user is updated with its **existing `status_id` value** (no actual state change). In one test the UPDATE executes inside an explicit rollback and the trigger snapshot must disappear; in another, the same-value UPDATE commits and produces a token-correlated `db_trigger_row` snapshot. After each test, only audit impacts matching its unique probe token, unattached activity_id, table name, operation and capture type are deleted; the session audit token is cleared. No database/table/trigger creation, no migration, no business row deletion, no finance posting changes. Existing `users` table and Activity Audit trigger are prerequisites. This is testing-only code and must not run against a remote DB host.

**Last owner-verified gate:** ActivityAuditTriggerDefinitionValidatorTest 5 PASS / 7 assertions; Milestone06ActivityAuditContractTest 15 PASS / 170 assertions; strict health PASS: 129/129 triggers, 0 invalid definitions, 0 nontransactional engines, 0 missing, 0 skipped. Previous SQLite transaction feature tests 5 PASS / 14 assertions. New MySQL same-DB test and updated contract assertion **not yet locally verified**.

**Owner verification (no migrations and no manual DB setup):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=ActivityAuditMysqlTriggerRollbackTest
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health --strict
```
No `AUDIT_MYSQL_TEST_DATABASE` environment variable required. The former isolated-empty-database instructions in the earlier history below are superseded and should NOT be followed. If the tests SKIP due to a nonlocal host or missing existing trigger/user, do not call that PASS. M06 remains in progress: genuine authenticated mobile-app write and background/CLI capture still pending.

---

# 2026-11-25 — M06 trigger definition owner gate PASS; opt-in isolated REAL MySQL rollback integration probe (not yet run)

**Owner verification:** `ActivityAuditTriggerDefinitionValidatorTest` **5/5 PASS (7 assertions)**, `Milestone06ActivityAuditContractTest` **15/15 PASS (170 assertions)**, and `activity-audit:health --strict` **PASS** on MySQL. The health output shows 6 activity events, 34 impacts, zero stale unlinked snapshots or missing-parent references, **129/129 named triggers**, **0 invalid trigger definitions**, **0 nontransactional/unknown engines**, **0 missing triggers**, and **0 skipped source tables**. This is verified source/database metadata coverage, not an actual MySQL rollback execution test.

**New code:** `tests/Feature/ActivityAuditMysqlTriggerRollbackTest.php` is a genuinely MySQL-backed, **opt-in** isolated integration test. It exercises real `AFTER INSERT` audit-trigger behavior during transaction rollback and commit, including token correlation and an allowlisted JSON snapshot. It only runs when `AUDIT_MYSQL_TEST_DATABASE` names an **existing EMPTY separate MySQL test schema**, and explicitly rejects the application's configured MySQL database or any test schema containing even one table. It temporarily creates two disposable fixture tables and one trigger **only in the empty separate test schema**, tests rollback and commit, then drops those fixtures in `tearDown`. No existing data or production application tables are modified; no new persistent table/migration. The probe verifies MySQL trigger atomicity using test fixtures, *not* live accounting rows. Added a source-level safety contract test.

**Regular regression (no separate MySQL test DB required):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health --strict
```
**Optional real MySQL transaction probe:** Create/select a genuinely separate **EMPTY local testing database** using your normal database administration tool (never use production or your current configured app database). Then, in PowerShell, replace the name below with that empty schema:
```powershell
$env:AUDIT_MYSQL_TEST_DATABASE = "blue_audit_isolated_test"
php artisan test --filter=ActivityAuditMysqlTriggerRollbackTest
Remove-Item Env:\AUDIT_MYSQL_TEST_DATABASE
```
If the env var is absent, tests will deliberately report SKIPPED; a skip does NOT prove MySQL rollback. If the test schema is the app schema or is nonempty, the test fails closed without changing existing tables. If MySQL test DB setup is unavailable, leave this gate pending rather than claiming success.

**Next remaining M06:** End-to-end mobile API write with authenticated employee-app actor, background/CLI audit attribution and scope, retention/performance strategy, exception/no-response gap, final acceptance. M03 Labour CP is still ON HOLD. Keep prior user-accepted browser/UI gates closed; M06 IN PROGRESS.

---

# 2026-11-25 — M06 owner verified 19 tests / 171 assertions; strict audit trigger definition + transactional-engine validation added

**Owner-proven prior gate:** `ActivityAuditTransactionBoundaryTest` **5/5 PASS (14 assertions)**, `Milestone06ActivityAuditContractTest` **14/14 PASS (157 assertions)**, strict MySQL health 129 expected audit triggers, 0 missing, 0 skipped, 0 orphan records or missing-parent references. That user-verified gate stands; do not repeat accepted browser checks.

**New code (owner verification pending):** `activity-audit:health --strict` no longer treats trigger *names* alone as proof of correctness. It inspects `information_schema.TRIGGERS` for actual target table, operation (INSERT/UPDATE/DELETE), AFTER timing, audit request token and activity-audit-impact row insertion; detects invalid definitions separately from missing trigger names. It also checks `information_schema.TABLES` to confirm `InnoDB` engine on audit tables and every audited source table, because durable transactional rollback needs transactional storage. Non-strict mode warns; strict mode fails on incorrect definitions and nontransactional/unknown engines. A pure `TriggerDefinitionValidator` allows independent negative-case tests. `ActivityAuditTriggerDefinitionValidatorTest` adds five metadata tests; `Milestone06ActivityAuditContractTest` adds one regression contract. **Read-only diagnostics only**: no schema, trigger, business, financial or accounting changes.

**Owner terminal gate, no migrations:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan test --filter=ActivityAuditTriggerDefinitionValidatorTest
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health --strict
```
Expect 5 new metadata tests and 15 contract tests; strict health will add `Invalid trigger definitions` and `Nontransactional/unknown engines` counts, ideally 0. If engine/trigger validation reports a problem, investigate rather than automatically modifying data or engine.

**Caveats:** Successful strict metadata validation does not itself execute a live MySQL rollback transaction; true trigger rollback integration and mobile API end-to-end still need isolated acceptance. Direct CLI/background actor identity, retention/performance, and exceptional no-response paths remain incomplete. Labour CP remains ON HOLD; M06 stays IN PROGRESS.

---

# 2026-11-25 — M06 rollback integration verified (16 tests / 162 assertions); error-response audit accuracy fix pending local tests

**Owner verification:** The newly added `ActivityAuditTransactionBoundaryTest` passed **3 tests / 9 assertions**; `Milestone06ActivityAuditContractTest` passed **13 tests / 153 assertions**. On MySQL `activity-audit:health --strict` PASS: 129/129 triggers installed, 0 missing, 0 skipped, 0 orphan trigger snapshots and 0 impacts missing their parent. Existing full-height CR/DR-style audit UI has already been accepted. Do not repeat accepted browser or earlier migration gates.

**New implemented reliability batch:** Corrected `RecordActivityAudit` guard that dropped **all HTTP 4xx/5xx responses**, even when a transaction had already committed a real business write and the controller returned a validation/error status afterwards. Middleware now records any *observed write evidence* alongside the **actual** response status; write-free failed requests remain unlogged. No change to authorization, response handling, finance posting, database schema or Labour CP. Added two isolated SQLite integration scenarios: (1) actual committed insert followed by HTTP 422 retains audit event/impact with status 422; (2) HTTP 422 without a write creates no audit. Existing three commit/rollback scenarios still run. Unit contract now protects these conditions.

**Owner local gate (no migrations):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan test --filter=ActivityAuditTransactionBoundaryTest
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health --strict
```
Expected **5 feature tests**, **14 unit contract tests**, and strict health PASS. This new batch has not been run on the owner's machine yet; do not claim acceptance until results received.

**Limitations:** A thrown exception that never yields an HTTP response still needs a separate exception-lifecycle capture strategy. Direct background/CLI writes lack authenticated actor context. True MySQL trigger rollback integration and authenticated mobile-app data-write acceptance are separate remaining gates. No new data retention policy has been activated. Milestone 06 remains IN PROGRESS.

---

# 2026-11-25 — M06 strict audit health fully PASS; transaction rollback integration batch (owner execution pending)

**Owner terminal verification:** Composite-key migration `2026_11_25_135000_audit_composite_primary_key_tables.php` completed; `Milestone06ActivityAuditContractTest` **12 PASS / 146 assertions**. `activity-audit:health --strict` reports 6 events, 34 impact rows, 0 orphaned snapshots, 0 missing parents, **129/129 expected triggers installed**, 0 missing triggers and **0 skipped tables**. Seven tables now use their real declared primary keys, with no surrogate IDs or business table/schema changes. These are user-verified results; do not repeat this accepted gate.

**Next implementation (unverified):** Fixed a request-level accuracy gap where `DB::listen` and Eloquent callbacks could accumulate SQL/model evidence before a transaction's rollback and then report it following a caught exception returning HTTP 200. `ActivityAuditCapture` now listens to `TransactionBeginning`, `TransactionCommitted` and `TransactionRolledBack`, saving a per-transaction evidence snapshot and restoring it upon rollback. Previously committed operations remain in scope if a later independent transaction rolls back. This is separate from the existing MySQL audit-row triggers, whose records are atomic within the business transaction. Introduced `tests/Feature/ActivityAuditTransactionBoundaryTest.php` using an **isolated in-memory SQLite database** and the actual `RecordActivityAudit` middleware for three cases: committed insert recorded, caught transaction rollback not logged as a successful write, and committed write before later rollback retained. Added targeted unit contract assertion.

**New local gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan test --filter=ActivityAuditTransactionBoundaryTest
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health --strict
```
No new migration, destructive command, or browser UI change. This integration test's SQLite coverage verifies request-level evidence handling, **not** real MySQL trigger rollback correctness; the live MySQL transaction-trigger path and mobile API end-to-end behavior require separate acceptance. Keep finance posting and Labour CP unchanged. M06 remains IN PROGRESS; future work includes background job/CLI actor identity, evidence retention, performance, and final integration signoff.

---

# 2026-11-25 — Milestone 06: owner strict audit-health PASS; composite primary-key row capture (new verification pending)

**Owner-verified M06 gate:** `Milestone06ActivityAuditContractTest` **11/11 PASS, 123 assertions**. `activity-audit:health` and `activity-audit:health --strict` both PASS on local MySQL: 6 activity events, 34 impact entries, **0 old unlinked snapshots**, **0 broken parent references**, **108/108 applicable installed triggers**, **0 missing**. Seven source/link tables were marked `SKIPPED (no id column)`; this was deliberately safe, not a migration failure.

**New implementation:** Additive migration `2026_11_25_135000_audit_composite_primary_key_tables.php` checks the 7 known finance/stock link and balance tables. It creates **transactional row triggers only if a declared MySQL PRIMARY KEY exists and every primary key component is on a restricted non-secret field allowlist**. For qualifying tables, `record_id` is a stable `pk:` SHA-256 of the composite key tuple, and the allowlisted primary-key fields plus non-sensitive numeric/status columns appear in before/after snapshots. No surrogate ID, business-table schema change, user-defined primary key, accounting writer change or invented identity is introduced. No verified primary key => table remains skipped and observed SQL is shown without claiming exact affected rows. Existing evidence and triggers remain untouched. Health command now distinguishes eligible composite primary keys from genuinely skipped source tables and expects their three triggers in strict checks.

**New owner verification (local DB only):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan migrate --path=database/migrations/2026_11_25_135000_audit_composite_primary_key_tables.php
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health --strict
```
Check the strict output's `COMPOSITE PRIMARY KEY`, `SKIPPED`, `Expected applicable triggers` and `Missing applicable triggers` lines. If one of the seven tables has no safe declared primary key, it **must remain skipped**; do not add an ID column or silently relax field restrictions. No new browser/UI test is needed for this migration. New migration has NOT been run on the owner's database, so new coverage is **implementation complete, owner verification pending**.

**Remaining milestone:** Sanctioned mobile/finance API end-to-end change test, real rollback/commit integration gate, deferred/background writer design, retention/performance and final signoff. Labour CP still ON HOLD, M06 still IN PROGRESS. Earlier accepted browser/UI and terminal gates should not be repeated unnecessarily.

---

# 2026-11-25 — M06 API contract PASS (10/111); non-destructive integrity and trigger-coverage command added

**Owner confirmed:** `Milestone06ActivityAuditContractTest` PASS **10 tests / 111 assertions** after connecting audit middleware to existing Sanctum-authenticated mobile and unified finance API groups. Cache clear and Blade view compilation also passed. API real-device mutation View check has not yet been reported, so avoid claiming end-to-end mobile API acceptance.

**New working implementation:** `app/Console/Commands/ActivityAuditHealth.php` registers `php artisan activity-audit:health` (auto-discovered by the existing `app/Console/Kernel.php`) and optional `--strict`. This read-only command reports stored audit events/impacts, stale unlinked transaction-trigger snapshots, broken parent audit references, count of expected MySQL/MariaDB named audit triggers, and exact missing triggers for ID-keyed existing source tables. Missing/legacy/composite-key tables are explicitly skipped rather than invented. Missing triggers warn in normal mode, fail in `--strict`; missing audit schema or broken/orphaned rows fail. NO deletes, repairs, finance modifications, schema changes or migrations. New contract assertion ensures read-only diagnostics.

**Owner terminal gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
php artisan activity-audit:health
php artisan activity-audit:health --strict
```
**Interpretation:** Warnings for audit trigger gaps require inspecting which MySQL table/trigger is missing; do not auto-install triggers or mutate live database. Orphan snapshots can arise when a transaction commits but an HTTP request returns an error, or when correlation fails; investigate, do not delete evidence. The strict gate may fail even when the ordinary command returns 0. The health command provides *diagnostics*, not a proof that all record-level changes, scheduled jobs, failed requests or API semantics are audited. The user can check a disposable authenticated employee-app CRM mutation in Activity Audit only after an app write; no need to repeat earlier browser UI gate.

**Remaining M06:** targeted database-backed rollback/commit regression tests, API end-to-end checking, scheduled/queued-job writer strategy, audit retention/performance and accurate correlation of multi-table effects. Labour CP remains ON HOLD; Milestone 06 is NOT COMPLETE.

---

# 2026-11-25 — M06 API audit expansion (owner terminal verified prior batch; API gate pending)

**Latest owner verification:** `2026_11_25_134000_expand_activity_audit_stock_plot_bank_sources.php` migration completed successfully. `Milestone06ActivityAuditContractTest` passed **9 tests / 105 assertions**; existing browser acceptance for activity audit UI and early CRUD tracking was previously reported PASS. Do not repeat these passed checks.

**Implemented in next batch:** `routes/api.php` now attaches the existing `RecordActivityAudit` middleware to *already-authenticated* `v1/mobile` (CRM leads, follow-ups, assignment, attendance and stock mutations, mobile approvals) and unified `finance/projects/{projectId}` routes. Middleware order is explicitly `auth:sanctum` before auditing. Read-only GETs and public/login endpoints remain untouched. Write-style POST endpoints performing no business writes are filtered out by the existing activity evidence gate. Existing MySQL transaction-token linked rows are correlated to the actor and request, with a separate SQL-observation fallback where exact row capture is not available. No new table or migration; no changes to authorization, financial posting, or Labour CP.

**New regression contract:** test checks both API middleware groups are authenticated before audit capture, and mobile CRM/Stock and Finance posting routes retain their original endpoints. API functional/browser acceptance and current contract test run **still pending**, so M06 remains IN PROGRESS.

**Next local gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
```
**Targeted API test after green:** Via existing authenticated employee app, create/edit a disposable CRM lead or test Stock Entry (NOT Labour CP), then open `http://localhost:8001/admin/activity-audit`. A new /api/v1/mobile/ record with the actor and linked tables should appear. Confirm read-only mobile dashboard GET does not create an entry. Unified finance API mutation checks should be on isolated disposable data only; no need to replay high-risk finance postings if no safe fixture is available.

**Remaining:** write activities from scheduled/queued background jobs, direct CLI/database operations, and non-triggered tables are not exhaustively covered. Transactional correlation/rollback and retention policy require deeper integration testing before M06 closure. Historical rows are not backfilled.

---

# 2026-11-25 — Milestone 06 continued: latest browser gate PASS; Stock/Plot/Bank/Labour row-audit implementation (local tests pending)

**Owner verified:** Milestone 06 batch 3 browser acceptance PASS, including no read-only AJAX `get_account` activity on new requests and the disposable user/update View workflow. Earlier full-height Activity Audit CR/DR-style table and targeted terminal tests also PASS. Do not re-request already accepted browser/UI gates.

**Additional code delivered:** Existing PHPUnit `Milestone06ActivityAuditContractTest.php` contained an accidentally duplicated invalid trailing block after the class closing brace; repaired before this batch. New additive migration `2026_11_25_134000_expand_activity_audit_stock_plot_bank_sources.php` adds transaction-scoped MySQL/MariaDB row auditing (exact ID, allowlisted old/new values) to existing ID-keyed Stock (items, parties, entries/lines, billing/lines, movements, balance rows), Plot (receipts, purchases, items, linked postings), Bank (transfers, approvals, allocations, custody) and Labour source tables. Includes only existing tables with `id` columns, so missing/legacy/composite-key tables remain SQL-observation-only. Does not change finance posting logic, Labour CP workflow, or any business table structure, and never logs contact/bank instrument secrets or narration. Independent contract test added; owners must run the new migration and focused test before reporting PASS.

**Current Milestone 06 limitations:** Audit captures admin web request writes; external API calls, scheduled jobs, direct SQL changes outside a correlated web request, and many other business tables are not guaranteed covered. SQL-observation entries cannot prove affected record IDs/commits; transaction triggers cover exact rows for listed tables only. Historical audit entries are not backfilled. Audit evidence failures are currently logged without rolling back already committed financial actions. Full coverage/performance/retention still requires further planning and testing.

**Owner local verification:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan migrate --path=database/migrations/2026_11_25_134000_expand_activity_audit_stock_plot_bank_sources.php
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
```
**Focused browser only after terminal green:** Use disposable Stock Entry or Stock Bill record, make a permitted small change, open `http://localhost:8001/admin/activity-audit`, click View, confirm related source and movement tables show real transaction-backed row IDs/allowed before/after fields when changed; no password or sensitive account details. For Bank/Plot, check a disposable allowed change with already working voucher workflows; do not test Labour CP while M03 hold remains.

**Milestone state:** M01, M02, M04, M05 owner accepted; M03 Labour CP ON HOLD; M06 actively in progress. Code pushed; this latest migration/test gate has NOT been locally verified yet.

---

# 2026-11-25 — Milestone 06 batch 3: owner-accepted viewport UI; audit signal quality and module coverage (local verification pending)

**Owner acceptance:** Owner screenshot confirms Activity Audit now matches the CR/DR compact green table design with real shared header filters, numbered footer pagination and full viewport-height card; owner explicitly reports terminal tests PASS. Existing `journal.voucher.update` in the screenshot records linked `journal_voucher_details`, `journal_vouchers`, `ledger_source_attributions`, `ledgers` table operations and separate cash-revision approval tables; this is real evidence of multi-table auditing, not proof of exact row changes for tables without triggers.

**New implemented batch:** The original request recorder logged `get_account` account-picker POSTs with status 200 even though no business write occurred. Recorder now persists only requests with observed business SQL/model writes or committed token-correlated trigger rows; pure read-only AJAX POST/PUT etc are not added. SQL collector ignores session/cache infrastructure writes. This is *not* filtering by route name or HTTP method alone.

**Broader exact-row audit:** Additive migration `2026_11_25_133000_expand_activity_audit_row_triggers.php` installs MySQL/MariaDB transaction-atomic row triggers (insert/update/delete) on existing ID-keyed `users`, `roles`, `permissions`, `leads`, `bookings`, `booking_details`, `employee_tasks` and daily-voucher approval/snapshot tables when they exist. Triggers only capture allowlisted record identity/status/amount/date/assignment fields, **never** password, contact data, narration, bank instruments, tokens or other free-text fields. Missing tables and composite-key pivots are intentionally not faked. Correlation uses existing `activity_audit_impacts` table, not a new audit table. Data-changing workflows are untouched; no new frontend code.

**Acceptance/limitations:** M06 IN PROGRESS. Audit records created prior to migration remain unchanged. Read-only POST filtering applies only to future requests. DB triggers prove transactional row changes when present, while `sql_statement` records reflect statements observed, not confirmed changed row IDs/commits. API/background jobs and composite pivot changes remain partial. A response 200 alone does not establish a successful business action. No claim of all modules audited yet. M03 Labour CP stays ON HOLD; M01/M02/M04/M05 remain owner accepted.

**Owner test gate (configured local DB only; trigger privileges required):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan migrate --path=database/migrations/2026_11_25_133000_expand_activity_audit_row_triggers.php
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
```
**Focused browser gate:** Open `http://localhost:8001/admin/activity-audit`; trigger account picker `get_account` without saving and refresh: total should not increase. Change a disposable test user's active status in Users, refresh Activity Audit, open View; `users` row and changed `status_id` (if present) should be recorded; field content restricted to allowlist. Test a disposable Lead/Booking metadata edit similarly. Do not repeat already-passed full-height/table/filter tests.

---

# 2026-11-25 — M06 Activity Audit exact CR/DR listing parity fix (owner test pending)

Owner compared screenshots of CR Voucher Directory and Activity Audit and rejected the previous superficial filter icons. The previous Activity Audit implemented independent blue popover, only Previous/Next pagination and no CR/DR-style Show Entries/Quick Search.

**Real implementation:** Activity Audit now reuses the **actual** `<x-finance.voucher-column-filters />` component, `$.blueVoucherColumnFilters.init`, `$.blueVoucherPagination.render` and `$.blueTableSkeleton.show` used by the CR/DR directory, instead of its homegrown popup/pager. It has a green-toned compact voucher-style heading/table, column caret filters with sort ascending/descending, date-range controls, checkbox options (method and status), column search (actor/route/affected table/IP), global quick Search, Show 10/25/50/100, and bottom numbered pagination plus matching record summary. Existing View Details modal and permission checks remain. Backend ActivityAuditController now accepts the shared voucher query and returns `data`, `recordsTotal`, `recordsFiltered` with safe sortable column allowlist and per-column filter processing. Single read-only Activity Audit page; no extra top filter form.

**Verification after pull (no new migrations in this UI fix):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
```
Browser: `http://localhost:8001/admin/activity-audit`; date column caret must show same Sort A/Z and From/To sections as CR. Check action/status checkbox menu, route search, Search, Show Entries and numbered bottom pagination on data. Click View and verify existing detailed impact modal still opens. **Do not claim PASS until owner runs this.** M06 remains in progress; M03 Labour CP still ON HOLD.

---

# 2026-11-25 — M06 batch 2: activity register modernization + transactional JV row audit (LOCAL VERIFICATION PENDING)

Owner screenshot confirms `http://localhost:8001/admin/activity-audit` successfully opens with a real user-status POST logged. Owner requested global compact CR/DR-style UI, **filters in column headings rather than a top form**, AJAX table skeleton and View action showing the actual changes and which linked DB records/tables were touched (JV affects multiple tables).

**Implemented and pushed:** Modern responsive compact register, per-column filter popover (date, actor, action, route, table, status), server-side query/filter + paginated AJAX skeleton, View Details modal. New `activity_audit_impacts` table retains exact Eloquent model event row/field deltas where available, plus separately labeled per-table SQL statement observations without storing raw SQL/bindings, credentials, request bodies or free-text narration. Table list in main register and authenticated permission-protected detail endpoint. Roles has a dedicated Activity Audit tab for `read activity audit`.

**For precise JV/GL rows:** On MySQL/MariaDB, an additional migration installs transaction-atomic AFTER INSERT/UPDATE/DELETE audit triggers on existing `journal_vouchers`, `journal_voucher_details`, `ledgers` and `customer_ledger`. Audit request correlation uses a server-generated session token; row snapshots are created within the business transaction so rolled-back changes do not survive. Trigger payload uses allowlisted non-secret account identity, dates, statuses, amounts and deleted/active flags. The middleware links the committed row entries to one activity event. It NEVER alters business postings or financial rules. For all other Query Builder tables, View displays **SQL observed** and not fake row IDs; ORM events are identified separately and may not prove final commit if a surrounding transaction rolled back.

**New migrations (apply in order to the configured LOCAL MySQL DB):**
1. `2026_11_25_131000_add_activity_audit_impacts.php`
2. `2026_11_25_132000_install_activity_audit_jv_triggers.php`

The trigger migration requires MySQL TRIGGER privileges; stop if it fails, do not disable financial protections or force-run on production. No destructive migration, extra business table or Labour CP change.

**Owner terminal gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan migrate --path=database/migrations/2026_11_25_131000_add_activity_audit_impacts.php
php artisan migrate --path=database/migrations/2026_11_25_132000_install_activity_audit_jv_triggers.php
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
```
**New browser gate:** On local disposable JV, Create/Edit/Delete one sample voucher through existing finance UI, reload Activity Audit, filter by `journal_vouchers` heading, View event and inspect transactional row changes in `journal_vouchers`, `journal_voucher_details` and `ledgers` where that action actually wrote rows. Verify actual before/after money/date/account/active-status differences; no fabricated record counts. Before test, previous Activity Audit rows remain visible with only request metadata. Use another limited role without `read activity audit` to confirm 403 (previous permission test may be retained if already accepted).

**Remaining M06:** generalize exact transactional row snapshots to other app modules/other DB write paths, authenticated API/background actions, semantic grouped voucher activity, sensitive retention/performance and end-to-end verification. This batch **not yet locally tested**; M06 is IN PROGRESS. M03 Labour CP remains ON HOLD; M01/M02/M04/M05 accepted.

---

# 2026-11-25 — Milestone 06 STARTED: centralized Activity Audit (batch 1, owner test pending)

**Owner verification:** Milestone 02 completed **72/72 targeted terminal tests** (58 Booking Edit + 6 Booking/Labour + 8 Roles) and **11/11 browser permission checks PASS**. M01/M02/M04/M05 accepted; M03 Labour CP remains explicitly ON HOLD. Owner authorized starting M06.

**Implemented M06 first working batch:** One append-only `activity_audits` table (single migration `2026_11_25_130000_create_activity_audits.php`, not three speculative tables), automatic recording of authenticated successful admin POST/PUT/PATCH/DELETE responses, actor ID, method, named route, path **without query string**, status, timestamp, IP and optional request ID. No request body, passwords, attachments, old/new financial values or secrets captured. Existing Finance and Labour workflows untouched. New permission `read activity audit` is granted to existing web admin/superadmin roles only, and can be revoked in Roles. Read-only, paginated, filterable `/admin/activity-audit` page lives under permission-controlled Administration sidebar. Regression contract `Milestone06ActivityAuditContractTest` added.

**Current scope limitation:** This request-level audit tracks successful authenticated admin web mutations, not semantic before/after diffs, background jobs, rejected attempts, or mobile/API changes. Capture currently writes after HTTP response generation and logs persistence errors to server logs to avoid replaying committed financial transactions. M06 remains IN PROGRESS; later integration should add typed entity audit events and durable transaction-aware outbox where necessary before claiming full application-wide coverage.

**Owner local gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan migrate --path=database/migrations/2026_11_25_130000_create_activity_audits.php
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone06ActivityAuditContractTest
```
**Browser check after green:** Admin → Administration → Activity Audit (`/admin/activity-audit`); submit any disposable user/role change, reload audit page, verify actor/action/route/time. Revoke `read activity audit` in a disposable limited test role and confirm link hidden/direct URL 403. Audit rows are read-only and no delete button exists.

---

# 2026-11-25 — Milestone 02 new independent Booking/Attendance permissions and discoverable Lead/Labour roles

**Owner accepted latest existing browser checks:** CR View OFF/DR View ON **PASS**, Employee Tasks View OFF **PASS**, Users Read ON/Update OFF **PASS**, earlier Stock strict permissions browser **PASS**. Owner terminal **5/150 + 5/67 + 8/485** = **18 PASS / 702 assertions** on preceding permission integration. **This new batch has NOT yet been owner-run.**

New code and its documented testing plan committed together:
- **Booking / Plot Sales** now has independently revocable `read booking`, `create booking`, `update booking`, `delete booking` (last already existed). Legacy `read/create/update plot` no longer indirectly authorizes Booking through route/UI; additive permission-only migration copies qualifying old role grants **once** so current users are not locked out at rollout. Special `update booking price` and `view booking report` stay separate, as do Plot Master and Inventory View. Booking listing, button visibility, metadata edit policy, routes, sidebar and recovery all aligned. Finance PPR/CR source voucher routes continue their existing **dynamic** `finance.action` source-specific security, not static Booking CRUD.
- **Leads / CRM** already has Read/Create/Update/Delete. Existing `assign lead` belongs in the Leads tab and is ensured via small idempotent migration, preserving historical admin+Update Lead approvers if permission is absent. No arbitrary new Lead CRUD rights.
- **Labour Master** already has Read/Create/Update/Delete; no redundant second set created. **Attendance** already has Read/Create independently, but prior `read labour|read attendance` and `create labour|create attendance` route OR shortcuts bypassed revocation. Removed OR shortcuts; a one-time permission-only grant migration preserves old eligible role access, then Attendance can be revoked independently. Labour listing/Attendance tab, forms, row buttons and attendance-board editing reflect action access. **Labour CP payment workflow unchanged and ON HOLD.**
- **Accounting** category Create and Update were incorrectly permitted with Accounting Read; corrected to existing Create/Update Accounting permissions.
- **Role UI** now labels tabs Bookings / Plot Sales, Leads / CRM, Labour Master and Attendance. Obsolete `stock module` / `labour module` checkboxes classified as historical and hidden; existing stored grants preserved, no destructive cleanup.
- Source contract: `Milestone02BookingLabourPermissionsContractTest` plus adjusted `BookingEditPageTest` and `Milestone02PermissionEnforcementContractTest`. **New targeted terminal and browser acceptance PENDING** before declaring M02 CLOSED.

**3 permission-only migrations (no new tables):** `2026_11_25_110000_register_booking_permissions.php`, `2026_11_25_111000_align_labour_attendance_role_grants.php`, `2026_11_25_112000_register_lead_assignment_permission.php`. Full exact PowerShell commands and focused owner browser matrix: `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md`.

**Milestone state:** M01/M04/M05 closed; M02 permissions integration nearing final browser acceptance, NOT closed; M03 Labour CP ON HOLD; M06 app-wide Activity Audit LAST.

## 2026-11-24 — M02 strict Stock / Employee Tasks permission defect fix (NEW TESTS PENDING)

Owner reproduced severe Stock permission bypass: test role has **0** stock rights but legacy `read/add/delete slip` and unscoped `admin` fallback in `StockAbility` let user browse/mutate all four Stock modules; Stock document/import actions had additional `direct-update` / `edit stock` escape hatches. Fixed code: now only exact `stock <module> <action>` grants authorize Stock (with protected superadmin), independent across Items, Parties, Entries, Billing. Sidebar, UI, server routes/document edits/imports all rely on central permission; Stock metadata no longer returns unrelated data to narrow viewers. **Existing staff with only legacy slip grants must be deliberately granted relevant Stock rights; this is intentional least-privilege behavior requested by owner.** No grants silently revoked.

Employee Task Management had unconditional sidebar access and no proper granular route checks. Added four real task rights (Read/Create/Update/Delete), protected routes and role editor tab, permission-driven task form/actions/sidebar; additive existing-table migration `2026_11_24_190000_register_employee_task_permissions.php` seeds task View to preexisting roles to preserve access and manager CRUD to preexisting admin/superadmin roles for controlled per-role revocation. No new DB tables or task mutations.

Added/updated `Milestone02StrictModuleAuthorizationContractTest`, `Milestone02PermissionEnforcementContractTest`. Additional user/plot/CRM/report routes with missing named middleware now enforce existing `update user`, `update plot number`, `read plot`, `read lead`, `lead search` and `cheque report` permissions. Items Excel import controls hide from View-only users, and posting-account options are not embedded for narrow read-only Stock access. **Do not claim test PASS until owner pulls/runs**, and M02 is still OPEN pending owner focused browser matrix. Previous sidebar test 3/51 PASS; previous Stock 5/95 PASS referred to unsafe fallback and has been corrected. Full details and new gate: `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md`. M03 Labour CP ON HOLD, M04/M05 closed, M06 last.

## 2026-11-24 — M02 exact sidebar View permissions (limited-role CR 403 reproduction)

Owner showed **CR link visible but `/admin/finance/daily-vouchers?type=CR` 403** for a limited user after CR View was revoked. Finance route already correctly checks `finance cr view`; active sidebar wrongly used broad legacy `read voucher` for all CR/DR/CCR/CDR/BOR/BOP. **Source fix committed:** active `sidebar-menu.blade.php` now uses the same module-specific `finance <module> view` for each Daily Entries sidebar link, including independent voucher series and Cheque/Online/Bank/Plot/Draft/JV/SV/CV/Extra Charge. Parent group appears only if one child is available. Stock sidebar respects actual `StockAbility` (including compatible legacy slip grants), Labour sidebar matches `read labour`, and unrelated account/Definitions parent guards corrected. Backend 403 remains authoritative; no grants, migrations or finance posting changes. New `Milestone02SidebarViewPermissionContractTest` regression added; **owner local test/browser pending**. Existing Stock 5/95 and Role 7/478 PASS need not repeat. See `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md` for specific role revoke/grant/restore browser acceptance. Employee Task Management still lacks a dedicated View ability and requires its own compatible policy if added. M02 open; M03 Labour CP ON HOLD; M04/M05 closed.

## 2026-11-24 — M02 Stock/Labour contract PASS; dashboard and Roles sort hotfix (local smoke pending)

Owner confirms additive compact Stock migration completed, view cache PASS, `Milestone02PermissionEnforcementContractTest` **5 PASS / 95 assertions**, `RoleManagementModernizationTest` **7 PASS / 478 assertions**. Owner's browser screenshot found `/admin/dashboard` crash: dashboard labour KPI queried removed `labours.project_id` after global master migration. Fixed `ModuleMetrics::labour` with schema-aware global-worker counting scoped by this project's attendance and status/deleted guards. Roles listing default formerly sorted by updated timestamp, producing ID 9…4, 1,2,3; changed server and client default/Reset to stable **ID ASC**. Added regression `DashboardModuleMetricsGlobalLabourContractTest` and extended Roles test. Both fixes and docs committed together, **owner retest pending**. No further Stock migrations or finance/labour CP changes. After fixed browser screens pass, resume focused role permission browser matrix; M02 still open pending owner acceptance. See `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md`.

# Milestone 02 — final enforcement batch delivered with documentation (2026-11-24)

**Source-code implementation committed, owner local execution/browser acceptance pending:** compact Stock permissions **4 functional areas × 4 actions** (Items/Parties/Entries/Billing × View/Create/Edit/Delete), only 16 Spatie permission names via one additive existing-table migration `2026_11_24_180000_register_compact_stock_permissions.php`; no extra table, no broad irrelevant cross-product. Central `StockAbility` + `AuthorizeStockAbility` guard page, AJAX lists/exports/imports/CRUD and kind-specific stock document Edit/Delete; Stock UI hides forbidden tabs/buttons/row actions and skips unauthorized loaders. Existing slip roles retain compatible access (`read slip`, `add slip`, `delete slip`) and admin roles are exempt to avoid breaking owner/legacy staff. **New** roles can use narrow per-workspace permissions; legacy broad grants remain broad until owner-approved migration. Same Role editor shows Stock Items, Parties, Entries, Billing in independent tabs. Labour master and Attendance route permissions aligned with *existing* Spatie grants; Labour CP payment flow unchanged and still ON HOLD.

**Previously owner-verified acceptance:** Roles grouping `RoleManagementModernizationTest` 7 PASS/478 assertions, FinanceActionPermissionMatrixTest 6 PASS/365, Blade view cache PASS; M01/M04/M05 CLOSED. **Do not call M02 closed until new targeted permission tests and disposable role browser check pass.** Next: pull, run permission migration, `php artisan optimize:clear`, `php artisan view:cache`, `php artisan test --filter=Milestone02PermissionEnforcementContractTest`, `php artisan test --filter=RoleManagementModernizationTest`; then focused Stock/Labour role checks. See `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md` for exact test and acceptance matrix. No repeated M05 testing or separate docs-only task.

## 2026-11-24 — M02 roles navigation terminal VERIFIED; Stock permission compatibility gate

Owner pulled `7126bc40` and confirmed `RoleManagementModernizationTest` **7 PASS / 478 assertions**, Blade `view:cache` PASS (prior FinanceActionPermissionMatrixTest 6/365 PASS). This role navigation/tab grouping gate is CLOSED; no repeated testing required. Follow-up Stock route audit against the actual uploaded 441-permission local JSON found **no existing stock CRUD permissions** (`read/create/edit/update/delete stock` missing), while `read/add/delete slip` are assigned and `stock module` is unassigned. Unreviewed Stock middleware would 403 existing users; M02 next Stock Items/Parties/Entry/Bill action-specific controls must use a backwards-compatible grant/rollout, with no unnecessary action cross-products. Full details in `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md`. Labour CP ON HOLD, M01/M04/M05 CLOSED, M06 LAST.

## 2026-11-24 — M02 complete local permission inventory and tested first UI batch

Owner reports `RoleManagementModernizationTest` **7 PASS / 466 assertions**, `FinanceActionPermissionMatrixTest` **6 PASS / 365 assertions**, Blade view cache PASS. Complete `permissions-audit.json` for `bluenew_clean_final` inspected: **441** permissions (**340 finance, 90 general, 11 legacy**); **171 finance unexposed** and **181 hidden with existing grants** (not safe for bulk deletion); **3 unassigned** (`direct-update`, `stock module`, `voucher approver`), **0 direct-user grants**. Existing Cheque/Online correction permissions must stay protected. Historical report/plot/cheque/stock names formerly in `Other Access` now assigned to relevant Role editor tabs via a mapping-only code follow-up (new regression not yet owner-run). **Do not remove DB permissions/role assignments**, and do not reopen M05 or Labour CP. Detailed authoritative audit: `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md`. M02 next is safe, distinct Stock/Labour/Attendance route enforcement plus browser role tests; still IN PROGRESS.

## 2026-11-24 — M02 first owner run: booking-price module classification hotfix

Owner `RoleManagementModernizationTest` reported 1 FAIL (`update booking price` wrongly grouped under Other); FinanceActionPermissionMatrixTest 6 PASS/365, view cache PASS. Fixed `RolePermissionCatalog::generalModule` multiword permissions, expanded unit test and documented in `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md`. **Owner re-run pending, do not claim PASS.** Audit JSON shared as terminal excerpt was truncated before its header, thus no reliable actual DB total; export `php artisan permissions:audit --json | Set-Content -Path .\permissions-audit.json -Encoding UTF8` and upload file to finish database grant review. No role permissions deleted, no new tables, Labour CP ON HOLD; M02 still in progress.

# Milestone 02 resumed — 2026-11-24 permission taxonomy audit and module-wise Roles UI

**M02 IN PROGRESS, first source-code/UI batch committed; owner verification pending.** Audited `RoleController`, `PermissionController`, `RolePermissionCatalog`, `FinanceActionPermission`, `AuthorizeFinanceAction`, existing role Blade, 21×16 finance permission registration migration, seeders and relevant Daily Entry / Stock / Labour routes/controllers. Legacy and granular permissions both exist; **no database records or assignments deleted**. Role editor previously displayed granular CR/DR etc tabs but lumped all general permissions under one `Other Modules` section. Now existing non-finance permissions are grouped by actual resource in independent searchable tabs (Users, Settings, Projects, Labour, Stock, Attendance, Payroll, Reports, etc, if present), with finance and application category headings. Hide misleading unsupported finance Reverse checkbox choices, preserving previously granted hidden finance and legacy permissions when editing any role. Enhance read-only `permissions:audit --json` with actual hidden/unassigned/grant metrics. No added tables or migration. Owner-run current DB audit required before anyone can responsibly call a permission safe to remove. **Deferred implementation gaps**: inconsistent Stock and Labour route action gating need backwards-compatible authorization rollout and browser tests; Labour CP browser gate stays ON HOLD.

**Full audit/report:** `docs/MILESTONE_02_PERMISSION_AUDIT_2026_11_24.md`. **Only this batch's terminal gate:** `php artisan test --filter=RoleManagementModernizationTest`, `php artisan test --filter=FinanceActionPermissionMatrixTest`, `php artisan view:cache`; `php artisan permissions:audit --json` for real local counts. Browser check disposable test-role cross-tab assignment/persistence. M01, M04, M05 CLOSED and OWNER ACCEPTED; M03 solely Labour CP browser ON HOLD; M06 app-wide audit LAST. Do not reopen M05.

# CURRENT ACCEPTANCE STATUS — 2026-11-24 (authoritative; newer than historical batch notes below)

**Milestone 05: CLOSED / OWNER ACCEPTED, including final two-section Voucher Settings layout.** Owner pulled commit `4b9fecfc` and confirmed **browser PASS** for the grouped `Approval + Reversal Settings` (CR, CP, BD, BW, PPR, PP) and `Approval Settings Only` (all other approval-supported families), with no extra reversal switches and unchanged existing approvals. Latest `php artisan view:cache` PASS and `php artisan test --filter=Milestone05ReversalSettingsContractTest` **8 tests PASS / 122 assertions** (including grouping regression). M05 prior targeted tests: reversal policy integration **6/26 PASS**, JournalPostingWriter **40/179 PASS**, PlotEntryWriter **45/298 PASS**; read-only posting audit **all 6 projects balanced**. Do not request any more M05 terminal/browser testing unless fresh changes cause regression.

**Overall milestone status:** M01 **CLOSED** (loading and skeleton UI); M02 **IMPLEMENTED / PARTIAL ACCEPTANCE** (remaining cross-module permissions browser matrix); M03 **NEAR COMPLETE / ON HOLD** (only Labour Payment CP browser gate pending; Stock Entry/Billing and other families already owner-confirmed PASS); M04 **CLOSED / OWNER ACCEPTED** (Cheque/Online management correction, approvals and linked custody); M05 **CLOSED / OWNER ACCEPTED**; M06 **DEFERRED UNTIL LAST** (application-wide activity audit). Next actionable work, subject to owner's hold, is M02 cross-module permission acceptance; resume M03 Labour CP only when owner explicitly requests; M06 stays final.

**Historical-note precedence:** Earlier sections below saying M05 tests are pending, Stock browser gate is pending, or M05 is unstarted are retained as development history and **superseded** by this current status. Do not recreate unsupported reversal-only voucher cards or reopen accepted browser tests.

## 2026-11-24 — M05 OWNER ACCEPTED / CLOSED; Voucher Settings presentation grouped

Owner confirms final browser smoke **PASS** with screenshot: only **CR, CP, BD, BW, PPR, PP** have Reversal ON/OFF, other supported vouchers retain their Approval controls. Owner ran the final `Milestone05ReversalSettingsContractTest`: **7 PASS / 111 assertions**, view cache PASS; earlier M05 integration 6 PASS/26, JV 40 PASS/179, Plot 45 PASS/298 and six-project posting integrity audit clean. Final reversal control scope agreed; unnecessary EC/ECP/Stock/Labour/Booking reversal-only cards already removed. **Milestone 05 implementation and owner acceptance CLOSED**. M03 Labour CP still ON HOLD; M02 permission matrix remaining; M06 activity audit LAST.

Latest **presentation-only follow-up committed** at owner's request: Finance → Voucher Settings cards now have two deliberate sections, `Approval + Reversal Settings` first (six working reversal families CR, CP, BD, BW, PPR, PP) and `Approval Settings Only` second (all other supported approval families). Cards, policy data, jQuery Save actions and authorizations are unchanged; new section headings and counts clarify the grouping. Regression `test_settings_are_grouped_with_functional_reversal_vouchers_first_and_approval_only_second` ensures correct separation. **New layout smoke/test still pending owner verification**, but this does not reopen previously accepted reversal functionality or M05 close status. Pull, `php artisan view:cache`, `php artisan test --filter=Milestone05ReversalSettingsContractTest`, and simply inspect layout; do not re-run the broader M05 accounting/browser suite.

## 2026-11-24 — M05 final Voucher Settings rendering hotfix (browser retest pending)

Owner encountered Laravel `Undefined variable $reversalTypes` on `/admin/finance/voucher-settings`, Blade line 72, during the functional-only reversal switch browser smoke test. Root cause: controller `index()` declared `$reversalTypes=self::REVERSAL_TYPES` but omitted it from `compact('policies','approvers','types')` passed to the view. Controller now passes `reversalTypes`; `Milestone05ReversalSettingsContractTest` checks the exact view binding to prevent recurrence. No accounting, approvals, reversal write or table change. Earlier M05 7/110 terminal assertions and browser Tests 1–3 PASS remain recorded; **new rendering hotfix pending owner pull/test/browser confirmation**.

## 2026-11-24 — M05 owner scope correction: only functional browser Reverse actions

Owner reports **final focused browser Tests 1, 2, 3 PASS** (PPR OFF hides Reverse, ordinary Plot Delete works with OFF, PPR ON restores Reverse). Owner rejected Test 4: EC/ECP, BO, LAB, ST-IN/ST-OUT, SB-PUR/SB-SALE do **not** have functional browser Reverse buttons, so adding reversal-only settings for them was unnecessary UI complexity. **Corrected actual code**, preserving accepted M05 functionality: `VoucherSettingsController::REVERSAL_TYPES` now explicitly allows **CR, CP, BD, BW, PPR, PP** (functional cash, bank, plot browser Reverse families). The `Voucher Settings` page shows independent Reversal ON/OFF only for those six; normal approval settings for all established supported types stay untouched. The `saveReversal` server-side validation now rejects non-whitelisted voucher types, not just hiding switches. Removed the redundant reversal-only type cards (EC/ECP/BO/LAB/Stock). No schema/data cleanup or new tables: existing rows remain untouched and cannot be changed via removed UI. Internal source-aware API, ledger safety, approved edits, and ordinary Delete are unchanged.

**Acceptance:** Existing final browser Tests 1–3 are owner-confirmed PASS; old Test 4 is **REMOVED/NOT APPLICABLE**, not a failure. Owner needs only `php artisan test --filter=Milestone05ReversalSettingsContractTest` and `php artisan view:cache` after pull, plus quick visual confirmation no extra reversal-only cards appear. No repeat of previously passed accounting tests, bank/cash/plot browser scenarios, or Labour CP testing. M05 code implementation scope restricted per owner request; formal close after newest smoke gate.

## 2026-11-24 — M05 FINAL TERMINAL REGRESSION PASS; owner browser acceptance next

Owner reran `php artisan test --filter=JournalPostingWriterTest` after SV SQLite fixture correction and reported **40 tests PASS / 179 assertions**, including the previously failing independent Sales Voucher creation/replay. This closes the last outstanding final M05 terminal failure. Prior accepted final M05 tests: `Milestone05ReversalSettingsContractTest` **7 PASS / 104 assertions**, `Milestone05ReversalPolicyIntegrationTest` **6 PASS / 26 assertions**, `PlotEntryWriterTest` **45 PASS / 298 assertions**, 6-project `finance:audit-posting-balances` clean. **No need to repeat these tests.**

**ONLY final browser acceptance pending:** In a disposable local project, Finance → Voucher Settings: (1) PPR Reversal OFF and verify eligible Plot Receipt history action hidden, Edit/Delete unaffected; check a dedicated disposable posted receipt can be deleted normally even while Reversal OFF and linked balance archived; (2) turn PPR back ON and confirm action returns on a different untouched eligible receipt; (3) EC/ECP plus BO/LAB/ST-IN/ST-OUT/SB-PUR/SB-SALE reversal-only switches save and persist but do not expose a generic Approval Required switch (do not test Labour CP or unsafe generic stock reversals); (4) only if desired, check a direct PPR Reverse endpoint while OFF safely rejects HTTP 409 without a financial posting. Earlier BD/BW/PP/cash visibility browser tests already PASS; don't retest. After owner reports focused browser PASS, mark M05 formally owner accepted/closed. M03 Labour CP ON HOLD; M06 last.

## 2026-11-24 — M05 final terminal run: single SV fixture failure corrected (owner re-run pending)

Owner terminal run after `a4325e62`: `Milestone05ReversalSettingsContractTest` **7 PASS/104 assertions**, `Milestone05ReversalPolicyIntegrationTest` **6 PASS/26 assertions**, `PlotEntryWriterTest` **45 PASS/298 assertions**, and posting integrity audit **all 6 projects clean**. `JournalPostingWriterTest` was **39 PASS / 1 FAIL** only in `test_sales_voucher_create_uses_own_counter_and_retries_without_new_source`, error `POSTED_VOUCHER_LEDGER_LINK_MISSING: line=1`. Root cause: this test's self-contained SQLite fixture created a minimal `ledgers` table without detail FK/amount/active columns and omitted `ledger_source_attributions` entirely, so `JournalPostingWriter` correctly skipped the dedicated ledger linker and its strict `PostedVoucherLedgerGate` rejected the posting. **Fixed the fixture**, NOT the production posting/ledger gate: test now creates all necessary ledger fields and attribution table, and asserts exact two linked SV ledger legs and source attributions after idempotent retry. Commit `bd876eb9`. **Do not mark this test PASS before owner executes it.** Next: pull and run `php artisan test --filter=JournalPostingWriterTest` only, then optionally read-only audit if desired. All other passed M05 tests need not be repeated. Browser test phase must remain paused until this last terminal test passes.

## 2026-11-24 — Milestone 05 FINAL SOURCE-LIFECYCLE SAFETY BATCH (owner tests/browser pending)

**Security/integrity finding resolved:** The authenticated unified finance API's generic `POST /finance/projects/{projectId}/reversals` previously called `PostingGateway::reversePostedBatch` directly. Although the M05 project ON/OFF policy reached the shared writer, this generic route could still bypass source-specific inventory/cheque/commission/cash lifecycle rules. It now uses `FinanceSourceReversalRouter`, resolving an exact project-scoped `finance_posting_source_claims` batch and delegating to existing guards for journal/commission, cash, bank transfer and plot receipt/purchase. Unimplemented stock/booking/labour source reversal lifecycles **fail closed** with `FINANCE_REVERSAL_SOURCE_WORKFLOW_REQUIRED`; do not pretend GL-only reversal is safe for inventory/payroll. The other API source-specific void endpoints already use specialized guards. No new table or migration.

**Independent Delete correction:** Plot ordinary Delete archives source and offsets accounting using the same posting engine. It must continue working even if user-initiated Reversal is OFF. The trusted `PlotEntryLifecycleService::archive` path now marks its compensating posting as ordinary Delete when calling the writer; normal `reverse()` and any API/user reversal still enforce the selected policy. This is not a permission bypass from client input, and existing unsold/unbooked inventory/verified custody/linked source checks remain in the source service.

**Canonical typed series mapping:** `PR -> PPR`, `CHR -> BOR`, `CHP -> BOP`, allowing the correct project UI policy to protect a direct posted batch. Reversal-only Voucher Settings entries added for `EC`, `ECP`, `BO`, `LAB`, `ST-IN`, `ST-OUT`, `SB-PUR`, `SB-SALE`, without enabling unsupported approval flows. These switches govern eligible guarded reversals only; no new Stock/Labour browser Reverse action was invented.

**Regression files:** `Milestone05ReversalSettingsContractTest` now covers all 4 web + 3 API reversal/void routes, source-aware generic API routing and the ordinary Delete exception. `Milestone05ReversalPolicyIntegrationTest` checks project/series isolation, direct writer OFF, PPR/PR direct reversal OFF, generic API stock fail-closed, and cross-project refusal. `JournalPostingWriterTest` adds a real posted JV reversal OFF→ON preservation test. Existing old M05 3/40 terminal and browser pass do not certify these new changes; user must verify newest tests locally.

**Local final test gate (no migrations):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=Milestone05ReversalSettingsContractTest
php artisan test --filter=Milestone05ReversalPolicyIntegrationTest
php artisan test --filter=JournalPostingWriterTest
php artisan test --filter=PlotEntryWriterTest
php artisan finance:audit-posting-balances
```
**Final browser acceptance (disposable local records only):** Reversal OFF on PPR hides Reverse; a direct reversal must be blocked even though posted series is PR; ordinary Plot Receipt/Purchase Delete should still complete its safe source archive. Newly exposed reversal-only EC/ECP and stock/labour settings persist after refresh without activating generic approval options. Avoid calling generic API to reverse a real linked stock or payroll posting; regression tests cover its fail-closed contract. No repeat of previously passed M05 PPR/PP/BD/BW/typed-cash visibility matrix is needed except these changed safety cases.

**Status:** M05 implementation/code delivered for all existing web/API reversal routes with source-aware safeguards; **final owner tests/browser acceptance pending before marking M05 CLOSED**. M03 Labour CP on HOLD; M02 permission matrix pending; M04 completed; M06 activity audit LAST.

## 2026-11-24 — M05 final API audit correction / canonical source series safety fix

An additional audit of **both `routes/web.php` and `routes/api.php`** found **seven HTTP reversal/void routes** (four web reverse routes plus three authenticated finance API routes: `POST reversals`, `POST plot-vouchers/{kind}/{sourceId}/void`, and `POST vouchers/{kind}/{sourceId}/void`). All seven flow into the shared `PostingReversalWriter` and now return explicit `FINANCE_REVERSAL_DISABLED` 409 for API policy denial. This supersedes the narrower previous statement that only four web routes existed. Existing ordinary Delete, booking cancellation, and bank/cheque withdraw/replace are NOT unconditional financial reversals and retain independent custody guards.

**Critical canonical alias fixed:** Plot Receipt uses persisted batch series `PR`, whereas Voucher Settings has `PPR`. `VoucherReversalPolicy` now normalizes `PR` to `PPR`, so PPR OFF blocks the **direct API/writer** as well as hiding the browser action. Added dedicated SQLite regression `test_plot_receipt_pr_batch_obeys_ppr_switch_for_direct_api_reversal`; do not infer security from visibility alone. Added reversal-only switches (without generic approval controls) for API-posted `LAB`, `ST-IN`, `ST-OUT`, `SB-PUR`, `SB-SALE` alongside EC/ECP. Other existing voucher approval policies remain unchanged. The earlier M05 second batch terminal/browser PASS remains valid for that prior code; **this final patch's terminal regression and focused PPR direct-reversal check remain owner-pending**.

## 2026-11-24 — Milestone 05 remaining implementation delivered (FINAL ACCEPTANCE PENDING OWNER)

**Owner prerequisite already PASS:** First M05 code gate 2/25, second M05 code gate 3/40, view cache PASS, all six project posting audits balanced, and second batch's targeted reversal ON/OFF browser checks PASS. Do not retest these earlier verified gates.

**Latest remaining M05 code batch:**
- Audited `routes/web.php`: four browser Reverse action endpoints—bank-transfer, plot-receipt, plot-purchase, and typed daily cash source. Additional three `routes/api.php` authenticated finance reversal/void endpoints were identified in the subsequent audit above. These route through `BankTransferLifecycleService`, `PlotEntryLifecycleService` or `CashVoucherLifecycleService` and ultimately into the **same policy-guarded `PostingReversalWriter`**. There is no separate legacy `/reverse` HTTP endpoint bypass; ordinary Edit/Delete, booking cancellation, and cheque/online custody withdrawal are different lifecycle operations and must not be blocked by the reversal setting.
- Added **EC and ECP** policy-only switches for typed cash reversals, without enabling unsupported generic approval workflows; source custody restrictions still apply. Clarified that switches cannot create Reverse routes for voucher families which do not have an eligible reverse operation.
- Removed N+1 reversal policy reads from Daily Voucher Directory and Bank Deposit/Withdrawal listing (policy now loaded once per actual source series, preserving selected project).
- Added **real SQLite integration regression** `Milestone05ReversalPolicyIntegrationTest`: project-scoped OFF rejects direct writer and creates no posting; other series/projects retain default ON, ON/OFF toggles resolve correctly. Added actual posted JV reversal ON/OFF integration in `JournalPostingWriterTest` (demonstrates shared typed writer for any verified batch, not a newly exposed JV Reverse UI). Expanded `Milestone05ReversalSettingsContractTest` with all four HTTP route paths, EC/ECP settings and the per-series query optimization.
- No new business tables, no additional migrations, no changes to M03 Labour CP (still **ON HOLD**). Milestone 04 bank/cheque linked correction remains owner-accepted.

**Implementation status:** M05 ON/OFF plumbing for **all seven audited web/API Reverse/void endpoints** is CODE COMPLETE; local execution of this new batch and final browser acceptance are **not yet verified by owner**, so do not declare M05 100% signed off. User must run `php artisan test --filter=Milestone05ReversalSettingsContractTest`, `php artisan test --filter=Milestone05ReversalPolicyIntegrationTest`, `php artisan test --filter=JournalPostingWriterTest`, `php artisan test --filter=NormalTypedCashReversalGateTest`, `php artisan test --filter=NormalBankTransferReversalGateTest`, `php artisan view:cache`, `php artisan finance:audit-posting-balances` after pulling the branch. Final fresh browser gate only: verify newly added EC/ECP Reversal policy switches persist after refresh and do **not** enable an Approval switch or bypass cheque/online custody. No repeat of prior BD/BW/PPR/PP/typed cash reversal browser checks unless this new batch causes a regression. If new tests and final focused browser gate PASS, mark M05 **OWNER ACCEPTED/CLOSED**.

## 2026-11-24 — Milestone 05 second batch OWNER-VERIFIED PASS

Owner ran `git pull --ff-only origin upgrade/laravel-framework`, `php artisan optimize:clear`, `php artisan view:cache`, `php artisan test --filter=Milestone05ReversalSettingsContractTest` (**3 tests PASS / 40 assertions**) and `php artisan finance:audit-posting-balances` (**6 projects, zero invalid/imbalanced active batches**). Owner explicitly confirms **all focused second-batch browser tests PASS** for reversal ON/OFF settings and the implemented bank BD/BW, PPR/PP, typed cash action visibility. Mark this gate CLOSED; do not re-request its terminal or browser tests. Overall M05 remains IN PROGRESS: inventory any remaining non-typed/legacy reversal paths, policy/permissions completeness, then final regression. Labour CP from M03 remains ON HOLD. M06 activity audit remains LAST.

## 2026-11-24 — Milestone 05 second code batch: reversal visibility and error feedback (owner tests pending)

Owner verified prior M05 migration **DONE**, `Milestone05ReversalSettingsContractTest` **2 PASS / 25 assertions**, `view:cache` PASS, and **all six project posting batches balanced**. Building on this accepted terminal gate, second code batch now exposes project-policy-aware `can_reverse` for BD/BW bank-transfer listing and PPR/PP Plot history, and hides disabled Reverse actions for typed CR/DR/CP/etc in Daily Voucher Directory and PPR/PP workspaces. The existing posted-batch `PostingReversalWriter` still enforces the policy on direct calls; new explicit 409 text identifies `VOUCHER_REVERSAL_DISABLED`. Ordinary Edit/Delete and custody release actions are not tied to the reversal switch. Added `Milestone05ReversalSettingsContractTest::test_reversal_action_visibility_respects_project_policy_without_hiding_edit_delete`.

**Owner gate now required (only changed behavior):** Run `php artisan test --filter=Milestone05ReversalSettingsContractTest` and `php artisan finance:audit-posting-balances` after pull; then, using disposable local project records, toggle PPR, PP, BD, BW and one eligible typed cash family reversal OFF/ON in Finance → Voucher Settings, refresh corresponding register, verify Reverse hidden while OFF, restored when ON; verify ordinary Edit/Delete remain available as before, and direct reversal requests when OFF return 409 without postings. Do not actually reverse valuable vouchers. **Do not claim milestone complete:** non-typed/legacy reversal paths, edge permissions and cross-family end-to-end regression remain to be audited. Labour CP still ON HOLD, Milestone 06 audit remains LAST.

## 2026-11-24 — Milestone 05 STARTED: Reversal ON/OFF policy first implementation batch

**Code committed; owner local tests/browser acceptance pending.** Implemented an independent project/voucher-series `Reversal Enabled` switch inside the existing Finance → Voucher Settings page. Reuses `daily_voucher_approval_policies` with one additive `reversal_enabled` boolean (default ON to preserve previously permitted reversal behaviour); **no new table**. `VoucherSettingsController::saveReversal` has Super Admin/read-setting + update-setting gates, a validated project-scoped policy write that preserves existing approval settings, and rejects Cheque/Online correction management types. The jQuery settings form uses a confirmation modal and AJAX. `VoucherReversalPolicy` is enforced by `PostingReversalWriter` on typed posting reversals; OFF throws `VOUCHER_REVERSAL_DISABLED` before any reversal write, ON retains the pre-existing custody/source/approval checks. Existing source edits, ordinary Delete and approval settings are not affected. Regression file: `Milestone05ReversalSettingsContractTest`.

**Not complete yet:** reversal UI/action visibility and direct-route enforcement for all legacy/non-typed flows, exact mapping for any noncanonical series, per-family permission and approve/reverse regression, and owner browser acceptance. This is only the first typed writer/settings batch; do not call Milestone 05 complete. M03 Labour CP remains ON HOLD, M02 permissions partial, M04 closed, M06 activity audit remains LAST.

**Owner local TEST DB commands:** pull, run `php artisan migrate --path=database/migrations/2026_11_24_170000_add_reversal_enabled_to_daily_voucher_policies.php`, clear caches, `php artisan test --filter=Milestone05ReversalSettingsContractTest`, `php artisan view:cache`, then `php artisan finance:audit-posting-balances`. In browser: Finance → Voucher Settings, choose one disposable voucher family in the selected local project; turn Reversal OFF and save; verify setting persists after refresh and typed reversal is blocked without creating a reversal batch; ON restores existing reversal eligibility. Do not test with actual customer postings. A separate future batch must cover non-typed reversals before accepting the full M05 switch.

## 2026-11-24 — Owner accepted Stock Entry/Billing browser fixes; Labour CP remains only M03 browser gate

Owner explicitly reports "**every thing is fine**" following final Entry/Bill Edit skeleton, narration, compact design and modal close fixes. Mark the latest Stock UI/browser remediation **PASS (owner-confirmed)**. Previously passed voucher-family browser gates remain closed and must not be re-requested. **Milestone 03 now has only Labour Payment (CP) browser acceptance outstanding**, and the owner previously placed it **ON HOLD**. Formal M03 completion awaits that test. Milestone 04 is already owner-accepted, Milestone 02 still has the cross-module permissions acceptance gap, Milestone 05 reversal settings remain unstarted, and Milestone 06 full activity audit remains the final/deferred milestone. Existing older historical "pending" sections are superseded by this status.

## 2026-11-24 — Stock Entry/Bill Edit skeleton loader (owner browser retest pending)

Owner confirmed Stock Edit item rows and form are functioning but rejected the teal informational loading alert. Replaced the `Loading original voucher and item mappings...` message with a blue-grey animated **field-shaped skeleton** inside the shared Entry/Bill Edit modal. While fetching metadata/details, the actual form fields are hidden; once AJAX settles, skeleton disappears and the existing populated form or error is shown. Includes reduced-motion support and a contract regression in `StockDocumentLifecycleContractTest`. No accounting, stock balances, or modal close paths changed. **Code pushed; local test/browser confirmation pending. Labour CP still ON HOLD.**

## 2026-11-24 — Stock Bill narration persistence correction (owner retest pending)

The owner reported blank **Description / Narration** when reopening Billing → Edit. Investigation found `stockDocumentDetails` intentionally returned an empty narration for bills; the Bill Create form did not submit narration and `stock_bills` had no persistent narration column. Code now adds an optional Narration field to New Bill, validates and saves it in `stock_bills.narration`, returns it through the Edit details API, and persists changed narration on Bill Edit. Only a nullable column is added to the existing `stock_bills` table; no new table. Required local migration on the intended **test** DB: `php artisan migrate --path=database/migrations/2026_11_24_160000_add_narration_to_stock_bills.php` before browser testing. Contract regression added in `StockDocumentLifecycleContractTest`. **Code committed; terminal test and browser retest not yet owner-confirmed.** Existing bills with no saved narration will remain blank until the owner enters one; do not falsely backfill auto-generated ledger description as user-provided narration. Stock X/Cancel was previously confirmed working. Labour CP remains ON HOLD.

## 2026-11-24 — Stock Edit visual parity correction (retest pending)

Owner screenshots confirmed previous Stock Edit row rendering fix worked, and modal X/Cancel closing is now working. **Remaining issue:** Entry and Bill Edit item rows did not match the compact New Entry/New Bill design. Rebuilt both Edit row layouts in `resources/views/admin/stock/index.blade.php` using the existing Stock Add modal field styles: compact Item/Unit/Qty/Rate/Remove, matching line amount and total sections, matching Add Row icon/button and footer action styling. Preloaded detail IDs, editable amounts and original document relationships remain preserved. Added StockDocumentLifecycleContractTest visual parity guards. **Code committed; owner terminal/browser retest still required.** Labour CP remains ON HOLD. No other previously passed browser tests need repeating.

## 2026-11-24 — Stock Entry/Billing Edit UI and modal dismiss fix (owner re-test pending)

Owner screenshot confirmed the item rows were absent in Edit Stock Entry; Stock Entry/Billing edit forms and all stock module modal X/Cancel or post-AJAX close behavior needed correction. Root cause: `stockDocAddLine` appended the row's fields container to itself rather than the row wrapper. Fixed in `resources/views/admin/stock/index.blade.php`, added Edit rows with line totals, corrected shared modal dismissal handling for static/dynamic modals, and an extra contract assertion in `StockDocumentLifecycleContractTest`. Changes are code-committed but **local tests and browser acceptance are NOT yet reported**. Existing Entry/Bill Delete functionality was owner-reported working. **Labour Payment CP is explicitly ON HOLD** until the owner finishes Stock re-testing. No other passed Milestone 03 browser gate should be requested again.

## Milestone 03 owner acceptance update — 2026-11-24

**Only two browser acceptance gates remain:** (1) Stock Entry / Stock Bill, and (2) Labour Payment (CP). Owner confirms all other Milestone 03 terminal and browser tests PASS, including JV/SV/CV, Plot, BD/BW, CR/DR/CCR/CDR, BOR/BOP, PPR, EC/ECP, verified narration 7/7, Booking #242 and posting audit. Do not request passed browser tests again. Milestone 04 linked instrument custody/cascade remains separate. Refer to [Milestone 03 browser acceptance](MILESTONE_03_BROWSER_ACCEPTANCE_2026_11_19.md) for the exact two tests. Milestone 03 is not fully signed off until both remaining browser gates PASS.

> **LATEST ACCEPTED STATUS — 2026-11-23:** **Milestone 04 CLOSED / OWNER ACCEPTED** (Cheque/Online correction, pending approval, Withdraw & Replace, zero-voucher same-ID edits, compact source narration, approval review, pending-state badge/actions). Owner reported all core browser scenarios PASS and confirmed the final compact design; final BankManagementRegisterJavaScriptContractTest **2 PASS / 28 assertions**, BankLinkedCorrectionApprovalIntegrationTest **19 PASS / 138 assertions**, and read-only posting audit **6 projects clean**. **Milestone 03 now next active work; NOT yet accepted.** Use the final M04 behavior specified below; older M04 sections are retained as historical superseded notes. Milestone 06 Activity Audit remains LAST/deferred.

# BlueMarketing — Current Development Handoff

**Updated:** 2026-11-23  
**Branch:** `upgrade/laravel-framework`  
**Local application:** `C:\laragon\www\blueMarketing`  
**Database:** whichever database is configured in `.env`. Owner currently uses `bluenew_clean_final`. Never hard-code database names, introduce separate V2 finance, or reinstate V2 isolation.
**Documentation policy:** Update **this single document after every code batch**. Do not open new milestone/handoff documents. Historic requirements: `docs/BLUEMARKETING_POINT03_DAILY_ENTRIES_REQUIREMENTS_ROMAN_URDU.md`. Earlier superseded handoffs are not authoritative.

## Roadmap — six milestones (Activity Audit last)

| # | Milestone | Verified status |
|---|---|---|
| 01 | Nonblocking loading and voucher-tinted skeletons | **COMPLETE** — owner browser + PHP tests PASS |
| 02 | Action-specific permissions, Roles page and backend enforcement | **PARTIAL ACCEPTANCE** — implemented, tests PASS, owner confirmed CR Edit visibly works; complete cross-module browser permission matrix not yet accepted |
| **03** | FK/relationship integrity, safe Create/Edit/Delete, lifecycle columns | **ACTIVE — PARTIAL**. Owner confirms browser batches 1/2/3 PASS; new seven-voucher bank-source and counter-account expansion underway. Plot/JV/CV differential correction owner-accepted; Approved CV browser PASS, 16 tests PASS / 139 assertions. BD/BW same-batch Edit/Delete local **13 tests PASS / 102 assertions**, posting audit 6 projects clean (BD/BW browser still pending). SV production Create/Post and exact typed/legacy Edit/Delete now committed, **SV tests/browser pending**. PPR/EC/ECP and Stock/Labour remaining source-domain lifecycle acceptance incomplete. |
| **04** | Cheque/Online correction, approval and linked voucher replacement | **COMPLETE — OWNER ACCEPTED / CLOSED (2026-11-23)**. No voucher history: original ID edited. Any voucher history: old source withdrawn, pending voucher approvals cancelled, posted voucher/ledger soft-voided, new source created for bank re-verification. Approval ON/OFF, project guard, review modal, compact status/actions and one-line narration accepted; 19 integration PASS / 138 assertions; final register JS 2 PASS / 28 assertions; all 6 project posting audit clean. |
| 05 | Reversal settings ON/OFF and full regression | **CLOSED — OWNER ACCEPTED**; latest two-section layout browser PASS, 8 tests / 122 assertions PASS; no outstanding M05 gate. |
| **06** | **Centralized application-wide activity audit (LAST)**: user/role/project/action/request identifiers, exact changed tables and primary keys, field-level before/after values, create/update/delete/approve/restore/cancel, blocked attempts; include Super Admin/Admin/staff; secure/immutable storage, controlled permissions, no sensitive secrets | **DEFERRED BY OWNER** — design planned, DO NOT implement until Milestones 01–05 and current voucher workflows are complete |

## Milestone 03 — 2026-11-24 second browser remediation batch (owner tests pending)

**Owner findings:** Booking creates BO+SV but Edit did not amend original SV, blank discount creation lacked visible errors, any auto-SV prevented Booking Delete; EC/ECP rows were mixed in main listing and EC Edit omitted other source fields; Stock Entry Edit/Delete rejected its own posted customer-ledger amount, Edit differed from Create; Labour was incorrectly project-scoped, had failed Add Labour/Site.

**Committed implementation:**
- `BookingAmendmentService::syncOriginalSale`: on changed price **or booking date**, selects exact source-owned SV and BO from canonical FKs, verifies original two balanced SV legs and detail rows, then updates BO customer ledger, SV original ledger legs, original JV detail amounts/date and SV header totals in the same transaction as Booking Edit and amendment audit. Missing/mismatched source fails closed; no replacement voucher or ID changes.
- Booking Create accepts empty optional `discount_value` as zero; Create Blade defaults to zero and displays validation/server error messages rather than silent failure.
- Original Booking Delete is permitted only for isolated initial BO+SV with two verified balanced GL legs and no BookingVoucher/receipt/other finance history. It soft-deletes original SV/header details, deactivates BO and both linked ledgers, archives Booking and reopens Plot within one DB transaction. Any resale, receipts, EC or unrelated GL records still require audited Booking Cancellation. Nothing is physically deleted.
- EC register again shows **EC only**. New Payments action on each EC opens `fvcPaymentHistoryModal` with only that EC's matching ECP payments, their voucher number/date/reference/amount/type and Cash ECP Edit/Delete, with nested dialogs over payment history; the page updates via existing AJAX refresh. For EC full Edit the customer, plot, charge type and slip reference fields are shown; exact account mapping and source type are synchronized for an **unpaid/unreserved EC only**, after active booking and unique source checks. Paid/reserved EC keeps these identity fields immutable but allows Date/Amount/Description corrections with linked balances verified. ECP own identity stays locked. Existing payment source IDs and bank custody protections remain.
- Stock new posting writer now converts money **minor units to decimal rupees** with integer arithmetic. Existing exact 100× legacy posting pattern is accepted only if original source, customer-ledger side and both GL legs all match, then a normal Edit normalizes amounts atomically to correct source monetary units; Delete archives even uncorrected but internally consistent legacy sources. Other inconsistent records remain blocked. Edit modal now presents original number, direction, party, vehicle/driver (read-only), date, narration and item cards matching Create layout; editable quantity/rate remain guarded.
- Labour master is **global**: worker Create/List/Edit/Attendance/Payroll eligibility no longer filters by `labours.project_id`. A focused, conditional migration drops that obsolete column and its own FK (no new tables). Sites, Attendance, Site Vouchers and cash Payroll remain project-scoped by their respective tables. Site dropdown posts `subhead_accounting_id`, not `project_head_subheads.id`; AJAX error alerts show the actual server validation message.

**Test gate (no owner results yet):** pull; `php artisan optimize:clear`; `php artisan migrate --path=database/migrations/2026_11_24_120000_make_labours_global_master.php`; `php artisan view:cache`; `php artisan test --filter=Milestone03OwnerBrowserRepairBatchContractTest`; `php artisan test --filter=Milestone03ActualBrowserRepairsContractTest`; `php artisan test --filter=BookingStoredPlotSizePrecisionTest`; `php artisan test --filter=StockDocumentLifecycleContractTest`; `php artisan test --filter=StockDocumentEditorTest`; `php artisan test --filter=ExtraChargeCashEditorTest`; `php artisan test --filter=LabourPaymentEditorTest`; `php artisan finance:audit-posting-balances`. Schema and source writes were not executed by the assistant; verify only on owner's disposable local DB before browser tests.

**Browser targets not yet accepted:** Booking #241 amend price/date and verify identical BO/SV IDs, booking create without discount, no-receipt new Booking delete archives initial BO/SV; EC main list no ECP, per-EC Payments history modal with nested Cash ECP Edit/Delete, unpaid EC full Edit + paid EC identity restriction; Stock Entry/Bill Edit/Delete both old and new stock sources; Labour global worker visible in another project, Site assigned to selected PHS, payments project-scoped. Previously accepted JV, CR/DR/CCR/CDR/BOR/BOP/PPR/BD/BW and no-flash UI checks remain PASS.

## Milestone 03 — 2026-11-24 owner browser defects: booking, EC/ECP, stock, labour

**Owner browser acceptance:** JV full lifecycle PASS. SV is created by Plot Sale/Booking, **not** by the standalone SV directory; do not ask owner to create SV from SV listing. Existing M03 CR/DR/CCR/CDR/BOR/BOP/PPR/BD/BW, counter-account and no-flash filter browser cases remain PASS and must not be repeated.

**Fixes committed, owner local/browser retest outstanding:**
- Labour `/admin/labours` fatal `Class App\\Services\\Finance\\V2OriginalWorkflowAccess not found`: remove obsolete condition and unreachable mode-only form from `resources/views/admin/labours/index.blade.php`; normal unified workflow retained. No V2-named class reintroduced.
- Plot Sale deletion: jQuery posts `booking_id` but `BookingController::destroy_booking` previously read `id`; now validates and reads exact submitted `booking_id`. Existing project scoping and financial history guard remain. The register now shows returned 409/403 in SweetAlert instead of `alert('Error deleting booking')`. **SV or receipt history legitimately blocks ordinary Delete; use audited Booking Cancellation**. Booking #241's **Edit** failure remains unresolved until the exact Laravel log exception is reviewed; current `BookingController::updateBooking` logs `Booking amendment failed.` with the exception. Do not claim it fixed.
- EC/ECP: Extra Charge register previously selected only `null` and `EC` sources, hiding all active `ECP` payments from Edit/Delete buttons. Query now includes ECP; list displays its actual `amount_in` and linked payment label. Cash ECP uses existing same-source editor. The Edit JSON provides actual debit/credit account names and the modal displays them read-only. Cash ECP debit = project Extra Charge Cash, credit = customer/plot Extra Charge Receivable; EC debit = Receivable, credit = Income. These are source-bound project mappings, not arbitrary changeable party accounts. Parent EC Delete remains correctly forbidden while payments exist; delete eligible ECP first. Other EC customer/plot/charge type changes need an audited source-specific workflow, not ledger identity mutation.
- Stock Entry/Bill: Existing late-open Edit modal waited for both meta and details requests; failure gave no visible modal. Edit now opens immediately, displays loading/errors, explains linked/billed/typed restriction and enables Save only on eligible detail. Both Edit/Delete modals use Bootstrap 5, jQuery Bootstrap or working jQuery fallback if CDN unavailable. `Entry No (optional)` is **the existing Stock Entry Slip No** and links a bill to a specific entry; blank for independent bill; linked entry cannot be deleted/edited independently. No DB migration.

**Local run:** `php artisan optimize:clear`; `php artisan view:cache`; `php artisan test --filter=Milestone03ActualBrowserRepairsContractTest`; `php artisan test --filter=ExtraChargeCashEditorTest`; `php artisan test --filter=StockDocumentEditorTest`; `php artisan test --filter=StockDocumentLifecycleContractTest`; `php artisan test --filter=LabourPaymentEditorTest`; `php artisan finance:audit-posting-balances`. The new focused test is added to finance CI. **Do not claim PASS before owner logs.**

**Owner browser retest:** Labour sidebar > Labour > Labour List (formerly crashed), create cash payment using Labour Payments flow; Stock > Entries > disposable unbilled entry Edit/Delete and Stock > Bills > standalone Purchase/Sale Bill Edit/Delete; Extra Charges > cash EC > Receive Cash > ECP row Edit/Delete; parent EC Delete only after child payments removed; Plot Sales > Booking Edit #241 retry after capturing `storage/logs/laravel.log` latest `Booking amendment failed.` exception, and test Delete on a disposable no-history booking. Do **not** delete actual booking #241 if it has SV/PPR financial history.

## Milestone 03 — DR actions and voucher-list top-filter removal (2026-11-23)

**Code committed; new owner tests pending:** The Daily Voucher Directory previously excluded the `DR` canonical transaction type from the Edit, rejected-revision and Delete URL eligibility lists, although `LedgerController::destroy` and `SameSourceCashVoucherEdit` already supported DR. `DailyVoucherDirectoryController` now includes DR with exactly the same role-scoped checks as other cash vouchers; `RejectedCashVoucherController` GET and POST also admit the canonical DR series. Pending/rejected/verified bank vouchers still use their existing approval, typed reverse, or audited bank-release gates; only eligible cash postings expose Edit/Delete. Delete remains a soft-deactivation of every original ledger leg, not a hard delete. No database migration.

**Top filter-card flash permanently removed from six shared voucher listing views:** daily CR/DR/CP/CCR/CDR/BOR/BOP directory, BD/BW transfer workspace, PPR/Plot Receipt workspace, Plot Purchase workspace, JV/SV directory, and CV directory. Each top filter block is **removed from the server-rendered Blade** rather than hidden after load. Kept table Quick Search, Excel-style column filters, record pagination, and existing New Voucher permission-gated actions, moving BD/BW, Plot Purchase and CV create buttons into their header where needed. Dedicated BD/BW counter account label now explicitly says Counter Account for both cash/manual and verified source; PPR Receiving Account labels the debit side, Plot Purchase Seller/Payable labels the credit side. These families already write both posting sides, so the fix does not invent an unrelated third account. The new `DailyVoucherDrActionAndFilterContractTest` guards the route and HTML contract and is part of focused finance CI.

**Owner terminal commands:** `php artisan optimize:clear`; `php artisan view:cache`; `php artisan test --filter=DailyVoucherDrActionAndFilterContractTest`; `php artisan test --filter=DailyVoucherRevisionCounterAccountContractTest`; `php artisan test --filter=StandardVoucherBalancedLifecycleContractTest`; `php artisan finance:audit-posting-balances`. No execution result from the owner has yet been received for this batch.

**Browser test focus:** Cash DR-2790 (Approved): Edit and Delete actions should now appear for a user with `finance dr edit/delete` permissions; open Edit, see preselected Debit Account and submit same-ID revision; verify approval and both GL rows. Delete an independent disposable approved cash DR only after confirming both ledger sides retire; do **not** delete DR-2790 just to test. For BD/BW, PPR, PP, daily voucher CR/DR and JV/SV/CV listings, reload with hard refresh and confirm no top filters ever appear during skeleton loading; Quick Search/column filter and New Voucher remain usable. Do not repeat previously accepted source narration and posting tests.

## Milestone 03 — Daily Directory actual Edit iframe counter-account repair (2026-11-23)

**Owner browser failure:** CR-846 Edit at `/admin/finance/daily-vouchers?type=CR` omitted the marked **Credit Account** field although Create displayed it. This was **not** the `cash_voucher.blade.php` Edit modal previously changed. Daily Directory renders `finance.daily-vouchers.revise.edit` in an iframe, served by `RejectedCashVoucherController::edit` and `rejected_cash_revision.blade.php`. The prior fix did not reach this route.

**Fixed in active route (pending new browser/terminal gate):** The revision controller loads both original project-owned ledger legs in canonical ID order and the existing counter mapping; the real Edit Blade shows a full-width matching Credit Account for CR/CCR, Debit Account for CP/DR/CDR with the original account preselected and changeable, submits `counter_account_id`, and blocks identical party/opposite mappings before POST. The controller validates the new field; `SameSourceCashVoucherEdit` already validates active selected-project mapping, captures old/new counter account in approval snapshots and updates both ledgers atomically on approval or direct edit. BOR/BOP revisions show the immutable verified bank counter identity read-only (by exact source allocation and active project mapping), avoiding an unauthorized bank allocation change. Single-leg historical vouchers show an explicit legacy read-only note rather than inventing a second row. No migration, no changes to already approved postings. Added `DailyVoucherRevisionCounterAccountContractTest` to the focused M03 CI.

**Required local gate:** `php artisan view:cache`, `php artisan test --filter=DailyVoucherRevisionCounterAccountContractTest`, `php artisan test --filter=StandardVoucherBalancedLifecycleContractTest`, `php artisan test --filter=CashCreditDebitEditContractTest`, `php artisan finance:audit-posting-balances`.

**Required browser gate:** After pulling and cache clear, open CR-846 > Edit from the **daily voucher listing**, check Credit Account is visible and preselected. Repeat DR, CP, CCR and CDR; change a two-leg Cash voucher counter mapping and submit with reason; approval ON should retain old balance until approval, then update both GL lines. Reopen Edit to confirm selected account persists; reject main/counter collision; BOR/BOP rejected revision shows read-only bank counter. Historic single-leg Edit shows explicit legacy note. Earlier M03 create/approval browser tests are owner-confirmed PASS and must not be repeated.

## Milestone 03 — Counter-account Edit modal parity (2026-11-23)

**Owner acceptance update:** Milestone 03 browser + local terminal groups 1/2/3 (standard two-leg vouchers, PPR, verified bank adjustments) explicitly confirmed PASS; separate CCR-7 / CDR-5 approval browser tests also confirmed PASS. Do not relist those accepted tests as pending.

**New focused fix (committed, pending owner local/browser verification):** Edit previously hid the opposite account when the API returned NULL (notably CP) and the jQuery AJAX save payload omitted `counter_account_id` even when the selector appeared. `LedgerController::show` now returns the canonical party-side ledger, the exact second standard CR/DR/CP/CCR/CDR posting account, and for BOR/BOP the matched `project_bank_accounts` bank identity. The Edit modal now auto-selects the existing standard opposite account, allows switching it from the same selected-project account list, sends it in the AJAX edit request, validates selection, and resets between vouchers. The backend still revalidates different active same-project mappings and applies both ledger-leg updates within the existing same-source edit/approval snapshot flow. The bank-only BOR/BOP counterpart is displayed with its actual Bank name/account title **read-only**, since bank custody allocation is immutable in normal Edit; any bank-side mapping change still requires the audited bank-source correction workflow. Old single-leg historic vouchers have no fabricated counter-account. No migration.

**Verification gate:** `php artisan view:cache`, `php artisan test --filter=StandardVoucherBalancedLifecycleContractTest`, `php artisan test --filter=CashCreditDebitEditContractTest`, and posting-balance audit. Browser: open existing two-legged CR/DR/CP/CCR/CDR Edit, see the correct selected opposite Debit/Credit Account; change to another active selected-project mapping, submit with reason, confirm approved/draft workflow and both GL mappings; reopen to ensure persistence; switch between vouchers to ensure no stale account. BOR/BOP Edit must show the immutable actual linked Bank Account rather than an unrelated party mapping. An approved BOR/BOP is **not** editable via this route; bank-source correction/reissue is separate. No need to repeat already accepted create/post/approval tests.

## Milestone 03 — Legacy CP standard voucher counter-account parity (2026-11-23)

**Implementation (code committed; local acceptance pending):** The standard `CP` Cash Payment form is also included in generic opposite-account selection, project validation and two-leg Dr/Cr writer, except where a request updates an already-existing Online/Cheque pending clearance (which must not create another ledger leg). `BalancedStandardVoucherIntegrity`, same-ID cash Edit, approval validation and cash register one-row deduplication support new CP, preserving historical one-leg CP entries and DR bank-clearance handling. `BalancedStandardVoucherIntegrityTest` and `StandardVoucherBalancedLifecycleContractTest` include CP. No schema change.

## Milestone 03 — Original single-booking PPR balanced Cash/Bank counter-account (2026-11-23)

**New original PPR code (pending owner local/browser verification):** The existing Plot Receive Payment > New Voucher modal now exposes a project Cash/Bank opposite account. Payment Type Cash filters Cash account options; cleared Cheque/confirmed Online filters selected-project active bank mappings. `BookingController::deposit` validates the account in its project-locked transaction, prohibits same-account collision with the booking receivable, and creates a second PPR ledger row (`amount_out`) balancing the existing receivable (`amount_in`). `booking_vouchers.ledger_id` retains its original canonical receivable row ID. The duplicate-slip replay checks permit exactly the two verified, same-source opposite rows instead of mistaking them for an extra payment. Existing historical one-leg receipts are not backfilled. No new table/migration.

**PPR lifecycle:** New `BalancedOriginalPprIntegrity` checks exact two-leg polarity, distinct account, original customer-ledger source and canonical receivable ledger ID. `DailyVoucherApprovalWorkflow` checks and activates the two linked legs at approval; creation deactivates both for pending approval. `BookingReceiptCashEditor` now Edit/Delete updates or soft-retires both Cash PPR ledgers with the same original receipt, booking voucher and source IDs. `BankVoucherAllocationRelease`, `BankManagementCascadePlanner`, and `BankSourceReissueCorrection` validate/release both verified Online/Cheque PPR ledger legs under audited source correction; one-leg historic receipts remain supported. PPR listing de-duplicates the counter-leg while general ledger retains both. Original PPR same-ID *verified bank amount* correction remains on audited bank-source reissue path, not unsecured Cash Edit.

**Added test coverage:** `BalancedOriginalPprIntegrityTest`, expanded `BookingReceiptCashEditorTest` for two-leg original Cash Edit/Delete and `BankVoucherAllocationReleaseTest` for two-leg PPR release, updated `PprVerifiedSourceContractTest`. The dedicated finance CI job lints this PPR guard and editor and runs these focused cases. **No verified new GitHub CI or Laragon result yet.** Required new browser checks: Original PPR Cash, Cheque and Online create with distinct selected project account, exact two GL lines/one PPR slip, approval OFF/ON, Cash Edit/Delete and bank correction/reissue; original booking voucher and historical one-leg records still function.

## Milestone 03 — M04 compatibility for balanced bank corrections and typed source reissue (2026-11-23)

**Additional implementation:** Existing `BankLinkedCorrection` same-ID amount adjustment previously assumed one `ledgers` row and updated that row alone. It now locks/verifies the exact balanced BOR/BOP or CR/DR legs and applies the updated amount to **every ledger leg in its original polarity** within the same transaction, preserving IDs and recording both ledger identities in the fingerprint/snapshot. Legacy single-leg source correction remains available. `BankSourceReissueCorrection` now accepts two-leg BOR/BOP and CR/DR, checks all posting states before source replacement, and uses typed BD/BW and PPR_TYPED/PPR_TYPED_DRAFT identities for preview instead of casting their IDs to `customer_ledger` IDs. Existing `BankManagementSourceMutation` continues to perform typed custody releases within its transaction; all preview changes are subject to fingerprint checks. Missing typed source schema fails closed, and historical allocations are not rewritten. No new table/migration.

**Added coverage:** Two in-memory `BankLinkedCorrectionTest` scenarios verify that direct amount correction preserves 2 balanced CR/DR rows; `BankLinkedCorrectionContractTest` now asserts multi-leg updates. Focused finance CI lints both source-correction services and runs corresponding tests, but a definitive new-run PASS has not been obtained. Old owner browser acceptance of Milestone 04 predates these new balanced-ledger changes and is **not** treated as validation of this extension.

## Milestone 03 — Universal standard voucher two-leg accounting implementation (2026-11-23)

**Current branch code batch (unverified locally):** CR/DR and CCR/CDR create forms now require one project-specific opposite ledger account, while the original Account Type / Accounts / Child Account still selects the party leg. BOR/BOP retain their active-project-bank-only counterpart. New CR/DR store and CCR/CDR cash-only writer post linked debit/credit ledger rows in the existing `ledgers` table and reject a same-account/cross-project/deactivated-account choice. CCR/CDR revalidate both accounts in their posting transaction; pending CCR/CDR and CR/DR approvals hold **both** legs inactive. No new financial table or migration.

**Lifecycle:** `BalancedStandardVoucherIntegrity` validates exact CR/DR/CCR/CDR polarity, both equal amounts, two independent account mappings, and ledger series. `DailyVoucherApprovalWorkflow` checks pending two-leg sources before activation, preserving historical one-leg paths. `SameSourceCashVoucherEdit` supports same-ID **cash** CR/DR/CCR/CDR two-leg amount/account/date edits, two-leg pending before-image checks and simultaneous approval/direct updates; it also corrects DR amount_out proposal and DR source eligibility. New verified Online/Cheque CR/DR editing remains controlled via existing bank-source correction/release, not direct cash editing. M04 `BankVoucherAllocationRelease` and `BankManagementCascadePlanner` now validate and release both two-leg verified CR/DR entries; historic one-leg verified sources retain their original release contract. CR/DR/CCR/CDR cash and debit registers now show one canonical voucher row while the GL retains both ledger legs. The edit modal loads editable opposite account only for supported two-leg standard sources.

**Tests added:** `BalancedStandardVoucherIntegrityTest`, `StandardVoucherBalancedLifecycleContractTest`, three new source-release scenarios in `BankVoucherAllocationReleaseTest`, updated `CashCreditDebitEditContractTest`. Dedicated M03 CI adds PHP syntax checks and new focused tests. CI execution outcome has not yet been independently verified, and the user's Windows/Laragon tests and browser sign-off remain necessary. Do not mark Milestone 03 closed from code commits alone.

**Local gate (non-destructive):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=BalancedStandardVoucherIntegrityTest
php artisan test --filter=StandardVoucherBalancedLifecycleContractTest
php artisan test --filter=CashCreditDebitEditContractTest
php artisan test --filter=BankVoucherAllocationReleaseTest
php artisan test --filter=DailyVoucherApprovalWorkflowTest
php artisan test --filter=BalancedBankVoucherAccountContractTest
php artisan finance:audit-posting-balances
```

**Required browser sign-off:** create CR/DR/CCR/CDR each with distinct opposite project account, inspect exact two GL legs and one listing/print face amount; confirm two legs held inactive pending approval and activated together, rejected approval inactive; edit cash amount/party/counter account with same voucher ID and approval ON/OFF, then void with history; for verified CR/DR source release/replace verify both ledger legs retired and allocation immutable; retry cross-project/collision/same-source overspend; regress BOR/BOP, BD/BW and original/typed PPR. Existing pre-batch **9 tests / 47 assertions** and six-project audit are owner-verified PASS; this new batch still needs re-run locally.

## Milestone 03 — Bank selector double-border screenshot repair (2026-11-23)

**Owner local gate confirmed PASS:** BalancedBankVoucherAccountContractTest 3 tests / 27 assertions, BalancedBankVoucherIntegrityTest 6 tests / 20 assertions, `view:cache` PASS, active posting balance audit six projects clean (before this UI-only adjustment).

**Issue from screenshot:** BOR/BOP bank picker showed a nested/double field. Unlike every other TomSelect field, its original `<select>` had a `form-control` class, and the newly added extra boxed row amplified the doubled visual control. **Fix:** removed the bootstrap input class from bank source select, removed the separate boxed row, placed the bank control inside the normal three-column voucher form grid, and styled TomSelect wrapper as borderless while giving the actual `.ts-control` a single border. Added contract regression for one input and grid integration. No new database tables or migrations.

**Unverified:** Browser screenshot after this change, account availability, CR/DR generic counterpart posting/edit lifecycle, and all remaining 9 acceptance scenarios. Never count frontend source assertions as browser acceptance.

## Milestone 03 — Pending approval all-leg fix and bank selector layout (2026-11-23)

**Implemented (not yet verified locally/browser):** The standard cash voucher writer previously deactivated only the first ledger row for a newly submitted BOR/BOP approval while leaving its linked bank-side second row active. `LedgerController::store` now deactivates **all project-scoped ledgers for the exact customer_ledger source** atomically within the existing approval transaction; the existing `DailyVoucherApprovalWorkflow::setPostingState` already activates/deactivates both project-scoped rows on decision. `BalancedBankVoucherAccountContractTest` now guards against regression to an `id = first leg` update. The BOR/BOP bank account selector also has a compact contained layout and consistent TomSelect width/spacing in the embedded cash voucher form. No database migration or new table was added in this batch.

**Verification still required:** `php artisan test --filter=BalancedBankVoucherAccountContractTest`, `php artisan test --filter=BalancedBankVoucherIntegrityTest`, `php artisan view:cache`, and BOR/BOP Approval ON browser check that **neither** leg affects active balances before approval. Run `php artisan finance:audit-posting-balances` on the user's configured development database. Fresh CI was not established from this edit. Existing CR/DR generic two-leg account UX and its Edit/Delete/release lifecycle remain pending; do not claim Milestone 03 complete.

## Milestone 03 — Typed multi-plot PPR verified bank custody completed in code (2026-11-23)

**Latest verified isolated CI:** Dedicated Milestone 03 finance source integration job PASS **112 tests / 789 assertions**, including inherited original PlotEntryWriter regressions, new typed multi-plot PPR verified Cheque direct post, immutable claim, double-spend denial, release/soft-void, approval-pending reservation, approved draft transfer, rejected draft capacity release, bank-profile validation, BOR/BOP balanced posting, BD/BW typed custody, original PPR, and M04 correction/reissue. Shared jQuery Online/Cheque narration tests PASS. Note: these are isolated SQLite tests; user Laragon migration and browser tests remain pending. The unrelated historical Database V2 CI jobs continue to fail their existing legacy schema/seeder checks and do not establish an M03 finance failure.

**Typed PPR implementation:** `PlotEntryWriter::receive` accepts `payment_type` (Cash=1, Online=2, Cheque=3) and a selected `passed_source_method`/`passed_source_id`. Verified PPR requires an ACTIVE selected-project bank `cash_account_id` profile for its Debit Bank leg, while chosen booking receivables are credited in one balanced typed batch. The management intake's `account_mapping_id` is not falsely treated as the bank-side account. Cheque/Online clearance and unallocated remaining balance are reverified inside posting transaction before immutable `PPR_TYPED` allocation. `PlotVoucherApprovalDraftWriter` reserves `PPR_TYPED_DRAFT` at submission (no posting), and `DailyVoucherApprovalWorkflow` approves by atomically transferring the reserved amount into a posted source; rejected approvals release capacity with immutable history. `TypedPlotReceiptBankCustody` implements M04 source-correction release, exact original receipt source/posting/legacy-ledger/booking allocation integrity checks, active source soft-void and ledger leg deactivation. `BankManagementSourceMutation` and `BankManagementCascadePlanner` now route both posted and pending typed PPR allocations without mistakenly referring to `customer_ledger`. Ordinary typed Edit/Delete/Reverse is blocked for source-linked PPR until audited source release; Cash PPR retains prior editing. **No new table or migration is needed for typed PPR; existing shared allocation table supports types `PPR_TYPED` and `PPR_TYPED_DRAFT`.**

**UI:** The separate typed multi-plot PPR modal now offers Cash, Online or Cheque, shares the same confirmed/cleared incoming-source radio picker and single SOURCE narration formatter with the original single-booking PPR modal. It enforces selected source and available balance over the aggregate of all selected booking allocations. The main New Voucher original single-booking PPR entry remains unchanged and already supports verified sources.

**Local gate (M03 now has a migration for balanced BOR/BOP only):**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan migrate
php artisan view:cache
php artisan test --filter=BalancedBankVoucherIntegrityTest
php artisan test --filter=BalancedBankVoucherAccountContractTest
php artisan test --filter=BankVoucherAllocationReleaseTest
php artisan test --filter=TypedBankVoucherCustodyTest
php artisan test --filter=TypedPlotReceiptBankCustodyTest
php artisan test --filter=TypedPlotReceiptBankCustodyContractTest
php artisan test --filter=PprVerifiedSourceContractTest
php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest
php artisan finance:audit-posting-balances
node tests/JavaScript/verified-source-narration.test.cjs
```

**Browser sign-off still REQUIRED:** test BOR/BOP active bank selector, exact Dr/Cr balanced ledger, one listing row, print face amount, approval ON/OFF, cancellation/reissue; BD/BW cleared Cheque and confirmed Online with release; original PPR Online/Cheque with approval and booking voucher; typed PPR multi-plot modal with at least two active bookings and partial verified source allocation, approval ON/OFF, source mutation and no duplicate allocation. Also confirm manual Cash paths unchanged and six-project audit clean.

**Further account UX requested historically but not yet accepted:** CR/DR one generic opposite-side debit/credit account selector (not only bank vouchers) needs its own full dual-leg cash/posting edit lifecycle and regression. Do not conflate the completed **BOR/BOP bank-only opposite-side** with CR/DR generic counterpart redesign, and do not close Milestone 03 before owner's browser sign-off and decision on this remaining UX item.

## Milestone 03 — BOR/BOP bank-only opposite-side and balanced ledger integration (2026-11-23)

**Owner accepted:** Original verified source narration **7/7 manual browser checks PASS** (CR/DR/BOR/BOP, BD/BW, PPR). Prior manual BD/BW checks also PASS.

**Implemented in this batch:** The BOR and BOP voucher creation forms now expose ONE **project-active bank-only** dropdown. BOR label: **Debit Account (Bank)**; BOP label: **Credit Account (Bank)**. Bottom Account Type/Accounts/Child Account remains the opposite (party) account. Both controls are required. The bank picker is populated from `project_bank_accounts` scoped to the selected project and active records, and the POST writer revalidates project and mapped `project_head_subheads` under a project DB lock, prohibiting identical bank/party mappings. `LedgerController` atomically creates two `ledgers` rows for new bank vouchers: **BOR: Dr Bank / Cr Party**, **BOP: Dr Party / Cr Bank**. The original `customer_ledger` maintains the voucher identity and face amount. The immutable allocation now records the selected `bank_account_id` via a **single nullable column** added to the existing `finance_bank_voucher_allocations` table. There is no new table. Migration file: `2026_11_23_170000_add_bank_account_identity_to_finance_voucher_allocations.php`. Historical allocations with NULL bank ID retain existing single-leg shape and are NOT rewritten.

**Approval and release:** `BalancedBankVoucherIntegrity` validates project bank identity, exact opposite account, both posting directions and amounts, and leg cardinality. The approval handler now activates the two pending legs only after integrity verification; M04 bank-source replace/withdraw releases both legs atomically without deleting financial history. The dependency planner accepts both balanced new vouchers and historical single-leg records. Existing bank source partial balance, permissions, and custody controls are unchanged. Cash voucher list filters out the additional bank-side row to avoid duplicate BOR/BOP display while the actual GL keeps both legs; listed/printed amounts come from the canonical `customer_ledger` face value, not the opposite-polarity party leg.

**Tests:** Extended isolated `BankVoucherAllocationReleaseTest` with posted balanced BOR release and BOP wrong-direction rejection. Added `BalancedBankVoucherAccountContractTest` to guard form, migration, writer, release and non-duplicated list. Dedicated M03 GitHub CI job now lints `BalancedBankVoucherIntegrity`, `LedgerController` and migration, and runs the new contracts plus previous BD/BW/PPR financial regressions. CI PASS is not the same as actual Laragon browser sign-off; owner local testing remains required.

**Run this migration and tests locally FIRST:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan migrate
php artisan view:cache
php artisan test --filter=BalancedBankVoucherAccountContractTest
php artisan test --filter=BankVoucherAllocationReleaseTest
php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest
php artisan test --filter=TypedBankVoucherCustodyTest
php artisan test --filter=PprVerifiedSourceContractTest
php artisan finance:audit-posting-balances
```

**BOR/BOP browser tests REQUIRED (disposable records only):**
1. BOR > New: only active banks for selected project appear in Debit Account (Bank). Choose separate Party Account, cleared incoming Cheque/Online source; save with approvals OFF. Confirm amount, BOTH real GL rows (Dr bank, Cr party), one voucher in listing, correct print amount, immutable source allocation, no duplicate.
2. BOP > New: only active banks in Credit Account (Bank), cleared outgoing source; save. Confirm Dr party, Cr bank, one voucher, print amount.
3. Approval ON: both bank and party legs inactive while pending; approving activates both and does not create extra legs; rejecting keeps both inactive. Cross-project bank ID and bank ID mapping equal to party account must reject.
4. Bank management source replacement/withdrawal: old posted BOR/BOP source deactivates BOTH legs, one immutable release record, original evidence remains in historical view; replacement creates a new source ID and cannot falsely spend old balance.
5. Previously posted single-leg BOR/BOP records still display in reports, print and release through their historical legacy path; they must NOT be rewritten. Finance audit should remain clean.

**Remaining Milestone 03:** The separate typed multi-plot `postPlotReceipt()` API intentionally remains fail-closed for verified Cheque/Online custody because it has a different source/draft/release identity than the **original single-booking New PPR voucher** users select in the browser. Do not count this separate API as source-linked or claim all internal variants complete. User's 7 visible voucher forms now have the implemented source picker, but new BOR/BOP approval/browser acceptance is still pending.

## Milestone 03 — BOR/BOP narration parity for BD/BW and original PPR (2026-11-23)

**User browser observation:** BOR/BOP verified Online descriptions automatically append `SOURCE Online | Transaction ID / Reference | Sending Bank | Receiving Bank | Clearing Date`. The same source evidence was not appended to BD/BW or original PPR; their picker previously overwrote manual narration with management `purpose`.

**Implemented:** Shared jQuery utility `public/js/finance/verified-source-narration.js` now builds BOR/BOP-identical source lines for all three voucher entry screens: existing CR/DR/BOR/BOP cash voucher iframe; BD/BW bank transfer workspace; original single-booking PPR. Cheque fields: `SOURCE Cheque | Title | Cheque Number ****last4 | Bank Name | Clearing Date`. Verified source is selected from the existing project/eligibility-filtered picker; user narration is retained *above* the appended evidence. Changing sources replaces prior source evidence rather than duplicating it; returning to manual/Cash removes the generated evidence without wiping the operator's text. The selected management `purpose` no longer overwrites the narration. If the final description exceeds the form's `maxlength`, application blocks source Apply with an error and leaves the manual text unchanged. No schema change and no posting writer change in this batch.

**Regression:** `tests/JavaScript/verified-source-narration.test.cjs` exercises exact Online/Cheque output, five voucher families, source re-apply and replacement, Cash clearing, old multiline evidence cleanup, max-length refusal and presence of utility on all three forms. The dedicated Milestone 03 GitHub Actions job runs this Node test before existing isolated SQLite 50-test finance suite.

**Browser check required:** In BOR/BOP, BD/BW and Plot Receive Payment > New Voucher, choose Online with a confirmed source and verify the same SOURCE block in Details/Description, with manually typed narration on the first line. Reopen and choose a different verified source or switch Payment Type to Cheque: previous SOURCE line is replaced (no duplicate), with masked cheque number. Switch to Cash/Manual where supported: source line disappears, manual text remains. Save sample BD/BW/PPR and verify voucher history/report narration retains the same text. Use disposable test records only. PHP safety tests and all-project audit remain necessary for M03's wider unaccepted integration. **This narration batch does not close outstanding BOR/BOP accounting counter-leg work.**

## Milestone 03 — Verified BD/BW typed transfer integration (2026-11-23)

**Implemented and committed (NOT YET LOCAL-TEST VERIFIED):** Bank Deposit (BD) and Bank Withdrawal (BW) now have a Payment Type selector (Cash/Manual, Online, Cheque) with a modern single-radio verified management source modal from the shared passed-source endpoint. The selected incoming/outgoing instrument's mapped project account is used as the **counter-account**; the active `project_bank_accounts` dropdown remains the bank-side debit/credit leg. Original Cash/Manual BD/BW remains available and unchanged. Voucher date, amount, reference, counter-account and narration use the existing Ajax modal. Cash/Manual exposes cash-only counter-accounts; verified Cheque/Online uses the source's current `project_head_subheads.account_mapping_id` and strictly rejects unverified/cross-project/mismatched amounts.

**Backend custody/approvals:** `BankTransferWriter` accepts optional verified bank intake method/ID (separate from the old `linked_customer_ledger_id` Cheque flow), checks active source and amount in a project-locked posting transaction and creates `finance_bank_voucher_allocations` with type BD/BW and `voucher_id = finance_posting_batches.id` only AFTER balanced general ledger linkage is established. `BankTransferApprovalDraftWriter` reserves `BD_DRAFT`/`BW_DRAFT` allocation before returning a pending approval and persists the source identity in **two new nullable columns** on `finance_bank_transfer_approval_drafts`. `DailyVoucherApprovalWorkflow` transfers the immutable draft reservation to the posted batch via an append-only `approval_transfer` release; rejection cancels the draft claim. `TypedBankVoucherCustody` implements strict corrected-source withdrawal/cancellation with project, batch, typed ledgers, amounts and original allocation checks; M04 `BankManagementSourceMutation` dispatches typed source releases rather than erroneously using customer-ledger IDs. `BankManagementCascadePlanner` now includes BD/BW typed/draft dependencies. Linked typed vouchers cannot use ordinary Edit/Delete/Reverse; released source leaves history and typed ledger legs inactive. No new table. **Forward migration**: `2026_11_23_150000_add_verified_bank_source_to_transfer_approval_drafts.php`.

**Existing current PPR:** Original single-booking PPR uses M04 `customer_ledger` allocation and is integrated as described below. The legacy typed **multi-plot** `PlotEntryWriter` API is separate and still rejects an injected bank source; the "New voucher" button intentionally uses the original single-booking PPR modal.

**Focused code tests added:** `TypedBankVoucherCustodyTest` (isolated SQLite writer/custody plus inherited existing BD/BW tests); `SevenVoucherTypedBankCustodyContractTest`; updated `SevenFamilyBankSourcePickerContractTest`; PPR `BankVoucherAllocationReleaseTest` expanded; `PprVerifiedSourceContractTest`. **These have NOT run on user's Laragon yet.**

**Run BEFORE browser testing**:
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan migrate
php artisan view:cache
php -l app/Services/Finance/TypedBankVoucherCustody.php
php -l app/Services/Finance/BankTransferWriter.php
php -l app/Services/Finance/BankTransferApprovalDraftWriter.php
php -l app/Services/Finance/DailyVoucherApprovalWorkflow.php
php -l app/Http/Controllers/Finance/VoucherController.php
php -l app/Http/Controllers/BookingController.php
php artisan test --filter=SevenVoucherTypedBankCustodyContractTest
php artisan test --filter=TypedBankVoucherCustodyTest
php artisan test --filter=PprVerifiedSourceContractTest
php artisan test --filter=BankVoucherAllocationReleaseTest
php artisan test --filter=SevenFamilyBankSourcePickerContractTest
php artisan test --filter=BankTransferWriterTest
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest
php artisan finance:audit-posting-balances
```

**Browser acceptance REQUIRED after local tests green**:
- Manual BD and BW: create/edit/delete retains accepted cash behavior.
- BD Cheque and BD Online: choose only cleared/confirmed **incoming** instrument in selected project; verify source mapping, source reference, amount <= remaining; Save with approval OFF posts exact balanced bank debit/counter credit and source allocation; repeat source over budget rejected.
- BW Cheque and BW Online: only cleared/confirmed **outgoing**; bank credit/counter debit, source allocation, no double spend.
- Approval ON for BD/BW: Save creates pending draft and source reservation with NO posting; approval creates original batch and audited transfer release; rejection releases pending capacity; correction/reissue while pending cancels draft and source claim without posting.
- M04 source correction/reissue for posted BD/BW: retires exact source and all typed/legacy posting lines, appends single allocation release; history retained; no duplicate ledger effect; wrong project source rejected.
- Original PPR Cheque/Online: source modal, source claim/booking voucher, approval and bank management reissue, as detailed below; original Cash PPR remains functional.
- CR/DR/BOR/BOP: existing verified picker remains working; exercise cash/cheque/online accounting as appropriate.
- Verify all-project `finance:audit-posting-balances` remains clean and report histories are correct.

**Still open for full Milestone 03 closure:** BOR/BOP's requested **single real bank-only opposite posting account** is NOT implemented; original single-leg accounting writer must be reconciled to balanced posting first. Untouched typed multi-plot API still requires a distinct Cheque/Online allocation lifecycle if used as a new production form. All the current new typed/source features must pass local and browser acceptance before closed. Prior Milestone 03 batches beyond user's already accepted 1/2/3 still need independent confirmation. Do not mislabel M03 as 100% complete.

## Milestone 03 — Original PPR verified-source writer + release and modal (2026-11-23)

**Implemented new functional PPR scope:** The current **New voucher** entry on Plot Receive Payment opens the original single-booking PPR modal (`prOriginalCreateModal`), which writes a `customer_ledger` PPR plus its canonical `booking_vouchers` and one receivable `ledgers` entry. This writer can use the already-installed M04 bank voucher allocation table. Online/Cheque Payment Type now opens the verified management source picker with project-scoped cleared incoming Cheque / Confirmed incoming Online only; chosen reference, verified passing date and available amount fill the form. Existing manual Cash selection remains unchanged. The separately available legacy *typed multi-plot* `postPlotReceipt()` still does not accept bank source fields and is NOT silently routed through the single-booking writer.

**Backend:** `BookingController::deposit` PPR branch now requires `passed_source_method` + `passed_source_id` for payment types 2/3, rejects bank claims on Cash, validates management evidence and remaining amount using `PassedBankVoucherClaim::verify()` while holding project transaction lock, and writes immutable `PPR` allocation in the SAME transaction after source/ledger creation. A replay with a different instrument identity is rejected. Source reference is kept in `t_number` and immutable claim; the original PPR slip/reference remains a unique voucher identity and cannot be conflated with a bank instrument reused for partial allocation. Bank selection is required when noncash. Existing PPR approval submission remains unchanged; allocation is reserved even while PPR waits for approval.

**Source correction and release:** M04 `BankVoucherLegIntegrity` now validates original PPR's *customer_ledger.amount_out* against the single *ledgers.amount_in* leg, and `BankManagementCascadePlanner` knows PPR. `BankVoucherAllocationRelease` authorizes verified `PPR` identity, deactivates source and ledger through existing posted/pending/rejected release transaction and retires the matching `booking_vouchers` record without hard deletion. Existing CR/DR/BOR/BOP behavior remains. Tests extended: `BankVoucherAllocationReleaseTest` has posted PPR reissue/once-only release and pending PPR rejection cases; `PprVerifiedSourceContractTest` guards frontend + source linking contracts. No migration or new table in this PPR batch.

**LOCAL TESTS REQUIRED before browser sign-off:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Http/Controllers/BookingController.php
php -l app/Services/Finance/BankVoucherAllocationRelease.php
php -l app/Services/Finance/BankVoucherLegIntegrity.php
php artisan test --filter=PprVerifiedSourceContractTest
php artisan test --filter=BankVoucherAllocationReleaseTest
php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest
php artisan test --filter=VerifiedBankInstrumentContractTest
php artisan finance:audit-posting-balances
```

**PPR browser acceptance REQUIRED after green local tests (disposable only):**
1. Plot Receive Payment > New voucher: choose Cash. No bank-source picker; previous PPR Cash save/approval stays functional.
2. Choose Online: modal opens with only confirmed receipt sources in selected project. Select one and Apply. Transaction reference/passing date/bank and remaining amount appear; choose a valid Bank if the source's bank name does not match an option. Save a partial amount, confirm PPR voucher and bank-source remaining balance.
3. Choose Cheque: only cleared incoming cheques, choose one; create PPR, confirm 1 source allocation and linked BookingVoucher/ledger (subject to approval). Reject forged source ID, over-allocation, failed clearance, cross-project ID and duplicate replay without mutation.
4. Approval ON: pending PPR remains inactive until approval. Approved shows posted; rejection keeps original history.
5. M04 source correction/replace: posted PPR becomes inactive, its booking voucher becomes inactive, release record exists once, original financial evidence stays; repeat release rejected.
6. Existing CR/DR/BOR/BOP selection popup remains operational.

**Still NOT COMPLETE in Milestone 03:** BD/BW typed verified-source Payment Type and release/draft approval writer + frontend; typed multi-plot receipt source claim (separate from currently used original single-booking PPR); BOR/BOP genuine bank-only opposite-side posting account. Do not mark M03 complete or run unimplemented flows as browser tests.

## Milestone 03 — BD/BW browser ACCEPTED; seven-source integration active (2026-11-23)

**Owner acceptance:** BD/BW manual Create/Edit/Delete, bank/cash ledger and voucher history **6/6 browser checks PASS**; local BD/BW source-identity and writer tests **12 PASS / 83 assertions**, PlotEntryWriter **45 PASS / 298 assertions**, all-project financial audit **6/6 CLEAN**. Do NOT repeat the already accepted manual BD/BW regression unless a new change affects it.

**Seven-family verified-source work:** CR/DR/BOR/BOP production passed-source picker already works, and its direction validation now recognizes BD/BW/PPR. Added `VerifiedBankInstrument`, a non-mutating, project-row-locked backend verification foundation accepting only CR/DR/BOR/BOP/BD/BW/PPR with strict receipt/payment polarity. It checks cleared cheque / confirmed online evidence, original amount integrity, project account mapping, pending corrections, legacy full claims, and unreleased allocation remaining balance in integer cents. The method REQUIRES a surrounding posting transaction; it deliberately does NOT claim/post a voucher. Added `VerifiedBankInstrumentContractTest` and retained the earlier seven-picker contracts. These new tests must be run locally.

**Structural issue still blocking production BD/BW/PPR Online/Cheque creation:** Existing `finance_bank_voucher_allocations.voucher_id` is a **non-null FK into `customer_ledger`**. BD/BW source identities are `finance_bank_transfer_sources.posting_batch_id`; typed PPR source identities are `finance_plot_receipts.id`. Existing M04 `BankVoucherAllocationRelease`, `BankVoucherLegIntegrity`, correction planner and bank source replacement cascade are explicitly CR/DR/BOR/BOP **single-ledger-leg** only. Simply writing an allocation with a typed batch ID would link the wrong FK and may void an unrelated legacy voucher. **DO NOT DO THAT.** New typed identity metadata and a valid release/correction transaction across posted typed legs, draft approval, and PPR booking allocations are mandatory before enabling the BD/BW/PPR Payment Type/Bank Source save UX.

**Remaining acceptance work (NOT COMPLETE):** (1) Forward-compatible typed allocation storage that does not invent `customer_ledger` placeholders; (2) approve-time atomic BD/BW and PPR source claims; (3) M04 linked-source replacement to cancel typed drafts, retire typed posting batches and safely free allocations; (4) BD/BW and PPR Cheque/Online single-selection modals and narration; (5) BOR/BOP actual single counter-account with only project-active bank mappings, not a fake non-posted field; (6) seven-family browser matrix. Do not mark any of these as complete until implemented and locally accepted. No migration or new table has been added in the current verification-guard batch.

**Local focused gate:** `php artisan test --filter=VerifiedBankInstrumentContractTest`, `php artisan test --filter=SevenFamilyBankSourcePickerContractTest`, `php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest`, `php artisan finance:audit-posting-balances`. No browser test needed for the currently committed **backend guard only**; browser tests required after production voucher forms/writers are connected.

## Milestone 03 — BD/BW accounting regression accepted on local tests (2026-11-23)

Owner's latest Laragon result: **BankTransferWriterTest 11 PASS / 74 assertions**, **PlotEntryWriterTest 45 PASS / 298 assertions** (previous run), and **six-project posting audit CLEAN**. Source identity runtime bug in `BankTransferEditor` is resolved. Only newly introduced isolated `BankTransferSourceIdentityContractTest` failed before executing assertions because it extended `PHPUnit\\Framework\\TestCase` but invoked Laravel `base_path()` / `app_path()` without bootstrapping an application. Fixed this test to use `__DIR__` relative paths and literal `$sourceId` assertion; production code unchanged in this latest commit. **Local rerun of that isolated contract pending.** No browser test needed for this PHPUnit-only fix; the prior BD/BW Create/Edit/Delete browser verification remains recommended for the earlier runtime fix.

## Milestone 03 — Latest owner regression follow-up (2026-11-23)

**Owner run after prior fixture update:** `PlotEntryWriterTest` improved to **42 PASS / 3 FAIL**. Remaining failures were stale assertions summing historical inactive posting lines as if they were active. `BankTransferWriterTest` still **10 FAIL / 1 PASS** because `TypedLedgerBackfill` incorrectly reads `finance_bank_transfer_sources.id`, even though the table primary key is **`posting_batch_id`**, not `id`.

**Committed corrections:** Fix the real BD/BW source identity bug in `TypedLedgerBackfill` to use `$link->posting_batch_id` (matches schema, claims, attributions); update the three Plot lifecycle tests to sum only active `finance_posting_lines.is_active=1`, while asserting archived historical credit remains untouched. Do not disable posting ledger gates, change existing printed numbers, or physically remove archived legs. No database migration.

**Local execution still required:** `php artisan test --filter=BankTransferWriterTest`, `php artisan test --filter=PlotEntryWriterTest`, followed by the read-only six-project posting integrity audit.

**Browser tests:** No new browser testing is necessary for the corrected *test assertions*. The BD/BW `TypedLedgerBackfill` runtime change **does** require a focused disposable-data browser check after passing tests: create a normal manual BD and BW in their existing screens, verify successful posting, balanced bank/cash ledgers and correct voucher numbers, then verify each voucher history. Do not test Cheque/Online linking from BD/BW yet: the seven-family source allocation/UI integration is still pending.

## Milestone 03 — Focused PHPUnit regression repair (2026-11-23)

**Owner's latest Laragon log (initial 7-voucher batch, commit f22f826f):**
- `StandardVoucherAccountSelectionContractTest`: **2 PASS / 18 assertions**.
- `SevenFamilyBankSourcePickerContractTest`: **2 PASS / 24 assertions**.
- `BankLinkedCorrectionApprovalIntegrationTest`: **19 PASS / 138 assertions**.
- `finance:audit-posting-balances`: **6 projects CLEAN**.
- `BankTransferWriterTest`: 10 failed, 1 passed because older test setup creates a minimal `ledgers` table missing real balance and attribution columns. Production `PostedVoucherLedgerGate` correctly refuses the unlinked typed lines.
- `PlotEntryWriterTest`: 30 failed, 13 passed: older fixture numbers `PR-TEST-1`, `PP-TEST-1` etc violate the canonical `PPR-N` / `PP-N` writer allocator. In addition the legacy test fixtures lacked original booking receipt numbering fields and an authentic typed-ledger attribution structure.

**Corrections committed:** Add realistic `ledgers` amount/type/status columns and `ledger_source_attributions` to isolated in-memory BankTransfer/Plot fixtures, model `booking_vouchers` project-series numbering columns, use canonical PPR-1/PP-1 for initial creates while preserving intentional edit/correction values, and assert every newly posted typed leg is linked to an authentic general ledger row. **No relaxation** of `PostedVoucherLedgerGate`, no writer number looseness, no database migration and no existing production data modification. **UPDATED TESTS MUST STILL BE RUN LOCALLY**; do not declare green until owner sends results.

```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=BankTransferWriterTest
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=StandardVoucherAccountSelectionContractTest
php artisan test --filter=SevenFamilyBankSourcePickerContractTest
php artisan finance:audit-posting-balances
```

**Browser acceptance for THIS fixture-only repair:** None required if both previously failing test suites pass, because only `tests/Feature/Finance/*` changed in this repair batch. The earlier 7-family rollout DOES require browser tests after actual BD/BW/PPR verified-link writer/UI implementation; its scope is explicitly not yet complete. On the earlier form cleanup, open CR/DR/BOR/BOP and confirm unused top Debit/Credit panel no longer appears, bottom Accounts/Child Account and source popup remain operational; no save is necessary just to check the UI.

## Milestone 03 — Seven-voucher verified bank source + account UI consolidation (2026-11-23)

**Owner approved expanded scope:** Same approved/Cleared Cheque or Confirmed Online management source picker must support all **seven** voucher families: **CR, DR, BOR, BOP, BD, BW, PPR**. Existing voucher-specific lifecycle/approval/ledger/reporting must not be bypassed. Owner reports previous M03 batches 1, 2 and 3 functional browser tests PASS; this *new* seven-family expansion has **NOT** been accepted yet.

**Source direction:**
| Series | Required verified source | Accounting intent |
|---|---|---|
| CR, BOR, BD, PPR | Cleared incoming Cheque or Confirmed receipt Online | Receipt |
| DR, BOP, BW | Cleared outgoing Cheque or Confirmed payment Online | Payment |

**Code inspection finding:** The current production (standard) cash voucher endpoints use selected-project `acct_type`, `accounts_id`, `subaccounts_id` to create canonical `customer_ledger` + `ledgers` rows. The extra `posting_lines[0/1]` Debit and Credit selectors in `typed_posting_fields.blade.php` belong to a disabled alternate balanced writer; `FinanceWorkflowAccess::selected()` returns false. Displaying them together was confusing and their submitted values did not select the normal posting account. **Implemented now:** suppress this obsolete top double-dropdown in the normal ERP mode; preserve the actual bottom account fields and current posting. Regression contract added. This is an interim UI correction, **NOT** a claim that the desired new single opposite-side posting control has been implemented.

**Target one-counter-account business rule:** Credit voucher bottom Accounts/Child Account denotes its credit-side account; show only relevant Debit counter-account. Debit voucher bottom side denotes debit; show only Credit counter-account. For BOR/BOP the counter-account dropdown must be restricted to *selected project's active `project_bank_accounts`* joined with valid `account_mapping_id` rather than arbitrary `project_head_subheads`; ownership and accounting polarity must be checked server-side. Never merely hide an input whose value is required by the active writer. Posting writers must create valid balanced financial evidence; avoid silently creating a phantom counter-leg.

**Specific BD/BW finding:** `bank_transfer_workspace.blade.php` and `VoucherController::postTransferVoucher()` currently run a **cash ↔ bank transfer** through `BankTransferWriter`, where `bank_account_id` is mapped through `project_bank_accounts` and `cash_account_id` is a CASH counter-leg. Optional `cheque_source_id` refers to a different **customer_ledger** cheque custody, not a Cleared `finance_cheque_intakes` or Confirmed `finance_online_intakes` management source. Treating that old field as the requested source picker would cause false linkage. New Payment Type (Online/Cheque) and M04-compatible picker must be integrated into typed transfer writer, approval draft, correct posting claim and release process, plus real bank-specific counterpart treatment.

**Specific PPR finding:** `plot_receipt_workspace.blade.php` currently has no Payment Type and uses the multi-plot `PlotEntryWriter::receive()` to post a receipt against booking/receivable allocations plus its chosen `cash_account_id`. It is NOT the same storage/ledger shape as CR/BOR. Online/Cheque requires adding source identity, matching customer/mapping, atomic allocation after approval (not at pending-draft time), soft-void/reversal custody on edit/delete and source replacement, and source narration; existing cash PPR must remain valid.

**Implemented in this initial expansion batch:** shared read-only verified-source picker now accepts optional `voucher_series` for all seven listed types and rejects a series/direction mismatch (backward compatible to existing callers). CR/DR/BOR/BOP picker sends the real display series. BD/BW/PPR controllers explicitly reject injected `passed_source_id`, `passed_source_method`, or `payment_type` until their typed voucher writer is integrated: **never save a voucher claiming to be bank-linked without a real immutable claim**. No change to prior M04 verified source correction/withdraw and no extra database table or migration.

**Still REQUIRED to complete this expanded scope:** (1) typed BD/BW and PPR source claim/approval/posted voucher link and audited release extension compatible with existing M04 replace-withdraw behavior; (2) BD/BW and PPR Payment Type + single-record Cheque/Online selection modal and one-line details; (3) restrict BOR/BOP single counter-account to active project bank accounts and add true balanced posting; (4) lifecycle permission, idempotency, remaining-balance, multi-voucher allocation, bank source replacement, pending approval and cross-project tests; (5) browser sign-off for all seven series. **Do not mark the seven-family extension complete until the above are done.**

**Initial batch local gate:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php artisan test --filter=StandardVoucherAccountSelectionContractTest
php artisan test --filter=BankSourceReissueContractTest
php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest
php artisan finance:audit-posting-balances
```

## Milestone 04 — CLOSED / OWNER ACCEPTED (2026-11-23)

**Closure basis:** Owner confirmed all functional Cheque/Online browser scenarios PASS, reviewed the redesigned Pending Bank Corrections modal, verified the final `Repl. Pending` badge and button-only Actions menu (no long request/status text), and ran the last terminal gate: `BankManagementRegisterJavaScriptContractTest` **2 passed / 28 assertions**, alongside the previously recorded `BankLinkedCorrectionApprovalIntegrationTest` **19 passed / 138 assertions**, and **six-project posting balances CLEAN**. Other focused bank release contracts were also tested in prior turns. No new schema/table required for final UI fixes.

**Final approved policy:** A Cheque or Online source with **no voucher history** updates its original ID; any historical voucher allocation, even pending/rejected/already released, uses a new unique bank reference, archives/withdraws the old source and related vouchers, creates an unverified replacement and requires fresh bank clearance/confirmation before creating new vouchers. Independent approval settings remain enforced: pending request displayed as `Repl. Pending` with lifecycle/edit/delete actions hidden, original bank status retained internally until decision. Pending approvals cancelled and active financial legs soft-voided only upon approval. Approval review shows human-readable field changes and voucher impacts; bank details auto-append as a single compact narration line.

**Final UI change verified by owner:** Cheque Management snapshot showed `Repl. Pending` in the status cell, no extra `Bank: cleared` or `Request # ... awaiting decision` row text, and existing action-menu buttons instead of inline explanatory strings. Equivalent Online implementation shares the accepted contract.

**Milestone status: CLOSED. Do not reopen or redesign Milestone 04 without a newly reported actual regression.** Previous Milestone 04 notes lower in this README are chronological and superseded wherever they describe old same-ID linked-voucher behavior or pending acceptance.

## Milestone 03 — NEXT ACTIVE BATCH (2026-11-23)

Milestone 03 stays **PARTIAL** because repository documentation does not yet record full browser acceptance for the remaining voucher/source families. The immediate next batch is **verification-first, then targeted fixes**; do not rewrite already accepted Plot/JV/CV flows.

1. **SV and JV latest lifecycle:** run `SalesVoucherFullLifecycleContractTest`, `JournalApprovedCorrectionContractTest`, `JournalPostingWriterTest` and test draft/approved Create, same-ID Edit, add/remove legs, logical Delete; verify current ledgers, no duplicate postings, and matching AJAX response.
2. **Cash voucher family CR/DR/CCR/CDR and BOR/BOP:** run `CashPostingWriterTest`, `LinkedVoucherLedgerRetirementTest`, `BankTransferWriterTest`; browser test each original voucher Create, Edit, Delete, approval and relevant cheque/online picker selection. Reuse the **closed M04 custody writer** for linked source effects; never mutate bank source tables directly from voucher controllers.
3. **PPR, EC/ECP and Labour:** run `BookingReceiptCashEditorTest`, `ExtraChargeCashEditorTest`, `LabourPaymentEditorTest`; verify source/booking/extra-charge/worker ownership, same-source edits and soft deletes, approval and matching Party Ledger. Do not override typed-source ownership.
4. **Stock Entry / Bill:** run `StockDocumentEditorTest` and `StockDocumentLifecycleContractTest`; browser verify quantity and line corrections, inventory non-negative guards, billed source dependencies, AJAX Bootstrap 5 modals and archival of stock/ledger rows.
5. **Permissions / shared reporting:** verify staff vs approver vs admin project-scoped permissions (also outstanding M02), Daily Voucher Directory, Party Ledger, Trial Balance, stock/labour reports, full all-project posting-balance integrity. Only mark M03 complete when user confirms browser matrix and tests. No new tables except where demonstrably required.

**Reference for scenario-by-scenario gates:** `docs/MILESTONE_03_BROWSER_ACCEPTANCE_2026_11_19.md`, which remains an unclosed checklist. Historical test-status lines within that older document are superseded by fresh owner runs, not automatically PASS merely because M04 closed. **M05 Reversal ON/OFF** follows M03; **M06 centralized Activity Audit** stays last.

## Milestone 04 — FINAL CORRECTION RULE (2026-11-23): linked records replaced, no-voucher records edited on original ID

**This business decision supersedes the earlier same-ID soft-void/reissue approach; owner local tests/browser acceptance PENDING.**

- **Any actual voucher allocation history** (including pending, approved, posted, rejected, or already released) forces **Withdraw old source + create a NEW source ID requiring bank verification**. Old Cheque becomes Withdrawn; new Cheque starts Received/Issued. Old Online becomes Withdrawn; new Online starts Pending. No source is automatically re-cleared or re-confirmed. New unique Cheque Number+Bank or Online Transaction Reference is mandatory due existing unique indexes; no fake reference suffixes or silent original-reference changes. Only after the normal Cheque clearance / Online confirmation may users create fresh vouchers against the replacement record.
- **No voucher allocation history at all**: edit the existing Cheque/Online source in place **regardless of its current status**, preserve source ID and do NOT create a replacement. Verified identity change (cheque number/bank/direction or online reference/type) resets that same ID to appropriate unverified status to prevent retaining old verification for a different instrument; non-identity changes preserve existing status, with audit snapshot under the reviewed Correct workflow. Legacy missing-claim evidence remains fail-closed.
- For linked sources, the **existing BankManagementSourceMutation::replace() and withdraw()** are called from the approved source-correction engine. Inside a project-locked transaction, pending voucher approvals are cancelled with archived reason and event, approved/posted voucher/ledger rows soft-voided, already rejected or released history preserved; every still-active allocation receives one audited release. Any failed leg or stale fingerprint rolls back ALL changes and prevents creating the replacement.
- Correction permissions and CHQ_CORR/ONL_CORR approval ON/OFF settings are retained. Approval ON stages an immutable proposed change until independent approver decision; both original vouchers and original bank source remain unchanged before approval. Legacy management PUT will not bypass ON settings or pending correction requests. Approved request performs the entire withdraw/replacement in one transaction.
- Cheque/Online register primary Edit/Correct action is now approval-aware for users granted `finance cheque correct` or `finance online correct`. Linked and unlinked sources both use reviewed preview/confirm. Transaction ID / Cheque Number are editable and checked for database uniqueness; a linked replacement cannot reuse the old bank identity. Confirmation clearly distinguishes **same-ID update** from **old Withdrawn + new Pending/Received record**.
- No new database migration or table in this change. Prior auto-appended single-line Cheque/Online Details remain unchanged.
- Tests adapted: `BankLinkedCorrectionApprovalIntegrationTest` (linked replacement, zero-voucher same-ID, pending cancellation, approval ON/OFF, stale guard, historical released links, Online/Cheque), `BankManagementMutationContractTest`, `BankSourceReissueContractTest`, `BankLinkedCorrectionHttpContractTest`. **Terminal test results for these latest changes are not yet available.**

**Local commands, in configured disposable Laragon test database:**
```powershell
cd C:\laragon\www\blueMarketing
git -c gc.auto=0 pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/BankManagementSourceMutation.php
php -l app/Services/Finance/BankSourceReissueCorrection.php
php -l app/Http/Controllers/Finance/BankManagementMutationController.php
php -l app/Http/Controllers/Finance/BankLinkedCorrectionController.php
php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest
php artisan test --filter=BankManagementSourceMutationTest
php artisan test --filter=BankManagementLinkedCascadeTest
php artisan test --filter=BankVoucherAllocationReleaseTest
php artisan test --filter=BankSourceReissueContractTest
php artisan test --filter=BankManagementMutationContractTest
php artisan test --filter=BankLinkedCorrectionHttpContractTest
php artisan finance:audit-posting-balances
```

**Browser testing REQUIRED after green local tests:** 1. **No-voucher** Cheque (including Cleared) Edit amount/detail -> same source ID, no Withdrawn/new record; repeat Online confirmed without vouchers. 2. **Linked Pending** Cheque / Online -> Correct/Edit with NEW unique cheque number or reference -> Preview lists pending voucher, approval OFF Confirm -> old source Withdrawn, pending approval cancelled, voucher inactive/released, NEW source Received/Issued/Pending; verify original voucher numbers remain historical. 3. **Linked Approved/Posted** -> posting legs inactive, releases audited, new unverified source awaits clearance; after actual clearance/confirmation new source selectable with FULL corrected amount and fresh voucher IDs/numbers. 4. **Approval ON** -> pending bank-correction request causes no changes until authorized approver Approve; Reject leaves all unchanged. 5. **Already released history** still creates new source (not same-ID). 6. Trying to use original linked cheque/reference unchanged must show clear uniqueness error and leave DB untouched; check cross-project and denied permissions. 7. Recheck compact source Details and 6-project posting balance audit. Do NOT run these tests on real cleared bank funds.

## Milestone 04 — Owner browser fixes: pending approvals, withdrawn status and compact details (2026-11-23)

- Source correction now supports active **posted, pending-approval, and rejected** bank vouchers. Only the explicitly privileged source correction path passes `cancelPendingForSourceCorrection=true` to `BankVoucherAllocationRelease`; ordinary release retains the existing pending-approval block. Pending vouchers must have inactive ledger legs, otherwise the whole source correction fails. Pending voucher approvals are marked rejected/cancelled with deciding actor, reason, event and one immutable allocation release; already posted vouchers are soft-voided; historical allocations remain in the database.
- On successful source correction, original cleared Cheque / confirmed Online source ID and verified status remain intact; fresh allocations can use the entire corrected amount and issue new voucher numbers. An unverified source without vouchers can edit without being incorrectly promoted to Cleared. Previously Withdrawn source may be restored only when original bank clearance evidence exists AND it was archived by an audited replacement which itself has been withdrawn. Genuine bank withdrawal remains Withdrawn after field editing, even with old clearance history. An active replacement cannot coexist with restored original funds. Otherwise it stays unverified or the operation refuses with a clear reconciliation message. No physical deletion and no additional migration.
- Verified Cheque/Online register's primary action now offers **Edit** on an unlinked source or **Correct / Reissue** when historical vouchers exist, rather than prioritizing the confusing **Replace & Reverify** route which was moving old source to Withdrawn. Existing genuine replacement backend remains separate.
- Voucher picker source details now append as **one compact line** exactly `SOURCE Cheque | Title: ... | Cheque Number: ****1234 | Bank Name: ... | Clearing Date: ...` or `SOURCE Online | Transaction ID / Reference: ... | Sending Bank: ... | Receiving Bank: ... | Clearing Date: ...`. Manual user narration remains; the former multiline bracket block and previous generated line are removed on source change.
- Added / revised integration tests for pending Cheque and Online voucher cancellation, fail-closed unexpected active pending posting, verified withdrawn Cheque restoration, no-proof withdrawn exclusion, and unverified unlinked status retention. Source and vendor IDs remain stable. Register and correction wizard JavaScript syntax passed static parse verification via connected repository content; **owner's PHP/feature/browser tests have not yet been run for these latest commits**.
- Owner local gate (disposable data only): `php artisan optimize:clear`, `php artisan view:cache`, `php artisan test --filter=BankLinkedCorrectionApprovalIntegrationTest`, `php artisan test --filter=BankVoucherAllocationReleaseTest`, `php artisan test --filter=BankSourceReissueContractTest`, `php artisan test --filter=BankManagementRegisterJavaScriptContractTest`, `php artisan finance:audit-posting-balances`.
- **Mandatory browser checks**: (a) cleared Cheque with pending BOR → Edit/Correct → source approval OFF: voucher becomes inactive and approval cancelled; cheque remains Cleared; fresh voucher picker offers corrected full amount, (b) correction approval ON: pending vouchers remain unchanged before decision, then cancel on approval; Reject does not change data, (c) confirmed Online with pending CR/BOR equivalent, (d) prior Withdrawn Cheque only restored where original verified clearance evidence and no live replacement exist, (e) no-voucher source across statuses allows edits without falsely becoming cleared, and (f) cheque/online picker Details appear as single compact source line, preserving manually entered text.
- Do not alter live bank accounting for browser tests. Milestone acceptance remains pending until owner confirms.

## Milestone 04 — REVISED source correction + soft-void and reissue (2026-11-22)

**New flow supersedes prior same-ID voucher amount editing. Code pushed; owner terminal and browser acceptance PENDING.**

- **Correct** on cleared Cheque / confirmed Online opens original source fields; verified cheque number, bank identity, reference and direction cannot silently change. Genuine instrument changes still use separate **Replace & Reverify**.
- **Review Correction** shows before/after fields and active linked voucher impacts. No manual per-voucher redistribution.
- Approval OFF: one project-locked transaction revalidates source/ledger/approval identities; BankVoucherAllocationRelease soft-voids EVERY active linked voucher, releases allocations, retains original voucher IDs/numbers and posting history; then updates SAME verified source ID, preserves cleared/confirmed state and records bank_source_fix before/after snapshot. All-or-nothing rollback. Works with zero, partial or full allocation.
- Approval ON: same proposal persists in existing finance_bank_correction_requests; old vouchers remain posted until authorized independent approval. Approve revalidates fingerprint and atomically releases vouchers/updates source; Reject keeps originals. Source cannot create vouchers while correction pending.
- Existing original online bank confirmation event stays immutable. PassedBankSourcePickerController and PassedBankVoucherClaim now honor latest audited correction snapshot for corrected amount, so updated source becomes available for fresh new voucher numbers/IDs. Historical released allocations remain retained, not deleted.
- Verified source picker returns Online Reference, Sending Bank, Receiving Bank, Clearing Date; or Cheque Title, masked last four digits, Bank and Clearing Date. Selection appends replaceable [BANK SOURCE] detail block to voucher Details, preserving manual narration, preventing duplicate blocks, validating maxlength 255.
- Correction permission remains independent from delete rights. Legacy BankLinkedCorrection is not invoked by the public correction path; its old per-voucher wizard removed.
- Migration / permission policies unchanged from previous batch: existing CHQ_CORR and ONL_CORR policy switches and finance_bank_correction_requests table reused. No additional table created for revised reissue flow.

### Revised flow local gate (disposable local database)

```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/BankSourceReissueCorrection.php
php -l app/Services/Finance/BankSourceCorrectionEvidence.php
php -l app/Services/Finance/BankLinkedCorrectionApproval.php
php -l app/Http/Controllers/Finance/BankLinkedCorrectionController.php
php artisan view:cache
php artisan test --filter=BankLinkedCorrection
php artisan test --filter=BankManagementLinkedCascadeTest
php artisan test --filter=BankVoucherAllocationReleaseTest
php artisan finance:audit-posting-balances
php artisan migrate:status
```

Only if previously added correction request migration is not applied, use `php artisan migrate --path=database/migrations/2026_11_22_180000_create_finance_bank_correction_requests_table.php` on disposable local database. Never run migrate:fresh.

### Browser acceptance REQUIRED after green local tests

1. Correction approval OFF: cleared cheque Rs 10,000 with zero vouchers -> Correct to Rs 9,000. Same ID, no ledger created, full Rs 9,000 available to source picker.
2. Partially allocated Rs 10,000 source with Rs 6,000 linked approved voucher -> correct to Rs 9,000. Review shows 1 voucher; confirm soft-voids exactly one voucher, preserves historical ID, frees full Rs 9,000 for NEW voucher number.
3. Fully allocated Rs 10,000 with Rs 6,000 + Rs 4,000 vouchers -> both soft-voided after correction, both audited releases retained, source ID unchanged, fresh voucher numbers. Stale/invalid/pending linked vouchers must fail atomically.
4. Correction approval ON: submitter sends request -> original vouchers remain active; other eligible approver Approve -> atomic source/ledger mutation; Reject -> no changes. Pending source hidden from new voucher picker.
5. Repeat all on confirmed Online source and check original confirmation evidence remains. Verify fresh voucher passed-source chooser and Details auto-append for Online and Cheque, clearing date, last 4 masked digits, manual narration preservation, and no duplicate block on changing selection.
6. Deny unauthorized/cross-project corrections and verify original genuine replacement remains separate. Run all-project finance:audit-posting-balances after tests.

**Do not mark Milestone 04 accepted until user terminal/browser confirmation.**

## Milestone 04 — Safe Partial/Full/Zero Allocation Bank Correction + Independent Approval (2026-11-22)

**New code committed, OWNER LOCAL TESTS AND BROWSER ACCEPTANCE PENDING. Do not mark Milestone 04 complete.**

- Verified/cleared Online/Cheque management sources may have **0, some, or all** amount allocated to posted vouchers. `BankLinkedCorrection` accepts exactly the active unreleased voucher IDs (including empty array for zero allocations), excludes released history from writable legs, requires total proposed active allocations <= corrected source amount and displays before/after **allocated and remaining** amounts. Unmatched historical claims are refused. No automatic pro-rata voucher adjustments. All original IDs and voucher numbers remain unchanged.
- **Separate Correct action** in Cheque and Online registers directly opens the review wizard, not the misleading Replace & Reverify modal. Existing Edit/Replace/Delete remain independent. Active voucher amounts, source amount, remaining balance, historical release count and before/after preview are shown. Approval ON yields **Submitted for Approval** rather than claiming save.
- **Independent Spatie permissions** added by one additive migration: `finance cheque correct`, `finance online correct`, `finance cheque correction approve`, `finance online correction approve`. Existing Super Admin roles receive these automatically; others must be granted deliberately through Roles/Permissions. No blanket `delete voucher` requirement for ordinary correction.
- **Independent approval settings** `CHQ_CORR` and `ONL_CORR` reuse `daily_voucher_approval_policies` on `/admin/finance/voucher-settings`. OFF -> permissioned correction applied atomically after Preview/Confirm. ON -> proposed changes queued with **NO** financial mutation; assigned project approver (or authorized Super Admin) decides from **Pending Bank Corrections** button in Cheque/Online registers or central Approval Dashboard. Approve rechecks locked source/voucher/ledger fingerprint and updates exactly once; Reject leaves all originals intact. Original staff submitter and deciding approver separately recorded. Requests must be resolved before another correction of that source.
- **Exactly ONE added table** `finance_bank_correction_requests`, because existing `daily_voucher_approvals` has unique `(source_table, source_id)` and cannot safely represent repeat bank corrections. Existing `daily_voucher_edit_snapshots` continues storing source and voucher before/after history. No duplicate per-voucher audit tables or isolated V2 connections.
- **Safety scope:** This batch enables correction of bank source and linked voucher **AMOUNTS** only. Head/Subhead, Customer/Plot mapping, bank reference, identity, dates and bank-confirmed evidence are NOT auto-rewritten in a linked correction; those fields require exact relationship validation and where relevant re-verification. Existing genuine replacement remains separate. Do not mark full-field correction implemented.
- **Latest tests added but not yet owner-run:** `BankLinkedCorrectionTest` (zero/partial/full/released allocations, source identity and rollback), `BankLinkedCorrectionApprovalIntegrationTest` (approval ON pending/approve/reject/stale/unauthorized), `BankLinkedCorrectionApprovalContractTest`, `BankLinkedCorrectionHttpContractTest`, and existing `BankLinkedCorrectionContractTest`. Previous owner PASS 9 tests/66 assertions and 6-project balance audit predate these changes.

**Owner local verification order (configured disposable local database only):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/BankLinkedCorrection.php
php -l app/Services/Finance/BankLinkedCorrectionApproval.php
php -l app/Http/Controllers/Finance/BankLinkedCorrectionController.php
php -l database/migrations/2026_11_22_180000_create_finance_bank_correction_requests_table.php
php -l tests/Feature/Finance/BankLinkedCorrectionApprovalIntegrationTest.php
php artisan view:cache
php artisan test --filter=BankLinkedCorrection
php artisan finance:audit-posting-balances
php artisan migrate:status
# ONLY when tests are green and correct disposable local database is selected:
php artisan migrate --path=database/migrations/2026_11_22_180000_create_finance_bank_correction_requests_table.php
php artisan permission:cache-reset
php artisan optimize:clear
php artisan view:cache
```

**BROWSER TESTING REQUIRED** after tests and migration:
1. Super Admin opens `/admin/finance/voucher-settings`: check CHQ_CORR and ONL_CORR switches separately. Grant `finance cheque correct` or `finance online correct` to a test staff user; grant corresponding correction approve and `voucher approver` to a different active project user.
2. On **test project** `/admin/finance/cheques`, create and clear a *new disposable* cheque amount Rs 10,000: use Correct with **zero vouchers**, change to 9,500, Preview -> Submit/Apply, confirm same source ID and no ledger/voucher creation.
3. Create a separate cleared cheque Rs 10,000, post just Rs 6,000 BOR/BOP, keep Rs 4,000 unallocated. Correct source amount to Rs 9,000 but leave existing voucher Rs 6,000; Preview should show **Rs 3,000 remaining**. Confirm preserves original voucher and ledger IDs/number.
4. Fully allocate another Rs 10,000 source (two approved vouchers Rs 6,000 + Rs 4,000). Change source to 9,000 and explicitly adjust one voucher to Rs 5,000. Preview should show Rs 0 remaining; ledger and Party Ledger reflect corrected amounts. Trying to lower source below unchanged allocations must give a clear refusal with no DB changes. Repeat same cases on Online Management `/admin/finance/online-transactions`.
5. Turn CHQ_CORR approval **ON** and select a *different* eligible approver. Submit a correction: source and vouchers remain unchanged; approver opens `/admin/finance/daily-vouchers/approvals` -> Pending Bank Corrections -> Approve; only then amounts apply. Submit another and Reject; amounts must remain unchanged. Permission-off users get 403, cross-project sources cannot be touched, repeat confirm must not duplicate rows, and stale request approval must refuse. Turn policy OFF afterwards if appropriate. Verify report and all-project posting audit.

**Owner acceptance:** Only mark code tests and browser scenarios PASS after actual terminal/browser evidence. No browser testing on real customer cheque data.

## Milestone 04 — Batch 03 Update (2026-11-22): reviewed amount correction web integration — LOCAL/BROWSER GATE OPEN

- Owner verified previous service-only tests: `BankLinkedCorrectionContractTest` **2 PASS / 19 assertions**, `BankLinkedCorrectionTest` **7 PASS / 47 assertions**, and read-only posting integrity audit all 6 projects **zero findings**. This acceptance PRECEDES the following web integration changes.
- Added `BankLinkedCorrectionController` and POST `finance.bank-management.correction.preview` / `finance.bank-management.correction.confirm` routes. Both require selected project, granular `finance online edit` or `finance cheque edit`, `delete voucher` and Super Admin privilege. Confirm requires the exact reviewed fingerprint and valid reason.
- Added shared jQuery `bank_linked_correction_script.blade.php` and the separate **Correct Linked Amounts** action inside existing Cheque and Online management editing modals for verified sources with linked allocations. Wizard closes the Bootstrap modal before SweetAlert2 inputs (avoids focus trap), shows each linked voucher amount, allows explicit allocations and a reason, POSTs preview, shows before/after and POSTs confirm, refreshes source register without full page reload. No old source withdrawal, new cheque ID, automatic voucher distribution, or reversal is part of this action.
- Source and voucher amount changes are transactional; IDs, display numbers, account ownership and bank identifiers remain unchanged. Historic approvals, released allocations, foreign projects, malformed ownership and pending revisions cause safe refusal. Added `BankLinkedCorrectionHttpContractTest`.
- **Local tests NOT RUN for new UI/controller code:** `php -l app/Http/Controllers/Finance/BankLinkedCorrectionController.php`; `php -l app/Services/Finance/BankLinkedCorrection.php`; `php -l tests/Unit/Finance/BankLinkedCorrectionHttpContractTest.php`; `php artisan view:cache`; `php artisan route:list --path=finance/bank-management`; `php artisan test --filter=BankLinkedCorrection`; `php artisan finance:audit-posting-balances`.
- **Browser testing REQUIRED after green tests (local disposable records only):** Super Admin with edit + delete voucher permissions, open Cheque Management or Online Management, create and clear/confirm a local test source, create 2 linked approved vouchers, open Edit and press **Correct Linked Amounts**, lower source and one voucher amount (new allocation total <= new source), Preview -> Confirm. Confirm source ID, voucher IDs/numbers and ledger IDs unchanged; amounts/Party Ledger update; no released allocation or replacement/new source. Retry an old fingerprint should fail, reducing source below allocations should fail without changes. Test alternate project and permission-revoked user (403). Check original Replace & Reverify remains separate. Do not test on real customer data.
- **Scope boundary:** This rollout is verified-linked **amount** correction only. Head/Subhead/Customer/Date or account remapping is not yet implemented by this engine, because exact downstream customer/plot/ledger relationships require separate validation. Do NOT claim entire Milestone 04 or comprehensive financial correction complete until that scope and owner browser acceptance close.

## Milestone 04 — Batch 03 (2026-11-22): Same-ID verified bank linked correction engine — PARTIAL

- New `BankLinkedCorrection` implements a project-scoped locked `preview()` and `confirm()` for explicit per-voucher amount corrections on confirmed Online / cleared Cheque sources. It preserves original management source ID, allocated voucher ID/number, allocation ID, and linked ledger ID, with **no physical deletion** or replacement; the old genuine Replace/Withdraw workflow is separate.
- `preview()` requires one proposed amount for every linked voucher, validates one active project-owned ledger leg, original direction/amount identity, permitted approval status, and blocks released, duplicated, inactive, conflicting and pending-edits allocations. The revised allocation total cannot exceed the corrected source amount. No automatic proportional allocation.
- `confirm()` re-locks and re-inspects the graph, requires matching SHA256 reviewed fingerprint plus actor and reason, and atomically updates source amount, allocation amounts, exact original voucher/ledger rows and writes per-voucher before/after evidence in existing `daily_voucher_edit_snapshots`. No additional business/audit table. Failures roll back everything.
- Added `BankLinkedCorrectionContractTest` and disposable SQLite `BankLinkedCorrectionTest`: same-ID online two-voucher changes, source/ledger snapshots, stale-fingerprint rejection, overflow/missing proposals, pending approval, released allocation refusal, foreign project and cleared cheque preservation. GitHub connector committed code and tests; **these tests have not been executed in owner's Laragon and are NOT a browser acceptance**.
- **Deliberately not exposed through existing Edit route yet**: it currently invokes verified-source audited replacement. Batch 04 must add explicit Review & Confirm authorization/UI; no automatic bank-number replacement, reference mutation or hidden financial edits. Batch 03 is currently **amount-correction engine only**, not completed full Head/Subhead/Customer/Date correction. Implement exact FK/account mapping and source-history safeguards before exposing that scope. Do not claim whole Batch 03 or Milestone 04 accepted.
- Local gate: `php -l app/Services/Finance/BankLinkedCorrection.php`; `php -l tests/Feature/Finance/BankLinkedCorrectionTest.php`; `php artisan test --filter=BankLinkedCorrectionContractTest`; `php artisan test --filter=BankLinkedCorrectionTest`. No new migration. Browser test: NOT YET REQUIRED because this engine is not exposed via controller/route; Batch 04 adds the explicit Review & Confirm UI and requires browser acceptance. Integration and concurrent-write tests plus source/voucher/ledger reconciliation remain mandatory before allowing staff use.

## Milestone 04 — Batch 2 (2026-11-22): management Edit/Delete and linked atomic cascade

- Added `BankManagementSourceMutation` and `BankManagementMutationController` with scoped routes for Online/Cheque Edit, Update and Delete. Existing management register forms now support jQuery AJAX Edit and audited Withdraw. No migration or extra mapping tables.
- **Unverified Pending/Received/Issued, unlinked:** Edit original source record under selected project lock. Delete archives it as `withdrawn` instead of removing bank/cheque evidence. Historical claims and verification events block unsafe direct edits.
- **Confirmed/Cleared, linked or unlinked:** "Edit" is an audited **replacement**, not a historical rewrite: require authorized Super Admin with voucher deletion privilege and 3–500 character reason; original source and linked voucher ledger entries are voided/released in one DB transaction; new intake ID with NEW unique Online reference or Cheque number is created `pending` / `received` / `issued` and requires fresh bank verification. Old evidence is retained; original proof is never silently reused. Delete withdraws without creating replacement.
- Verified native `BOR`/`BOP`/`DR` and documented old `CR`/`CP` source identities for the audited `BankVoucherAllocationRelease`; original project ledger/source amounts and directions must match. Pending approvals/corrections block cascade. Multiple allocations either all release or all rollback.
- Authorization check for linked Delete is performed under project row lock, so another concurrent voucher writer cannot add an allocation between privilege check and mutation. Independent finance granular `edit`/`delete` permissions apply to every route; financial cascade also requires Super Admin and `delete voucher`.
- Regression tests added: `BankManagementSourceMutationTest`, `BankManagementLinkedCascadeTest`, `BankManagementMutationContractTest`. Re-run existing `BankVoucherAllocationReleaseTest` and `BankManagementCascadePlannerContractTest`. **Not yet executed on owner's Laragon environment**. Never claim verified completion before these pass and user signs off browser scenarios.
- **Browser test matrix:** Online pending edit/delete; Cheque received/issued edit/delete; confirmed/cleared unlinked withdraw/replace; one linked approved BOR/BOP release; multi-allocation source cascade; pending approval refusal and atomic rollback; project 3 and alternate project; permission-off user; repeat/duplicate reference refusal; view history and Party Ledger after void.
- **No automatic transfer of old voucher approval to a new replacement.** New source must pass actual Online/Cheque management again and create newly numbered vouchers via existing workflow. No physical rows are hard deleted.
- **Remaining acceptance:** local PHP feature/unit tests, live browser UX and multi-project ledger totals. Any blocked historic source remains untouched until reviewed.

## Milestone 04 — Batch 1 (2026-11-22): linked voucher impact preflight

- Implemented `BankManagementCascadePlanner`, a project-scoped **read-only** dependency view for confirmed Online and cleared Cheque management sources, using immutable `finance_bank_voucher_allocations` IDs and recorded releases. It reports linked voucher source/ledger validity, pending approval, released state and whether a controlled cascade is required.
- Both Online and Cheque history JSON now include `cascade_impact`; their existing history modals display a clear warning about dependent vouchers. No new tables, migrations or financial updates.
- Regression coverage: `BankManagementCascadePlannerContractTest`. Local owner PHP/browser execution pending.
- **Not yet implemented:** management source Edit/Delete forms/routes, atomic linked approved voucher retraction, multi-allocation cascade, status/evidence corrections, full project browser acceptance. Do not call Milestone 04 complete or attempt to alter linked sources based only on this preview.
- The correct next batch is transactional management Edit/Delete with verified allocation and voucher ownership, approval state and balance assertions; retain immutable source, ledger and release evidence with no duplicate postings.

## Milestone 03 — Verified work

**Owner-confirmed on `bluenew_clean_final`:**
- `2026_11_18_150000_enforce_voucher_source_foreign_keys.php` migrated. Read-only `finance:audit-voucher-schema --require-fks` PASS: **8 of 8 FKs present**, zero orphan references, zero cross-project JV/CV detail/account links.
- `2026_11_18_160000_add_plot_voucher_lifecycle_columns.php` migrated. `finance_plot_receipts` and `finance_plot_purchases` now have `is_active` and `deleted_at`. Existing source records preserved.
- `VoucherRelationshipSafetyMilestoneTest`: **4 PASS / 57 assertions**, `LinkedVoucherLedgerRetirementTest`: **3 PASS / 10 assertions** (earlier owner run), `PlotVoucherLifecycleColumnsTest`: **3 PASS / 23 assertions** in latest run. PHP lint `PlotEntryWriter.php` PASS; view cache PASS.
- JV/CV **legacy branch** transactional Edit/Delete: linked old ledger rows deactivated with exact project/source/detail/amount checks; previous details/header soft-deleted where appropriate; no business hard deletion. Draft Delete archives the project-scoped draft.
- Plot History/Details hide inactive/deleted source roots. Old request-key replay now rejects an archived Plot Receipt/Purchase instead of returning it as active.

**Prior owner failure (RESOLVED):**
- `PlotEntryWriterTest` reported **23 FAILED / 0 assertions**, all due to the **same setup exception**: `Class "App\\Services\\Finance\\V2IsolatedConnectionGuard" not found`, triggered by `database/finance_legacy_migrations/2026_11_05_000300_create_finance_plot_receipt_purchase.php:11`. This is a leftover historical dependency after the user already merged old V2 architecture into the normal application. The failure happened in test fixture setup, before test assertions; it does **not** establish that all 23 Plot posting operations have functional bugs.

**Previous GitHub fix, now owner verified PASS:**
- Replaced the deleted `V2IsolatedConnectionGuard` with existing **`FinanceConnectionGuard`** in all **four** Plot storage fixture/recovery migrations: `database/finance_legacy_migrations/2026_11_05_000300_create_finance_plot_receipt_purchase.php` and three files under `database/local_finance_migrations/2026_11_14_*`. They now use the application's configured DB; no DB-name prefix or environment isolation check. Existing required-table, no-overwrite, partial-schema refusal, driver-specific MySQL FK recovery and RESTRICT FKs remain.
- Replaced three old Plot feature-test assertions that specifically demanded **`V2_ISOLATED_CONNECTION_REQUIRED`** with assertions that verify already-installed storage is preserved regardless of environment and that MySQL-only FK repair still refuses SQLite.
- Added `tests/Unit/Finance/PlotLegacyMigrationCompatibilityTest.php` to prevent reintroduction of the deleted guard dependency.
- **Owner terminal confirmed FIX PASS:** `PlotLegacyMigrationCompatibilityTest` **2 / 24 assertions**, `PlotEntryWriterTest` **23 / 121 assertions**, `PlotVoucherLifecycleColumnsTest` **3 / 23 assertions**. **Total: 28 tests, 168 assertions PASS.** The configured `bluenew_clean_final` FK integrity audit also remains **8/8 FKs, zero orphans, zero cross-project JV/CV account links**. No need to repeat older FK/Plot schema migrations.

## 2026-11-18 — Owner test PASS and subsequent Plot archive/reversal safety batch

The last owner terminal output confirms **all 23 PlotEntryWriterTest methods PASS (121 assertions)**, legacy migration compatibility **2 PASS / 24 assertions**, and Plot lifecycle **3 PASS / 23 assertions**; total **28 PASS / 168 assertions**. The earlier deleted V2 class fixture blocker is closed. DB read-only FK audit still **8/8 and clean**.

**Additional code committed after this owner PASS:** `PlotEntryLifecycleService::reverse` now checks the source root's **is_active=1** and **deleted_at IS NULL** (when columns exist) in the same project-scoped locked transaction. Previously an archived source could still produce a second financial mutation via the separate reversal endpoint even though Details/History/Replay hid it. New isolated SQLite integration tests cover both archived Plot Receipt (no new posting batch or lines) and archived Plot Purchase (no new batch, original inventory still active), in `PlotEntryWriterTest`. This blocks a conflicted action; it is **not** an implementation of ordinary Edit/Delete or a reversal-only substitute. No business rows are deleted or archived by this code batch.

**Latest code is committed, but the two NEW regression tests have not yet been run locally.** Next commands:
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/PlotEntryLifecycleService.php
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotLegacyMigrationCompatibilityTest
php artisan finance:audit-voucher-schema --require-fks
```

## 2026-11-18 — Owner accepted archived-source regression tests; browser gate policy

**Owner verified on local `bluenew_clean_final`:** `PlotEntryWriterTest` **25 PASS / 127 assertions**, `PlotLegacyMigrationCompatibilityTest` **2 PASS / 24 assertions**; total **27 PASS / 151 assertions**. `PlotEntryLifecycleService.php` PHP lint PASS. `finance:audit-voucher-schema --require-fks` remains PASS (**8/8 FKs**, zero orphans, zero cross-project JV/CV detail links). This validates both recently added **archived Plot Receipt and Plot Purchase reversal refusal** integration tests. No browser pass has been reported for these flows.

**Owner instruction:** proactively flag browser-testing gates when they actually arise; specify URL/page, role/project, exact Create/Edit/Delete/reversal action, expected result, and whether disposable local test data is necessary. **No browser testing is required for this strictly backend archived-source regression batch.** A browser gate becomes mandatory once actual user-facing Plot Edit/Delete and linked posting/inventory workflow is implemented. Do not mark complete on unit tests alone. Maintain this single README after each implementation batch and keep future handoffs up to date.

## 2026-11-18 — Milestone 03: Audited Plot Receipt/Purchase narration Edit (LATEST)

**Owner verified preceding batch:** PlotEntryWriterTest **25 PASS / 127 assertions**, PlotLegacyMigrationCompatibilityTest **2 PASS / 24 assertions**; total **27 PASS, 151 assertions**. FK audit **8/8 present**, zero orphan references, zero cross-project JV/CV detail links. This does not verify the following new code.

**Implemented and committed (NOT yet tested locally):**
- New append-only audit table via `database/migrations/2026_11_18_170000_create_plot_voucher_edit_audits_table.php`, storing project, source family/id, before/after narration, editor and timestamps; no destructive down migration.
- `PlotVoucherNarrationEditor` makes a real **transactional narration-only Edit** for Plot Receipt and Plot Purchase, locks active same-project source, validates exact same-project posting link, disallows previously reversed source, updates source narration, writes an audit record atomically, and preserves original finance posting lines, amounts, allocation records and purchased plot inventory untouched.
- `VoucherController` PATCH handlers and `routes/web.php` PATCH routes enforce **independent granular Edit** permissions and workflow-selected project authorization, with JSON status and 409 conflict for actual business constraints.
- Both Plot workspaces now offer **Edit narration** inside the shared row Actions control, protected by their module's own Edit permission (not by Reverse permission), compact Bootstrap modal and jQuery AJAX PATCH with inline popup error, success notification and history refresh. No page navigation/reload required for this edit.
- Added `PlotNarrationEditContractTest` for route/permission/UI/source contract and extended `PlotEntryWriterTest` with isolated SQLite integration cases for same-project receipt edit/audit/unchanged financial lines and reversed Plot Purchase edit rejection.

**Known scope / still pending:** This is **narration-only** editing, not full amount/date/customer/allocation/inventory Edit. Full transactional Edit/Delete of posted Plot vouchers and remaining voucher modules still need the accounting-balance lifecycle design and implementation; do not mark Milestone 03 COMPLETE. Existing reversal remains a separate action, not a substitute for ordinary Delete. The new audit migration **must be applied to the intended local DB before browser testing**. Do not run `migrate:fresh` or previous one-off FK/Plot migrations again.

**Owner local gate (code tests first, then migration):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/PlotVoucherNarrationEditor.php
php -l tests/Unit/Finance/PlotNarrationEditContractTest.php
php artisan test --filter=PlotNarrationEditContractTest
php artisan test --filter=PlotEntryWriterTest
php artisan db:show
php artisan migrate --path=database/migrations/2026_11_18_170000_create_plot_voucher_edit_audits_table.php
php artisan finance:audit-voucher-schema --require-fks
```

**BROWSER TEST REQUIRED AFTER LOCAL TESTS/MIGRATION PASS:** Open `/admin/finance/voucher/plot-receipt` and `/admin/finance/voucher/plot-purchase` with selected local test project. Login as user granted **Plot Receipt Edit** or **Plot Purchase Edit**, without requiring Reverse; open an active unreversed disposable voucher's floating Actions menu -> **Edit narration** -> change note -> Save; expect modal close, success toast, same-row narration updated via AJAX and no full-page refresh. Reload and confirm note persists. Revoke that specific Edit permission (leave Reverse as desired) and verify Edit action disappears and direct PATCH is forbidden (403). If source was reversed, editing must return 409 with visible popup error. Verify original monetary amount, allocation list, posting balance and plot inventory unchanged. **Browser acceptance unverified until owner explicitly confirms.**

## 2026-11-18 — Simplify schema: consolidate redundant Plot narration audit table (LATEST)

**Owner concern:** do not create a new MySQL table for every voucher action. The previous Plot narration feature introduced `finance_plot_voucher_edit_audits`, and owner applied its `2026_11_18_170000` migration to local `bluenew_clean_final`. It is excessive for a two-field before/after history already handled by the shared voucher edit snapshot structure.

**Owner latest terminal verification:** `PlotNarrationEditContractTest` **2 PASS / 33 assertions**; `PlotEntryWriterTest` **26 PASS, 1 FAILED** (136 assertions) where `assertSame($before, $after)` compared separate `stdClass` object instances even though accounting line data displayed the same; `php artisan view:cache` PASS; `finance:audit-voucher-schema --require-fks` **8/8 FKs PASS, zero orphans, zero JV/CV cross-project links**; `2026_11_18_170000_create_plot_voucher_edit_audits_table.php` **DONE** on local DB. **No application-level Plot browser test reported.**

**This code batch (committed; latest owner tests pending):**
- `PlotVoucherNarrationEditor` now writes before/after JSON into **existing** `daily_voucher_edit_snapshots`, with distinct `status=plot_note`, `approval_id=NULL`, project and source id, and source kind embedded in both snapshots to disambiguate Plot Receipt vs Purchase vs customer_ledger numeric IDs. Requires valid actor ID. Retains same transaction, project-scoped source lock, original finance amounts/allocations/inventory untouched, Edit permission and AJAX UI. Existing pending cash approval queries check `status=pending` and never treat `plot_note` as an approval. **No new table required for Plot Edit going forward.**
- `2026_11_18_180000_consolidate_plot_narration_audit.php` is **a one-time cleanup migration**: confirms shared table exists; checks all legacy Plot edit records for complete attribution; copies existing records to shared snapshots, preserving original before/after notes, actor and timestamps; uses stable per-row reason to avoid duplicate copy on retry; **only after successful copy drops the redundant `finance_plot_voucher_edit_audits` table**. On invalid evidence or copy failure, migration fails without dropping legacy table. Does **not** modify any financial source, postings, inventory or ledger. This is the only new migration to apply locally; previous `170000` already ran.
- Updated Plot integration fixture to use existing snapshot layout and assert JSON before/after values. Fixed false test failure by comparing arrays of posting line **field values**, rather than `stdClass` object identity; ordering fixed by id. Added a SQLite feature case confirming legacy audit rows copy correctly and redundant table is removed without losing history. Updated contract test to prohibit use of the redundant table by runtime service.

**Run on local test database after code pull; confirm selected .env database before migration:**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/PlotVoucherNarrationEditor.php
php -l database/migrations/2026_11_18_180000_consolidate_plot_narration_audit.php
php artisan test --filter=PlotNarrationEditContractTest
php artisan test --filter=PlotEntryWriterTest
php artisan tinker --execute="dump(DB::connection()->getDatabaseName());"
php artisan migrate --path=database/migrations/2026_11_18_180000_consolidate_plot_narration_audit.php
php artisan finance:audit-voucher-schema --require-fks
```
**Expected:** New tests PASS, shared `daily_voucher_edit_snapshots` remains, redundant `finance_plot_voucher_edit_audits` disappears. If migration finds old rows without an editor, it intentionally fails and preserves old table; inspect those rows, do not force-drop. **Browser test still required for both Plot Edit Narration workspaces** after code/migration pass (disposable voucher, user with Edit ON, test independent Reverse OFF and 403 on direct PATCH without Edit).

**Follow-on engineering policy:** Before adding any further business or audit table, explicitly inspect existing tables and prefer reuse where semantics and integrity can be preserved. Schema growth needs a demonstrated functional necessity, not one table per new Edit/Delete action. **Milestone 03 still PARTIAL**: full amount/allocation/inventory edits and ordinary logical deletion remain unimplemented.

## 2026-11-18 — Owner PASS + full-table redundancy audit (LATEST)

**Owner local confirmations:** `PlotNarrationEditContractTest`: **2 PASS / 35 assertions**; `PlotEntryWriterTest`: **28 PASS / 150 assertions**; combined **30 PASS / 185 assertions**. `2026_11_18_180000_consolidate_plot_narration_audit.php` migrated **DONE** on configured `bluenew_clean_final`, copying evidence from the redundant `finance_plot_voucher_edit_audits` table to shared `daily_voucher_edit_snapshots` and removing the old table. FK audit still **8/8 FKs present**, **0 orphans**, **0 cross-project JV/CV detail/account links**. The user wants additional genuinely unused tables cleaned, without arbitrary schema proliferation.

**This batch: read-only whole-database inventory, NOT destructive removal.** New `app/Console/Commands/AuditUnusedTables.php`, command `php artisan schema:audit-unused-tables --json`, inspects **all tables in currently configured schema**, estimated row counts, exact row counts for unreferenced candidates, **incoming and outgoing FK relationships**, MySQL view and trigger references and application source matches under `app`, `routes`, `resources/views`, `resources/js`, `public/js`, and `config`. No other databases are queried or modified. Results include `REVIEW_EMPTY_UNREFERENCED`, `REVIEW_UNREFERENCED_WITH_DATA`, and `REFERENCED_OR_DEPENDENT`. The test `UnusedTableAuditSafetyTest` checks that this tool is read-only and requires evidence. **Current true row counts, current trigger/view dependencies and complete runtime-source matches are not available to GitHub-only review; owner must run it locally. No other table was removed in this batch.**

**Interpretation rules:** Zero records or absence of direct literal references does **NOT** prove a table is useless. Dynamic table names, queued jobs, integrations, reporting, historical migrations, raw SQL, offline consumers and accounting audit evidence require manual trace. Never drop a finance source, posting, reversal, claim, ledger, approval, receipt allocation, purchase inventory, audit/history, permission, migration or system table without confirming all consumers and preserving any relevant data. A candidate with rows is **not delete-ready**. Do not issue broad `DROP TABLE`, `migrate:fresh`, `db:wipe`, `TRUNCATE` or mass rollback. Only after a verified report and confirmed no consumers may a minimal, reversible, data-preserving migration be authored for specific tables. The owner explicitly prefers **reuse/consolidation of shared tables** rather than one new table per Edit/Delete feature.

**Owner next commands (READ ONLY; no browser test for this audit):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Console/Commands/AuditUnusedTables.php
php artisan test --filter=UnusedTableAuditSafetyTest
php artisan tinker --execute="dump(DB::connection()->getDatabaseName());"
php artisan schema:audit-unused-tables
php artisan schema:audit-unused-tables --json | Set-Content .\storage\app\unused-table-audit.json -Encoding UTF8
```

The concise terminal candidate table and the `storage/app/unused-table-audit.json` contain the required evidence for a **specific** cleanup batch. Do not invent a numeric “tables to delete” count before owner provides actual DB results. **Browser acceptance for Plot narration Edit remains pending separately.**

## 2026-11-18 — Owner full DB usage audit PASS; corrected false positives (LATEST)

**Owner ran** `schema:audit-unused-tables` on **`bluenew_clean_final`**: **147 tables / 536 runtime source files**, and `UnusedTableAuditSafetyTest` **1 PASS / 24 assertions**. Initial scan listed only three candidates: `landing_pages` (exact **0** rows, zero literal SQL references), `legacy_migration_history` (**14** rows), `personal_access_tokens` (**18** rows). **NO TABLES WERE DROPPED.**

**Crucial dependency verification:** The original candidate classification was too aggressive because SQL-string-only inspection misses Eloquent model inference and third-party framework consumers:
- **`landing_pages` MUST remain.** `app/Models/LandingPage.php` is an active Eloquent model with inferred table name, `LandingPageAdminController` reads/writes/drafts/publishes page data, and `routes/web.php` defines six admin actions for it. An empty table means public landing content is still on defaults, **not** that the feature is unused.
- **`personal_access_tokens` MUST remain.** `laravel/sanctum` is installed, and `SanctumTokenRegressionTest` creates/verifies/revokes bearer tokens for mobile API. The 18 token records also merit retention subject to explicit expiry policy; removing the table breaks login.
- **`legacy_migration_history` MUST remain.** 14 rows are historical migration evidence; zero first-party runtime matches is insufficient to justify deleting upgrade/reconciliation records. Historical migration files are present.
- Other **144 tables** had source and/or FK/view/trigger references according to initial scanner. This does not certify every table useful, but there is **no verified removable table** among the three flags.

**Implemented scanner accuracy repair (GitHub committed, new local run pending):** `AuditUnusedTables` now infers Eloquent conventional table names and explicit `$table` mappings from `app/Models`. It marks implicit model tables `ELOQUENT_MODEL_DEPENDENT`, and framework/migration infrastructure `FRAMEWORK_OR_HISTORY_PROTECTED`; these **never** appear as removal candidates. Added regression in `UnusedTableAuditSafetyTest` against real LandingPage, LandingPageAdminController and Sanctum test evidence. This is a **code/test fix only**, no migration, no schema changes or table drops. **Never use the initial report to delete `landing_pages`.**

**Verification:**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php -l app/Console/Commands/AuditUnusedTables.php
php artisan test --filter=UnusedTableAuditSafetyTest
php artisan schema:audit-unused-tables
```

Expected new classification: `landing_pages` **ELOQUENT_MODEL_DEPENDENT**, `legacy_migration_history` and `personal_access_tokens` **FRAMEWORK_OR_HISTORY_PROTECTED**. In this verified set there is **nothing safe to remove**; do not create a cleanup migration. The previously completed Plot-only redundant audit table cleanup remains successful. Browser test for Plot narration Edit is **still pending**, but this scanner fix requires no browser testing.

## 2026-11-18 — Milestone 03: Plot Receipt/Purchase same-ID full-field Edit (LATEST)

**Owner directive:** Stop shipping narration-only edit as if it were full voucher Edit. Speed up actual CRUD completion, reuse the existing Create forms and finance tables, keep one canonical handoff, report any browser test. **No new MySQL table or migration** in this batch.

**Code implemented on GitHub (owner acceptance pending):**
- New `app/Services/Finance/PlotVoucherEditor.php` updates **same source ID, posting batch ID, and posting line IDs** in one DB transaction; validates project ownership, active source, unreversed posting, active project accounts, balanced debit/credit, unique voucher numbers, valid bookings and inventory relationships.
- **Receipt:** updates voucher number/date/customer/amount/narration, cash account posting, each linked plot allocation and receivable credit posting. Requires same count of allocations as prior source. Snapshot of source/allocations/prior posting lines saved to existing `daily_voucher_edit_snapshots` with `status=plot_edit`; no new audit table.
- **Purchase:** updates number/date/seller/narration, area/rate/cost/inventory account/plot metadata and linked purchase-item and posting rows; locks actual existing plot IDs, refuses sold/booked/unavailable inventory, and keeps existing purchased plot count. Prior source/items/plots/posting lines captured in shared snapshot; no new table. No new physical plots or duplicate posting batch inserted.
- `VoucherController` has PATCH `updatePlotReceipt`/`updatePlotPurchase` with **separate Edit permissions**. Existing detail responses expose the source cash account and existing purchased-plot dimensions/definitions for form prefill. `routes/web.php` has source-scoped PATCH routes.
- Both Plot workspace templates use their **full existing Create modal** to load fields for **Edit voucher**, show Save voucher, AJAX PATCH and refresh listing, while keeping independent Create/Reverse authorization. The earlier narration-only endpoint remains for backward compatibility but is no longer the primary Edit button.
- Prior original Create request key no longer replays stale payload after same-source full Edit (`PlotEntryWriter::existingReplay` guards the shared `plot_edit` snapshot status).
- Added `PlotFullVoucherEditContractTest`, three integrated scenarios in `PlotEntryWriterTest` for receipt full-field rewrite/balance, purchase inventory/amount, rejected allocation-cardinality change with rollback, plus stale replay assertion.

**Honest limitations:** Editing **the number of allocated plot lines or purchased inventory rows** is not yet supported: those operations currently fail with a clear 409 and roll back without partial writes. Neither ordinary Plot Delete nor other remaining voucher families' full CRUD is delivered in this commit. Existing exact financial posting lines are modified **in place** under a transaction and before-image snapshot rather than physically deleted; this changes their original amounts, so accounting/provenance acceptance must explicitly confirm it meets owner policy before live deployment. No claim of completed Milestone 03 yet. Browser acceptance required for each full Edit flow.

**Follow-up quality fixes in the same implementation batch:** Full Receipt Details now reads the original cash and individual receivable accounts from the exact posting lines, so editing does not silently replace a historical account with the current default. Purchase Edit Details reads optional plot-definition columns conditionally for database portability. Added two more integration regressions: booked Purchase inventory and wrong-project Receipt edits fail without changing postings. Old original Create idempotency request keys now reject stale replay after full editing. The full form's Save preserves existing source/batch/plot IDs and does not add a table. **These new tests are code-committed only; owner local PASS is still pending.**

**Owner local gate:**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/PlotVoucherEditor.php
php -l app/Http/Controllers/Finance/VoucherController.php
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan test --filter=PlotEntryWriterTest
php artisan finance:audit-voucher-schema --require-fks
```

**BROWSER TEST REQUIRED** *after local tests PASS*, only with disposable local vouchers on selected project:
1. `/admin/finance/voucher/plot-receipt` → Actions → **Edit voucher**. Verify full existing fields prefill; change number/date/amount and a plot's allocation amount (do not add/remove allocation rows yet). **Save voucher** should close modal, update history by AJAX without page reload, preserve source ID and balanced account register.
2. `/admin/finance/voucher/plot-purchase` → Actions → **Edit voucher**. Verify full purchased-plot fields prefill; change plot description/area/rate, seller and date, Save; confirm amount/inventory metadata updated and original plot ID retained. Do not test on booked/sold real inventory.
3. Edit permission OFF while Reverse ON must hide Edit button, direct PATCH 403; wrong-project ID must reject. Changing number of allocation/plot rows should show 409 without changing original source or lines.
4. Report screenshots/logs for errors; owner browser PASS not yet received.

**Follow-on:** finish safe add/remove allocation/item line lifecycle, plot ordinary logical Delete, other voucher CRUD, then Milestone 04 linked cheque/online and 05 configurable reversal. Do not add new tables for these unless evidence demonstrates existing schema cannot safely represent source and history.

## 2026-11-18 — Plot Receipt/Purchase ordinary logical Delete (LATEST)

**GitHub implementation, not owner-accepted yet:**
- `PlotEntryLifecycleService::archive` performs **ordinary Delete** of active Plot Receipt/Purchase inside a DB transaction: locks same-project source, uses the established exact linked-posting compensation writer internally to neutralize debit/credit effects, retires unbooked/unsold purchased plot inventory, and marks the original voucher `is_active=0`, `deleted_at=now()`. **It never hard-deletes financial source, allocation, purchase item or posting rows.** If any step fails, the transaction rolls back.
- `VoucherController::deletePlotReceipt` and `deletePlotPurchase` enforce **independent `finance plot-receipt delete` / `finance plot-purchase delete` permissions**. Their DELETE routes and both directory Actions add jQuery AJAX Delete + confirmation/reason modal. Users do not need Reverse permission merely to perform ordinary Delete. Archive supports future-dated original posting through a chronological compensation date and normalizes user-entered multiline reasons.
- New `PlotEntryWriterTest` SQLite integration tests cover Receipt archive (source inactive, old allocations retained, original and compensating batches offset, second Delete rejected) and Purchase archive (source + unsold plot inactive, financial balancing, retained item evidence); `PlotFullVoucherEditContractTest` additionally covers independent Delete permissions/routes/modal.
- Full-field Edit from the same batch remains: original Create modal prefilled, same source and existing posting IDs, changed amounts/dates/accounts/plots, shared before/after snapshot; source/account lookups project scoped and stale original request key replay forbidden. Additional tests reject booked Plot Purchase updates and cross-project receipt updates.

**Still NOT complete:** The present Edit does not support **changing the number of Receipt allocations or Purchase items**. It returns a conflict instead of hard-deleting line evidence or creating wrong mappings. This requires a safe per-line lifecycle extension. Other voucher modules' full CRUD are not implemented by this batch, so **Milestone 03 remains PARTIAL, pending local tests and browser acceptance**. Historical original posting amounts are updated under same-ID Edit with shared before-image snapshot; confirm reconciliation expectations before using real data. No new database table or migration in this batch.

**Exact owner PowerShell verification:**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/PlotVoucherEditor.php
php -l app/Services/Finance/PlotEntryLifecycleService.php
php -l app/Http/Controllers/Finance/VoucherController.php
php artisan view:cache
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan test --filter=PlotEntryWriterTest
php artisan finance:audit-voucher-schema --require-fks
```

**BROWSER TEST REQUIRED after automated tests PASS:** Use **disposable vouchers in local selected project**.
- `/admin/finance/voucher/plot-receipt`: Actions→Edit voucher; entire form prefilled (number, date, customer, account, amount via allocations, narration), change amount and other fields, Save; expect AJAX update and same voucher ID/balanced posting. Actions→Delete; enter reason; expect confirmation close, original hidden from active history, account balance neutralized and original posting evidence retained.
- `/admin/finance/voucher/plot-purchase`: Edit voucher existing purchased plot metadata/area/rate/seller; Save; expect same original plot ID, purchase cost and source history updated; Delete an unbooked unsold test purchase and expect source/plot inactive plus compensated account balance.
- Independent permissions: turn Edit off while Delete on and Reverse off; Edit hidden, Delete works, direct PATCH 403. Turn Delete off: Delete button hidden, direct DELETE 403. A booked/sold purchase must be rejected without changes. No full-page reload or raw error page; toast/modal error only.
- Record browser PASS/FAIL separately; **NO browser acceptance yet reported for new full Edit/Delete** (previous narration-only browser pass does not cover it).

## 2026-11-18 — Plot full Edit: allocation/item add-remove lifecycle (LATEST)

**Supersedes the earlier same-count Edit limitation.** This subsequent code batch implements adding/removing existing Plot Receipt allocations and Plot Purchase items while retaining source ID and financial integrity. **No new tables**; one idempotent schema migration only adds `is_active` default true to `finance_plot_receipt_allocations`, `finance_plot_purchase_items`, and shared `finance_posting_lines`. Already-stored records remain active. This migration has **NOT** run on owner MySQL yet.

- `PlotVoucherEditor::replaceLines` now updates debit/credit sides independently, keeps old cash/seller posting-line IDs, inserts additional active posting lines for new allocations/inventory, and archives removed posting lines with `is_active=0` and **zero debit/credit** (so historic inactive legs cannot distort balances). Full before-image is kept in existing shared `daily_voucher_edit_snapshots`; no destructive child-row deletion.
- `receipt` can add/reassign/remove multiple plot allocations. No longer requires fixed count. Old removed allocations stay physically present with `is_active=0`; newly selected ones link to same receipt. The original source, posting batch, project and balance remain consistent. `PlotEntryWriter::receipt` filters inactive allocation rows.
- `purchase` now uses `legacy_plot_id` to retain precise existing plot identity, allows new purchased plots via the existing validated `PlotEntryWriter::createAvailablePlot` method, and archives removed purchased plot items and unsold/unbooked plot inventory logically. It refuses duplicates or booked/sold inventory. `purchaseDetails` and purchase list counts filter inactive items. Purchase Edit form includes hidden linked plot IDs and enables Add/Remove controls.
- `PostingReversalWriter::reverse` now ignores inactive (zeroed) historical posting lines, and `PlotEntryLifecycleService::reverse` checks only active purchased plot items for reversal/archive inventory.
- Integration fixture now installs the line lifecycle columns. New tests exercise Receipt allocation addition and later archive (balances, source ID and before-image history), Purchase plot addition and later archive (original plot ID retained for active item, removed plot inactive, account balance maintained), plus existing linked-CRUD and Delete regressions.
- **No local PHP tests or real browser tests have yet been executed by assistant for this newest extension.** Previous verified Owner PASS (30 tests/185 assertions) applies only to the earlier schema cleanup, not the new Plot full Edit/Delete batch.

**Final same-turn UI guard:** While Plot Receipt Edit is open, the optional booking search is disabled so table rerender cannot silently discard or restore changed allocation selections; normal Create mode still supports the search. Purchase Edit uses a hidden `legacy_plot_id` to distinguish an explicitly new row from an existing plot (including empty-string-to-null middleware conversion). No new table was added. All new changes still await the owner's local PHP and browser pass.

**Additional code safety checks in this same batch:** Updated `FinanceActionPermission` route action map for both Plot Edit/Delete/narration endpoints, so granular permission middleware correctly recognizes the new routes. `PlotPurchaseReconciliation` now excludes archived inactive purchase items and posting lines; the dynamic Purchase integration test asserts a clean reconciliation after add/remove. `PlotFullVoucherEditContractTest` verifies the migration adds **columns only**, zeroed archived lines, and that reversal/audit consider only active evidence. Runtime line changes, extra regression tests, and the migration are committed but remain unverified locally. No manual database cleanup or earlier migration rerun is required.

**Final UI feedback pass:** Plot Receipt and Plot Purchase now call the common `$.financeVoucherFeedback.toast` (or toastr/fallback) for visible Save/Delete success; receipt success no longer hides inside its closed modal. Inline validation errors remain visible inside form modal. There are still no new tables. This is code-committed but local/browser acceptance pending.

**Important deploy order:** Because the new tests use the migration in disposable SQLite fixtures, first verify test commands below; then confirm the connected DB is `bluenew_clean_final`; apply the NEW `190000` migration once; then perform browser acceptance against disposable local Plot vouchers, not live financial sources. Do NOT rerun old 150000/160000/170000/180000 migrations, nor migrate:fresh.

```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/PlotVoucherEditor.php
php -l app/Services/Finance/PlotEntryLifecycleService.php
php -l app/Services/Finance/PlotEntryWriter.php
php -l app/Services/Finance/PostingReversalWriter.php
php -l database/migrations/2026_11_18_190000_add_plot_detail_lifecycle_columns.php
php artisan view:cache
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan test --filter=PlotEntryWriterTest
php artisan tinker --execute="dump(DB::connection()->getDatabaseName());"
php artisan migrate --path=database/migrations/2026_11_18_190000_add_plot_detail_lifecycle_columns.php
php artisan finance:audit-voucher-schema --require-fks
```

**BROWSER TEST REQUIRED after tests/migration PASS:**
1. Plot Receipt on `/admin/finance/voucher/plot-receipt`: Edit full voucher; change date/account/amount and **add second booking allocation**, save and verify balanced posting; reopen and remove it, save again; source ID unchanged and inactive historical allocation excluded from details.
2. Plot Purchase on `/admin/finance/voucher/plot-purchase`: Edit; **Add plot**, set unique code, definition/road/facing, area/rate/inventory account; save and verify new linked plot ID. Reopen and remove a **not-booked/not-sold** plot, save; removed inventory inactive, original record/audit preserved and active price updated. Reverse/ordinary Delete should preserve balance and must reject booked/sold plots.
3. Test Edit/Reverse/Delete permissions independently; ensure no full-page reload, server errors shown inside modal and the history refreshed through AJAX.
4. Confirm original JV/CV/CR/etc voucher behavior and reporting are not negatively affected by the shared `finance_posting_lines.is_active` column. Broader Milestone 03 acceptance (other voucher families) is still pending; do not declare whole milestone complete.

## 2026-11-18 — Owner Plot full Edit test gate: UNIQUE allocation correction (LATEST)

**Owner local results at commit `f4262105` (database `bluenew_clean_final`):** `PlotFullVoucherEditContractTest` **4 PASS / 78 assertions**, `PlotEntryWriterTest` **35 PASS, 1 FAIL / 214 assertions**. All requested Plot PHP files passed lint and `view:cache` passed. Failed test: `full receipt edit adds and archives allocation rows without hard delete`. SQLite `UNIQUE(receipt_id, booking_id)` rejected an attempted positional reassignment of row #1 to booking #32 while booking #32 already existed. **This is an application matching bug, not a redundant database constraint.** No schema migration has been reported as executed yet for the latest Plot line lifecycle.

**Code repair after owner output (GitHub committed; owner retest pending):**
- `PlotVoucherEditor::receipt` no longer updates allocation child rows by array index. It locks all receipt allocations, indexes by **booking_id**, deactivates old active bookings that have been removed, updates matching booking records, **reactivates an archived booking row** if re-added, and inserts only genuinely unseen booking IDs. This respects the existing composite unique key and preserves same-child identity.
- A changed set of booking IDs requires the Plot lifecycle `is_active` migration, **even if allocation counts happen to be equal**. Editing existing booking amounts without a membership change remains supported on older schema.
- `PlotEntryWriterTest` integration test now verifies **add booking 32 → archive booking 31 → restore booking 31**, preserving its original allocation row ID, exactly 2 unique booking rows, balanced account credits, same posting batch and 3 edit snapshots. No new table, column or migration created in this repair.
- **Do not report PHP tests PASS until owner terminal confirms.** The earlier 35 PASS/1 FAIL is the only verified feature-test outcome.

**Local verification (first, no migration):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/PlotVoucherEditor.php
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan test --filter=PlotEntryWriterTest
```

If the tests pass, confirm the configured database and inspect the shared-posting impact before applying the existing `2026_11_18_190000_add_plot_detail_lifecycle_columns.php` migration. **Do not add or drop any new table.** Specifically, `finance_posting_lines` is shared across voucher series: audit readers/reporters that sum all lines must be checked for correct inactive-line treatment. The migration itself adds `is_active` to 3 existing tables only and has not yet been owner-applied. After a safe migration and accounting report checks, **browser test is required** for complete Plot Receipt/Purchase Edit, dynamic row add/remove and Delete; previous narration-only browser PASS does not cover it.

## Remaining Milestone 03 work — do not mark complete yet

1. Rerun `PlotEntryWriterTest` on local; resolve any subsequent actual assertion failures. Verify Plot History/Details/Replay after root logical archive.
2. Implement **real atomic Plot Receipt/Purchase Create/Edit/Delete** across sources, receipt allocations, purchased plot inventory, linked finance posting batches/lines and downstream balances. The current `PlotEntryLifecycleService::reverse` is a **separate reversal operation**, not a substitute for ordinary delete. No new V2 isolation, no hard deletes of business records and no silent reversal-only restriction.
3. Review and implement remaining editable/soft-deletable **Bank Deposit/Withdrawal, Extra Charges, typed JV/CV, SV, CR/DR/CCR/CDR/BOR/BOP** workflows, including project-scoped linked relationships and independent action permissions. Retain immutable audit/history evidence.
4. Classify other tables that lack both lifecycle columns, but add them **only where business operations need logical deletion**; audit/event/metadata tables should not be blanket altered.
5. Run representative browser Create/Edit/Delete and financial balance/relationship checks; get owner PASS. Milestone 02's remaining permission browser acceptance also stays explicit.

## Exact next commands for local Windows PowerShell

```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l database/finance_legacy_migrations/2026_11_05_000300_create_finance_plot_receipt_purchase.php
php -l database/local_finance_migrations/2026_11_14_000100_create_finance_plot_receipt_storage.php
php -l database/local_finance_migrations/2026_11_14_000101_repair_finance_plot_receipt_claim_fk.php
php -l database/local_finance_migrations/2026_11_14_000200_create_finance_plot_purchase_storage.php
php artisan test --filter=PlotLegacyMigrationCompatibilityTest
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotVoucherLifecycleColumnsTest
php artisan finance:audit-voucher-schema --require-fks
```

**No database migration required for this latest fixture/test repair.** Do not run `migrate:fresh`, `db:wipe`, destructive rollbacks, or prior one-off Plot/FK migrations again. The feature test fixture uses in-memory SQLite; it should not mutate local MySQL.

## Requirements every next turn must respect

- Implement **code and tests first**, then update this exact handoff in the same response; do not return with only progress text or another status document.
- Server-side granular voucher permissions for View/Create/Edit/Delete/Approve/Reject/Reverse/Print etc. No old generic grant silently overriding an independently denied action.
- First-party DOM/AJAX uses jQuery only; shared CR/DR design system, colored skeleton loading, compact table cards/filters, Tom Select, modal/toast errors, AJAX CRUD, no whole-page loader/reload.
- Any configured database should work via `.env` without special database-name isolation, custom V2 modules, or renamed copies of finance.
- Financial mutations must be transactional, source-linked, project-scoped, and never hard-delete business rows. Maintain account/ledger integrity and preserve immutable evidence.
- Separate code-committed, user terminal PASS, browser PASS, and pending acceptance in the progress report.


## 2026-11-18 — Owner confirmation: Plot full Edit/Delete browser gate PASS

**Owner local confirmation:** `bluenew_clean_final` selected; `2026_11_18_190000_add_plot_detail_lifecycle_columns.php` migration **DONE**. `finance:audit-voucher-schema --require-fks` reported **8/8 foreign keys present, 0 orphan references, 0 cross-project JV/CV account links**. The lifecycle migration adds `is_active` to three existing tables (`finance_plot_receipt_allocations`, `finance_plot_purchase_items`, `finance_posting_lines`), no new tables.

**Automated local gate:** `PlotFullVoucherEditContractTest` **4 PASS / 78 assertions**, `PlotEntryWriterTest` **36 PASS / 226 assertions**, combined **40 PASS / 304 assertions**; editor PHP lint PASS.

**Owner reports Plot Receipt and Plot Purchase browser tests PASS.** Treat their full Edit/Delete browser acceptance as owner-confirmed. Do not request the same browser gate again without a new change that affects it. This does not independently establish that all shared financial reports were regression-tested or that remaining voucher families have complete CRUD acceptance.

**Next engineering priorities:** (1) inspect readers and reporters of shared `finance_posting_lines` and validate inactive-row semantics and balances across unrelated voucher families; (2) proceed with Milestone 03 remaining voucher Create/Edit/Delete workflows and project-scoped account integrity; (3) keep full application AJAX, common modal/filter/dropdown/skeleton/toast patterns consistent; (4) update this single README after each actual implementation batch. **Milestone 03 remains PARTIAL overall.**


## 2026-11-18 — Milestone 03 continuation: Plot Receipt duplicate booking guard

**Owner acceptance carried forward:** Plot Receipt/Purchase full Edit/Delete browser tests PASS; configured `bluenew_clean_final` lifecycle migration `2026_11_18_190000` DONE; 8/8 FK integrity, no orphans or cross-project JV/CV links; 40/40 automated Plot tests (304 assertions) passed **before this new code batch**.

**Code change committed:** `PlotVoucherEditor::receipt` now detects duplicate `booking_id` values in an Edit allocation payload even if the repeated booking appears with a different plot. Previously the code checked duplicated `plot_id` only; a repeated booking could reach the `(receipt_id, booking_id)` unique constraint, leading to a database exception rather than a clear business validation error. The editor now throws a `DomainException` before writing the updated lines, and the existing transaction protects financial state. `PlotEntryWriterTest` includes a new integration regression that asserts a duplicate-booking edit refuses the write and leaves voucher number, allocation rows, posting lines and edit snapshots unchanged. **No DB schema migration, new table, or UI change.**

**Verification required (not yet locally executed for this new regression):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php -l app/Services/Finance/PlotVoucherEditor.php
php -l tests/Feature/Finance/PlotEntryWriterTest.php
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
```

**Milestone 03 is still PARTIAL**: shared posting-line inactive handling and cross-family reports need verification, and other voucher families require lifecycle CRUD completion. Do not repeat prior Plot browser acceptance without relevant UI change. Do not claim new tests have passed before the owner runs them.


## 2026-11-18 — Plot full Edit related-record identity hardening (new local gate)

**Owner verified preceding batch:** PlotEntryWriterTest 37 PASS / 231 assertions, PlotFullVoucherEditContractTest 4 PASS / 78 assertions, total 41 PASS / 309 assertions, plus previous Plot browser acceptance. This predates the following code changes.

**Implemented on GitHub:**
- Posting legs are matched by original source identity: booking_id for Plot Receipt credit legs, legacy_plot_id for Plot Purchase debit legs. Row reordering no longer overwrites another source's active posting line. Unchanged sources retain same posting line ID; truly new related sources append within the original batch; removed legs are deactivated, not hard-deleted.
- Existing Plot Purchase items require their explicit legacy_plot_id on Edit. Missing ID signifies a genuinely new item and no longer silently reuses an existing plot by array index. This avoids writing changes to an unrelated plot when the form is reordered.
- Plot Receipt Details prefill now excludes inactive posting lines so archived credit legs are not treated as active accounts.
- Added SQLite integration regression tests for repeated reordered Plot Receipt/Purchase edits, unchanged source IDs, allocation/item/plot IDs and posting line IDs, balanced amounts and no duplicate posting batch. Existing replacement test now expects archived old and appended new credit leg instead of recycling its ID, and existing purchase edit test supplies explicit related plot ID.

**Scope/limitations:** no new table or migration. An identical Save may still create an additional audit snapshot (not an additional business voucher or posting batch). Previously archived posting lines are not reactivated when a removed booking is reintroduced; an additional active leg may be created while inactive history is retained. A persistent allocation-to-posting-line association would be needed to safely reactivate the exact historical line across arbitrary account changes. Broader financial reports and other voucher CRUD flows remain pending.

**New code requires owner local tests (NOT verified locally by this assistant):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/PlotVoucherEditor.php
php -l app/Http/Controllers/Finance/VoucherController.php
php -l tests/Feature/Finance/PlotEntryWriterTest.php
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
```

No additional migration and no repeated browser gate unless relevant UI regression appears.


## 2026-11-18 — Owner regression follow-up: booked Purchase test identity corrected

**Owner latest local gate on preceding commit:** PlotEntryWriterTest 38 PASS / 1 FAIL (244 assertions), PlotFullVoucherEditContractTest 4 PASS / 78 assertions; PHP lint passed. The only failure was the booked-plot edit test's expected DomainException text. After positional fallback removal, this test submitted an existing purchased plot without its `legacy_plot_id`, so the service correctly interpreted it as new inventory and refused to remove the booked original, producing a different business error. This is a test payload mismatch, not evidence that booked inventory was mutated.

**Targeted correction committed:** Updated booked-plot regression input to pass the actual linked `legacy_plot_id`. This exercises the intended existing-plot edit branch and verifies the explicit booked-plot guard, rollback of source and posting balance, and no audit snapshot. Application service and database schema were not changed in this batch. Owner retest is pending.

**Local gate:**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
```

Do not report 43 PASS until terminal output confirms. No migration or browser re-test needed for this test-only correction.


## 2026-11-18 — Milestone 03 relationship integrity continuation (code batch; owner gate pending)

**Previous owner pass:** PlotEntryWriterTest 39 PASS / 248 assertions and PlotFullVoucherEditContractTest 4 PASS / 78 assertions, combined 43 PASS / 326 assertions. This pass preceded the changes below.

**Implemented and committed:**
- Plot Receipt Details AJAX prefill no longer derives receivable accounts from posting-line array offsets. It selects active posting legs scoped to the same source batch and project, matches credit account by actual customer and plot relationship, and resolves cash leg separately. A missing/ambiguous leg returns a JSON 409 rather than silently pre-filling another plot's account. This fixes a potential wrong-account Edit after source rows are removed and new posting legs are appended.
- Plot Receipt/Purchase full Edit now verifies old active posting amounts and related account/plot identity against active allocation and inventory item rows before changing anything. A corrupted historical linkage throws a business conflict inside the existing transaction, preserving the source and audit history. This specifically guards against overwriting an unrelated record in a corrupted or reordered source.
- Added two isolated SQLite integration regression tests: corrupt Receipt credit account/plot relationship and corrupt Purchase inventory debit amount both refuse Edit, preserve original source, and create no edit snapshot or second batch. Added a contract regression ensuring Receipt AJAX prefill never uses posting array indexing.
- Reused existing source, financial tables and lifecycle columns; no new migration or table, no destructive edits. Previous full Plot browser acceptance remains recorded, but this batch affects prefill so a focused browser check may be warranted after local tests.

**New owner verification (NOT YET EXECUTED):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/PlotVoucherEditor.php
php -l app/Http/Controllers/Finance/VoucherController.php
php -l tests/Feature/Finance/PlotEntryWriterTest.php
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
```

**Remaining scope:** overall Milestone 03 cross-family voucher CRUD and shared financial reporting regression are still not certified complete. Do not imply this focused integrity batch completes those unrelated modules. No new DB migration needed.


## 2026-11-18 — Follow-on: historical posting line identity after archive/restore

Further source inspection found a crucial edge case in the new integrity guard: after an allocation was archived then restored, the allocation row ID may be older than the new active posting line ID. An index-based old-line check would reject a valid subsequent Edit. This was corrected before owner testing.

**Committed code fix:** Existing Receipt credit legs are now matched against active allocation rows by project/customer/plot account relation and exact amount, not line sequence; original posting-line ID maps to the matching booking_id for the replacement operation. Existing Purchase inventory debit legs are matched by linked source item's unique plot-code description, inventory account and amount, and mapped to the matching legacy_plot_id regardless of row order. Ambiguous/mismatched original evidence fails safely before writes; no extra posting batch. Historic lines remain deactivated, not hard-deleted.

**Regression extensions:** The existing add/archive/restore Receipt test now performs one more valid Edit after restoring the older booking and asserts balance, original allocation row count and single batch. The existing Purchase dynamic add/archive test likewise performs an additional Edit after removing a prior plot and verifies no duplicate purchase items or batch.

**Owner verification pending:** Run the PlotEntryWriterTest and PlotFullVoucherEditContractTest commands in the preceding section after pulling latest branch. This is a code/test change, not a new migration. No new SQL tables or columns.


## 2026-11-18 — Owner accepted Plot relationship browser tests + cross-series posting audit batch

**Owner acceptance:** Local `bluenew_clean_final` browser scenarios 1) Plot Receipt add/remove/restore + correct receivable account prefill, 2) Plot Purchase existing record Update/no duplicate inventory, and 3) AJAX validation error without full-page reload were all explicitly confirmed PASS. The immediately preceding owner terminal results were `PlotEntryWriterTest` **41 PASS / 263 assertions**, `PlotFullVoucherEditContractTest` **5 PASS / 88 assertions** (46 total / 351 assertions); `view:cache` and PHP lint passed. Do not request these browser tests again without relevant UX changes.

**This GitHub implementation batch (new local verification PENDING):**
- `PlotPurchaseReconciliation::audit` excludes logically deleted (`is_active=0` or `deleted_at` set) Plot Purchase roots from *active* inventory reconciliation. The original source, posting, reversal and item evidence remain stored; no financial mutation occurs. Extended Plot Purchase Delete integration test to assert no false-positive active inventory findings after archive.
- Added reusable read-only `PostingBatchIntegrityAudit`, which scans every posted series (including reversal batches) for a requested project, considers only active posting legs, checks debit/credit positivity and equal amounts, verifies account project ownership, and reports invalid or missing line legs. It does not change rows or introduce a table.
- Added Artisan command `finance:audit-posting-balances --project=N` (`--json` optional). Explicit project scoping is required to avoid accidental cross-project reporting. It exits nonzero if findings exist. This is an integrity check; it does not certify every voucher module's business lifecycle or replace full reports.
- Added isolated integration regression for a valid Receipt and Purchase pair, tampered financial credit, restored balanced posting, an inactive credit leg, and another project's empty result. It checks that no extra posting batch is created.

**Owner local gate (no migration or browser test for backend/read-only change):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/PostingBatchIntegrityAudit.php
php -l app/Console/Commands/AuditPostingBatchIntegrity.php
php -l app/Services/Finance/PlotPurchaseReconciliation.php
php -l tests/Feature/Finance/PlotEntryWriterTest.php
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan finance:audit-posting-balances --project=3
```

The example project ID 3 is only valid if project 3 exists in the user's current DB; use the selected local project ID. Audit is read-only. Do not misreport failures if actual historical data is inconsistent; investigate each batch first.

**Roadmap:** Milestone 03 remains PARTIAL. This batch advances shared posting integrity and Plot reconciliation, but remaining JV/CV/cash/stock/etc full CRUD and permissions browser acceptance are not certified, and Milestones 04/05 are pending. The preceding browser gate is closed and does not require repetition.


## 2026-11-18 — Owner cross-series audit PASS; reversal source-state integrity extension

**Owner verified on configured local database `bluenew_clean_final`:** latest `PlotEntryWriterTest` **42 PASS / 275 assertions**; `PlotFullVoucherEditContractTest` **5 PASS / 88 assertions**, combined **47 PASS / 363 assertions**. PHP lint for PostingBatchIntegrityAudit, AuditPostingBatchIntegrity and PlotPurchaseReconciliation PASS. Read-only `php artisan finance:audit-posting-balances --project=3` returned **no imbalanced or invalid active posting batches**. This certifies the checked active batches in project 3, not every project or every voucher CRUD workflow. Previously owner confirmed all three Plot relationship browser scenarios PASS.

**Further implementation this turn (GitHub committed, new local gate pending):** Extended existing `PostingBatchIntegrityAudit` without schema changes to validate accounting reversal source integrity in addition to active posting totals: any batch with `reversal_of_batch_id` must refer to an existing, posted, non-reversal original in the same project, and carry voucher series `REV`; a `REV` batch with no original reference is flagged. This helps prevent cross-project or orphan reversal anomalies from appearing clean merely because debit and credit totals happen to balance. All checks are read-only; business rows unchanged.

**Regression:** Added a test to `PlotEntryWriterTest` that temporarily labels a valid balanced receipt batch `REV` without original linkage, checks that audit flags `REVERSAL_ORIGINAL_MISSING`, restores series, and verifies clean audit. Earlier Project 3 audit success predates this change and must not be represented as a retest of it.

**Owner verification:**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php -l app/Services/Finance/PostingBatchIntegrityAudit.php
php -l tests/Feature/Finance/PlotEntryWriterTest.php
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan finance:audit-posting-balances --project=3
```

**Milestone 03 remains PARTIAL:** pending comprehensive remaining voucher family Create/Edit/Delete and shared reporting checks; the new audit extends safety but does not implement those families. No new DB migration and no browser gate for this read-only change.


## 2026-11-18 — All-project posting audit default (owner correction)

**Owner local test gate PASS:** PlotEntryWriterTest 42 PASS / 278 assertions and PlotFullVoucherEditContractTest 5 PASS / 88 assertions, total **47 PASS / 366 assertions**. PHP lint PASS. `finance:audit-posting-balances --project=3` on the configured local database reported no active posting anomalies in project 3; that is a project-specific observation only. The owner then ran `finance:audit-posting-balances` and rightly received `Supply an explicit positive project ID`, contradicting the required default all-project behavior.

**Code fix committed:** `app/Console/Commands/AuditPostingBatchIntegrity.php` now treats `--project` as optional. Without it, audits every project ID from the **currently configured** database `projects` table plus any project IDs present in posted batches; with it, still audits only the requested ID. Results include `project_id` for each finding, the number of projects scanned, and the selected project (null if all) in JSON output. No project/database name hard-coded and no schema or data mutation. Existing balance/relationship audit service still enforces exact project scope per iteration.

**New isolated integration regression:** Covers the default all-project command for two configured test projects, detects a deliberately tampered voucher in the proper project, confirms an explicit other-project filter stays clean, and validates rejection of a malformed project ID.

**New owner local gate (NOT yet verified for this code change):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php -l app/Console/Commands/AuditPostingBatchIntegrity.php
php -l tests/Feature/Finance/PlotEntryWriterTest.php
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan finance:audit-posting-balances
```

`finance:audit-posting-balances --project=N` remains optional and read-only. Do not demand project 3 or a specific database name. Browser test and migration are not required for this command-only change. Milestone 03 cross-family CRUD acceptance remains pending.


## 2026-11-18 — Owner verified 48/48, six-project posting audit and shared Daily Voucher Directory correction

**Verified by owner:** `PlotEntryWriterTest` **43 PASS / 291 assertions**, `PlotFullVoucherEditContractTest` **5 PASS / 88 assertions**: **48 PASS / 379 assertions**, zero failures. PHP lint PASS. `php artisan finance:audit-posting-balances` checked **all 6 projects on current configured database**, zero imbalanced/invalid active posting batches. All-project default behavior is now verified and no per-project special casing required. Earlier Plot browser acceptance is still PASS.

**Next actual application code batch, GitHub committed (new local verification pending):**
- Fixed shared `DailyVoucherDirectoryController` Plot Receipt/Purchase listing to exclude logically archived source rows (`is_active=0` / `deleted_at` present), avoiding deleted vouchers showing as active records in the unified Daily Voucher Directory. Existing source and accounting evidence remains in storage.
- Fixed account filters in typed bank-transfer and Plot Receipt/Purchase directory sections to consider **only active finance posting lines**; previously an archived line could still match an account filter and produce misleading results after full voucher Edit.
- Fixed `postingLines()` used by the shared directory's voucher detail output to exclude inactive financial legs so retired credit/debit rows do not display as active. Project/account join constraints remain.
- Added `DailyVoucherDirectoryPostingLifecycleContractTest` to prevent regression of archived-source and inactive-line filters in both typed source listing and directory detail output. No new database tables, migrations, hard delete, or DB-name/project-specific behavior.

**New verification commands (not run locally by GitHub connector):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php -l app/Http/Controllers/Finance/DailyVoucherDirectoryController.php
php -l tests/Unit/Finance/DailyVoucherDirectoryPostingLifecycleContractTest.php
php artisan test --filter=DailyVoucherDirectoryPostingLifecycleContractTest
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=PlotFullVoucherEditContractTest
php artisan finance:audit-posting-balances
```

**Focused browser check required** because the unified Daily Voucher Directory listing/filter UI is affected: open that page in a disposable local project with an archived Plot Receipt/Purchase and an active edited voucher containing retired finance legs; confirm logically archived voucher is absent in active register, account filters ignore retired legs and voucher detail lines only show active posting legs. Previous Plot create/edit/delete browser tests need not be repeated.

**Reality check:** Milestone 03 is still partial across other voucher CRUD families (JV/CV, cash, stock, cheque/bank, extra charges), and Milestones 04 and 05 are not accepted. A clean balance audit does not prove those Create/Edit/Delete paths. Do not claim the entire remaining batch has been completed.


## 2026-11-18 — Owner verified Daily Voucher directory contract; JV/CV related-update hardening batch

**Owner verification carried forward:** new `DailyVoucherDirectoryPostingLifecycleContractTest` **1 PASS / 12 assertions**, Daily Voucher Directory PHP lint PASS. `php artisan finance:audit-posting-balances` checked **all 6 projects, zero imbalance/invalid active posted batches**. Prior Plot tests **48 PASS / 379 assertions** and all three Plot browser cases PASS. The new contract PASS does not certify the changed directory browser UI; its focused browser gate remains open.

**New code committed this batch:**
- Legacy JV and CV Update now call `VoucherUnchangedUpdateDetector` after locking current voucher/its details, before retiring related ledger rows. Identical repeated Save preserves same existing header, detail and active ledger IDs instead of creating another generation of financial/history rows. A changed date, reference, narration, account, side, amount or line order still invokes the existing audited transactional correction path. Validator also checks stored header debit and credit totals if available.
- Normal Commission draft `updateDraft` now applies the same no-op check before archiving active draft details and re-inserting replacements, preventing unnecessary duplicate history on identical repeated Edit. No-op keeps existing detail identities; material edits still archive/replace as before.
- Added nullable `ledgers.commision_voucher_detail_id` with a MySQL RESTRICT FK to `commision_voucher_details` via additive migration `2026_11_18_220000_link_commission_details_to_ledger.php`. Existing ledger rows and tables remain intact; old CV ledger rows with a NULL detail link are supported through existing exact account/amount matching. No V2 database isolation or database hard-coding. The down migration intentionally preserves the accounting link rather than dropping history.
- Legacy Commission Update now persists each new ledger leg's specific newly created commission detail ID (when column exists), matching JV detail linkage. `LinkedVoucherLedgerRetirement` validates the attached CV detail belongs to that voucher, is unique across active legs, and has the same account and debit/credit values, before any retirement. Legacy NULL details continue to validate through exact account/amount multiset.
- Added `VoucherUnchangedUpdateDetectorTest`, `CommissionVoucherDetailRelationContractTest`, and extended `LinkedVoucherLedgerRetirementTest` to cover exact CV detail IDs, swapped/duplicate detail links and legacy NULL fallback. New tests and migration have NOT been executed locally by GitHub connector. Do not claim this batch PASS before the owner runs it.

**New migration needed once on local DB before browser verification:**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/VoucherUnchangedUpdateDetector.php
php -l app/Services/Finance/LinkedVoucherLedgerRetirement.php
php -l app/Services/Finance/CommissionDraftWorkflow.php
php -l app/Http/Controllers/JournalVoucherController.php
php -l app/Http/Controllers/CommissionVoucherController.php
php -l database/migrations/2026_11_18_220000_link_commission_details_to_ledger.php
php artisan test --filter=VoucherUnchangedUpdateDetectorTest
php artisan test --filter=CommissionVoucherDetailRelationContractTest
php artisan test --filter=LinkedVoucherLedgerRetirementTest
php artisan migrate --path=database/migrations/2026_11_18_220000_link_commission_details_to_ledger.php
php artisan finance:audit-posting-balances
```

**Acceptance:** after local tests and migration, test normal JV/CV and Commission draft Edit with identical Save twice, then actual value change, confirming no extra details or active ledgers on no-op; original IDs preserved. Milestone 03 overall remains PARTIAL: additional cash/bank/stock/extra-charge lifecycle and cross-module permission/browser acceptance are not yet complete. Milestones 04 and 05 pending. Do not re-run old Plot browser tests.


### Follow-up in same CV/JV edit safety batch

- Commission draft no-op guard now uses `array_key_exists` when resolving optional `reference` / `description`, so deliberately clearing a field to `null` is recognized as a real change rather than skipped.
- The Commission relation contract test was corrected to use literal PHP variable tokens in its static string assertions and now checks that nullable draft metadata is handled explicitly.
- No extra migration was added after the single additive `2026_11_18_220000_link_commission_details_to_ledger.php` migration listed above. The new code has not yet passed owner-local lint/test/migration gates; do not claim full Milestone 03 complete.


## 2026-11-18 — Commission Voucher draft/approval Ledger parity with JV (code batch; owner validation pending)

**User evidence:** Owner's local phpMyAdmin screenshot shows `commision_vouchers.id=1` in status `draft`, two active `commision_voucher_details` rows (1000 debit, 1000 credit), and zero `ledgers` rows for `type='CV'` / `type_id=1`. Code review confirms `CommissionDraftWorkflow::createDraft()` previously persisted only header + details; `CommissionPostingWriter::post()` posted to `finance_posting_lines` without creating legacy `ledgers` legs. This was a genuine functional gap relative to the requested JV-like three-table design.

**Implementation committed:**
- Added `CommissionLedgerSynchronizer` to mirror CV detail rows into `ledgers` with a **real enforced database FK** `commision_voucher_detail_id` (column added by the already owner-applied migration `2026_11_18_220000_link_commission_details_to_ledger.php`). MySQL `information_schema` and SQLite FK metadata checks refuse work when FK is not actually enforced. It validates the source project, exact voucher-detail ownership, account, amount and unique detail identity, never matching simply by row order.
- Draft Create now stores header + detail rows + one inactive (`is_active=0`) legacy ledger row per active detail in the same transaction. Draft Update keeps the same ledger and detail IDs on a no-op; a real detail edit archives old detail rows, retains their inactive ledger evidence, writes new details, and inserts new inactive FK-linked ledgers. Draft Cancel checks relationships and logically deletes source/details; no hard deletion of linked ledgers.
- Approve/Post uses existing immutable `finance_posting_batches` / `finance_posting_lines` writer, then validates/activates the exact current CV legacy ledger legs (`is_active=1`) in **the same transaction**. Retry does not duplicate the legacy ledger IDs. A failed posting or failed FK/amount integrity check rolls back approval and ledger transition together; a reversed CV cannot be reactivated through this path.
- Posted CV Reversal also deactivates that CV's FK-linked active legacy ledger legs in the same reversal transaction, retaining both posting and ledger history. This is required so legacy ledger balance readers don't keep counting a reversed CV.
- Added `finance:sync-commission-draft-ledgers` (default read-only preview, optional `--apply` to create only missing inactive rows for existing unposted drafts, across all projects in configured DB; `--project=N` optional). The already-existing CV ID 1 in screenshot can be repaired this way without any SQL inserts or hardcoded database names. The command acquires project/voucher locks, is idempotent per detail FK, and reports any integrity failure without cross-source mutation.
- Added isolated `CommissionLedgerSynchronizerTest` covering Draft Create, exact FK, no-op Edit, changed Draft Edit, activation after posted batch, duplicate prevention, reversal deactivation, existing draft backfill and command dry-run/idempotency, plus `CommissionLedgerActivationContractTest` for workflow integration. These new tests are **not yet locally verified**; do not mark them PASS until owner output is supplied.

**Owner commands (no new migration; previous Commission ledger FK migration already DONE):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/CommissionLedgerSynchronizer.php
php -l app/Services/Finance/CommissionDraftWorkflow.php
php -l app/Services/Finance/VoucherLifecycleService.php
php -l app/Console/Commands/SyncCommissionDraftLedgers.php
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=CommissionLedgerActivationContractTest
php artisan test --filter=CommissionVoucherDetailRelationContractTest
php artisan finance:sync-commission-draft-ledgers
php artisan finance:sync-commission-draft-ledgers --apply
php artisan finance:audit-posting-balances
```

**Browser acceptance to follow after green local tests:** On a disposable CV draft, Create should generate exactly two inactive FK-linked ledger legs; repeated unchanged Edit should not add rows; changed Edit should archive old details and create two new inactive ledger legs; after approval exactly current two become `is_active=1`, and repeating approval with the original request key must not add new rows. Existing Drafts can be synchronized via the opt-in command. A posted CV's *full amendment Edit* is still protected by the separate approved-posting reversal workflow; this batch aligns Draft Edit + Approve/Post + Reverse, not arbitrary mutation of an immutable posted financial batch.

**Milestone 03:** This targeted CV three-table lifecycle and FK requirement is code-implemented but owner-local tests/browser acceptance are still pending. Other voucher-family lifecycle completion and permission acceptance should not be marked complete based on these tests. Do not re-run the already accepted Plot browser gates.


## 2026-11-19 — JV/CV differential detail editing + Commission AJAX modal lifecycle (implementation; owner tests pending)

**Owner observation:** CV `type_id=1` accumulated 8 inactive `ledgers` rows across repeated Edit, with historical details 13/14,17/18,19/20 and current details 21/22. Existing changed Draft Update archived all old detail IDs and created replacements on every edit. The Commission edit iframe used a native `form.submit()` which left the modal open until manual page refresh. Owner supplied previous JV row-differential `detail_ids[]` Update/Destroy source as a design reference; its `saveQuietly()` existing-posting overwrite was intentionally NOT copied.

**Code implemented and committed:**
- Both JV and CV Edit forms now submit one hidden `detail_ids[]` per existing row, and a blank ID for each newly added row (inside the correct table cell). Both Update controllers validate ID array key alignment, nullable distinct positive IDs and normalize the empty debit/credit side to zero before validation. Non-owned/duplicate detail IDs are refused instead of guessed by account or row position.
- `CommissionDraftWorkflow::updateDraft()` now performs a **true row-identity differential** for unposted drafts only: unchanged existing rows keep exact detail + ledger IDs, changed existing rows update their still-inactive detail and FK-linked ledger in place, removed rows are soft-archived and old FK-linked ledger evidence remains inactive, new rows create new details and new inactive ledgers. All changes remain inside the project-locked DB transaction; `CommissionLedgerSynchronizer` validates the enforced FK and relationships before and after. Existing idempotent Draft Create/Approve/Reversal behavior unchanged.
- Legacy JV Update now validates strict same-voucher detail FK ownership, correct debit/credit and account for **only current active** ledger rows, skips identical rows and preserves their original detail/ledger IDs, archives changed/deleted source-detail+active-ledger rows, and creates fresh FK-linked detail+ledger rows for truly new or changed posting lines. Old accounting amounts are NEVER overwritten with `saveQuietly()`. Archived historical legs do not falsely block repeated edits. A whole voucher-header date/reference change replaces affected ledger evidence, preserving history.
- Commission Edit confirmation now submits via guarded jQuery AJAX, uses the existing `finance:commission-saved` parent event, automatically closes the parent modal, reloads available DataTables via AJAX, and falls back to automatic parent refresh if no AJAX table is present. Errors are shown via existing finance toast helper; no native form navigation on Save.
- New isolated `CommissionLedgerSynchronizerTest` cases cover existing detail-ID stability despite amount changes, adding new allocations, soft-archiving removed rows, correct inactive ledger FK, and rejection of foreign voucher detail IDs without mutation. New `VoucherDifferentialEditContractTest` verifies both forms/controllers and CV AJAX response; existing JV no-op contract was preserved.

**Previous verified owner gate:** `CommissionLedgerSynchronizerTest` 4 PASS / 22 assertions, `CommissionLedgerActivationContractTest` 1 PASS / 14 assertions, `CommissionVoucherDetailRelationContractTest` 2 PASS / 20 assertions, 3/3 local drafts synced, all six projects clean on read-only posting balance audit. THESE RESULTS PRECEDE THE CODE IN THIS SECTION.

**New owner verification (NOT executed for changes above):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php -l app/Services/Finance/CommissionDraftWorkflow.php
php -l app/Http/Controllers/JournalVoucherController.php
php -l app/Http/Controllers/CommissionVoucherController.php
php -l tests/Feature/Finance/CommissionLedgerSynchronizerTest.php
php -l tests/Unit/Finance/VoucherDifferentialEditContractTest.php
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=VoucherDifferentialEditContractTest
php artisan test --filter=VoucherUnchangedUpdateDetectorTest
php artisan test --filter=CommissionLedgerActivationContractTest
php artisan test --filter=LinkedVoucherLedgerRetirementTest
php artisan finance:audit-posting-balances
```

**Browser acceptance:** On a disposable JV and CV, Edit existing row amount with balanced other-side correction (existing IDs unaffected for unchanged rows), add one row, remove another, Save. Ensure only intended detail IDs remain active, new ledger FK identifies the actual created detail, old rows preserved where archival applies, and no cross-voucher mutation. Commission Edit modal must close automatically after success and the listing must refresh without manual reload. No new migration required: previous `commision_voucher_detail_id` FK migration already applied and validated. Posted CV remains immutable under the existing approval/reversal workflow.

**Milestone 03 overall remains partial until owner browser gates and remaining cash/bank/etc lifecycle acceptance.** Do not claim all modules complete based on this focused JV/CV batch.


## 2026-11-19 — Commission differential no-op regression corrected

Owner verification after JV/CV differential change: `CommissionLedgerSynchronizerTest` **1 FAILED / 5 passed** because the original no-op integration test called `updateDraft()` without persisted `detail_id` values. With the newer row-identity contract, a missing ID explicitly means a newly inserted row; it cannot be silently inferred from array position, account or amount. The application form already submits existing hidden `detail_ids[]` and a blank ID only for new rows. **Committed fix:** update the regression to submit the two actual persisted detail IDs, exactly as the browser does, and assert their detail and linked ledger IDs remain unchanged. Remaining owner tests were green: `VoucherDifferentialEditContractTest` 3 PASS / 28 assertions; `VoucherUnchangedUpdateDetectorTest` 3 PASS / 11; `CommissionLedgerActivationContractTest` 1 PASS / 14; `LinkedVoucherLedgerRetirementTest` 6 PASS / 17. All-project posting balance audit scanned 6 projects with zero findings. Corrected test requires new local run and has not yet been verified. No migration, business data mutation or browser retest required for this test-only correction.


## 2026-11-19 — CV Approve/Post 409 iframe error and missing Party Ledger activation

**Owner browser evidence:** CV Edit iframe's native Approve form produced HTTP 409 Laravel debug page `Commission approval rejected to protect accounting history`, with no toast/modal. Previously CV Draft creation and differential edits were accepted, ledgers existed with is_active=0. Approval had not completed; therefore draft CV postings do not yet appear in active-party ledger reporting.

**Implemented code fix (owner verification pending):**
- Removed `CommissionDraftWorkflow::approveAndPost` blanket conflict check that treated any JV `ledgers.type_id` matching the CV header ID or any CV detail row ID as an ambiguous posting. Different source tables legitimately overlap numeric IDs. Approval must validate the existing enforced `commision_voucher_detail_id` FK, source voucher/project and exact accounting evidence instead. `CommissionLedgerSynchronizer::assertDraftCanReplace` is used only when source status is draft; approved idempotent retry continues through posted batch replay and ledger activation checks.
- `CommissionVoucherController::approve` now returns structured success JSON on AJAX; handles domain integrity conflicts as HTTP 409 with safe, specific user-friendly messages, logs diagnostic error, and returns a safe JSON 500 response for unexpected failures rather than HTML exception inside iframe. Ordinary non-AJAX requests still redirect with errors.
- Commission Edit Approve form now has a dedicated jQuery AJAX handler with Accept: application/json, busy/disabled-state protection, existing skeleton, toaster and error popup. On success it emits `finance:commission-saved`, closes parent modal and reloads parent listing. On failure it displays the JSON message without navigating iframe into exception page. Fixed longstanding `projectID: 3` literal in CV Edit subaccount Ajax, replacing with the selected configured project ID.
- Added integration regression `CommissionLedgerSynchronizerTest::test_approve_succeeds_despite_unrelated_jv_numeric_identity_collision` using a real separate JV ledger with overlapping numeric CV identity. It executes Draft -> Approve/Post -> replay, verifies exactly two active FK-linked CV ledgers, two posting lines, one batch and no duplicated records. Added `CommissionLedgerActivationContractTest` assertions for collision removal, AJAX feedback, absence of HTML abort and selected-project dropdown.

**New local verification (tests not yet run on this code):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/CommissionDraftWorkflow.php
php -l app/Http/Controllers/CommissionVoucherController.php
php -l tests/Feature/Finance/CommissionLedgerSynchronizerTest.php
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=CommissionLedgerActivationContractTest
php artisan test --filter=VoucherDifferentialEditContractTest
php artisan finance:audit-posting-balances
```

**Browser acceptance after tests:** In local testing project, open existing Draft CV, click `Approve saved voucher and post` once. Expect success toast, automatic modal close/list refresh; `commision_vouchers.status=approved`, exactly current two detail-linked ledger legs `is_active=1`, old archived legs remain inactive, finance posting batch balanced, Party Ledger can include account only if its account type is part of that report. Failed approval must show toast + popup, leave Draft status and inactive ledgers unchanged. Approval replay with same key must not create duplicates. Neither schema migration nor hardcoded project-specific DB operation is needed.

**Note:** Other JV/CV differential Edit tests were previously confirmed PASS (CommissionLedgerSynchronizerTest 6 PASS/31 assertions; VoucherDifferentialEditContractTest 3 PASS/28), and all-project posting audit found no issues in 6 projects. The approval fix and new test are additional code changes and have not been owner-verified yet.


## 2026-11-19 — Approved CV reopened after posting: read-only modal instead of HTTP 409

**Owner confirmed:** Commission approval is now successful; linked legacy `ledgers` active entries and Party Ledger visibility verified via browser. The next issue was opening Approved CV from the Commission Voucher register: `CommissionVoucherController::edit` explicitly aborted HTTP 409 and rendered Laravel's debug exception inside the modal iframe. This was a *read-route UX defect*, not a failure of the approved accounting posting.

**Code fix committed:**
- `CommissionVoucherController::edit` no longer throws 409 simply because an approved CV is selected; it loads the existing voucher and passes `readOnly=true` into the shared Edit/View Blade template for a posted typed CV. Other project scoping remains unchanged.
- Approved CV displays an explicit 'View only' explanation. All voucher form fields, row add/remove buttons and enhanced TomSelect dropdowns are disabled, and the Update and Approve buttons are absent. The server-side Draft-only mutation restriction is unchanged: a posted CV cannot be amended by forged PUT requests. Voucher header/detail/ledger records are never modified by merely opening the modal.
- Added `CommissionApprovedReadOnlyModalContractTest` to prevent reintroducing HTTP 409 in the approved read route and ensure non-editable controls are present in the Blade view. No database migrations or background repair required.

**Owner verification (new local gate pending):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Http/Controllers/CommissionVoucherController.php
php artisan test --filter=CommissionApprovedReadOnlyModalContractTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan finance:audit-posting-balances
```

**Browser check:** Open already Approved `CV-2026-0001` from Commission register: modal must show header and posted detail rows as View only, without Laravel error page or Save/Approve actions. Open a Draft CV: existing editable Add/Remove/Save/Approve flow must still work. Party Ledger approved CV entries already accepted by owner; no repeat posting needed. This batch does not permit posted vouchers to be directly re-edited; authorized correction/reversal remains separate.


## 2026-11-19 — Owner priority and handoff decision (authoritative)

**Roadmap revision:** six milestones, with Activity Audit as **Milestone 06 LAST**. Owner explicitly wants normal Create/Edit/Update/Delete for staff now, including already-approved CV corrections, not indefinite edit locks; preserve valid account relationships and no duplicate financial effect, but avoid customer-facing unnecessary reversal rows. Detailed user actions and affected table/PK before/after tracking will be implemented in Milestone 06, with proposed three new audit tables; those tables are NOT created now. Handoff/new chats must follow this order, avoid adding V2 isolation or hardcoded project/db names, use jQuery for custom frontend behavior, and keep milestone completion evidence truthful.

**Owner browser evidence (accepted):** CV Draft Create/Edit/Add/Remove with actual FK-linked ledgers works; CV Approve/Post now works; approved CV appears in Party Ledger, and approved CV opens in view-only mode without the earlier iframe 409. JV flow independently browser-accepted. Existing CV approved source is read-only by current implementation; **this does not satisfy the owner’s latest requirement**. Implement full approved CV differential edit/correction including original same CV ID/number, accounts, amounts, add/remove existing details, FK links to ledgers, posting-line source identity and consistent customer-facing balance **without duplicating financial impact**. Do not mark approved correction complete until code/test/browser evidence.

**Milestone 03 STATUS: PARTIAL (do not close prematurely).** Existing completed subdomains and owner validations are documented above. Other modules’ combined accepted CRUD/permission matrix is not established by current evidence; Milestones 04/05 remain pending.


## 2026-11-19 — Approved CV Full Edit/Update implementation (CURRENT CODE BATCH — owner local tests pending)

**Owner decision:** Activity Audit is the new sixth and LAST milestone, no activity tables/migrations now. Within current Milestone 03, the owner requires normal Create/Edit/Update/Delete even for Approved vouchers, avoiding needless customer-visible reversal documents for staff corrections. The owner confirmed CV approval, FK-linked active ledgers and Party Ledger display work, as did earlier JV/Plot owner browser checks.

**Actual code changes on upgrade/laravel-framework branch:**
- New `CommissionApprovedVoucherEditor` applies **same CV ID, same voucher number, same financial posting batch ID** corrections after project/source/batch locks, verified `commision_voucher_detail_id` actual enforced FK, exact source detail to active ledger and typed posting-line links, per-leg account/amount checks, positive balanced totals, and reversal-source conflict check. Existing unchanged rows preserve IDs; changed/removed rows are archived/inactivated and replacement detail+ledger+typed posting lines are inserted with exact FK identity. No new reversal batch and no duplicate active accounting amounts. This is a **controlled mutation of the current posted batch** (fingerprint and date updated), preserving old retired line evidence; it is not an immutable-posting reversal workflow.
- Original `CommissionVoucherController::edit` now allows Approved CV to open editable; already-reversed documents remain view-only. `update()` dispatches Approved CV to the new editor; Draft CV still uses `CommissionDraftWorkflow`. Existing jQuery AJAX modal Save, toast, auto close/refresh remain in place.
- `CommissionPostingWriter` idempotent replay now verifies **active** posting lines only and the corrected source fingerprint. Fingerprint is recalculated using persisted, PK-ordered active details (including nullable description values), matching replay format.
- `PostingReportReader` integrity validation, account statement/trial balance line query, original reversed-leg verification and empty-batch scan now correctly ignore archived posting lines, so customer-facing financial balances see only current active effects. Existing `PostingBatchIntegrityAudit` and Daily Voucher Directory already filter active legs.
- New SQLite integration coverage in `CommissionLedgerSynchronizerTest`: approved Edit changes amount/adds a row and retains unchanged IDs, preserves one posting batch and balanced current legs; no-change Save and approve idempotent replay add nothing; foreign detail ID refusal leaves records unchanged. `CommissionApprovedCorrectionContractTest` and revised previous `CommissionApprovedReadOnlyModalContractTest` guard controller dispatch, FK evidence, report read semantics and allowed Approved editing. **No owner green test results yet for this new batch**.

**Correction semantics deliberately chosen:** Draft rows can be edited in place while inactive. Approved posted changes archive the old leg evidence and create corrected FK-linked active legs; users see current corrected amount without a separate reversal transaction. This is a current-business correction, not global activity auditing, which is Milestone 06. Follow existing permission checks and keep the operation restricted to the selected project and original voucher; never use hardcoded project ID/database, hard deletes, or blanket foreign-ID guesses.

**Owner verification commands (NEXT REQUIRED GATE):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/CommissionApprovedVoucherEditor.php
php -l app/Http/Controllers/CommissionVoucherController.php
php -l app/Services/Finance/CommissionLedgerSynchronizer.php
php -l app/Services/Finance/CommissionPostingWriter.php
php -l app/Services/Finance/PostingReportReader.php
php -l tests/Feature/Finance/CommissionLedgerSynchronizerTest.php
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=CommissionApprovedCorrectionContractTest
php artisan test --filter=CommissionApprovedReadOnlyModalContractTest
php artisan test --filter=CommissionLedgerActivationContractTest
php artisan test --filter=VoucherDifferentialEditContractTest
php artisan finance:audit-posting-balances
```

**Owner focused browser acceptance after green tests:** Choose a disposable Approved CV, open Edit, update a debit/credit pair with balanced total, add a new leg, remove an old leg, Save. Verify modal closes and list/Party Ledger reflect new net amount, exactly one source voucher ID and one posting batch remain, all current ledger legs active with exact detail FK, old legs inactive, unrelated vouchers untouched. Reopen and no-op Save must not increase records. No additional migration required on the already-migrated local CV FK + posting line lifecycle schema. DO NOT run this against real customer financial records without a controlled backup/acceptance window.

**Remaining Milestone 03 not yet accepted:** Cash CR/DR, CCR/CDR, BOR/BOP, SV, PPR, EC/ECP, labour/stock and other source families must get explicit project-scoped Add/Edit/Delete/approval/ledger accuracy reviews and owner browser acceptance; the all-project balance audit checks posted batches only, not every business workflow. Milestone 02 browser permission matrix is also not fully signed off. Milestones 04/05 are not started under latest rules. Do NOT declare entire Milestone 03 100% yet; close only after its actual remaining modules pass acceptance.

### New-chat handoff prompt

Continue BlueMarketing GitHub `Bilal6230/blueMarketing` branch `upgrade/laravel-framework`, configured local project `C:\laragon\www\blueMarketing`. Follow `docs/README.md` as sole authoritative handoff, and this last section as the latest code/verification batch. User wants **actual committed/pushed code, not docs-only work**; deliver complete batches and exact PowerShell pull/tests. Custom frontend JS must use jQuery, global consistent AJAX/skeleton/toasts/modals, no V2 names/isolation or hardcoded project/database. Roadmap is SIX milestones: M01 complete; M02 partial permission acceptance; M03 currently active remaining voucher lifecycle, approved CV correction newly implemented **not yet locally verified**; M04 bank/cheque linked cascade pending; M05 reversal settings/regression pending; M06 centralized activity audit LAST and NOT started (proposed 3 audit tables). Owner verified CV approval/Party Ledger, existing CV draft and JV tests, 6-project posting audit. Next action: request/interpret local test and browser gate above, fix any failures, then finish remaining M03 modules with genuine code and coverage; do not misstate completion.


### Final integrity hardening for approved CV correction (same implementation batch)

- Approved CV editor now rejects any existing active financial batch with a mismatched original SHA-256 source fingerprint, date or voucher series **before** mutating source/detail/ledger/posting rows; this prevents silently overwriting pre-existing tampered history.
- It also rejects any unmapped active posting lines in the source batch, even if the mapped detail count otherwise looks correct. It requires the real database-enforced `ledgers.commision_voucher_detail_id` FK and project scoping. The old posting rows are deactivated, never hard-deleted.
- Local PHP lint, feature tests, owner browser acceptance and full remaining milestone 03 multi-voucher completion are STILL outstanding as of this commit. Code-review-only and contract tests are not proof of browser acceptance.


## 2026-11-19 — Latest owner PASS and remaining Milestone 03 bank voucher CRUD implementation (THIS IS THE CURRENT HANDOFF)

**Owner acceptance already confirmed for approved CV full differential Edit:** local `CommissionLedgerSynchronizerTest` **9 PASS / 51 assertions**, `CommissionApprovedCorrectionContractTest` **1 PASS / 17**, `CommissionApprovedReadOnlyModalContractTest` **1 PASS / 16**, `CommissionLedgerActivationContractTest` **2 PASS / 27**, `VoucherDifferentialEditContractTest` **3 PASS / 28**. Total **16 PASS / 139 assertions**, all PHP lint and Blade view caching successful. Owner also explicitly confirmed approved CV full Edit **browser PASS**. All-project posting audit checked 6 projects and returned zero findings. Plot/JV earlier browser checks accepted; **do not require them again without code changes**.

**Actual new code committed for Milestone 03 this turn (LOCAL TESTS AND BROWSER ACCEPTANCE STILL PENDING):**

1. **BD/BW manual bank voucher same-ID Edit:** new `BankTransferEditor` updates the selected project's existing `finance_bank_transfer_sources` and `finance_posting_batches` without a second batch. It locks the source, batch and exact two active bank/cash posting legs, checks account/project mapping, bank direction, balances, original source SHA256 fingerprint, and absence of a posted reversal. Changed active legs are archived with `is_active=0` and two corrected active legs are inserted under the same batch; no-op Edit preserves all IDs. Multi-allocation historical transfers are refused until they have stable per-line source FKs; no index guessing or unrelated mutation.
2. **BD/BW independent ordinary Delete:** New non-destructive migration `database/migrations/2026_11_19_110000_add_bank_transfer_lifecycle_columns.php` adds `is_active` and `deleted_at` to the **existing** `finance_bank_transfer_sources` table; no new table or hard deletion. `BankTransferEditor::delete()` locks and validates the exact source, amounts and fingerprint; logically archives it and retires its two active legs without a customer-visible REV batch. Original batch, source, FK links and retired posting legs remain in the database. Idempotent Create replay and separate Reverse reject archived sources.
3. **Project-scoped UI/API:** new GET Details, PUT Update and DELETE endpoints for `finance/voucher/bank-transfer/{kind}/{postingBatch}`; registered with `FinanceActionPermission` as Edit/Delete. `bank_transfer_workspace.blade.php` now offers Edit and Delete for eligible manual bank transactions using the existing modal, jQuery AJAX, toast/error display, confirmation, no full-page refresh, and live history reload. Action-specific bank Edit/Delete permissions are checked server-side; linking cleared cheque/source remains a separate Milestone 04 custody process.
4. **Correct reports and lifecycle:** Bank history, printed vouchers, typed/unified Daily Voucher Directory, `BankTransferReconciliation`, `PostingReportReader`, and `PostingBatchIntegrityAudit` now use only active posting legs and exclude logically deleted bank source roots. All-project audit separately reports `ARCHIVED_BANK_WITH_ACTIVE_POSTINGS` when archived bank evidence is corrupt (unexpected active legs); customer report fails closed instead of displaying wrong amount. Plot Receipt shared-directory print options now ignore archived allocations.
5. **Regression tests:** `BankTransferWriterTest` now has same-batch Edit/re-edit/no-op, project isolation, reversed-source refusal, ordinary Delete preserving source/posting history and hiding customer statement, archive replay refusal, and archived source tamper detection. `BankTransferCorrectionContractTest` guards routes, granular permissions, modal jQuery AJAX and active-only bank reporting. Older tests are retained. **Never claim these passed without local owner output.**

**Owner verification:**

```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache

php -l app/Services/Finance/BankTransferEditor.php
php -l app/Services/Finance/BankTransferReconciliation.php
php -l app/Services/Finance/PostingReportReader.php
php -l app/Services/Finance/PostingBatchIntegrityAudit.php
php -l app/Http/Controllers/Finance/VoucherController.php
php -l database/migrations/2026_11_19_110000_add_bank_transfer_lifecycle_columns.php
php -l tests/Feature/Finance/BankTransferWriterTest.php
php -l tests/Unit/Finance/BankTransferCorrectionContractTest.php

php artisan test --filter=BankTransferWriterTest
php artisan test --filter=BankTransferCorrectionContractTest
php artisan test --filter=DailyVoucherDirectoryPostingLifecycleContractTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=PlotEntryWriterTest

php artisan migrate --path=database/migrations/2026_11_19_110000_add_bank_transfer_lifecycle_columns.php
php artisan finance:audit-posting-balances
```

Run migration only against the intended configured local TEST database, after tests pass; do not use `migrate:fresh`, and don't hardcode a database or project ID.

**Browser acceptance still required for NEW BANK changes:** On disposable manual Bank Deposit and manual Bank Withdrawal vouchers, Edit existing amount/date/cash/bank/narration, confirm modal closes, refreshed history/print and account balance reflect corrected amount. Reopen and Save unchanged (no extra posting). Ordinary Delete -> disappears from active lists and balances, no REV voucher, original rows remain archived. Test linked-cheque withdrawal Edit/Delete refusal without touching custody; that linked-cascade workflow is intentionally Milestone 04. Do not re-test approved CV/Plot/JV if nothing relevant changed there.

**Milestone 03 honest status:** **NOT YET CLOSED.** All-project posting integrity checks alone do not prove end-to-end CRUD. Remaining work includes comprehensive original CR/DR/CCR/CDR/BOR/BOP, PPR, EC/ECP, stock entry/bill/SV and labour payment CRUD/corrections, relationship-safe customer ledger effects and permission/browser acceptance. Some of these have existing partial routes; inspect the exact active endpoints before changes. User wants this work completed as rapidly as safely possible; deliver real code, not docs-only updates. Milestone 04 = cheque/online linked cascade; Milestone 05 = optional reversal settings; **Milestone 06 = centralized app Activity Audit LAST, deferred** (no audit tables yet).

### Updated fresh-chat handoff (highest priority)

Continue the same BlueMarketing development on GitHub `Bilal6230/blueMarketing`, branch `upgrade/laravel-framework` and local `C:\laragon\www\blueMarketing`. Configured DB comes exclusively from `.env`; no project 3 hardcode, no V2 isolation/names, no custom vanilla JS (use jQuery), consistent AJAX + toast/modals/skeleton/filters. **Owner verified CV approved Edit and Party Ledger, JV and Plot browser checks, and all-six-project audit.** Latest bank transfer same-ID Edit/Delete is code-committed but has unverified local tests and new additive lifecycle migration; read the last section and run its exact commands, fix failures, get focused browser PASS. Then finish remaining Milestone 03 voucher families (CR/DR/CCR/CDR/BOR/BOP/PPR/EC/ECP/stock/labour), not just Plot/JV/CV, and only mark COMPLETE after verified matrix. Roadmap: M01 complete, M02 permission browser partial, M03 active partial, M04 linked bank cascade pending, M05 reversal setting pending, M06 Activity Audit LAST, explicitly deferred. Keep a single authoritative `docs/README.md` and commit/push real changes; never promise future/background work. 


## 2026-11-19 — Milestone 03 continuation after owner BD/BW green gate: posted JV/SV correction, ordinary JV/CV Delete, active source filters (LATEST HANDOFF)

**Owner-confirmed local PASS before this new batch:**
- `BankTransferWriterTest`: **11 PASS / 72 assertions**, including BD/BW same batch Edit, ordinary archive/Delete, remnant integrity, reconciliation and linked-cheque refusal.
- `BankTransferCorrectionContractTest`: **2 PASS / 30 assertions**.
- Finance posting read-only audit: **all 6 projects clean**.
- Previously confirmed: Approved CV differential full Edit 16 PASS / 139 assertions and browser PASS, along with JV legacy and Plot full Edit browser acceptance.
- `database/migrations/2026_11_19_110000_add_bank_transfer_lifecycle_columns.php`: owner local migration successfully applied.
- Old `database/finance_legacy_migrations/2026_11_05_000200_create_finance_bank_transfer_sources.php` fixture was corrected to use `FinanceConnectionGuard`; **all 11 test failures resolved and rerun PASS**. No further V2 class reference in that fixture.

**Additional real application code committed THIS BATCH — LOCAL TESTS/BROWSER PENDING:**

1. **Global Cash active ledger account/detail correctness:** `DailyVoucherDirectoryController` now matches active `customer_ledger` records only to active `ledgers` legs when reading current details and filtering by account. Archived historical legs from previous edits cannot cause an old account to appear as the voucher's current account. Inactive rejected/pending source history is still readable. Added tests to `DailyVoucherDirectoryPostingLifecycleContractTest` to cover this, plus deleted BD/BW visibility.
2. **Posted JV/SV full differential Edit:** New `JournalApprovedVoucherEditor` verifies source/project/posting-batch uniqueness, enforced posted-line-to-detail IDs, original posting SHA256, exact account and debit/credit values, optional legacy JV ledger FK ownership, absence of a reversal and pending approval, and prevents foreign detail IDs. Unchanged rows preserve detail and posting line IDs; changed/removed rows archive old evidence, new current lines are inserted with source FK within the SAME batch and voucher ID/number. Same-ID no-op adds nothing. The typed `JournalPostingWriter` idempotent replay now checks only active posted lines, so old retired legs do not cause duplicates. `JournalVoucherController::edit/update` routes already-posted JV/SV through this editor instead of an iframe 409/immutable-source rejection. Already-reversed sources still reject corrections. Added integration regressions to `JournalPostingWriterTest` and new `JournalApprovedCorrectionContractTest`.
3. **Approved JV/SV/CV ordinary Delete (separate from Reverse action):** New `PostedVoucherArchiver` validates the original source's SHA256 fingerprint, owned typed batch, active financial lines, per-detail FK ownership, account amounts and optional/current ledger FKs. On normal Delete it sets active posting/legacy ledger lines inactive and soft-archives original header and details, all inside one transaction. It creates NO separate REV batch; exact historical rows and original batch remain stored. `JournalVoucherController::destroy` and `CommissionVoucherController::destroy` default to ordinary logical Delete for posted vouchers; explicit `reverse=1` retains the older reversal path when legitimately required. Pending approval decisions and unrelated/cross-project IDs refuse this transition. Added `PostedVoucherArchiveContractTest` and JV/CV integration tests.
4. **Customer-report integrity:** `PostingReportReader` and `PostingBatchIntegrityAudit` exclude intentionally archived source batches from live balances/empty-batch errors, but detect and reject any active posting leg left attached to an archived JV/SV/CV source. For BD/BW the previously verified active-only/archived lifecycle remains unchanged. All report endpoints sourced through `PostingReportReader` inherit this behavior.
5. **No additional database migration added in this newest batch**. The existing finance posting and JV/CV detail linkage migrations are prerequisites.

**Owner next verification (new code NOT YET RUN on their local environment):**

```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/JournalApprovedVoucherEditor.php
php -l app/Services/Finance/PostedVoucherArchiver.php
php -l app/Http/Controllers/JournalVoucherController.php
php -l app/Http/Controllers/CommissionVoucherController.php
php -l app/Services/Finance/JournalPostingWriter.php
php -l app/Services/Finance/PostingReportReader.php
php -l app/Services/Finance/PostingBatchIntegrityAudit.php
php -l tests/Feature/Finance/JournalPostingWriterTest.php
php -l tests/Feature/Finance/CommissionLedgerSynchronizerTest.php
php artisan test --filter=JournalPostingWriterTest
php artisan test --filter=JournalApprovedCorrectionContractTest
php artisan test --filter=PostedVoucherArchiveContractTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=DailyVoucherDirectoryPostingLifecycleContractTest
php artisan test --filter=VoucherDifferentialEditContractTest
php artisan test --filter=BankTransferWriterTest
php artisan finance:audit-posting-balances
```

**Focused new browser acceptance after GREEN tests:** On a disposable/local posted JV (and any typed SV), Edit an amount/line/account with balanced totals, Add and Remove a detail row and Save, confirm same voucher number and corrected account statements and unchanged row IDs; re-open/no-op Save should add no posting legs. Delete a disposable Approved CV or posted JV and confirm active register/Party Ledger/Trial Balance no longer includes its amount, but historical source/ledger/posting rows remain archived and no REV voucher appears. Confirm no cross-project writes and proper permission-denied JSON/toast. The previously accepted CV full Edit and BD/BW unit tests do not require re-testing unless regression is observed.

**Honest Milestone 03 status: ACTIVE — NOT CLOSED.** New typed JV/SV and JV/CV Delete batch has not yet passed owner local tests or browser acceptance. Stock Entry/Stock Bill/SV inventory-linked corrections, labour payment source, PPR/EC/ECP and some approved bank/cheque instrument corrections still require full source-to-ledger/account dependency mapping, user-facing Edit/Delete path and tests. Stock CRUD is not safely addressable by deleting source alone: there are project balances, linked stock movements, inventory lines, stock financial JV/customer ledger source and billed-entry dependencies. Do not mark these complete without coordinated writes and validation. Some cheque/BOR/BOP linked custody corrections are assigned to Milestone 04, not to bypass/disable. Milestone 06 Activity Audit is explicitly last; no new activity audit tables now.

**New-chat handoff:** Continue `Bilal6230/blueMarketing` branch `upgrade/laravel-framework`, configured `C:\laragon\www\blueMarketing`, no V2 database isolation, no hardcoded DB or project ID. Use jQuery for authored browser script, unified AJAX/toast/skeleton/modal conventions. Owner insists *complete actual code* not documentation-only and expects pull/tests per batch. Treat latest owner Bank tests and original CV/Plot/JV acceptance as already passed. First action: run/repair new typed JV & archive regression gates above, then deliver remaining Milestone 03 modules with explicit CRUD matrix and relationship-safe edits, followed by Milestones 04/05. Six-milestone roadmap: 01 complete, 02 partial acceptance, 03 active partial, 04 linked bank custody pending, 05 reversal settings pending, 06 Activity Audit deferred last.


## 2026-11-19 — Labour payment exact source FK + remaining legacy migration-name cleanup (LATEST)

**Implemented, owner local verification pending:**
- `database/migrations/2026_11_19_120000_link_labour_payment_rows_to_customer_source.php` adds nullable enforced `labour_ledgers.customer_ledger_id` FK to `customer_ledger.id` (restrict physical delete). Historic labour ledger rows stay NULL unless their exact source evidence can be established; no amount/date/number-based backfill guessing, no data deletion.
- Existing `LabourController::labourPayment` now records newly created labour detail row IDs in the original transaction, creates the customer-payment voucher, then binds exactly those IDs to its real `customer_ledger_id` while enforcing the selected project and confirming all rows were linked. If any insert/update fails, the transaction rolls back original labour rows, source and ledger as one. New payment submissions now require this additive migration before writing. `LabourLedger::customerLedger()` relationship provided. Removed exposed PHP `file`/`line` exception metadata from its browser-facing 500 JSON, keeping detailed server log.
- New `LabourPaymentSourceRelationContractTest` validates the migration, FK link and error JSON no-stack-trace contract. **The complete Labour Payment Edit/Delete lifecycle is STILL NOT DONE**; separate attendance-to-payment/member settlement identities must be reconciled before ordinary correction.
- Legacy finance fixture migrations using the removed `V2IsolatedConnectionGuard` class (`2026_10_31_000110` commission detail links, `2026_10_31_000120` stock project approvals) now use the configured `FinanceConnectionGuard`; the old finance posting core and bank lookup fixture migrations no longer impose `bluemarketing_v2_*` database-name allowlists. Existing schema requirements and refuse-overwrite checks remain. These fixtures are **NOT** normal production migrations, should never be manually replayed onto an existing populated ERP.
- The separate historical `2026_10_30_000020_create_finance_legacy_domain_baseline.php` 56-table bootstrap remains **retired/quarantined**, not safe to apply to existing DB, regardless of its isolation/name guard. It must not be part of a normal `php artisan migrate` deployment. Do NOT remove its overwrite protection and run it on live tables.
- On explicit `reverse=1`, both JV and CV posted Delete endpoints now require independent `finance jv reverse` / `finance cv reverse` permission, not only the route's ordinary Delete grant. New contract assertions added.
- Updated `JournalPostingWriterTest` local in-memory fixture with real active head/subhead project account relationships so typed JV integration tests exercise the actual account availability gate.

**Do NOT mark Milestone 03 complete:** Bank BD/BW 13 PASS/102 and CV full Edit 16 PASS/139 plus earlier browser acceptance are real owner results, but all new posted JV/SV Edit, JV/CV logical Delete, Labour FK migration and unified migration fixture changes require owner local tests. Remaining Stock Entry/Bill actual full inventory/ledger CRUD, Labour Payment full correction, PPR/EC/ECP charge/payment/receipt semantics and bank-instrument linked custody remain unresolved. Dependencies must be handled by exact FKs, not arbitrary blocking by name or blindly deleting old rows. M04 cheque/online linked cascades and M05 reversal configuration are later; M06 complete Activity Audit LAST and NOT YET STARTED.

**Next local verification (only after pulling latest):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/JournalApprovedVoucherEditor.php
php -l app/Services/Finance/PostedVoucherArchiver.php
php -l app/Http/Controllers/JournalVoucherController.php
php -l app/Http/Controllers/CommissionVoucherController.php
php -l app/Http/Controllers/LabourController.php
php -l app/Models/LabourLedger.php
php -l database/migrations/2026_11_19_120000_link_labour_payment_rows_to_customer_source.php
php -l tests/Feature/Finance/JournalPostingWriterTest.php
php artisan test --filter=JournalPostingWriterTest
php artisan test --filter=JournalApprovedCorrectionContractTest
php artisan test --filter=PostedVoucherArchiveContractTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=DailyVoucherDirectoryPostingLifecycleContractTest
php artisan test --filter=LabourPaymentSourceRelationContractTest
php artisan test --filter=FinanceCoreMigrationUnifiedConnectionContractTest
php artisan test --filter=OriginalVoucherWorkflowHttpTest
php artisan finance:audit-posting-balances
# ONLY on the intended local TEST DB once tests are clean:
php artisan migrate --path=database/migrations/2026_11_19_120000_link_labour_payment_rows_to_customer_source.php
```
**New local/browser acceptance pending:** test posted JV/SV Add/Remove/Edit, same-ID no-op and no duplicate batch; JV/Approved CV ordinary Delete preserves inactive FK-linked historical evidence without REV and removes current balances; labour source rows link to the payment voucher after migration. Reuse previously accepted CV/Plot/BD/BW tests; don't request unnecessary re-tests.

**Fresh chat priority:** Start from this section in `docs/README.md`, connected repo `Bilal6230/blueMarketing` branch `upgrade/laravel-framework`. Never claim the whole milestone closed. After fixing any new local regression failures, implement remaining Stock Entry/Bill, Labour Payment, PPR/EC/ECP full CRUD with stock balances/movements, source-to-ledger and custody exact relationships. Commit actual code, no docs-only round; preserve six-milestone roadmap and defer Activity Audit to final M06.


### Final exact-FK hardening — posted JV/SV and JV/CV logical Delete

- The posted `JournalApprovedVoucherEditor` now discovers any historical active `ledgers` by their **real `journal_voucher_detail_id` FK**, not merely matching `ledgers.type_id` numeric values. A different JV/SV sharing an integer `type_id` is not proof of ownership; if a row actually has this detail FK but the wrong voucher type/header, the correction fails without writes.
- `PostedVoucherArchiver` uses the same exact-FK approach for JV/SV and enforced `commision_voucher_detail_id` for CV. Unrelated numeric collisions are not archived; incorrectly attributed real FKs fail closed.
- Typed Posted JV/SV / ordinary Posted JV/CV Delete / migration normalization / new Labour source FK tests in the above commands remain **locally unverified**, so no milestone closure claim yet.

**Verification gate for this latest set (run tests before applying the new labour FK migration to the configured local TEST DB):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Services/Finance/JournalApprovedVoucherEditor.php
php -l app/Services/Finance/PostedVoucherArchiver.php
php -l app/Http/Controllers/JournalVoucherController.php
php -l app/Http/Controllers/CommissionVoucherController.php
php -l app/Http/Controllers/LabourController.php
php -l database/migrations/2026_11_19_120000_link_labour_payment_rows_to_customer_source.php
php artisan test --filter=JournalPostingWriterTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=JournalApprovedCorrectionContractTest
php artisan test --filter=PostedVoucherArchiveContractTest
php artisan test --filter=DailyVoucherDirectoryPostingLifecycleContractTest
php artisan test --filter=LabourPaymentSourceRelationContractTest
php artisan test --filter=FinanceCoreMigrationUnifiedConnectionContractTest
php artisan test --filter=OriginalVoucherWorkflowHttpTest
php artisan finance:audit-posting-balances
php artisan migrate --path=database/migrations/2026_11_19_120000_link_labour_payment_rows_to_customer_source.php
```
Do not run the migration before validating that you're on the intended local test database. Owner does not need to rerun already-accepted browser CV and BD/BW unless there is an actual regression. Explicit posted JV/SV and posted JV/CV Delete browser gate is still pending.

**Legacy fixture rollback safety (2026-11-19):** Historical bank lookup fixture `database/finance_legacy_migrations/2026_10_30_000010_create_finance_bank_lookup.php` now refuses destructive `down()`. Removing its old DB-name allowlist must never make an accidental rollback drop real ERP `banks` master data. The file is not part of normal automatic production migrations. Do not run historical fixture migrations against a populated ERP database.


### Stock physical source-line relationship step — implemented, owner test pending

- Added additive migration `database/migrations/2026_11_19_130000_link_stock_movements_to_physical_source_lines.php`: nullable `stock_movements.stock_entry_line_id` FK to `stock_entry_lines.id` and nullable `stock_movements.stock_bill_line_id` FK to `stock_bill_lines.id`, each with RESTRICT on physical parent deletion. Existing `source_type`/`source_id`/`source_line_id` polymorphic fields are retained for compatibility; no guessed/backfilled historical relationship in the migration.
- `StockController::storeEntry/storeBill` now writes the **actual physical detail ID** to the corresponding exact FK whenever the migration is installed, alongside existing polymorphic source identity, in the same inventory source/movement/ledger transaction. Existing un-migrated test fixtures continue to use the old columns until the additive migration is installed.
- New `finance:link-stock-movement-sources` command defaults to READ-ONLY. It audits existing movement FKs using physical source line ID + source header ID + project + item + qty + rate + amount. Only explicitly running `--apply` writes verified exact links; ambiguous/invalid links are counted as errors, never silently guessed. No financial postings, inventory balances or stock header/detail source amounts are modified by this command. New `StockMovementExactSourceFkContractTest` and `StockMovementSourceLinkAuditContractTest` added.
- **Important:** This fixes source relationship attribution, NOT complete Stock Entry/Stock Bill correction CRUD. Correcting quantities or deleting posted stock also requires synchronized stock balance adjustments, movement lifecycle, linked bills and customer/typed-JV posting adjustments, and must not simply delete header/rows.

**Additional focused local test/migration gate (configured local TEST DB only):**
```powershell
php -l app/Console/Commands/LinkStockMovementSources.php
php -l app/Http/Controllers/StockController.php
php -l database/migrations/2026_11_19_130000_link_stock_movements_to_physical_source_lines.php
php artisan test --filter=StockMovementExactSourceFkContractTest
php artisan test --filter=StockMovementSourceLinkAuditContractTest
php artisan test --filter=StockDeletionIntegrityTest
php artisan migrate --path=database/migrations/2026_11_19_130000_link_stock_movements_to_physical_source_lines.php
php artisan finance:link-stock-movement-sources
# Review read-only results first. DO NOT automatically run --apply on ambiguous rows.
```


## 2026-11-19 — Milestone 03 continuation after Bank tests PASS: JV/SV route and source lifecycle repairs

**Owner confirmed green new bank test gate:** `BankTransferWriterTest` **11 PASS / 72 assertions**, `BankTransferCorrectionContractTest` **2 PASS / 30 assertions**. READ-ONLY all-project posting integrity audit on all 6 projects: **zero issues**. The earlier legacy bank fixture migration `database/finance_legacy_migrations/2026_11_05_000200_create_finance_bank_transfer_sources.php` still referenced deleted `V2IsolatedConnectionGuard` and failed all 11 tests; this was fixed in commit `d129702c` by switching to `FinanceConnectionGuard`. **BD/BW browser acceptance is not documented as PASS**, do not claim it passed.

**Actual additional code changes in this turn:**
- Fixed a production JV/posted SV Update contradiction: `JournalVoucherController::update` had an unconditional 409 `abort_if(isMergedPostedJournal)` *before* its existing safe `JournalApprovedVoucherEditor::update` branch. Removed the unreachable 409 so posted JV/SV can actually use same-ID, exact-detail FK, original posting batch correction. Extended `JournalApprovedCorrectionContractTest` to assert that no early 409 precedes the editor. This change requires **fresh local tests/browser check on an approved typed JV**, even though prior owner accepted legacy JV.
- **SV production Create/Save**: Added `sales.voucher.create` and `sales.voucher.store` routes. Sales listing now shows its New Voucher button to users with `finance sv create`; shared modern journal form uses the SV action, preview and return URL. `JournalVoucherController::store` uses validated balanced journal lines, durable request key, project-scoped auth, refuses unsupported direct-post approval configuration, dispatches `OriginalJournalWorkflow::createAndPost(...,'SV')`. `OriginalJournalWorkflow` now supports both JV (default unchanged) and SV: project-locked `nextSalesVoucher()`, actual `journal_vouchers.type='SV'` parent and `journal_voucher_details` rows, `ProjectVoucherDisplayIdentity::assign`, `PostingGateway::postSalesVoucher` exact typed link and idempotent replay. Added `SalesVoucherFullLifecycleContractTest` and an actual in-memory SQLite `JournalPostingWriterTest::test_sales_voucher_create_uses_own_counter_and_retries_without_new_source`.
- **SV Update/Delete for existing legacy sources**: `JournalVoucherController::update/destroy` now keeps the actual legacy voucher series for `SV` instead of restricting to `JV` or constructing `ledgers.type='JV'`. `LinkedVoucherLedgerRetirement` supports `SV`, while strict `journal_vouchers.type='SV'` owner verification refuses cross-series collisions. A new SQLite regression checks both JV/SV/CV retirement and refuses a JV-header pretending to own an SV ledger. The safe posted typed SV path already uses `JournalApprovedVoucherEditor` and `PostedVoucherArchiver`; added integration test for posted SV correction and delete without a second financial batch.
- **Cash/PPR/EC/ECP replay reader**: `CashPostingWriter` now checks only active financial legs on idempotent replay, so historical inactive correction lines cannot be mistaken for current posting rows. No new migrations for SV/JV/cash code.

**Owner verification gate (new changes UNVERIFIED locally):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache
php -l app/Http/Controllers/JournalVoucherController.php
php -l app/Services/Finance/OriginalJournalWorkflow.php
php -l app/Services/Finance/LinkedVoucherLedgerRetirement.php
php -l app/Services/Finance/CashPostingWriter.php
php -l tests/Feature/Finance/JournalPostingWriterTest.php
php -l tests/Feature/Finance/LinkedVoucherLedgerRetirementTest.php
php artisan test --filter=JournalPostingWriterTest
php artisan test --filter=LinkedVoucherLedgerRetirementTest
php artisan test --filter=JournalApprovedCorrectionContractTest
php artisan test --filter=SalesVoucherFullLifecycleContractTest
php artisan test --filter=CashPostingWriterTest
php artisan test --filter=BankTransferWriterTest
php artisan finance:audit-posting-balances
```

**Targeted browser check after local green:** New SV form -> Save balanced lines -> one SV row in sales list and two real posting lines; Edit amount and add/remove rows -> same source/batch and correct report balance; Delete -> archive original source/posting legs without customer-facing REV document. Typed posted JV Edit must open and Save rather than HTTP 409; no-op Edit shouldn't add rows. Repeat-safe requests must not create duplicate SV. All changes must operate only under configured project and account relations. Do not use production customer data for exploratory correction.

**Milestone 03 still NOT CLOSED as of this turn:** PPR/EC/ECP original-source CRUD and downstream booking/extra-charge relationships remain unimplemented/partially implemented; Stock Entry/Bill amount/quantity correction and Delete, labour payment correction, approved BOR/BOP custody changes (Milestone 04 linked-source dependency), and full browser/permission matrix acceptance not proven. Owner requested the entire milestone complete; it would be inaccurate to claim completion based on these partial paths. **Milestone 06 centralized user activity audit remains LAST, NOT started.** Project source of truth is this `docs/README.md`; follow this last entry in fresh conversations.

### Next-chat handoff continuation prompt

Continue repo `Bilal6230/blueMarketing` branch `upgrade/laravel-framework` (local `C:\laragon\www\blueMarketing`). Owner demands actual complete Milestone 03 with every voucher's Create/Edit/Delete and exact FK/accounting relationships; do not stop at docs. The latest verified output is BD/BW 13 PASS/102 assertions and six-project audit clean; previous JV/Plot/CV browser accepted. New code added SV production Create, SV legacy and typed Update/Delete, and removed a real unreachable posted JV 409; tests/browser still need local verification. Run exact gate in last docs section and fix any failures. Remaining PPR/EC/ECP, Stock Entry/Bill, labour, CR/DR/CCR/CDR/BOR/BOP end-to-end acceptance still missing; check existing `SameSourceCashVoucherEdit` before duplicating functionality, and handle cheque/online custody (Milestone 04) without corrupting linked sources. Use existing unified DB and jQuery AJAX/toasts/skeleton, no separate V2 names or hardcoded project/database. Roadmap is six milestones; activity audit is Milestone 06 LAST and deferred. Do not claim done without test/browser evidence.


### 2026-11-19 — Final SV common-entry UI and cash replay regression additions

- The shared `resources/views/admin/finance/voucher/daily_directory.blade.php` voucher type chooser now exposes SV New Voucher (gated by `finance sv create`) and routes it to the dedicated SV Create endpoint. The Sales Voucher list's New Voucher button likewise checks granular create permission.
- `CashPostingWriterTest::test_cash_replay_ignores_archived_posting_history_but_checks_current_balanced_legs` added: physically archived inactive old line + active replacement must replay idempotently without a second batch. This covers CR/CP/PPR/EC/ECP writer's active-only balance replay.
- **SV local tests, new integration fixture and browser acceptance are not yet performed**. Before reporting 'SV complete', owner must run `JournalPostingWriterTest`, `LinkedVoucherLedgerRetirementTest`, `SalesVoucherFullLifecycleContractTest`, `JournalApprovedCorrectionContractTest` and `CashPostingWriterTest`, and exercise SV New/Edit/Delete plus approved typed JV Edit in the browser.
- **This turn is NOT full Milestone 03 closure.** Stock Entry/Bill financial/inventory lifecycle, labour voucher corrections and PPR/EC/ECP linked business corrections still require exact source/ledger/downstream mapping; do not implement blanket hard-delete or silent direct-row amount changes without balancing inventory/booking/cheque evidence. M04 linked cheque/online cascade remains separate; M06 activity audit remains deferred last.


## 2026-11-19 — Milestone 03 large additional code batch (LATEST AUTHORITATIVE HANDOFF)

**Owner request:** Continue until ALL remaining M03 original voucher Create/Edit/Update/Delete and source/ledger foreign keys resolved. Never hide financial mutations, hard-delete posted history or create unnecessary customer-facing reversals for a routine staff correction. Activity Audit is M06 LAST and explicitly deferred; no new activity tables added.

**Verified BEFORE this latest code batch:** BD/BW bank transfer feature tests **11 PASS/72 assertions** + contract **2 PASS/30**, six-project read-only posting audit clean; approved CV differential correction **16 PASS/139 assertions plus browser PASS**; previous JV and Plot browser acceptance. No NEW Stock, Labour, EC/ECP, PPR or SV local green acceptance exists yet.

### Newly committed source and UX implementations (code-complete portions only)

**JV/SV:** Removed an unreachable prior HTTP 409 in Journal Update so posted JV/SV can reach `JournalApprovedVoucherEditor`. New independent `sales.voucher.create/store` route and shared jQuery modal creation under `finance sv create`, SV-specific project voucher counter `nextSalesVoucher`, exact journal detail->posting source FKs, typed `postSalesVoucher`, idempotency request key. SV legacy Edit/Update/Delete now use `SV` not mistaken `JV` ledgers in `LinkedVoucherLedgerRetirement` and controller. Added SV feature/contract tests, shared daily directory SV chooser. `CashPostingWriter` and `ApprovedSourcePostingWriter` idempotent replay now compare **active** posting legs only (retired correction legs do not inflate balances).

**Cash PPR / BookingVoucher:** New `BookingReceiptCashEditor` provides same-ID cash PPR Edit and logical Delete under one project-locked transaction; enforces exact one customer_ledger PPR + one linked ledger + one matching BookingVoucher FK/amount/customer/plot. Preserves original identities and amounts orientation: original PPR customer_ledger.amount_out, ledger.amount_in, booking_vouchers.amount. Cash update/delete dispatched from `BookingController::updateCashIn` and `destroy`, with 409 JSON feedback. Noncash existing correction/relink now shares one DB transaction. Typed finance batches/bank custody/unresolved approvals are explicitly excluded. Feature and unit regressions added.

**Cash EC/ECP / Extra Charge:** New `ExtraChargeCashEditor` corrects or logically deletes selected legacy cash EC/ECP using exact two ledger leg IDs, parent charge identity and `ExtraChargeBankSettlement` paid/pending/available caps; no new reversal batch, invalid foreign-account/project and typed postings blocked. `ExtraChargeBankSettlement::linked` now ignores archived ECP payments for live outstanding. New GET/PUT/DELETE `finance.extra-charge.cash.*` JSON API under granular extra-charge view/edit/delete permission; modern jQuery AJAX Edit/Delete modals in `resources/views/admin/booking/extra_charge.blade.php`, toast and partial table+balance refresh. Previous inert unsafe legacy button handlers replaced. SQLite integration and unit contracts added.

**Stock Entry/Stock Bill:** New `StockDocumentEditor` handles legacy cash-posted `stock_entries` and `stock_bills` (not separate typed batch owner). Ensures exact document detail ID -> original stock_movements.source_line_id, direction, item, party, qty/rate/amount; original source `customer_ledger` reference `STOCK-ENTRY:<id>` / `STOCK-BILL:<id>`, two exact balanced legacy JV ledger legs, project/scoped accounts. One transaction corrects source rows and materialized inventory delta, with materialized `stock_project_item_balances` verified against sum of all current active movements and fail-closed negative/overflow guards. Changed/removed movement evidence archived, unchanged FK IDs preserved. Logical Delete archives source/line/movement and exact customer-ledger/ledger rows, adjusts stock and removes current effect without a separate REV voucher. Already-billed entries and typed posted batches rejected until owning workflow can correct them. New GET/PUT/DELETE APIs, jquery Add/Remove/Edit/Delete modal and partial register refresh on stock dashboard; stock listing/reconciliation/report filters now ignore archived movement and detail rows. Non-destructive migration `2026_11_19_150000_add_stock_document_archive_columns.php` adds archived columns to existing Stock tables. SQLite feature + unit tests added.

**Legacy Labour CP:** New `LabourPaymentEditor` locks existing CP customer_ledger + exact one ledger + active labour_ledgers.customer_ledger_id members. Validates each worker belongs to current project and sum of member amounts equals original parent cash CP amount_out. Supports same-ID amount/date/reference update, per-member Add/Remove/Update (retains IDs for unchanged members), logical Delete without REV; typed payroll memberships, typed cash posting and pending approval remain separately owned. New `labours.payment.details/update/delete` APIs with granular CP permissions; Labour History lists exact linked CP sources and has jQuery Edit/Delete modal with member fields/toasts/partial list+balance refresh. Labour history/report active-payment queries exclude archived members; payments group by payment DATE rather than original created_at. Non-destructive migration `2026_11_19_160000_add_labour_payment_archive_columns.php` adds active/archive fields to existing labour_ledgers. SQLite feature + unit tests added.

**No new source table or Activity Audit tables** created in this batch. Two migrations add archive columns to existing stock/labour tables, in addition to earlier owner-applied bank lifecycle migration.

### REQUIRED local owner verification — do this BEFORE claiming Milestone 03 closure

```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan view:cache

php -l app/Services/Finance/OriginalJournalWorkflow.php
php -l app/Services/Finance/StockDocumentEditor.php
php -l app/Services/Finance/BookingReceiptCashEditor.php
php -l app/Services/Finance/ExtraChargeCashEditor.php
php -l app/Services/Finance/LabourPaymentEditor.php
php -l app/Http/Controllers/JournalVoucherController.php
php -l app/Http/Controllers/StockController.php
php -l app/Http/Controllers/BookingController.php
php -l app/Http/Controllers/LabourController.php

php artisan test --filter=JournalPostingWriterTest
php artisan test --filter=LinkedVoucherLedgerRetirementTest
php artisan test --filter=JournalApprovedCorrectionContractTest
php artisan test --filter=SalesVoucherFullLifecycleContractTest
php artisan test --filter=CashPostingWriterTest
php artisan test --filter=BookingReceiptCashEditorTest
php artisan test --filter=BookingReceiptSameSourceContractTest
php artisan test --filter=ExtraChargeCashEditorTest
php artisan test --filter=ExtraChargeCashLifecycleContractTest
php artisan test --filter=StockDocumentEditorTest
php artisan test --filter=StockDocumentCorrectionContractTest
php artisan test --filter=LabourPaymentEditorTest
php artisan test --filter=LabourPaymentCorrectionContractTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan test --filter=BankTransferWriterTest
php artisan finance:audit-posting-balances
```

**If ALL tests pass**, apply these two additive migrations only on the selected local disposable test DB:
```powershell
php artisan migrate --path=database/migrations/2026_11_19_150000_add_stock_document_archive_columns.php
php artisan migrate --path=database/migrations/2026_11_19_160000_add_labour_payment_archive_columns.php
php artisan optimize:clear
php artisan view:cache
php artisan finance:audit-posting-balances
```

Avoid `migrate:fresh`, arbitrary DB/project hardcode, or using real customer financial data without backup.

**Targeted browser acceptance after local tests:** Disposable SV Create/Edit/ordinary Delete and approved JV Edit; BD/BW manual Edit/Delete (feature tests already passed); cash PPR Edit/Delete and booking/party balance; cash EC/ECP Edit/Delete and remaining EC outstanding; Stock Entry/Bill Add/Remove/Change/Delete with stock balance and legacy JV ledger; Labour CP worker member add/remove/update/delete with CP ledger and attendance report. Failed operations must show toast+popup and cause zero partial financial/inventory mutations. Reopen unchanged Save should not append duplicate rows.

**Still genuinely unresolved:** Current typed-approved Stock Entry/Bill, typed Payroll/Attendance, BOR/BOP cleared-cheque/online custody source lifecycle and some original CR/DR/CCR/CDR permission/browser matrices are NOT fully accepted in this latest batch. These have different authoritative posting/source claim structures, and are not safe for a generic Edit/Delete that simply changes DB rows. Linked cheque/online cascade is the dedicated Milestone 04; do not accidentally bypass custody; typed-stock/payroll correction needs dedicated source-line attribution for full M03 closure. M02 roles/permissions browser matrix also partial. **M03 remains ACTIVE/PARTIAL, not 100% or CLOSED until test/browser evidence and remaining typed flows.**

### Highest-priority fresh-chat handoff prompt

Continue BlueMarketing repo `Bilal6230/blueMarketing`, `upgrade/laravel-framework`, local `C:\laragon\www\blueMarketing`. Owner insists M03 all voucher CRUD/relationships must be closed, not just docs. Read latest `docs/README.md` section, fetch actual code, run/fix newly added tests from gate. Verified earlier BD/BW 13/102 + all 6 projects posting audit clean, CV 16/139 and approved CV browser PASS. Latest changes this turn: posted JV early 409 removed, SV Create+typed Edit/Delete/legacy retirement fixed, cash PPR same-source Edit/Delete and BookingVoucher FKs, cash EC/ECP same-source CRUD and live balance guard, stock entry/bill same-source + inventory balance exact movement links, original Labour CP Edit/Delete, UI jQuery modals/partial refresh, additive stock/labour archive migrations. New changes NOT tested locally, require owner tests/browser. Pending typed Stock/Payroll correction source attribution and M04 linked cheque/online custody. Do not claim M03 complete without evidence. M06 centralized Activity Audit is LAST and NOT started. Custom frontend jQuery (no standalone vanilla JS), consistent modal/toast/skeleton, no V2 names/isolation, configured default DB/project only. Commit actual fixes; keep docs single authoritative handoff.


### M03 supplementary fixes and evidence — 2026-11-19

- Added `StockDocumentEditorTest::test_stock_bill_purchase_edit_and_delete_preserve_financial_and_entry_fk` so Stock Bill purchase correction is covered separately from Stock Entry (inventory, old posting IDs and soft Delete). Stock Editor now verifies materialized stock against the sum of every active stock movement *before* changing inventory and checks qty × rate integer overflow.
- Fixed EC/ECP action UI to honor *granular* `finance extra-charge edit/delete` directly on individual buttons, not merely the parent column.
- Updated Labour person-wise report to exclude archived payment detail rows; payment grouping on Labour History now uses current payment DATE rather than unchangeable created_at. Labour CP service checks its source FK/archive migration before database writes.
- **Newly detected CCR/CDR Edit blocker fixed:** `LedgerController::update` previously accepted only `CR` and `CP` although `SameSourceCashVoucherEdit` already supported `CCR/CDR`. Its source lookup now handles `CR/CP/CCR/CDR` together with the same granular permission and project/account checks. `CashCreditDebitEditContractTest` added.
- Latest NEW tests remain **unexecuted by owner** and have not been claimed passed. Newly added scenarios must run locally before any closure.
- Additional owner test gates: `php artisan test --filter=CashCreditDebitEditContractTest`, `php artisan test --filter=StockDocumentEditorTest`, `php artisan test --filter=LabourPaymentEditorTest`. Re-run `php artisan test --filter=SameSourceCashVoucherEditTest` if present. Browser test CCR/CDR Edit and attached Ledger balances after green tests.


## 2026-11-21 — Milestone 03: DR / CV / Plot Receive / Plot Purchase approvals (latest branch changes)

**Implementation pushed; local automated tests and browser acceptance are NOT YET confirmed.** Owner requested to finish the four voucher types previously marked `Integration pending` in `/admin/finance/voucher-settings`, while preserving the existing normal ERP and without resurrecting isolated V2 databases.

- **DR:** `LedgerController` continues to persist its real `CP` accounting-source representation but now submits the selected **DR** display series into the project-scoped approval workflow. Decision guard requires matching project-owned `CP` source and exact saved `DR` display identity; normal ERP policy bypass now explicitly permits DR.
- **CV:** `CommissionDraftWorkflow::createDraft` submits a pending request in the same transaction if CV approval is enabled. Existing inactive commission draft ledgers remain inactive until the shared dashboard's authorized approval calls `CommissionDraftWorkflow::approveAndPost`. Reject never posts; original direct CV Approve endpoint rejects centralized pending/rejected sources, and pending CV draft Edit/Delete are blocked against post-submission changes. CV directory now shows central approval status.
- **PPR (typed Plot Receipt) and PP (Plot Purchase):** one shared migration creates `finance_plot_approval_drafts` with project/type/request-key/number uniqueness, immutable JSON payload fingerprint, decision and posted source references. On approval ON, source posting and plot inventory creation are **deferred**; on Approve, the existing `PlotEntryWriter` revalidates all accounts, bookings and inventory constraints and creates the source/posting only inside the approval decision transaction. Reject creates no financial or inventory effect. The exact draft ID gates reserved voucher numbers under the same project lock as direct posting. Pending/rejected records display in both Plot voucher lists without early Print/Edit/Delete actions.
- Settings and approval dashboard enable DR/CV/PPR/PP; approval details render project-scoped CV lines and preview plot allocations/purchases. Granular permission routing maps typed Plot PPR to `finance plot-receipt approve` rather than unrelated booking cash PPR.
- New contract: `tests/Unit/Finance/RemainingVoucherApprovalIntegrationsContractTest.php` checks all four types, guarded source routing and deferred posting.

**Required owner local verification on disposable local DB only (backup before migration):**
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan migrate:status
php artisan migrate --path=database/migrations/2026_11_21_130000_create_finance_plot_approval_drafts_table.php
php artisan view:cache
php artisan test --filter=RemainingVoucherApprovalIntegrationsContractTest
php artisan test --filter=DailyVoucherApprovalWorkflowTest
php artisan test --filter=PlotEntryWriterTest
php artisan test --filter=CommissionLedgerSynchronizerTest
php artisan finance:audit-posting-balances
```

**Browser acceptance required before milestone sign-off:** For DR/CV/PPR/PP separately: policy OFF Create -> direct posting (CV retains its prior own draft/approve lifecycle); policy ON Create -> central pending queue; authorized Approve -> correct one-time finance posting, and for PP only then plot inventory added; fresh pending Reject -> no posting/no plot inventory; confirm project permissions and status lists. CV is already inherently a draft and must be centrally approved when policy ON, with no direct button bypass. Neither these changes nor Milestone 03 as a whole are marked browser PASS. SV approval bugs remain separately deferred per owner's instruction.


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

## Correspondence development hold — 2026-12-03

Owner requested a hold while separate requirements are implemented. See [NOTICE_LETTERHEAD_DEVELOPMENT_TRACKER.md](NOTICE_LETTERHEAD_DEVELOPMENT_TRACKER.md) for the five-batch backlog, actual reconciliation results and exact resume point. Batch 01 partial: 5/192 verified, 187 review required; historical compatibility not resolved. P06 locally accepted, overall 39/45. Last code baseline 09795317. Do not restart or mark complete without reconciliation evidence.

## Dealer Definition UI repair — 2026-12-03
Owner reported header/Add hidden behind navbar. Prior gate: 31/31 tests (362 assertions), migration/7 routes/lint/Blade cache PASS; clean posting audit 8 projects. Dealer directory now uses `/admin/user` shared wrapper, CSS, heading filters, exports, speed dial, pagination and cell skeleton; project-scoped rows loaded for shared client directory. CRUD and lookup via jQuery AJAX, multipart FormData, JSON responses, refresh rows and modal markup. No permission bypass, no new migration or finance change. Browser parity and new regression execution pending. Chart replacement and NOTICE_LETTERHEAD remain HOLD.

## Dealer registration category dependency — 2026-12-03
Owner screenshot confirms modern header and Add modal visible; registration blocked by unresolved active liability category. Stable identity remains primary; exact unclaimed global label may be reused and tagged transactionally, without creating new types, reclassifying accounts or enabling disabled categories. Missing/inactive dependency reported on account mode. Added integration cases; local DB state and browser retry pending. Chart replacement stays HOLD.

## Dealer category regression fixture repair — 2026-12-03
Owner run at 1f5f57d4: contract 2/2 (19 assertions), integration 7/8 (39 assertions), clean 8-project posting audit. Uncoded category test failed during SQLite fixture update because default_code was incorrectly NOT NULL; production identity migration is nullable. Corrected fixture only; no runtime service or schema change. Retest and actual dealer registration pending. Chart replacement and correspondence remain HOLD.

## Dealer existing account linking — 2026-12-03
Owner screenshot confirms Test Dealer A registered. Owner clarified existing-account mode accepts any active eligible project joint account, irrespective of category or category assignment; new-account mode alone requires standard liability category. Removed category joins from existing account lookup and validation; no reclassification, posting or duplicate mapping. Retained active/nonarchived, same-project, non-plot/customer and unused dealer mapping guards. Removed inherited form-control styling from Tom Select source selects and scoped single-border styling for account/CRM. Added regression cases. Browser and local tests pending.

## Dealer editor layout — 2026-12-03
Owner screenshot confirms single-field searchable controls; requested wider Add/Edit modal with three fields per desktop row. Shared editor now uses 1140px maximum width, compact responsive 3/2/1-column grid and viewport-bounded body with scrolling only when needed. No backend/schema changes. Browser verification pending.

## Dealer browser acceptance repair — 2026-12-03
Owner confirms remaining Phase 01 browser tests passed except history presentation and Active filter matching both statuses. History moved to large AJAX modal, shared styled tables, body-cell loader, in-modal pagination and retry; direct history URL retained as fallback, permission and project scope unchanged. Dealer status filter now exact categorical matching; other directory kinds unchanged. No schema/financial change. Final targeted browser retest and automated gate pending before Phase 02.

## Phase 01 closure / Phase 02 A — 2026-12-03
Owner confirms 17/17 latest dealer tests (105 assertions), clean audit across 8 projects and all final browser retests PASS at 07fa0b25. Phase 01 closed. Phase 02 A removes local project picker, adds bounded project-scoped CRM buyer search and shared read-only buyer preview in create/edit, CRM creation link, plot unit/corner autofill and server plot-type identity guard. Existing immediate-sale posting and amendment workflows unchanged. No migration. Original source attachment not accessible in current retrieval; implementation based on approved phase tracker. Multi-dealer agreements, buyer snapshots/sync and declaration fields remain pending; not a complete unified booking lifecycle. Local tests and browser gate pending.

## Phase 02 A plot lookup repair
Owner browser reported undefined sizeDefinition relationship. Plot definitions and rate revisions were retired by 2026_11_26_235000; lookup now uses current inventory columns and retains availability/project/type filters. No new sale-rate assumption: inventory amount is not a per-unit sale rate. Existing manual rate entry remains. Added isolated SQLite endpoint regression without retired tables. Local execution pending.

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


### B1-M03 — draft advance and final receipt reconciliation
Owner verified B1-M02 at e3280866: 89 distinct targeted tests passed (467 assertions across latest suites), eight-project audit clean. Existing draft CR/DR and noncash PPR settlement now recheck real ledger linkage and reconcile balances before transaction completion. Final PPR rejects zero and pre-booking dates, verifies exact booking voucher/source/batch custody, two balanced active posting lines and linked GL amounts, and reconciles paid total after writing. No schema changes. Lifecycle remains disabled. Runtime and dedicated end-to-end tests remain pending; pending instrument conversion belongs to B1-M04, historical compatibility to B1-M05 and combined acceptance to B1-M07.


### B1-M04 — pending bank instrument lifecycle
Owner verified B1-M03 at 83969ae7: 89 tests/467 assertions, lint and clean eight-project posting audit. Pending draft bank attribution now validates identity, action and legacy claims under the project lock. Reserved incoming instruments can be converted to a verified CR through the existing draft advance endpoint without a separate manual release; release, allocation, settlement and audit share the outer transaction. Full reserved balance required for automatic conversion; partial allocation requires explicit release. Shared verified instrument inspection and legacy claim verification reject foreign reservations, including typed bank paths using the inspector. Draft approval/cancellation serializes on the same project lock. Existing explicit release remains available for rejected/returned instruments. No schema changes; lifecycle disabled. Runtime, dedicated conversion/rollback tests and browser reservation controls remain unverified; combined acceptance B1-M07.


### B1-M05 — resale and historical account isolation (partial implementation)
Owner verified M04 at 73dfe1d4: 35 tests/262 assertions and clean eight-project audit. Reconciled approved lifecycle cancellations can precede a new lifecycle sale; exact original journal detail selects its customer account rather than ambiguous project/customer/plot matches. Advance settlement, final receipt validation and cancellation use the exact original account. New sale audit retains predecessor identity. Historical receipt lookups remain conservative and cancellation-date bounded. Legacy predecessor conversion is still blocked pending reviewed accounting evidence; resale profit reclassification is not implemented for new lifecycle sales and historical legacy profit postings were not changed. No schema changes. Lifecycle disabled; runtime and dedicated resale integration tests pending.


### B1-M05 — balanced resale allocation and historical predecessor gate
Owner verified 0dd60c6d: 89 tests/467 assertions, five lint checks and eight-project audit clean. New lifecycle resale posts a separate balanced SV reclassification (debit Total Sale, credit Party Profit capped at increase and remaining Resale Profit), preserving original principal and customer balance; cancellation reverses the exact audited allocation in the same transaction. Legacy predecessor accepted only when exact original and cancellation SV headers, customer/plot mapping, principal and active linked ledger details reconcile. Ambiguous or unbalanced legacy records remain blocked; no historical mutation. Added five resale amount unit tests. Existing legacy creation path unchanged. No new tables or columns. Runtime and dedicated HTTP/accounting integration remain unverified; lifecycle disabled.


### B1-M06 — booking API access and write serialization
Owner verified M05 at 3a176988: 94 tests/474 assertions and clean eight-project audit. Legacy list/detail now require existing form token authentication and throttling; all three legacy booking reads require verified user, view booking report permission and active assigned project (superadmin exception follows mobile policy). Form tokens accept Sanctum id|secret and legacy secret, reject revoked/expired tokens and bind verified user in request attributes. Recovery uses booking-specific resolver. Project lock precedes booking creation, amendment, transfer, schedule and archive writes. Receipt print uses exact booking link or unique historical match. No schema changes. Legacy clients must transmit credentials; runtime/API negative tests and exhaustive permission/concurrency acceptance remain pending. Lifecycle disabled.


M06 verification follow-up: owner run at cbfa37e1 passed lint, route inspection, Blade cache, seven other targeted suites (97 tests) and eight-project posting audit. Six amendment cases failed because the isolated SQLite fixture lacked the projects table required by the new transaction lock. Added test-only projects schema and seeded project 10; production locks and existing assertions unchanged. Amendment rerun pending.


### B1-M07 — combined backend acceptance (first test batch)
Owner verified M06 fixture repair at 9b04dbc7: amendment 7/144, stale-write 13/77 and eight-project audit clean. Added HTTP negative coverage for all legacy booking reads (missing credentials, foreign project, missing permission, expired/revoked/inactive token and mismatched identity), draft hold collision/foreign project/stale approval tests, and reservation audit release rollback. Fixed inactive form-token user handling and legacy recovery schema fallback. Nine new test cases, runtime pending. These SQLite sequential tests do not demonstrate simultaneous MySQL locks or actual financial posting; real cash/bank advance-to-sale-to-refund and resale/cancellation acceptance still required. No schema changes; lifecycle remains disabled.


### B1-M07 — final targeted acceptance batch
Owner run d3f9c957: all 129 targeted tests passed (reported 890 assertions), audit eight projects clean. Historical gate at 99be4ca5: 19 tests/31 assertions (7 new historical cases); archived detail ignored and invalid history rejected without writes. At 33bb8fa9: financial lifecycle 2/20, historical 7/12, draft lifecycle 10/48, eight-project audit clean. Cash service integration uses real CR/PPR/DR and SV posting with prepared sale/cancellation journal fixtures; verified cheque conversion uses real reservation, claim, clearance and posting. These are not full HTTP/browser tests.

Added actual controller resale allocation/reversal integration at 0a39f9a9 (100 increase split 30 party / 70 resale, exact linked ledger and duplicate guards), plus opt-in two-PDO-connection InnoDB project-row lock probe at 0b77a90e (competing lock timeout, independent project lock, committed ownership and rollback). The latter tests database locking semantics, not simultaneous full booking HTTP requests or competing financial service calls. Runtime pending for both; do not report skipped MySQL test as pass. No production schema or data changes. Lifecycle stays disabled; do not activate until remaining full application concurrency and browser acceptance are verified.

Verification: php artisan test --filter=BookingFinancialLifecycleIntegrationTest; php artisan test --filter=BookingHistoricalCancellationIntegrationTest; php artisan test --filter=BookingApiSecurityTest; php artisan test --filter=BookingDraftLifecycleTest; php artisan test --filter=BookingCrossFlowStaleWriteTest; php artisan finance:audit-posting-balances. For InnoDB probe, explicitly provide BOOKING_TEST_MYSQL_DSN, BOOKING_TEST_MYSQL_USER and BOOKING_TEST_MYSQL_PASSWORD for a separate empty disposable database ending in _test or _testing (or named test/testing). Run php artisan test --filter=BookingMySqlConcurrencyTest. Probe creates and removes only its own randomly named table; never use ERP database. Without DSN it skips. No actual MySQL execution available in remote editing session.


M07 concurrency probe follow-up (owner authorized existing local test database): removed the test database name suffix requirement; explicit BOOKING_TEST_MYSQL_ALLOW_EXISTING=1 and loopback host are required with the supplied DSN. Both connections must select the same nonempty database. The probe creates/drops only its own uniquely named table, without modifying existing application tables. No new database needed. Runtime remains pending.


### B2-M01 — modern draft directory
Owner verified B1 final MySQL probe 1/11 and financial lifecycle 3/38, eight-project audit clean. Full simultaneous application requests remain unverified. Draft queue now reuses shared account directory styles, heading filters, exports, pagination, cell skeleton, modal actions and AJAX refresh with retained page. Existing draft correction/advance/transition/refund forms and permissions retained. Status choices exact. No schema or accounting changes; lifecycle stays disabled. Browser parity and local lint/Blade regression pending; unified form and detailed workflow UI belong to subsequent Batch 2 milestones.


B2-M01 owner verification at 3b8c20e8: 26 tests/163 assertions, JS syntax, Blade cache and eight-project posting audit PASS. Browser screenshots confirm skeleton and empty directory render, but New Draft and Cancelled booking refunds vanish when the export placeholder is replaced. Fixed by detaching permission-gated draft toolbar before export initialization and appending it to the mounted toolbar (10254a73). Browser retest pending; populated-row actions and filters not yet accepted. No schema or accounting changes.


B2-M01 browser follow-up: owner screenshot confirms toolbar buttons remain visible after loading. New Draft previously navigated to standalone sale form; now opens the existing booking editor through booking_modal=1 inside a modal, handles same-origin/frame-scoped save/size messages and refreshes the draft table without page reload. Existing draft edit actions already modal-based; unified edit redesign remains B2-M02. Owner mandates all Add/Edit listing forms use modals going forward; AGENTS.md updated. Browser save/close and populated-row retest pending. No database or accounting change.


### B2-M02 — unified draft editor
Owner confirms remaining M01 browser checks PASS after modal repair. Existing Create editor reused; draft correction now presents matching seven tabs in modal with prefills, immutable plot/customer identity, explicit buyer edit opt-in, guarded price/dealer/schedule replacement, office and declaration fields, live price/schedule previews, correction reason and tab-aware validation. Create displays assigned-on-save draft identity instead of BO preview when lifecycle enabled. Existing correction endpoint, permission checks, fingerprints and financial guards retained. Added BookingDraftEditorContractTest. Client previews are advisory; server remains authoritative. Dealer live commission preview and further review/payment UX remain later work; no schema changes, feature disabled by default, local runtime and browser acceptance pending.


B2-M02 owner verification at b41dfc0c: 35 tests/335 assertions, Blade cache and eight-project posting audit PASS; owner reports browser tests pass but missing menu access. Added Draft Bookings & Approval link to the active permission-filtered Plot Management navigation (9f0b8abd), visible only with lifecycle enabled and read booking permission. Menu browser retest pending. No schema or accounting changes.


### B2-M03 — approval and review interface
Dedicated Review / Decision modal added to Draft Bookings & Approval directory, with read-only buyer/property, pricing, saved schedule and difference, dealer terms, office/declaration, transition history and reconciled advance/pending instrument summary. Permission/status-specific submit, approve, return, reject and cancel decisions use confirmation and existing AJAX refresh. Return/reject/cancel require reason; approval/cancellation blocked in UI when known pending instruments or advance reconciliation errors exist, cancellation additionally blocked by nonzero advance. Server retains authoritative checks. Lifecycle transition request now requires the reviewed expected_version; verified under existing project/plot/booking locks, prevents stale decisions even after return/resubmission; approval response includes final number. Regression test added. Existing M02 browser pass reported by owner; navigation retest not separately reported. No schema or posting rules changed; feature disabled by default. New tests, actual HTTP/browser approval and financial acceptance pending. Advance and pending instrument management UI remain M04/M05.


B2-M03 owner verification at 38b0dc88: 29 tests/195 assertions, PHP lint, Blade cache and eight-project audit PASS. Browser feedback: draft view/edit modal fields too vertically stacked. Compacted pricing, schedule and dealer row fields into responsive three-column groups; compacted advance and final refund forms, preserved dynamic instrument visibility, widened queue modals and aligned correction reason/save controls. Commits efbd8756, 4dfd2a3c, 662fbfc5, 23a1106b. Presentation only; browser retest pending, no schema or posting changes.


### B2-M04 — advance payment interface
Owner accepted compact four-column layout at 305460a0. Dedicated Advance Payments modal replaces embedded receipt/refund forms, shows planned vs reconciled advance and transaction audit history, uses existing CR/DR permissions and posting endpoint, displays available amount and bank clearance metadata, retains request UUID and AJAX refresh. Shared verified picker excludes instruments reserved by other drafts and allows owning editable draft receipt selection only; reserved amount must be fully consumed as already required by backend. UI contract test added. No schema changes. PHP/Blade, runtime regression and browser tests pending; pending instrument link/release management remains M05. M03 full approval browser workflow not separately confirmed.


### B2-M05 — pending bank instrument management
Owner verified M04 at 30dd0369: 23 tests/189 assertions, PHP lint, Blade cache, browser acceptance and eight-project financial audit PASS. M05 adds project-scoped pending incoming online/cheque candidates excluding reserved, claimed and allocated instruments; live linked status read from management records on directory refresh; dedicated four-column link/release modal with existing update booking + finance CR create permissions and mandatory reason. Existing locked attribution writer and verified advance conversion retained. New integration regression exercises cheque candidate exclusions, link/release, current status and zero accounting postings. Picker lists up to 100 eligible sources per method. No schema changes. Local runtime and browser acceptance pending; online path needs browser verification, and missing linked bank record requires reconciliation rather than automatic release. Lifecycle disabled by default.


### B2-M06 — final booking payment and cancellation UI
Owner M05 runtime at ef5294a7: 22 tests/170 assertions and eight-project audit PASS; screenshots confirm pending online selection and amount display. M06 adds project-scoped final payment state and PPR receipt endpoint with read booking and finance plot-receipt create permissions, dedicated Plot Sales installment modal, verified bank picker and outstanding preview. Final cancellation requires reviewed version and displays payable based on actual verified receipts, not sale principal; legacy cancellation calculation remains separate. Cancelled booking refunds display reconciled payable/refunded/remaining amounts and history; posting hidden when fully refunded or reconciliation fails. No schema changes. Runtime, browser and permission acceptance pending; new final receipt route and stale cancellation contract require local verification. Existing posting services retained.


M06 browser follow-up: owner verified A-15 approval after non-null audit snapshot fix and installment receipt of 50,000. After cancellation plot became selectable but sale remained listed. Changed cancellation writes and predecessor/refund lookups to literal string flag '1' (avoids MySQL ENUM numeric ordinal ambiguity), added persisted flag check within cancellation transaction. Plot Sales now displays finalized history with separate booking and current plot states, excludes cancellation markers from active sale total, disables mutation actions on cancelled rows. Existing inconsistent flags are not silently repaired; historical A-14 and already cancelled A-15 require evidence review before repair. Runtime/browser retest pending. No migrations. Commits 126a2267 and ab86a1ec.


M06 status follow-up: specific cancellation types (payment not received, plot purchase, resale) and file transfer evidence from project-scoped TRANSFER journals now drive booking status labels. Cancellation takes precedence over transfer; current plot availability remains separate. Corrected holdPlots hasOne check. Added BookingDirectoryStatusTest. No database changes; archived/draft records remain outside finalized sale directory and transfer labels indicate recorded transfer, not independent financial reconciliation. Runtime/browser retest pending.


M06 directory presentation follow-up: compact two-line cancellation badges, 11px font and 128px maximum width; restored Action (+) with permission-gated read-only Booking History modal for active and cancelled rows. Modal displays recorded booking/cancellation details and transfer indicator, not a complete transaction timeline or independently reconciled refund statement. Existing cancelled mutation restrictions retained. Commit aa429262; browser/Blade verification pending. No schema or accounting changes.


### B2-M07 — financial reports and booking history
Owner accepted compact sale directory presentation at f07b5cda. Added read-only project-scoped booking history endpoint requiring read booking and view booking report; existing history modal now loads financial summary and receipt/audit/transfer activity. Audit events are not counted as extra receipts. Cancelled refund totals use FinalBookingRefund state; legacy and unreconciled amounts carry warnings. Project recovery totals exclude cancellation dates and inactive rows, calculate nonnegative due balance per booking, and disclose partial totals when reconciliation fails. Added financial lifecycle history assertions. No schema changes. Historical A-14 and A-15 flag repair, actual refund browser acceptance, full report modernization and local runtime verification remain pending. Existing historical evidence is not rewritten.


### B2-M08 — permissions and AJAX consistency
Owner verified M07 at 57b27e1b: 25 tests/155 assertions, PHP lint, route and Blade cache, eight-project posting audit PASS; screenshots confirm history for active legacy and cancelled lifecycle records. Shared lifecycle project guard now covers draft directory, transitions, correction, advances, bank attribution, final payment state/receipt/refund, history and final cancellation. Requires read booking, active selected project and assigned project or superadmin. Existing action permissions retained; final cancellation button now also requires approval permission. Recorded cancellation date blocks repeat cancellation if historical flag inconsistent. Draft and final cancellation AJAX submissions use in-flight guards; 5xx errors no longer expose raw SQL in affected dialogs. Added source contract tests; no schema changes. Local runtime and restricted-role browser acceptance pending; full HTTP authorization matrix, M06 historical flag reconciliation and actual refund acceptance remain unresolved. M09 combined acceptance remains pending.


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


### P05-M03 — Blade parse regression repair
Owner at a7156f68: 8 tests / 25 assertions, controller/writer lint, Blade cache and six routes PASS; eight-project posting audit clean. Browser index failed with unexpected endforeach. Separated adjacent Blade directives and combined nested edit permission/status condition. Added BookingProposalBladeSyntaxTest to parse compiled PHP for directory, editor and detail templates. Local execution and browser retest pending; no schema or accounting changes. Existing M03 client checklist remains applicable.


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

### P05-M03 editor follow-up — dropdown anchor and Save validation
Owner screenshot showed Tom Select menu detached at viewport bottom and Save apparently inactive. Removed modal-level dropdown parent, scoped menu to relative field wrapper, fixed control height and initialized pickers on visible tabs only. Explicit submit validation checks all named controls, reveals invalid tab and displays error instead of relying on native hidden-tab focus. Server validation unchanged. Browser retest required: select and reopen customer/plot dropdowns, switch tabs, submit missing rate to reveal Pricing, submit unreconciled schedule to show server error, then save valid proposal and verify AJAX refresh. No migration or posting changes.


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

### P05-M06 owner browser follow-up
Owner screenshots confirm proposal save, zero schedule difference, issue and acceptance; conversion on A-11 rejected as unavailable. Exact local inventory status unknown. Retain all inventory guards; separate sold, held and inactive conflict messages. Replace full customer/plot option lists with project-scoped permission-checked AJAX lookup limited to 40 results, available plots prioritized and unavailable labeled. Prefill only selected edit records. Limit preview handlers to relevant fields and batch installment calculations. Browser latency, search, prefill and conversion on a genuinely available plot remain retest gates. No schema or posting changes. Added lookup and source regression cases; not yet executed remotely.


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


### P06 print centre card layout refinement
Owner accepted the compact print centre and requested equal viewport-height cards, project settings in the configuration card, and a history-only right card. Shared preview now uses a desktop viewport-height flex/grid shell with independent internal card/table scrolling and a stacked mobile fallback. Settings remain permission gated and AJAX saved. No schema, accounting or print-renderer changes. Local browser verification pending.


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

### P08-M01 — Sold customer, plot and dealer selection
Owner states remaining P07-M08 technical checks passed; detailed concurrent MySQL and reversal evidence not supplied, recorded as owner confirmation only. Phase 08 M01 extends existing CV Add/Edit, not a duplicate module: shared searchable agreement selector includes booking number, plot, booked buyer snapshot (project-scoped CRM fallback), dealer, selected context panel and historical edit notice. New options restricted to active approved uncancelled sales with same-project dealer account; existing exact linked IDs retained for edit, not offered for new CV. Existing general CV and strict reservation/posting validation unchanged. No migration or new table. Tests added for scoped choices, cancelled/draft/deleted exclusion, foreign project exclusion, snapshot preference and historical retention, plus shared Blade compilation. Local/browser execution pending. Picker uses existing client-side Tom Select; large directory performance unverified. Browser: search A-17 by plot/customer/dealer/booking, select and clear, verify edit preselection and context, general CV, project switch, no cancelled/draft options, save within eligible amount. Next P08-M02 agreement details/history; attachments and mandatory approval review belong to later milestones.

### P08-M04 numbering and approval hardening
Owner terminal at e7a3a39f: 34 tests / 183 assertions PASS; syntax clean, all eight projects posting audit clean. Subsequent changes allocate CV source number under project lock using existing allocator; central decision and event must be persisted in same transaction before activation, pending/rejected key replay blocked, authenticated actor must hold granular CV approve permission, central reject permission enforced. Existing no-policy CVs still require explicit manual approval (not forced central policy); trusted internal service callers without authenticated session retain existing contract. Integration regression exercises stale preview, pending/rejected bypass and no posting; latest local tests and central approval browser acceptance pending. No migration or existing number rewrite. M03 dedicated attachment regression and compact available indicator remain outstanding; owner accepted layout only. Next P08-M05 direct financial posting after acceptance.

### P08-M05 direct financial posting
Owner terminal at ff9ccaf7: 42 tests / 250 assertions PASS, PHP lint clean, all eight projects posting audit clean; CommissionPosting filter found no tests. Existing approval-to-posting transaction and exact CV detail/ledger projection reused. Source-level uniqueness now blocks alternative request keys, foreign/multiple batch identity and reversed replay. Added actual SQLite integration regression for draft posting denial, header imbalance rollback, successful approval, same-key idempotency, different-key denial and exact debit/credit, account and ledger FK reconciliation (da2784ec). No migration, account auto-selection or historical posting changes. Implementation batch complete; latest regression execution and browser ledger/report reconciliation pending. Run BookingFinancialLifecycleIntegrationTest and finance:audit-posting-balances. Reversal eligibility release remains fail-closed pending M06 reconciliation; M03 attachment regression and compact availability indicator remain separate outstanding items.

### P08-M05 owner browser acceptance
Owner confirms 10/10 browser PASS after cbf5a162: eligible CV creation, inactive pending ledger, expense debit and dealer credit after approval, balanced posting, no duplicate ledger entries, approved/available eligibility synchronization, matching general and dealer ledgers, stable numbering. Latest dedicated regression execution not supplied; previous ff9ccaf7 terminal 42 tests/250 assertions and eight-project audit clean. Next P08-M06 view/print/delete/reverse; reversal eligibility reconciliation remains fail-closed until verified. M03 outstanding attachment regression and compact availability indicator remain tracked.

### P08-M06 CV view, print, delete and reverse
Implementation committed: read-only View uses existing modal and print template without auto-print, shows lifecycle status and supporting documents; register labels reversed vouchers and suppresses edit/reverse actions; drafts cannot be reversed, posted CV requires explicit reversal with reason/date and reverse permission, legacy unverified posting fails closed. New reversal retains original active ledger entries with exact inverse REV legs so net balance is zero; strict read-only CommissionReversalEvidence checks both batches, exact detail/ledger links, inverse amounts and active row cardinality before releasing eligibility. Historical reversals whose originals were retired remain blocked for manual reconciliation; no automatic repair/backfill. Integration test extends actual booking commission lifecycle through reversal, restored capacity, zero net ledger, replay denial and tampered reversal detection. No migration. Local syntax/tests/browser and report reconciliation pending; no claim of executed latest tests. M03 dedicated attachment tests/compact indicator remain outstanding. Next P08-M07 combined acceptance.

### P08-M06 owner browser acceptance
Owner confirms 15/15 browser PASS after 51d7432c, including read-only view, attachment download, print, draft deletion and reservation release, approval lock, explicit reversal, reversed status/actions, preserved original and inverse ledger entries, zero net dealer effect, restored eligibility, replay prevention and project/permission isolation. Latest automated regression output not supplied. Historical reversal reconciliation remains fail-closed. Next P08-M07 combined integration, including outstanding M03 attachment regression and compact availability indicator.

### P08-M07 final implementation and owner browser acceptance
Owner confirms 14/14 final browser checks PASS at 29ab4d8d, including live availability indicator, general CV clearing, agreement switching, compact layout, detail modal, valid/invalid/oversize uploads, append-only document retention, failed save cleanup, approved document protection/download, approval/posting/reversal and project isolation. M03 outstanding implementation now covered by compact availability and CommissionSupportingDocumentsTest, with extended Blade compilation. All seven Phase 08 implementation milestones delivered; owner browser acceptance complete. Final automated regression output and read-only eight-project financial integrity audit are still required before formal release closure; do not record them as passed without evidence. Prior ff9ccaf7 terminal 42 tests/250 assertions and eight-project audit clean. Historical reversals with retired original ledger legs remain fail-closed, requiring separately authorized reconciliation; no automatic historical mutation. No additional schema migration in M07. Run CommissionSupportingDocumentsTest, CommissionVoucherBladeCompilationTest, BookingFinancialLifecycleIntegrationTest, DealerCommission, DealerAgreementRevisionTest, DailyVoucherApproval and finance:audit-posting-balances.

### Phase 08 CLOSED / P09-M01 existing dealer payment voucher integration
Owner terminal at 8ed480ae: 54 tests / 327 assertions PASS (attachments 3/15, Blade 1/8, booking lifecycle 6/121, dealer commission 29/100, agreement revision 7/22, daily approval 8/61); Blade cache PASS and eight-project read-only posting audit clean. All Phase 08 browser acceptance complete. Historical reversal reconciliation remains separate, no backfill.
P09-M01 extends existing DR/BOP editor with optional searchable dealer selector and scoped permanent payable mapping. DR uses selected cash child credit and dealer counter debit, BOP uses dealer child debit and verified bank credit; existing source identity, approval policy, numbering, bank source claims and general payments retained. Explicit dealer selection is validated inside the project-locked writer; DR cash mapping also checked on same-source edit and approval activation. Inactive dealer registrations remain eligible for settling existing liabilities if account posting-enabled. Legacy drafts cannot retain dealer selection and are blocked; existing bank edit restrictions retained. Added DealerPaymentAccountTest for direction, method, scope and inactive dealer/cash cases. No schema changes or inferred CV allocations. M01 implementation committed; local runtime/browser acceptance pending. Next M02 explicit commission allocation persistence requires separately approved schema if necessary; M03 partial/multiple, M04 approval/status, M05 reversal, M06 ledger/outstanding, M07 CRM, M08 combined acceptance. Do not classify ordinary dealer ledger movement as settled specific CV until exact allocation is implemented.

### P09-M01 owner verification and compact editor layout
Owner at 828dec93 reports 32 tests / 272 assertions PASS, PHP lint and Blade cache PASS, eight-project posting balance audit clean; SameSourceCashVoucher filter found no tests. Owner reports browser generally working, requests DR/BOP dealer selector and attachment on same row. Shared Add Blade groups both fields in responsive 2:1 grid for DR/BOP only, stacking on small screens. Other voucher forms and financial writers unchanged. Screenshot DR-2 shows Kitchen debit 201 and Test Dealer A credit 201, opposite intended dealer settlement; cannot treat as verified correct payment until actual ledger and display polarity reconciled. No historic financial changes. Layout retest pending.

### P09-M02 exact commission payment allocation — implementation delivered
Owner authorized additive migration 2026_12_06_210000_create_dealer_commission_payment_allocations.php. DR/BOP dealer picker loads verified approved attributed CV credit details through scoped AJAX with create + CV view permission. Single exact credit selection per payment, entire payment amount allocated in existing project-locked transaction; decimal capacity check, exact dealer debit and funding credit evidence, foreign project/dealer rejection, duplicate prevention. General payments unchanged, no historical inference/backfill. Allocations reserve capacity even when rejected/voided until allocation-aware status and release milestones M04/M05; unsafe payment edits and CV correction/reversal guarded. M03 multiple-credit allocation remains separate. Daily directory source lines now present persisted amount_in as debit and amount_out as credit consistent with unified ledger report and CV synchronizer; no historical postings modified. Added BookingFinancialLifecycleIntegrationTest::test_dealer_commission_payment_allocation_exact_credit_and_rollback exercising approved CV, exact detail/ledger ID, partial/full capacity, excess cent, wrong polarity, rollback, project/dealer scope, mutation protection and unchanged commission eligibility. Implementation commits through 3fcc54b5; local migration, syntax, targeted tests, financial audit and browser acceptance pending. Do not record runtime tests as executed. Next M03 partial/multiple allocation after acceptance.

### P09-M03 partial/multiple commission payments — implementation delivered
Owner terminal at 6f0e6c9f confirms dedicated multiple allocation regression 1/19 PASS, full booking lifecycle 8/182 PASS, eight-project posting audit clean. Earlier 500eb053 dealer payment 3/18 and daily approval 8/61 PASS. M03 reuses existing allocation table, supports multiple exact approved CV credits per DR/BOP with decimal total equality, individual capacity and duplicate checks, atomic rollback and multiple installments. Existing posted allocated DR/BOP now have a dedicated audited metadata correction path using existing edit snapshots and approval policy; exact source, both ledger legs, CV allocations and bank funding evidence remain immutable. Edit displays dealer/CV/attachment in one row and allocation history below, with financial fields locked. Daily directory enables eligible BOP metadata edit and suppresses unsafe release/delete/reversal actions for allocated sources. Attachment authorization uses actual display family. New regression extends multiple payment test with configured cash and bank mappings, preserved allocations and stale metadata evidence rejection. Financial allocation replacement, rejected payment reactivation and release/restoration intentionally require M04/M05 lifecycle; no silent history rewrite. No new migration. Implementation committed; latest correction regression and browser acceptance still require owner runtime. Next M04 approval and posted/reserved status after acceptance.


### P09-M04 payment approval and posted status
Owner confirms M03 browser acceptance; terminal at f46c60b7: 63 tests / 445 assertions PASS, eight-project read-only audit clean. M04 derives posted, pending and held amounts from existing customer source, ledger legs and approval records; available capacity continues to deduct all persisted allocations. DR/BOP first approval revalidates exact CV attribution, allocation totals, dealer debit, funding credit and bank/cash evidence in the project-locked approval transaction before activation. Metadata corrections preserve existing active posting. CV picker and correction history expose status. No new migration or historical backfill. Rejected/voided allocations remain held until M05 release/restoration. Regression extends booking lifecycle multiple-payment scenario for both series, pending/posted/rejected capacity and tampered allocation rejection. Implementation committed; owner runtime and browser verification pending; no claim of executed tests.


### P09-M05 payment reversal and allocation restoration
Owner confirms M04 browser acceptance and terminal at 58144d5f: 63 tests / 461 assertions PASS (dedicated allocation test 1/47 included in booking suite), eight-project audit clean. M05 restores exact CV capacity for verified inactive rejected payments and audited administrative voids; ambiguous/inconsistent evidence stays held. DR uses permission-gated existing reverse route with current-date administrative void (no offsetting posting), BOP uses existing Super Admin bank Release/Void custody transaction with its bank evidence; both retain original source, ledger and allocation rows. Additive migration 2026_12_06_220000_create_dealer_commission_payment_releases.php stores unique source release, amount, actor, reason, action and bank release ID. Pending approval/correction, repeat release, active rejection, typed cash posting bypass and reapproval of released source blocked. Rejected BOP capacity restores on verified rejection, bank instrument remains claimed until separately audited release, which does not restore CV capacity twice. Directory keeps voided/released history visible. Existing CV mutation protection retained, no historical backfill. Regression extends multiple payment test for DR/BOP void, rejection, repayment, pending guard and custody release. Runtime and browser acceptance pending; no claim of executed tests. Next M06 dealer ledger and outstanding balance.


### P09-M06 dealer ledger and outstanding balance
Owner confirms M05 browser 15/15 PASS and terminal at 1b1de43d: 77 tests / 559 assertions, eight-project audit clean. Initial M06 at 8255cd63 owner terminal 40 tests / 351 assertions PASS, syntax and Blade cache PASS, eight-project audit clean. Existing dealer History route and modal now include verified attributed CV credits, posted/pending/held payment allocations, outstanding and available amounts, released/voided/rejected history and permanent account reconciliation. Current lifetime summary is distinct from date/status filtered detail rows; generic ledger movements are never guessed as commission allocations. Inconsistent evidence is flagged incomplete, verified reversed credits excluded. Existing read dealer + read accounting permission and project scope retained. No migration or financial write. Extended lifecycle regression covers partial/multiple, pending, rejection, release, replacement, generic ledger difference, held evidence and foreign dealer refusal; added directory route/template contract test. Remaining acceptance: run latest regressions and owner browser verification. Next M07 CRM activity integration after acceptance.


### Owner-approved UI feedback standard — 2026-12-07
AGENTS.md now mandates SweetAlert2 for confirmation and outcome feedback for all new/modified actions, and the existing DR invalid-field shake, inline validation and one error sound per validation attempt through reusable shared integration. Preserve AJAX, permissions, accessible field focus and reduced-motion/audio fallback. Existing untouched pages will receive a dedicated global rollout only after the current phases finish. Documentation policy only: no blanket runtime changes in this batch.
Owner confirms latest dealer History table design browser PASS. DR creation succeeded, but DR-3 allocation appeared Held; source initialization is_approve=0 was observed and actual posting/approval evidence still needs targeted reconciliation before full M06 financial acceptance. Do not relabel or modify historical data blindly. Planned next milestone P09-M07 — Automatic CRM Activity Integration (internal idempotent project-scoped events), then P09-M08 combined integration and acceptance. Carry the unresolved Held status as a prerequisite/carryover, not a verified fix.


### P09-M06 final Held-status correction
Owner accepted tabbed dealer History and column-filter design. Confirmed production writer creates direct DR/BOP with active source and both ledger legs, is_approve=0 and no approval row when approval is disabled. Commission status now recognizes that verified direct posting without rewriting source flags or financial history. Conflicting approval scope, duplicate approval rows, and active pending/rejected original approvals remain Held; active metadata-only corrections require matching stored snapshot evidence. Regression extends actual multi-CV lifecycle for direct DR/BOP flags, unchanged source flags and invalid pending evidence. No migration or historical data rewrite. Latest runtime and DR-3 browser reconciliation pending; expected 100 posted against 500 approved gives 400 outstanding/available when no other allocations exist. M07 remains next after acceptance.


### P09-M07 / M08 integration increment — 2026-12-07
Owner confirms M06 and Voucher Settings browser acceptance. Added dealer CRM activity event identity migration and transactional Work timeline writer, scoped by dealer and lead project, duplicate keys per event and rollback with source writes. Hooks cover booking lifecycle and direct sale, agreement revision request/decision, CV creation/approval/rejection/reversal, DR/BOP creation pending/direct posted, approval/rejection, audited release/void. No new UI actions; existing CRM timeline reused. No historical backfill. Added isolated CRM event idempotency/project/rollback regression. Remaining M08: execute migration and runtime suites, verify actual CRM timeline visibility, combined browser acceptance and event completeness (draft correction/withdrawal and other lifecycle paths), permissions/reporting review. Do not claim full M08 completion before gates. No global UI retrofit in this batch.


### Phase 09 owner acceptance / Phase 10 start — 2026-12-07
Owner confirms browser acceptance of payment allocations, dealer ledger, CRM timeline and updated CV/CRM UI. Latest terminal at c54dd449: DealerCrmActivityTest 1/10, BookingFinancialLifecycleIntegrationTest 8/346, DealerCommission 31/107, DailyVoucherApproval 8/61 (48 tests, 524 assertions, all PASS); LeadController lint and Blade cache PASS; read-only audit clean across eight projects. Phase 09 functional owner gate accepted. Dedicated new correction/withdrawal hook and call-log HTTP regression coverage remains a release-phase hardening item; no claim that the full suite or every UI branch was executed. Strict touched-page UI policy remains mandatory. Phase 10 started with read-side reporting source audit: reuse BookingRecoveryReport and DealerCommissionLedger verified attribution; separate pending/held from posted, and surface incomplete evidence. No historical backfill or financial writes. Phase 10 scope in tracker: eight summary metrics, dealer/customer/plot/sale/revisions/CV/payment/outstanding reports, filters/exports, permissions and modern UI.


### P10-M01 dashboard completion increment — 2026-12-07
Owner accepted core dashboard at fa38a249: 42 tests / 471 assertions PASS, 14/14 browser checks PASS, eight-project financial audit clean. Added Reports menu link with same four permission gates as route, active menu state, rolling twelve-month chart using current finalized booking dates and attributed receipt dates (not historical as-of or cash-flow report), accessible monthly amounts, and duplicate receipt attribution warning. Reuses receipt traversal instead of querying again for chart. Added route/template/empty-project regression and dashboard reconciliation assertions in real multi-payment lifecycle fixture. No migration or financial writes. Latest regression execution, menu/chart browser acceptance and production-size performance measurement remain owner verification gates. P10-M02 dealer-wise reports next after acceptance.


### P10-M01 / P10-M02 implementation update
Owner reports M01 automated checks 44 tests / 653 assertions PASS at 61ad61ed and financial audit clean across eight projects. Tabbed dashboard compact widgets, horizontal overflow and chart-height refinements committed; final visual check pending. M02 adds read-only Dealer-wise Report under Reports, same four permission gates and project scope as dashboard, current approved agreement counts and amounts, verified CV/payment/outstanding/pending/held/available balances using DealerCommissionLedger, inactive dealer retention, reconciliation status and existing history drilldown. Shared directory filters, sorting, pagination and exports reused. Dedicated route/empty project tests and actual payment lifecycle reconciliation assertions committed. Runtime and browser acceptance, detailed report drilldown coverage and production-size performance verification remain pending. No migration or financial writes.


### P10-M03 customer-wise reporting
Owner confirms M02 final AJAX browser acceptance and latest tests pass. M03 adds current active finalized customer booking report, project-scoped lead identity, verified receipt attribution, per-booking outstanding and excess, partial evidence warnings, booking details modal without navigation, existing directory filters/sorting/pagination/export controls, and Reports menu. Uses existing dashboard permission gates conservatively; dedicated report permission review deferred to M08. Added route/empty project/nonfinal exclusion tests and real financial lifecycle reconciliation assertions. No migration or financial writes. Latest runtime/browser acceptance and large dataset performance remain pending. M04 plot and sale reports next.


### P10-M04 plot and sale reporting
Owner accepted M03 browser tests and terminal at 01e34aa8: 45 tests / 901 assertions PASS, eight-project posting audit clean. M04 adds project-scoped current plot inventory and finalized sales report, sold/held/available/inactive status, verified booking recovery, outstanding and excess, custody mismatch warnings and booking detail modal. Existing report permissions and shared directory components reused. Dedicated inventory/scope/route tests and financial lifecycle reconciliation assertions added. No migration or financial writes. Latest runtime/browser verification and production-size performance remain pending; historical cancelled/resold sale history is not represented as current inventory revenue. Next M05 revision and amendment reporting.


### P10-M04 acceptance / P10-M05 revision and amendment reporting
Owner confirms client wants existing M02–M04 summary reports as delivered; no historical redesign requested. M04 browser acceptance and terminal at a27515d5: 47 tests / 992 assertions PASS, eight-project posting audit clean. M01–M04 functionally accepted. M05 adds read-only project-scoped audit event directory for booking price amendments, draft corrections, broker/metadata changes and dealer agreement revision requests/decisions. Previous/proposed amounts, differences, actor, reason, journal and agreement/request references exposed; rejected/requested proposals are not posted movements. Existing directory controls and report permission gates plus dealer revision read permission reused. No financial writes or migrations. Dedicated tests committed; runtime/browser acceptance pending. Missing historical audit evidence is not reconstructed. Next M06 commission voucher reports.


### P10-M05 acceptance / P10-M06 commission voucher reporting
Owner accepts M05 browser tests and terminal at 99981c1d: 55 tests / 1085 assertions PASS, lint and Blade cache PASS, eight-project posting audit clean. M06 adds project-scoped read-only CV directory including draft, pending, posted, rejected, withdrawn and verified reversed records; conflicting evidence is marked Review required. Header voucher amount is separate from verified dealer credit and reserved credit. Existing attribution, posting gate and reversal evidence services reused; line details include archived records, scoped dealer/booking references and reconciliation notes. Shared directory controls and additional finance cv view permission used. Added route/fixture tests and actual draft/posted lifecycle assertions. Latest runtime/browser acceptance, dedicated reversal report regression and production-size performance remain pending. No migration or financial writes. Next M07 Payment & Outstanding Reports.


### P10-M06 acceptance / P10-M07 payment and outstanding reporting
Owner accepts M06 browser and terminal verification at e2e03408: 50 tests / 1003 assertions PASS, eight-project active posting audit clean. Existing CV review warning remains visible; no automatic repair. M07 adds project-scoped current dealer commission payment/outstanding directory with verified CV balances, allocation-level DR/BOP history, pending/held/posted/released/rejected states, release evidence and reconciliation notes in separate modal tabs. Reuses DealerCommissionLedger and existing directory controls; requires CV, DR and BOP view permissions in addition to existing report gates. No migration or financial writes. Added route/project isolation tests and lifecycle reconciliation assertions. Runtime/browser acceptance and production-size performance remain pending. M06 dedicated reversal report regression remains an outstanding test coverage item. Next M08 Filters, Exports & Permissions.


### P10-M07 acceptance / P10-M08 filters, exports and permissions
Owner supplied passing M07 runtime checks at d3911ba6: 10 tests / 939 assertions, eight-project posting audit clean; report and modal browser rendering evidenced. M08 fixes report categorical filters using actual scoped row values and exact matching; preserves existing date/search/sort/pagination behavior and filtered full-result visible-column exports. Adds report export error feedback using available SweetAlert2, empty-result handling and spreadsheet formula-like text protection. Asset versions bumped; seven report route/permission/template contracts covered by Phase10ReportPermissionsTest. Existing permission names and conservative route/menu gates retained; no migrations or financial writes. Actual export file, negative permission access, filter and UI runtime acceptance remain pending; no production performance benchmark or dedicated CV reversal regression executed. Next M09 combined acceptance.


### P10-M08 — Complete / owner accepted (2026-12-07)
Owner confirmed all M08 browser acceptance checks pass and supplied terminal verification at 771201e0: 54 tests / 1,230 assertions PASS, PHP lint and Blade cache PASS, all eight projects clean in the read-only active posting audit. M08 filters, exports and existing permission contracts are functionally accepted and closed. No further implementation changes or migrations required for this acceptance. Dedicated CV reversal-report regression and production-size performance benchmark remain open cross-milestone coverage items for P10-M09 combined integration and acceptance; do not infer they were executed. Phase 10 milestones M01–M08 are functionally accepted; M09 remains pending. Existing approved summary report scope retained.


### P10-M09 — Combined integration implementation (verification pending)
Added actual CV reversal report assertions before and after verified reversal and after damaged inverse ledger evidence, and cross-report CV/dashboard/payment reconciliation in the existing financial lifecycle fixture. Existing M08 seven-route permission/template contract and all report-specific regressions remain in the final acceptance gate. Final browser and read-only representative-dataset performance runbook: docs/PHASE10_FINAL_ACCEPTANCE.md. No application financial logic, database schema or existing approved report scope changed. New tests have not been executed in Laravel by the implementation author; owner runtime, browser and representative performance results are required for final Phase 10 closure.


### Phase 10 functional acceptance / P11-M01 release audit — 2026-12-07
Owner supplied terminal at b1ce0f5f: 79 tests / 1,521 assertions PASS across 14 filter runs, PHP lint/Blade cache PASS, all eight projects clean in read-only active posting audit. Owner explicitly confirms all 39 final browser checks PASS. Phase 10 functional gate closed; representative dataset benchmark remains open in P11-M06. No redesign of approved summary reports. Dedicated CV reversal regression now executed in lifecycle suite.

### P11-M01 — documented requirements and release backlog audit
Scope: reviewed active README, booking/dealer tracker (including original Phase 11 Release scope), Phase 10 acceptance runbook, AGENTS.md, web route and sidebar source inventory, and notice/letterhead tracker. Original standalone client booking requirements/form template could not be recovered from available project/library search; tracker is the accessible requirements baseline, not proof of exhaustive original-requirement coverage. No complete repository checkout, live DB, browser or deployment access in this audit. M01 documentation audit delivered; source/physical/client verification gaps are carried forward explicitly, not silently closed.

| ID | Priority / state | Evidence and outstanding gate | Assigned milestone |
|---|---|---|---|
| R01 | P1 verification | Phase 02 normalized duplicate detection, new CRM auto-return, historical file-transfer buyer snapshot and dealer document parity: early residuals not conclusively closed by later logs; inspect exact implementation, test before adding features | M08 |
| R02 | P1 guarded functionality | Phase 03 paid installment allocation-aware amendments, editing existing other charges, historical rate revisions were explicitly open; preserve payment guards and determine supported scope against owner requirements before implementing | M08 |
| R03 | P0 release evidence | Phase 04/05 real simultaneous MySQL writes, draft/hold ownership, receipt/refund/cancellation, proposal conversion exact one sale and hold release; sequential SQLite and owner screenshots not proof of concurrency | M07/M08 |
| R04 | P0 reconciliation | Historical A-14/A-15, P00-05 legacy receipt attribution, inactive CV review warnings, permanent dealer-account differences: read-only diagnosis; no inferred allocations or automatic financial repair | M06 |
| R05 | P1 client evidence | Phase 06 original booking stationery/template unavailable, physical scale/alignment, long schedules, office/customer copy and historical snapshot fidelity; client physical acceptance pending | M10 |
| R06 | P0 release evidence | Phase 07/08 concurrent CV reservation, recovery decrease/reversal, exact linked credit custody; Phase 10 verified CV reversal regression now passed, do not repeat solely for missing evidence already resolved | M07 |
| R07 | P1 regression | Phase 09 dedicated correction/withdrawal CRM hooks and call-log HTTP coverage not independently closed; check event uniqueness, actor/project scope, rollback | M08 |
| R08 | P1 performance | Phase 10 representative large dataset benchmark, payloads and lock contention; three loads per report as acceptance runbook, agree target before certification | M06 |
| R09 | P1 UI | Global remaining legacy page retrofit, SweetAlert2 and shared validation shake/one sound, AJAX and skeleton compliance required by AGENTS.md; use page-level matrix, not blanket claims | M02/M03/M04 |
| R10 | P0 security | Actual least-privilege role tests, route/menu parity, direct URL/forged request and project isolation for web/mobile, uploads/downloads; source contract alone insufficient | M05/M07 |
| R11 | P0 deployment | Full suite on isolated test DB, migration rehearsal on restored staging copy, backup/restore evidence, PHP/MySQL/config/storage/permissions/queue review, deployment rollback and smoke tests; no production writes during audit | M08/M09 |
| R12 | HOLD | Labour Payment CP browser acceptance, chart replacement, NOTICE_LETTERHEAD work explicitly on hold; notice tracker 5/192 verified and 187 review required at recorded baseline, not a new measurement. Resume only on owner authorization | outside active release scope |
| R13 | P1 evidence | Independent client acceptance and missing original requirements/template; reconcile against actual source when supplied, record exclusions and accepted limitations | M10 |

Phase 11 milestone order (owner authorized M01; remaining implementation follows milestone-by-milestone gates):
- P11-M01 requirements/backlog audit: delivered; scope limitations above.
- P11-M02 global UI modernization: inventory first-party pages by sidebar and routes (Definition: Projects/Sectors/Areas/Dealers/Accounts/Settings, stock/labour definitions; Daily Entries: online/cheque, CR/DR/BOR/BOP and other voucher series, approvals/drafts/JV/SV/CV/PPR/PP/EC/ECP; CRM: leads/work/approvals; Plot Management: inventory, sale, holds, drafts, proposals, print, eligibility/revisions; Employee: staff, tasks, attendance/payroll; Administration: users/roles/audit/landing/file manager; Reports: legacy finance/CRM/inventory/recovery and seven accepted Phase 10 pages; Correspondence hold respected). These are candidate groups from route/menu inspection, NOT all confirmed legacy or exhaustive. Inspect actual Blade/controllers and record per page modern/partial/legacy/hold, modal/actions and acceptance before changes. Reuse /admin/user and CR/DR shared components.
- P11-M03 global SweetAlert2: mandatory for confirmations and outcomes, shared dependency and fail-visible behavior, no native fallback for mutation, preserve inputs.
- P11-M04 global validation: client pre-confirmation and server 422 mapping, reveal hidden tabs, focus/shake, one sound per attempt, accessibility/reduced-motion/audio fallback. M02 touched pages must already meet M03/M04 applicable rules; later milestones close remaining cross-app coverage, not permission to defer touched-page defects.
- P11-M05 role/permission audit: role/action/project matrix, no blanket grants.
- P11-M06 integrity/performance: read-only reconciliation, indexes/query measurements, report benchmark, separately authorized repair only.
- P11-M07 security/concurrency: real MySQL independent sessions, stale requests/idempotency, web/mobile scope, uploads and authorization.
- P11-M08 combined system regression and residual feature review: resolve or explicitly agree exclusions for R01/R02; verify lifecycle, CRM, reporting and all touched UI. No unsupported financial changes.
- P11-M09 deployment readiness: staging migration/backup/restore, configuration and rollback rehearsal.
- P11-M10 owner/client acceptance: physical PDF/print, original requirements reconciliation, final evidence and approved exclusions.

M01 changes documentation only; no schema, permissions, financial records, release flags or application code changed. Next M02 starts with exact page inventory and targeted modernization batches; do not change held modules without authorization. All subsequent acceptance requires actual evidence.


## Owner-approved row actions and filter semantics (2026-12-07)
- Zero authorized/applicable actions: no fake action; one action: show its original compact direct button with accessible label; two or more: shared floating + speed-dial. Read-only history/details may remain available on processed records when authorized; never re-enable forbidden mutations to fill a cell.
- Choose column filter by semantic data origin, not number of unique values: reusable master/reference values and controlled enums (customer/dealer/name, plot, account, bank, status, type, transaction type, project, assigned user) use searchable checkbox multi-select with select/unselect all matching choices, indeterminate state, exact OR within a column and AND across columns. Choices come from authorized scoped rows or authorized reference endpoints. Default all; none means zero results; reset restores all. All table column filters apply immediately on checkbox/select/date change or text input (debounce remote requests where needed); never show Apply or Cancel buttons for filters. Keep the checkbox popup open during changes, preserve choice-list scroll and search, and close only on dismissal or explicit sort/clear. Search within checkbox choices narrows the options live without changing selection; free-text search filters rows live. Refresh results, totals and pagination without document reload; keep Clear and Reset filters. This rule applies to all new or touched listings, not mutation confirmation dialogs. Unique per-record/free-text fields (note, description, reference, cheque number, phone, amount) use text search only; dates retain date range. Keep sorting/clear and filtered full-result exports. Use the shared semantic filterKind resolver for recognized column labels; explicit data-filter="choices|text|date|none" (one value) overrides automatic detection. Unknown or ambiguous columns default to text; inspect their business meaning and annotate exceptions. Choice options must cover the full authorized result, not only the current page. Server-side adapters need equivalent multi-value query support before switching; retrofit untouched pages when reviewed. Cheque Report pilot committed; browser acceptance pending. Shared action change affects other pages and needs regression testing.


### P11-M02-B01 — Global UI inventory checkpoint (2026-12-07)
Owner approved shared-components + batch modernization. See [PHASE11_UI_INVENTORY.md](PHASE11_UI_INVENTORY.md), inventory commit 5e1e9ea0: non-truncated tree inventory 175 admin Blade files, 235 candidate route declaration lines, 17 direct template marker scans, six shared JS helpers and two CSS references. These are not unique page/compliance counts. B01 remains in progress (full route/controller/view mapping and remaining template classification pending due to connector call limits; no runtime/browser access). B02–B11 roadmap recorded; Phase 10 remains closed, P11-M01 delivered, P11-M02 active. Cheque Report now modernized at source with latest live filter fix awaiting browser acceptance. Next resume B01 inventory, not Phase 10 or a new milestone. No application code, schema, permission or financial changes in this checkpoint.


### P11-M02-B02 — Shared semantic filter pilot (2026-12-07)
Owner authorized central automatic filter detection and local testing. Implemented filterKind, choiceValues and matchesFilter in finance-voucher-components.js, integrated modern-account-directory.js and separate Projects/Areas/Sectors client adapters. Explicit override wins; unknown labels text; known date labels date; recognized masters/status choices; exact OR per column and AND across columns, none means zero, all clears selection, live input/change, no Apply/Cancel. Options derive from the full already-loaded authorized dataset. Existing server-side voucher/cheque/online and other independent adapters are not converted by this change; need scope-safe multi-value API or client adapter review. Shared JS cache version bumped; hard refresh local pages. Pure helper checks passed in isolated JS; executable node tests/js/shared-filter-contract.test.js committed at 06f84c89, local node/PHP/browser tests pending. B01 inventory remains partial; B02 filter slice delivered, not full shared component or global UI acceptance. No financial/schema/permission changes. Next: owner browser verification on Bankers Check Report, Users, account directories, Projects, Areas, Sectors, accepted report regression; then remaining adapters and inventory.


### P11-M02-B02 — Shared feedback, validation and skeleton slice (2026-12-07)
Owner requested global reuse of all UI rules, including validation, SweetAlert2 and skeletons. Central admin shell now loads local SweetAlert2, blueUiFeedback and blueValidationFeedback; session alert include skips redundant library load in this shell. Shared feedback offers confirmation, outcome, validation and safe server error handling; shared validation adds native constraints, Laravel field mapping, inline errors, enhanced dropdown marking, shake, one sound invocation per invalid attempt and first-field focus. Shared skeleton renderer now supplies voucher and directory body cells; directory begin/end supports failure restoration and shared overlapping placeholder lifetime. Export feedback uses shared alerts. modern-account-directory-owned create/edit/delete/held plot/user/permission AJAX forms now use validation, confirmation and outcome helpers, with duplicate submit lock and multipart support where previously used. JS syntax checked for five changed JS files and mocked confirmation/cancellation/outcome checks passed in isolated JS; actual local Laravel/browser tests pending. Other independent page handlers (including Projects, Areas, Sectors and finance voucher mutations) still need feedback/validation adapter migration; no blind global form interception. No controller, schema, permission or financial posting changes. B01 inventory and B02 overall remain partial; no full-project acceptance. Next: local pull/hard refresh, test shared directory mutations and report exports/loading, then migrate independent adapters and finish page inventory.


### P11-M02-B02 — Owner pilot verification and corrections (2026-12-07)
Owner terminal at ba3480af: ProjectDirectoryModernizationContractTest 4/74 PASS, shared filter contract 21 checks PASS; earlier 8842190d JS syntax, Blade cache, ChequeHistory 1/10, BookingFinancialLifecycleIntegration 8/963 and read-only posting audit eight projects clean. Owner confirms remaining requested browser checks pass only within tested page/feature scope, explicitly not whole-project compliance. Exceptions: Main/Party account invalid fields lack red border and below-field message; Dealer Name / Agency lacks choice popup. Fixed required account name attributes to match backend, central invalid border specificity and input-group wrapping, and shared semantic aliases Dealer Name / Agency, Permanent Account, CRM Account; regression cases added. Latest correction assets bumped at 4ec36396. Local retest pending; no financial/permission/schema changes. Independent adapters and remaining inventory still pending; do not close B02 or global rollout.


### P11-M02-B02/B03 — Definition editor shared feedback rollout (2026-12-07)
Owner approved corrected Main/Party account validation appearance after 10ada5b1 and requested continuing whole-project rollout. Projects, Sectors and Areas now use shared client validation before SweetAlert2 save confirmation, shared server field errors and outcome alerts, clear old feedback on editor open, and retain existing in-card shared skeleton refresh. Project conditional charge effective date remains required when charges change. Existing delete confirmation modals retained (no duplicate confirmation); delete failure uses shared safe error handling. No backend/schema/permission/financial changes. Three Blade inline JS sections passed syntax check with balanced Blade @json substitution; local Blade and browser verification pending. Latest application commit 48a2f39b. B02/B03 remain in progress; Dealer/other independent mutation handlers, shared layout and modal coverage, legacy pages and complete inventory still pending. Owner acceptance limited to previously tested scope.


### P11-M02-B03 — Definition rollout checkpoint (2026-12-07)
Owner confirmed Projects, Sectors and Areas 15/15 browser checks PASS (empty field presentation, shake/sound, save confirmation, add/edit AJAX skeleton, filters/pagination). This does not verify unrelated features or local tests. Next implementation: Dealer Add/Edit/status uses shared validation/confirmation/outcome and history skeleton; dealer multipart and conditional linking/NTN remain intact. Joint Account reassignment uses shared validation/confirmation and refresh; existing three-way Delete/Reassign/Cancel flow retained. Main Account Manage Types uses shared validation/save/delete feedback and skeleton. Latest application commit 708449ac. No controller/schema/permission or posting changes. Browser and local regression for these new changes pending; B03 remains open. Next review remaining Definition screens, specialized mutation paths and then Daily Entries/Finance. Global inventory and acceptance remain partial.


### P11-M02-B03 — scoped owner acceptance and Joint Account corrections (2026-12-07)
Owner confirms the latest requested checks pass except Joint Account create dropdown invalid red borders and Delete/Reassign/Cancel button spacing. Accepted browser baseline: Projects, Sectors, Areas (15/15 earlier); Dealer Definition (7/7 latest requested checks); Main Accounts Manage Types (5/5 latest requested checks); Main/Party Account validation layout previously approved. Joint Accounts remains targeted retest: invalid selection red border and alert button spacing; other requested behaviors accepted by owner. Owner states all remaining tests pass but no new terminal assertion counts supplied. Shared CSS now enforces enhanced Select2/Tom Select invalid border specificity and 8px SweetAlert2 action gap; Joint create and edit required selects mirror existing constraints. Asset cache bumped at d1487347. Do not repeat accepted page checks in routine batches unless impacted by later changes; final combined regression remains planned. B03 remains open for remaining Definition inventory and specialized flows. No financial, permission or schema changes. Next targeted Joint retest then remaining unaccepted screens.


### P11-M02-B03 — Joint filters and further Definition rollout (2026-12-07)
Owner approved Joint Account dropdown validation and alert button spacing after d22c881b; newly reported missing Head Account/Sub Head Account checkbox filters. Shared resolver now recognizes head/subhead aliases and plot Road/Sold/Facing categories; six new label checks passed in isolated JS and test file now expects 30 checks. Asset cache v8. Joint targeted filter acceptance pending. Add Plots: shared pre-submit validation/confirmation and required fields, edit load error feedback and description prefill added; existing redirect/map-tag write contract retained. NOT full UI compliance: PlotController update contains existing undefined $definitionLinks, and JSON write outcomes/in-card mutation refresh plus map workflow need dedicated review before acceptance. Departments/Designations/Categories: shared validation, confirmation, safe server field errors, duplicate submit protection, shared skeleton and AJAX refresh integrated; inline script syntax checked with Blade substitution. NOT full UI compliance: multi-card table filter/export/pagination/layout adaptation still required. Latest application commit e461a5b2. No financial, schema, permissions or controller changes. Previous accepted checks remain recorded; B03 stays open. Next finish Add Plots and Departments applicable UI checklist, then remaining Definition screens. Do not request full acceptance for these partially modernized pages yet.


### P11-M02-B03 — Plot CRUD and multi-table Definition completion candidate (2026-12-07)
Owner reported missing plots.amount SQL column and raw SQL alert; requested full AJAX and multi-table completion before acceptance. Active baseline plots DDL lacks amount; archived migration defined decimal(15,2). Added guarded forward-only restoration migration 2026_12_07_180000_restore_plot_amount_column.php preserving existing amounts. PlotController now supplies JSON validation and safe CRUD outcomes, logs exceptions, removes undefined retired definitionLinks, locks project-scoped unsold delete; original HTML fallback retained. Plot editor uses AJAX create/edit/delete, shared confirmation/validation and directory refresh, map tagging without page reload. Departments/Designations/Categories and history now mount independent shared multi-directory instances for filtering, sorting, exports, visibility, pagination/reset, skeleton refresh and scoped card layout. Source JS syntax checked for multi-directory; local PHP/Blade, actual database migration, AJAX/browser/export acceptance pending. Existing accepted pages unchanged; Joint filter retest not explicitly confirmed. Do not claim runtime acceptance until owner tests. Application head 489a3611. No financial posting logic changed. Next targeted acceptance of these two screens and Joint filters; remaining Definition screens still pending.


### P11-M02-B03 — Browser acceptance checkpoint (2026-12-07)
Owner reports 23/23 PASS at the latest delivered batch (1d6b5a88): Add Plots 10/10 (CRUD, validation, confirmation, AJAX/skeleton, filters, exports, pagination, visibility, map assignment, scrolling/actions); Departments 10/10 (add/edit, validation, confirmation, AJAX/skeleton, filters, independent pagination, exports, visibility, layout); Joint Accounts remaining filters 3/3. Mark these browser scopes accepted alongside previous accepted pages. Do not repeat routine acceptance unless materially affected. Terminal migration/test output not separately supplied. B03 remains active for remaining Definition screens; next batch System Settings, Cash & Bank Accounts and Voucher Settings, inspect all applicable rules before presenting for acceptance.


### P11-M02-B03 — Settings rollout checkpoint (2026-12-07)
Cash/bank accounts: shared validation/confirmation, semantic filters, exports, skeleton refresh, mapping errors and duplicate prevention. Information/contact and receipt switches: shared confirmation and safe field feedback, existing multipart upload preserved. Voucher display: shared prefix/availability confirmation, live semantic filters, exports, sorted paging and stale preview invalidation. Approval/reversal page: shared alert and validation feedback, local library, switch locking; specialized inline policy workflow retained. Attendance settings: main device/mapping form feedback and directory filters/exports integrated; specialized cloud actions, mapping delete confirmation and full skeleton coverage still need review. Three external JS files syntax checked; PHP/Blade and browser testing pending. Updated S1/S3/S4 source contracts. No controller, schema or posting changes. Do not mark entire settings batch accepted: standalone approval/reversal directory controls and remaining attendance specialized actions still outstanding. Previous accepted pages remain accepted.


### P11-M02-B03 — Settings acceptance and remaining controls (2026-12-07)
Owner reports all previous Settings browser tests pass at 5072e654. Terminal: SystemSetting 32 passed/2 failed (269 assertions), reversal contract 5 passed/3 failed (96 assertions), shared filters 30 checks passed. Updated stale source contracts for transactional staff mapping, encrypted credential wording and grouped reversal panels; retained guarded routes and financial assertions. Added standalone approval/reversal persisted-value checkbox filters, sorting, pagination, exports and visibility; attendance cloud confirmations, mapping deletion confirmation, safe errors and skeleton for mapping/cloud reads. Both changed inline scripts passed JS syntax checks (attendance Blade directives substituted). Latest application commit 40401c35. Previous browser scope accepted; only new controls require targeted verification. PHP tests and actual cloud/device operations not run remotely. No schema or posting changes. Remaining Definition inventory continues after targeted verification; do not mark unverified controls accepted.


### P11-M02-B03 — Labour and Stock definitions rollout (2026-12-07)
Owner confirmed Settings targeted browser acceptance 8/8 PASS (Voucher Approval/Reversal and Attendance Machine); preserve accepted scopes, do not repeat routine testing. Implemented Site List and Add Labour shared multi-directory filters/sort/export/visibility/pagination, modal-based create, shared validation/confirmation, AJAX save/edit and in-card skeleton; rate change refreshes listing without full document reload, existing rate calculation and held Labour Payment/CP untouched. Items and Parties now use shared multi-directory controls and create/edit validation, confirmation, AJAX, stable record IDs after sorting/paging, skeleton restoration, selection across pages; stock import/archive/status business rules retained. Bounded opt-in cursor reads on existing project-scoped items/parties endpoints cover more than the old 500-row cap while preserving default API behavior. New shared export excludes selection-checkbox columns. Application changes committed through e5459b29 plus Labour modal polish; changed JS blocks checked for syntax, full PHP/Blade and browser tests not executed here. Previous Settings terminal retest output not supplied. Four new screens require browser verification; specialized import/archive/status flows and large-dataset cursor behavior need targeted runtime checks. B03 remains active for Staff & Employees and Task Name/Repeat Settings; no migration or financial posting change. Do not claim complete project or batch acceptance until tests pass.


### P11-M02-B03 — Staff and recurrence directory checkpoint (2026-12-08)
Owner confirmed Stock Party mapping validation 6/6 browser PASS at 1fdad272; MultiFamilyPostingTest 17/17 (62 assertions), active posting audit clean across 8 projects. Record these scoped acceptances. Staff & Employees now uses shared semantic filters, full filtered exports, visibility, sorting, pagination/reset, shared confirmation and field validation, project-scoped JSON refresh with skeleton. Recurrence schedules now use shared directory controls over the complete authorized project query, canonical dates, shared create/edit/pause/resume confirmation and AJAX refresh. Staff employment terms and recurrence scheduling backend rules remain intact; no schema or posting changes. Application commits through ee63cf8b. JS syntax checked for new recurrence adapter and Staff inline block with Blade substitutions. Local PHP/Blade and browser acceptance pending. Earlier Labour/Stock unresolved regression failures and full workspace browser acceptance remain open; do not mark B03 closed until verified. Previously accepted scopes must not be retested routinely.

### P11-M02-B03 acceptance / B04 first implementation — 2026-12-08
Owner explicitly confirms 4/4 targeted browser PASS: Employee Task Management cell skeleton, Task Name & Repeat Settings cell skeleton, Add Labour and Site List viewport scrolling. Preserve prior accepted scopes; no routine repeat. B03 latest visual blockers resolved; outstanding terminal evidence (Staff attendance contract correction, SystemSetting/reversal reruns, Labour/Stock regression and specialized flows) and B01/B02 coverage remain open, not presumed passed. TaskRecurrence previously found no tests. B04 started with Daily Voucher Directory: server-rendered ten canonical cell skeleton rows before JS initialization, matching per-column widths for AJAX refresh, preserving conditional Approved By column, existing routes/actions and finance logic. Application commit 93f5740d. Blade/runtime/browser verification pending. Source inspection also identifies Payment Clearance as legacy top filters/Apply button and DataTables; dedicated conversion must preserve server-filtered summary semantics, authorized records, View/Print links and date/status/bank/customer/plot filters. Next: targeted Daily Voucher Directory initial/AJAX skeleton verification, then shared heading filter and feedback rollout for Payment Clearance and remaining voucher workspaces. Labour Payment CP, Notice/letterhead and chart replacement remain HOLD. No schema, financial posting or permission changes in this slice.

### P11-M02-B04 â€” Payment Clearance shared directory implementation (2026-12-08)
Owner-reported acceptance at locally tested commit `5a6e34a3`: targeted browser checks 4/4 PASS, Daily Voucher Directory browser checks PASS, Blade template cache PASS, shared filter contract checks 30/30 PASS, and `AttendanceMachineModalFlowContractTest` 3/3 PASS (39 assertions). These checks apply only to their reported scopes, not whole-project completion. Payment Clearance Register (`finance/payment-clearance`) was converted from top filters/DataTables to a shared AJAX directory: semantic heading filters, multi-value choices, date/text filters, canonical body-cell skeleton, shared export/column visibility, and shared pagination. Server-side summary cards still use the same project-scoped authorized ledger query; View/Print links remain. No schema, posting, approval or financial data changes. `FinancePermissionAuditFollowupContractTest` passed 5/5 (42 assertions), shared filter contract passed 30/30, PHP and JavaScript syntax passed, Blade cache passed, and `git diff --check` reported no whitespace errors. Implementation commits: `9f80785b`, `9279ba3c`. Browser acceptance for the new page is pending. Full source audit and other eligible pages remain in progress; Notice/Letterhead, Labour Payment CP and Chart Replacement remain HOLD.
Runtime route inventory was extended with `route:list`: 512 admin entries, 232 GET-capable entries, and 135 distinct GET handler URIs that return Blade views. Those include print/detail/editor endpoints; they are not eligible-page counts. Exact page totals and full per-page classification remain pending. The inventory names the known Finance screen families still requiring individual source traces. No whole-project completion is claimed.

### P11-M02-B04 — Draft Voucher and shared finance directory slice (2026-12-08)
`finance.voucher.draft` now uses the shared cell skeleton, shared semantic heading filters, filtered-result export/column visibility, shared bottom pagination and page-size selector, and the central finance table tokens. Draft edits, save-as-voucher, soft-delete, approval and rejection now use the shared SweetAlert2/validation adapters, JSON success, duplicate-submit locks and in-card refresh. The existing posting and permission workflows remain authoritative; non-AJAX response behavior is retained. The shared finance pager/token changes also reach JV, Commission and Extra Charge directory consumers, whose browser regression remains pending. Payment Clearance implementation and automated results remain tracked above; its browser acceptance is pending. Source checks passed: JS syntax, shared-filter checks 30/30, Draft/Extra skeleton contract 6/6 (59 assertions), two shared CV/table skeleton contracts 1/1 each (14 and 12 assertions), Payment Clearance permission contract 5/5 (42 assertions), Blade cache and whitespace check. The broader `FinanceApprovalWorkflowTest` still has access-fixture failures (403 where the test expects authorized views/redirects); this batch does not claim it passes. Draft remains PARTIAL: server-side field validation mapping and actual browser/audio/confirmation/no-reload acceptance are pending; old inline action handler source remains dormant after page adapter unbinding. Full source audit, page-by-page missing-rule classification, shared component inventory and remaining Daily Entries/Finance work are still pending. Notice/Letterhead, Labour Payment CP and Chart Replacement remain HOLD.

Shared finance AJAX table skeleton was also centralized: `financeVoucherFeedback.tableSkeleton` now uses `blueTableSkeleton.begin` directly in the table body, keeps headings/tools/footer in place and restores original rows when a request fails. Draft and Extra Charge initial skeletons use ten server-rendered cells per visible column; Extra Charge refresh excludes placeholders before DataTables reinitialization. `FinanceVoucherInitialSkeletonTest` passes 6/6 (59 assertions). Browser rendering and the other shared DataTables consumers remain pending. B01 additional source audit (2026-12-08): Daily Voucher Directory still exposes top quick search/page size and native prompt/alert/confirm on release/deactivate; the JV/CV fallback can submit a hidden native form; typed reversal lacks shared confirmation. Cheque Intake and Online Intake have page-local toast/Swal confirmation flows and do not consistently apply shared invalid-field shake/sound mapping. Extra Charge initial loading now uses canonical body-cell rows; legacy DataTables top search/export and local mutation feedback remain pending. These are source-confirmed gaps; browser acceptance remains pending. Shared central components now reused in the Draft slice: financeVoucherComponents heading filters/pager/page size, blueModernDirectoryTools export/visibility, blueUiFeedback, blueValidationFeedback, blueTableSkeleton, blueActionMenu. Draft's legacy inline event handlers are still duplicate source code but are unbound by the shared page adapter on mount. The route-to-view audit is still incomplete.

### P11-M02-B01 — Daily Voucher Directory follow-up (2026-12-08)
Daily Voucher release/deactivation/typed reversal now use shared confirmation/validation and AJAX, duplicate locks and in-card refresh. Removed top global search and moved page size plus Reset Filters to the footer. Checkbox filters now use `financeVoucherComponents.createFilter`, apply immediately and support zero results; JV/CV delete route-permission review remains. Browser acceptance pending.

Automated results: Daily Voucher source/lifecycle/revision/approval suite 20/20 (161 assertions); FinanceVoucherInitialSkeletonTest 6/6 (59 assertions); shared JS filter contract 30/30; PHP/JS syntax, Blade cache and diff check passed. NormalTypedCashReversalGateTest 1 pass/1 fail on an outdated source assertion. Payment Clearance browser acceptance remains pending. Broader source audit and B02/B03/B04 continue.

### P11-M02-B01 — Daily Voucher reversal contract correction (2026-12-08)
Corrected two stale assertions in `NormalTypedCashReversalGateTest` to match the current status label and reverse-eligibility guard. Production reversal behavior was not changed. `NormalTypedCashReversalGateTest` 2/2 (17 assertions) and Daily Voucher directory/revision contracts 9/9 (79 assertions) pass. Browser acceptance and Daily Voucher full directory compliance remain pending.

### P11-M02-B01 — Daily Voucher CV action permission alignment (2026-12-08)
Daily Voucher rows now offer commission draft delete only with `finance cv delete`, and posted typed commission void only with `finance cv reverse` plus an existing scoped typed source. The void request supplies the controller-required explicit reverse flag, reason, effective date and request key. Unsupported legacy posted CVs no longer expose the mutation. Directory status now reflects CV draft/posted state. No accounting posting, reversal, schema or permission rule changed. `DailyVoucherCommissionActionContractTest`, directory/revision tests and reversal gate: 12/12 (107 assertions); PHP syntax, Blade cache and whitespace checks passed. Browser acceptance pending. Full-result export, internal table scroll and modal/action acceptance remain pending.

### P11-M02-B01 — Daily Voucher shared full-result exports (2026-12-08)
Connected Daily Voucher to the shared `blueModernDirectoryTools` toolbar, retaining Copy/CSV/Excel/PDF/Print and column visibility. Exports request every matching/sorted row in 100-row AJAX pages using the same authorized query parameters. Since the controller bounds full candidate evaluation at 5,000 rows, exports are explicitly stopped at that boundary to avoid incomplete files. Targeted directory/revision/commission action tests pass 10/10 (90 assertions); Blade cache and `git diff --check` pass. Browser export/filter/visibility checks pending; card-only scrolling and full action/modal acceptance remain outstanding.

### P11-M02-B01 — Cheque Intake shared feedback adapter (2026-12-08)
Cheque create, withdrawal, bank action and finalization now use shared confirmation/outcome/validation adapters; the page's duplicate SweetAlert CDN and toastr integration were removed. Extended `blueUiFeedback` with a confirmed textarea prompt; shared validation marks its client-side errors and plays one tone. Client and 422 field errors for native/enhanced form fields use `blueValidationFeedback`. Prompt reason server errors cannot yet restore/mark the SweetAlert input and remain tracked. Top filters, exports, column visibility, card scroll and linked-correction integration are not complete. No controller, permission, cascade, posting, schema or data changes.

Automated: `ChequeIntakeSharedFeedbackContractTest` 2/2 (16 assertions); shared JS syntax, Blade cache and `git diff --check` passed. Browser acceptance pending. Online Intake is next; full route-to-view inventory and B02–B04 continue.

### P11-M02-B01 — Online Intake shared feedback adapter (2026-12-08)
Online create/replacement, withdrawal and bank verification now use shared SweetAlert2 confirmation/outcome and shared field validation. Client and 422 validation errors mark native and TomSelect fields through `blueValidationFeedback`. Added pre-confirm locks; cancel makes no mutation request. Removed page-local SweetAlert CDN. No controller, permission, cascade, posting, schema or data changes. Remaining source gaps: top filter/search toolbar, heading filters, export/visibility and internal card scroll; prompted withdrawal reason cannot be restored/marked if its server returns 422; browser verification for audio, modal retention, no-reload and permission variants is pending.

Automated: Online/cheque feedback contracts 3/3 (25 assertions); Daily Voucher source contract 6/6 within combined targeted run; shared feedback JS syntax, Blade cache and `git diff --check` passed. Browser acceptance pending. Next tracker target: Extra Charge; remaining finance/Daily Entries, SweetAlert coverage and B02–B04 continue.

### P11-M02-B01 — Extra Charge mutation feedback (2026-12-08)
Extra Charge cash EC/ECP edit/delete, balanced two-leg approval and legacy approve/reject now use shared SweetAlert2 confirmation, outcome and validation adapters before their existing AJAX endpoints. Named fields map server 422 errors through shared validation; confirmation and request locks prevent duplicates. Replaced page-local SweetAlert/toastr behavior on touched actions and direct Bootstrap modal construction with the jQuery adapter. No posting rules, routes, permissions, schema or data changes. DataTables search/export and the page's unrelated booking/deposit forms remain pending.

Automated: `ExtraChargeSharedFeedbackContractTest` + `FinanceVoucherInitialSkeletonTest` 8/8 (71 assertions), Blade cache, shared helper JS syntax and `git diff --check` passed. Browser acceptance pending. Next target: Finance & Daily Entries tracker gaps; overall source audit and B02–B04 remain active.
### P11-M02-B01 — Shared withdrawal prompt 422 retry (2026-12-08)
Extended `blueUiFeedback.prompt` with an optional pre-confirm request hook. Cheque and Online withdrawal requests now stay inside the shared prompt; Laravel 422 retains the reason, marks the actual prompt field and shows the server message inline, while correction clears invalid styling. Success closes the prompt and reports success; cancellation makes no request. No controller, route, permission, cascade, posting or schema changes. `ChequeIntakeSharedFeedbackContractTest` and `OnlineIntakeSharedFeedbackContractTest`: 3/3 (29 assertions); shared helper `node --check`, Blade cache and `git diff --check` pass. Browser acceptance pending.
### P11-M02-B01 — Extra Charge shared directory tools (2026-12-08)
Extra Charge now uses semantic heading filters (Date range; Customer/Plot/Type/Approve choices; text for reference/details/amounts; no filter on sequence/actions) and the shared filtered-result export/column-visibility toolbar. The DataTables choice adapter now loads options across all rows rather than only the current pagination page; this shared correction also applies to its other scoped consumers. Existing DataTables filtering/order remains the source for full-result exports. No controller/posting/permission/schema changes. `ExtraChargeSharedDirectoryToolsContractTest` and `test_shared_datatable_heading_filters_and_bottom_page_size_contract`: 2/2 (15 assertions); shared JS contract 30 checks, both JS syntax checks, Blade cache and whitespace checks pass. The broader `FinanceVoucherUnifiedComponentsTest` class has 7 failures among 29 due existing assertions expecting retired database guard/schema and unrelated older source expressions; the directly relevant heading-filter contract passes. Browser acceptance and card-only scroll/modal coverage pending.
Extra Charge now also uses the shared `fvd-fit-viewport` contract with a scoped flex path through the listing card and internal table scroll, leaving the heading and bottom pager in place. CSS is scoped to `.bm-modern-extra`; the page class and asset version were updated. Migrated Extra off the competing legacy DataTables popover registration, leaving the CV and Draft consumers on that adapter pending their own scoped conversion. Updated stale direct-source contracts to assert this shared integration. Targeted filter/export, shared-adapter, CR visual and canonical design tests: 6/6 (53 assertions); relevant JS syntax and `git diff --check` pass. The broader `FinanceVoucherUnifiedComponentsTest` class still has 7 unrelated retired-source/architecture assertion failures noted above. Browser viewport acceptance pending.
### P11-M02-B01 — Extra Charge shared Save and collection feedback (2026-12-08)
Migrated Charge Type, New Extra Charge, and payment collection form writes to the shared pre-submit validation, SweetAlert2 confirmation and success/error adapters. Removed the competing Bootstrap confirmation modal. Cancel and validation failure make no request; server 422 retains the open editor values and maps actual fields; successful server response closes the editor and refreshes the table by AJAX. Endpoints, permissions, account checks and posting rules are unchanged. `ExtraChargeSharedFeedbackContractTest`, `ExtraChargeSharedDirectoryToolsContractTest`, and `FinanceVoucherInitialSkeletonTest`: 10/10 (90 assertions); header JS syntax, Blade cache and `git diff --check` pass. Browser validation/audio/confirmation acceptance pending.
### P11-M02-B01 — Cheque and Online intake shared exports (2026-12-08)
Added the shared Copy/CSV/Excel/PDF/Print and column-visibility toolbar to Cheque and Online Intake. Each export requests all rows through its existing filtered, selected-project data endpoint in 100-row pages; above 5,000 matching rows, shared feedback blocks export and asks for narrower filters. Slip/Proof and Actions columns are marked for exclusion from files. This shared exporter change adds explicit `data-export="exclude"` support. No controller, finance query, permission or workflow changes. `BankIntakeSharedExportContractTest` plus Cheque/Online shared-feedback contracts: 4/4 (40 assertions); shared exporter `node --check`, Blade cache and `git diff --check` pass. Browser export acceptance pending. Existing top search/filter controls and heading-filter migration remain open.
### P11-M02-B01 — Voucher Approval Dashboard shared feedback (2026-12-08)
The Finance approvals page now renders cell skeletons for the pending queue and read-only history on initial navigation. Its Refresh and pagination controls fetch HTML fragments by jQuery AJAX; approve/reject no longer reloads the document. Decisions now use the installed shared SweetAlert2 confirmation/outcome and shared reason field validation/422 mapping. The page-local SweetAlert CDN/direct stack was removed. No controller, authorization, approval, posting or schema changes. `VoucherApprovalSharedFeedbackContractTest` passes 1/1 (9 assertions); Blade cache, extracted inline-script `node --check` and `git diff --check` pass. Browser queue refresh and approval acceptance pending. The paired-card visual/internal-scroll layout remains page-specific and needs browser review.
### P11-M02-B01 — Finance Change Approval shared actions (2026-12-08)
Finance Change Approvals now uses the master SweetAlert2 helper for approve/reject confirmation and outcomes. Per-row duplicate action is disabled while confirmation/request is active; cancel sends no request; success removes only the processed authorized row with DataTables and retains the current page. Removed local SweetAlert CDN/direct stack and connected shared action speed-dial. Controller guard, route and finance data rules are unchanged. Targeted source contract, Blade cache and inline JS syntax pending in this batch; browser verification pending. DataTables toolbar/skeleton/card scrolling remain open.

### P11-M02-B02 — Booking Proposal shared mutation feedback (2026-12-08)
Booking Proposal create/update editor, lifecycle transitions and conversion now validate through the shared validation adapter, confirm through shared SweetAlert2 before mutation, lock duplicate submits, and show shared success/error feedback. Laravel 422 fields are mapped to inputs with the common error styling, shake and one validation tone; the editor remains open with values retained on failure. Cancel releases the submission lock without sending a request. Existing routes, booking lifecycle/conversion guards, permissions and AJAX refresh are unchanged. `BookingProposalBladeSyntaxTest`: 5/5 (28 assertions); proposal editor JS syntax, Blade cache and `git diff --check` pass. Browser acceptance (cancel/no request, confirmation, 422 mapping/audio, no reload and permission variants) pending. The editor's modal visual review, proposal listing filter/export/scroll compliance, and route-to-view inventory classification remain open.

### P11-M02-B04 — Journal Voucher reversal feedback (2026-12-08)
Journal Voucher reversal / Sales Voucher delete now validates required date and reason with `blueValidationFeedback`, asks for shared SweetAlert2 confirmation before sending the existing AJAX request, locks duplicate submits and releases the lock on cancellation. Laravel 422 errors remain in the modal and map onto inputs; confirmed server success closes the modal, reports success and refreshes the current table page. Existing endpoint, request key, lifecycle/reversal rules, permissions and financial posting behavior are unchanged. `DailyVoucherDrActionAndFilterContractTest`: 7/7 (62 assertions); Blade cache and `git diff --check` pass. Browser confirmation/cancel/no-request, 422 retention/audio, permission and no-reload checks pending. The register still has a custom filter popover with Apply/Cancel and the create/edit iframe editor's own action feedback needs scoped review; page-level export/visibility and the full admin-list design contract remain open.

Execution workflow update: `AGENTS.md` now requires tracker-led continuation from the last confirmed checkpoint, page-by-page missing-rule capture, targeted verification and commits when requested, while preserving pending browser acceptance and continuing independent work around blockers. This is a process instruction only; project inventory remains partial.

### Phase 11 — resumed after Codex usage limit (2026-12-08)
Remote baseline `595c34a5` was verified after owner push. It contains 37 changed files (the interrupted IDE display was not a final test report). Source changes include JV/SV and CV register exports, shared cell skeletons and editor/action feedback; Daily Voucher filter/feedback adapters; bank transfer and plot receipt/purchase skeletons, filters, exports and mutation feedback; CRM Leads and Draft Booking workflow feedback; shared filter, validation, export and alert changes. Do not repeat these migrations without a confirmed remaining gap. Final Codex test output and browser acceptance were not supplied. Earlier recorded reversal-gate correction passes 2/2 and CV permission alignment was recorded; old tracker entries describing those as outstanding are historical, not current blockers.

Continuation commits: Roles `1adca4dc` replaces page-local initial skeleton, Apply popup and archive modal with canonical skeleton, shared live column filters, filtered exports/visibility, shared validation and confirmation/outcome, footer page size and in-card refresh. Finance Change Approvals `881a2f77` adds shared initial cells, headings, pager, filtered exports/visibility, scroll layout, accessible details close and re-enables failed mutation buttons. Activity Audit `79b641b4` / `deb43c24` preserves name/ID and route/path searches through headings; uses shared skeleton, footer page size/reset, safe error feedback and existing authorized read endpoint for exports (displayed columns only; maximum 5,000 matching rows; abort on count mismatch). Permissions `6affab41` / `16150d9a` uses canonical initial cells, required field validation, safe detail feedback and single shared delete confirmation; triggerHandler prevents native unconfirmed form submission. Shared directory adapter `37cf24d8` differentiates Save/Update/Delete/Release button wording and confirms permission refresh before the existing authorized request. These are source implementation changes, not browser acceptance. Inline JS and shared adapter parse checks passed in the remote editing environment with Blade expressions substituted where necessary. PHP runtime, Blade cache, permission variants, affected directory regression and actual browser verification pending. No finance posting, permission grants, authorization routes, schema or production data changes were made in this continuation.

Next gap-only groups: Cheque/Online remaining active heading filters and feedback/scroll review; CRM Start Work and CRM Leads Report; remaining booking/dealer operations; employee attendance/payroll, operational stock/labour, remaining administrative screens and reports. Reconcile current source against the updated shared components, not stale historical tracker entries. Retain accepted scopes. Full route-to-view classification and final global shared-style audit remain partial. HOLD scopes unchanged.

### Phase 11 — consolidated Batch 1 gap closure (2026-12-08)
Owner's local verification of baseline `cfab8b9e`: fast-forward pull, optimize clear, Blade cache, modern-account-directory JS syntax and shared filter contracts 30/30 PASS. Browser acceptance was not supplied for that baseline. Treat the 21 previously tracked workspaces as the Batch 1 scope, not as 21 independent redesigns.

Implemented the six previously identified page gaps: Booking Proposals `6c50c6b3` and Draft Bookings `1beeb2a6` now use canonical initial skeleton partial; Draft Bookings also uses shared success feedback. CRM Leads `29149819` no longer loads validation twice. Cheque `0ad294f2` and Online `6baebf1d` use matching canonical initial/AJAX cell skeletons. Their existing shared heading adapter now renders live categorical checkbox choices, including clear-all/zero results and voucher completion Not Ready, with date-range validation (`074a6a8f`). Validated read-only controller filter additions `e0bb2f75` and `9ea5cf0a` apply choices before full filtered-set KPIs, pagination and export requests, preserving existing scalar filters and project scope. Bank/party text-search fields keep their existing server query contract. No posting, allocation, approval authority or schema changes.

Draft Voucher legacy duplicate detail/approve/reject and update handlers removed (`a48cbf3d`, `a08e86ea`); shared adapter owns confirmation, duplicate decision locks and AJAX outcomes (`04be1414`). Cache version updated (`af1f1314`). Submitter-specific posting URL (`092bb6b8`, `7248e9ed`) prevents a cancelled Save as Voucher attempt from changing the next Update destination. New source regression test `7c3f849a` covers these integration contracts. Both changed standalone JS files parsed successfully in the remote editor. PHP runtime, Blade cache, new regression test and actual browser outcomes must be verified locally; no PASS fabricated.

Batch 1 known-gap implementation: delivered. Final compliance/acceptance: pending. The other 15 workspaces retain their previously implemented code and require consolidated targeted verification, not automatic redesign: Daily Voucher Directory, Payment Clearance, JV, SV, CV, Bank Deposit, Bank Withdrawal, Plot Receive, Plot Purchase, Extra Charge, Voucher Approvals, Finance Change Approvals, Roles, Permissions and Activity Audit. Browser checks must exercise initial/refresh skeletons, live filters/reset including empty selection, footer/pagination, filtered exports, shared validation/confirmation/cancel/outcome/no-reload, permission variants and draft cancellation routing. If actual gaps emerge, fix only those gaps. Batch 2 remaining audit targets and HOLD scopes unchanged.

### Daily Entries acceptance and CRM / Plot continuation (2026-12-08)
Owner reports all latest Daily Entries browser retests passed at baseline 8d71af13. Blade cache and 30 shared filter checks passed locally. Earlier BookingDraftEditorContractTest and ChequeIntakeSharedFeedbackContractTest source assertions failed; do not mark them passed without rerun. Owner clarified exports are existing-feature-only, Rows/Reset placement preserved, validation before confirmation, corrected fields clear immediately, valid confirmation silent.
CRM / Plot source rollout: lead approvals f7e73612, call log 06344ba6, commission policy 12e6285b, agreement revisions aca0cb45, plot sales 0f3abf46, canonical skeletons 049ab006/52eba6c6/d3840c03/9700cab8, booking edit 1ddb8a89, new booking 0c556874, file transfer 6e36f911. Browser and Laravel regression pending. Remaining confirmed work: CRM Leads Report legacy directory/forms, booking modal bridge shared server validation, full existing-export parity audit, Inventory and Customer Report compliance, remaining direct action feedback in Plot Sales, outstanding contract failures. Do not declare this batch fully accepted. Existing All Leads, proposals, draft bookings retain prior implementation pending targeted verification.

### Phase 11 — current acceptance and remaining report handoff (2026-12-08)
This checkpoint supersedes older status summaries; historical entries are retained for evidence.
- Owner browser acceptance: Daily Entries tested scope; All Leads, Lead Approvals, Hold Plots, Plot Sales filters, New/Draft Booking validation, Booking Proposals, Dealer Commission Eligibility/Revisions/Policy, File Transfer (including single customer field); Stock module; Administration and Definitions (do not redesign); Employee/Labour latest visual corrections received positive feedback, not a complete per-page regression. Start Work validation passed; design acceptance was not explicit.
- Reports: Cheque Report passed; Cheque History modal sidebar correction accepted; Project Recovery first-paint/loaded summary layout conflict removed in 50bcc819/1f6db628 and accepted by owner. CRM Leads Report compact scope/title delivered, explicit acceptance pending.
- Current source delivery: Party Wise / Head Wise / Account Type Balance reuse canonical heading renderer and initial skeleton (659f3a5e, 5da5b72e, 2a860c00, 30181a13, 2639a896); Cash Book shared heading filters/pager/skeleton binding (9d6aad5e), retain ledger order; Party Ledger parameter form, Customer Report parameter form, Trial Balance parameter form shared validation (95f3c7d4, a32af8e3, 7567c9e7); read-only Labour Attendance History filters/layout (b80f9060); Labour report query refresh skeleton (7c911d43). Existing exports retained; no new export features. Plot Inventory is an existing chart dashboard, not a table directory; Chart Replacement HOLD remains. Agent Report template is effectively empty and no agent-report route was found by literal route search; do not invent a report or declare full route audit complete.
- Remaining: local runtime/browser checks of new report changes; Cash Book layout/date handling and existing running balance/totals regression (no accounting changes without dedicated verification); Party Ledger result and Trial Balance grouped printable output compliance; Customer Report output variants; Labour report column filters/layout where compatible with total rows and payment inputs; confirm active Agent Report usage; global route-to-view inventory, historical export parity, common CSS/JS duplication and final regression. No claim of full application completion or exact eligible-page count. Earlier failed BookingDraftEditorContractTest and ChequeIntakeSharedFeedbackContractTest require rerun. HOLD: Notice/Letterhead, Labour Payment CP workflow, Chart Replacement. Preserve existing authorization, calculation, posting and project scope.
- Global UI contract: components own styles and behavior; register page-specific column semantics only. Validate before confirmation; corrected values clear errors; no valid-confirmation error tone; keep initial and loaded layout identical; existing export features and Rows/Reset placement only; internal scrolling and visible pager. Avoid adding conflicting CSS overrides; test initial and initialized states. Do not reopen accepted pages without a confirmed regression.
- Verification in this continuation: standalone finance-report-modern.js parsed successfully in remote editor; full PHP/Blade/JS contracts and actual browser tests were not executed here. Next run local checks and record results against commit. Phase 11 remains OPEN.

### Reports browser feedback correction (2026-12-08)
Owner accepted Party Ledger, Trial Balance, Customer Report and Plot Inventory; preserve these scopes. Party Wise and Head Wise slow loading and weak borders, Account Type Balance load error, Cash Book legacy layout reported. Removed unused initial ledger hydration and skipped voucher display resolution for aggregate queries (758e6c7b, 74ced949); retained missing account types as Pending without omitting amounts (97d39e69); shared report CSS and Cash Book layout/date popup updated (af440f5c, 33d402c2, d3bd57aa, 1ad290ca). Actual response times, account type endpoint status and layout require local retest. Labour History is /admin/labour/{id}; reports are Site Voucher and Labour Payment tabs at /admin/labours. No standalone report menu routes. HOLD payment workflow remains unchanged.

### Labour report visual correction — 2026-12-08
Owner reported remaining reports working fine except Site Voucher and Person Wise Report visual compliance. Commit f61f02e8 connects both labour report tabs to existing labour directory styling and measured viewport sizing, compacts query/action controls, and preserves existing print, week, contractor, voucher and payment workflows. No new export controls or financial changes. Browser acceptance pending for these two tabs; shared heading filter and pagination coverage for their specialized tables remains unverified. Phase 11 final centralization and regression remain open.


### Labour report and Contractors tab — 2026-12-09
Owner requested Site Voucher and Person Wise heading filters/sorting, pagination/reset, one compact week/action toolbar, removal of top site/name search, existing Print only, and integrated Contractors tab with shared modal CRUD/status feedback. Implemented opt-in shared multi-directory behavior for no exports, fixed summary rows, retained payment inputs, site selection from the heading, scoped refresh skeleton and existing contractor permission/ledger/account safeguards. No accounting calculation, posting service, schema or HOLD workflow changes. Source checks only; PHP, Blade, browser acceptance and shared adapter consumer regression pending. Site selection requires exactly one unambiguous active site; print and voucher generation require that scope. Other accepted pages untouched.

- Follow-up hardening: numeric sorting handles signed/decimal display values; Blade JSON precomputes site data; contractor account uses existing enhanced selection and server 422 field mapping; duplicate payment UI lock and all-page amount confirmation retain existing posting payload. Person print applies the filtered/sorted authorized row IDs and server-calculated totals; no new exports. Local Laravel/browser and payment runtime tests remain pending.


### Labour UI feedback correction — 2026-12-09
Owner screenshots: duplicate visual border on contractor account TomSelect, text instead of checkbox Name filters, and underfilled report toolbars. Reused canonical finance modal select chrome, scoped invalid styling to the inner control, switched Person/Contractor Name and Site detail Labour to shared choices, and let week/contractor controls grow across the available row. Also restricted all-site voucher listing to the two existing labour posting description prefixes after screenshot showed unrelated booking JVs; display strips contractor suffix and uses the linked site where available. No posting, permissions or schema changes. Inline JS parse and source assertions only; local PHP/Blade/browser verification pending.


### Attendance matrix layout and tooltip correction — 2026-12-09
Owner screenshot showed fixed 153px day columns leaving unused right-side space, short card, and an empty dark tooltip. Attendance now uses seven equal responsive day tracks, matched row heights, a viewport-sized card and synchronized internal scrolling. The old CSS pseudo-tooltip displayed padding even with an empty site name; only nonempty site names now use the existing floating text tooltip, including after marking attendance. Attendance logic, totals, permissions and other tabs unchanged. Source/JS syntax checks only; browser verification pending.


### Labour DR approval and Site Voucher selection correction — 2026-12-09
Owner observed Labour-created DR-6/DR-7 posted despite DR approval ON, whereas direct DR-8 remained pending. Active legacy labour controller now uses central DR approval submission and DR display identity, preserving CP accounting source compatibility. Pending source, ledger and worker members inactive in one transaction; approval validates exact worker membership and amount, activates worker rows with the existing ledger decision, rejection retains inactive evidence. Generic cash edits/deletes blocked for labour-owned rows; Labour History remains the source-specific correction workflow. Direct Labour History amount edits fail closed while DR approval policy is enabled until approval-aware correction is implemented (existing logical delete remains separate). Site filter default all-selected with exactly one visible unambiguous active site now synchronizes the hidden site scope; multiple/empty explicit selections still require resolution. Status cells use inner badges rather than applying tag geometry to the table cell. No migration or historical voucher rewriting. Existing DR-6/DR-7 not automatically altered. Added isolated membership posting-state regression; local test execution, approval ON/OFF, approve/reject, member balances and browser acceptance pending. Phase 11 remains owner-closed.


### Site Voucher detail validation correction — 2026-12-09
Owner confirmed Labour DR approval and Site Voucher design/selection corrected; Create Voucher failed because the report's formatted wage strings (e.g. 1,800) were passed unchanged into numeric detail validation. Separate the machine payload from the rendered report, removing grouping separators from server-generated numeric fields and ensuring a JSON list. Existing createVoucher validation, locked attendance amount comparison, project/site/account checks, posting and duplicate protection unchanged. Added a pure payload regression; runtime test and browser acceptance pending. No migration.


### Voucher Approval Dashboard card redesign — 2026-12-09
Owner approved compact type-grouped dashboard mockup. Pending counts are computed from the full existing authorized project/assignee query, with independent server pagination (10 per family) and only nonempty types shown. Summary shows total pending, assigned-to-me pending and active pending types. Voucher details and audit tables now live outside summary tables, preventing nested table rows being copied into the wrong columns by broad tbody selectors. Existing detail partial, authorization, decision endpoints, shared SweetAlert2/validation, bank corrections and AJAX refresh retained. No posting or schema changes. Recent history remains last 50 decisions. UI uses actual data, not mockup values. JS syntax/source assertions passed; PHP/Blade/browser acceptance pending. Phase 11 remains closed.


### Voucher Approval Dashboard sizing correction — 2026-12-09
Owner screenshot showed narrow voucher cards wrapping names/dates and clipped History action. Increased card grid minimum to 520px (responsive) and maximum to 660px; pending table keeps values on one line with local overflow for long names or narrow screens. Both details actions now use accessible compact eye icons; History table uses explicit responsive column sizing with a fixed action column and wraps long reasons. Existing modal, AJAX, authorization and financial behavior unchanged. Source/JS syntax checks passed; browser visual verification pending. Phase 11 remains closed.


### Voucher Approval compact workspace — 2026-12-09
Removed descriptive banner/subtitle per owner, moved live counters to header center and permission-gated bank corrections beside settings. Compact card headings, table rows and footer; bounded pending/history panels with internal scrolling, preserving readable card widths and existing AJAX/modal actions. Source and inline JS syntax checked; browser sizing pending. No finance changes.


### Voucher Approval widget expansion and full-height cards — 2026-12-09
Owner requested equal expanding header widgets between title/actions and full-height pending cards. Header summary now distributes all remaining width across three equal tracks, with larger icons and counts. Pending grid rows fill the available panel height; each voucher card has an independently scrollable table body with fixed header/footer, and additional card rows can be reached via grid scrolling. Responsive narrow/short viewport fallback retained. Existing widths, AJAX, pagination, approvals and financial behavior unchanged. Inline JavaScript syntax checked; browser visual verification pending.


### Fresh database preparation — initial access seeders
Owner accepted Labour Voucher HOLD as complete; Chart Replacement and Notice/Letterhead remain HOLD. New database will restore CRM only, not historical financial postings. Recorded source inventory: 13,396 leads (5 without project), 53,405 works, 13,380 assignments, 156 CRM approval requests (114 pending); exclude 3 ledger requests. Preserve required project/area/zone and historical user identity mappings; do not restore old password hashes or grants. Reconcile customer flags and unresolved project references separately.

Initial access seeder batch: preserve the 97 supplied legacy permission names, existing base seeder names and literal web-route permissions; migration-installed grants remain intact. Seed nine existing role names, sync all currently registered web permissions to superadmin only, leave new ordinary roles empty and preserve existing ordinary grants on rerun. Existing Gate bypass and role edit/delete guards unchanged. Bootstrap only the initial superadmin with explicitly configured BLUEPOS_BOOTSTRAP_ADMIN_EMAIL and BLUEPOS_BOOTSTRAP_ADMIN_PASSWORD (16–72 bytes; use a unique generated secret); no default credentials or additional login accounts. Do not commit secrets; configure only for initial setup and remove afterward. Existing-user database without a superadmin fails closed. No current database changes.

This is a partial initialization batch: complete migration/permission parity, fresh database login/project selection, future physical permission sync, last-superadmin protection, account seeder integration and CRM restore utility remain pending. The existing chart config already matches the PDF (6 categories, 29 heads, 12 children); existing project service installs mappings plus system accounts. Other legacy seeders are not yet rerun-safe. Do not run full DatabaseSeeder on existing data. Runtime verification pending on isolated database.


### Fresh database preparation — current permission snapshot
Owner supplied the current local permissions export: 521 unique names, all web guard. Replaced the interim 159-name baseline with the exact 521-name snapshot; all previous baseline names are retained. FirstOrCreate preserves migration-installed permissions and grants, and RoleSeeder synchronizes the superadmin with all registered web permissions. No current database mutation. Source parity checked against the supplied export; isolated migration/seed runtime, final database count, and superadmin grant verification remain pending. Future permissions can increase the count; no permission deletion or hard count cap.


### Fresh database preparation — default accounting masters
Replaced hard-coded legacy five-category ID writes in AccountTypeSeeder with the existing DefaultChartOfAccountsService shared master installation. DatabaseSeeder already calls AccountTypeSeeder after UserSeeder. The new installMasters entry point seeds the approved PDF six categories, 29 heads, 12 children plus three internal heads and four internal children (32/16 total), using stable default codes and preserving edited names. It creates no project mappings or ledger entries; existing installForProject remains the project-scoped path with the same definitions. No dummy project, schema change or financial transaction. Added isolated in-memory test for counts, zero mappings and rename-safe rerun. Source checks only; PHP runtime tests and full fresh migration remain pending. Account delete protection and runtime project mapping verification are next. Do not run full DatabaseSeeder against current database.


### Fresh database preparation — default account protection
Verified existing global category delete denial and unconditional main/child master delete denial. Closed remaining generic mapping delete/reassignment gap using existing AccountMappingHistoryGuard: exact configured head/child pairs identified by stable default codes, including system pairs, cannot be removed or reassigned even without history; unrelated custom mappings still use existing financial/configuration history protections. Existing project-scoped locking retained. Seeded default child edits no longer require a fabricated phone number; custom party validation unchanged. No UI geometry, schema or posting changes. Added isolated SQLite guard regression for renamed identities, two projects and custom mappings. Source reviewed; PHP execution, browser and full project mapping tests pending. This protects application mapping mutation paths using the existing guard, not arbitrary direct SQL. CRM restore utility and isolated full migration/seed remain next.


### Fresh database preparation — Super Admin security
User management store/update/status/delete now serialize on the canonical web superadmin role before locking target users; non-superadmins cannot create or modify privileged accounts, and removal/deactivation/demotion of the last active superadmin is rejected with 409. Existing protected role edit/delete retained; reserved role aliases cannot be created or assigned by renaming. Role and permission mutation endpoints require Super Admin, regardless of ordinary grants. New permissions created via the permission controller or module reload synchronize all active web grants to Super Admin in the same transaction. Initial bootstrap explicitly creates an active user and refuses existing-user databases without an active superadmin. Existing Gate bypass retained; direct migration inserts still require RoleSeeder sync for physical grants (no automatic migration hook). No schema or UI change. Added non-superadmin endpoint denial test; actual Laravel runtime, last-admin concurrency, login and migration grant tests pending. Existing user/role grants untouched by commit. Separate general auth audit (including legacy API inactive-user handling) remains outside this batch.


### Bootstrap password length adjustment
Owner requested reducing initial Super Admin password minimum from 16 to 8 bytes. Maximum remains 72 bytes to avoid bcrypt truncation; secure hashing and explicit credentials remain unchanged. No database mutation. Runtime verification pending.


### Fresh bootstrap project foreign key repair
Fresh migration and first 521 permissions / nine roles succeeded locally; UserSeeder failed because legacy users.project_id is NOT NULL DEFAULT 1 with an FK and no projects exist yet. Add a forward migration permitting NULL with no default project, retaining the FK for all non-null values; initial global Super Admin explicitly has no project until CRM projects are restored. Existing ordinary user-management project requirements remain. No dummy projects or FK disabling. Road and Facing seeders now reference the actual active Super Admin rather than nonexistent user 1 (fresh users auto-increment starts above 1). Rollback refuses unassigned users or missing legacy default project. MySQL runtime migration/seed and login after CRM project restore pending; no data modified by commit.


## Correspondence resume — Batch 03 (2026-12-09)
Owner authorizes Batch 03 while Batch 01 historical reconciliation remains HOLD pending fresh-database decision and Batch 02 remains HOLD pending client confirmation whether sectors are blocks. Added four notice types in existing compose flow: Payment Notice, First Notice, Final Warning for verified financial audiences; General Circular only in existing general audience mode. Server validates mode/category, defaults omitted category for backwards compatibility, preserves legacy default request hashes and binds nondefault category to replay identity. Existing category column, register exact filter, detail and export reused; no existing notice relabeling, schema or finance changes. Category change invalidates preview; generation locks selector. Added focused category/replay and scoped filter/export regression cases. Runtime and browser acceptance pending; 39/45 local accepted unchanged. Production enablement and chart replacement remain HOLD. PROJECT_UI_DESIGN_SYSTEM.md unavailable (404); used repository AGENTS.md and existing shared directory references. No layout redesign. Next Batch 04 after targeted verification.


### Batch 03 browser correction (2026-12-09)
Owner terminal at 580a5e32: Integrity 6/6 (52 assertions), RegisterPerformance 9/9 (64 assertions), Blade cache PASS. Browser confirms dropdown visible but general mode incorrectly allows financial types. Source reinspection found initial commit omitted three intended JS changes: category payload, selector lock, and mode initialization. Corrected actual JS: rebuild options from original Blade options per captured audience mode on each modal open, default appropriate type, lock general-only selection and lock during requests/after issuance, send category in preview/issue payload, preserve preview invalidation and synchronize footer. Asset v101. JS parse and source checks PASS; focused browser retest pending. Backend unchanged; no DB changes. Batch 03 remains pending browser acceptance.


## Central Communication roadmap — owner-approved order (2026-12-09)
New authorized scope: [requirements](COMMUNICATION_REQUIREMENTS.md) and [development tracker](COMMUNICATION_DEVELOPMENT_TRACKER.md). Part A central infrastructure → Part B WhatsApp (Free/API) → Part C real-time notifications → Part D acceptance. Minimum new tables, reuse existing notifications and business services. C01 targeted source inventory delivered; local read-only verification pending, 0/26 accepted. No runtime or schema changes. Existing candidate DB, historical reconciliation and plot block remain HOLD. Notice Batch 03 owner confirms latest browser fix works at 35f7d949; prior 15 tests/116 assertions retained. Notice QR Batch 04 and production compatibility remain outstanding prerequisites for official live PDF delivery. No live sending authorized.

## C03 - Implementation validation

- Central dispatcher and WhatsApp outbox boundary implemented.
- Database foundation and dispatcher focused tests passed.
- Existing notification hooks preserved.
- No new migrations or external provider sends.
- C04 reliability and security is the next milestone.


### CRM validation — server-paginated directory checkbox restoration (2026-12-10)
Restored Name, Project and Assign To header checkbox popovers using the shared filter component with on-demand authorized distinct-label pages. Include/exclude selections apply before pagination and export; selection lists are bounded to avoid oversized requests. Select all applies to the complete column, not just loaded options. No database changes. Runtime tests and browser acceptance pending.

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

CRM-005 continuation: owner accepted modal UI/remove chip behavior at 010f1206 (terminal output for this UI batch not supplied). Implemented repeat inquiry notifications using existing notifications table, transactionally recorded with Work; deterministic UUID prevents duplicate notification for the same Work/recipient, current active authorized assignees notified, unassigned lead fallback to authorized superadmins, inbox rechecks record and assignment access on read. No new table or migration, no UI geometry changes. Focused regression added. Local execution pending. This batch does not yet implement durable duplicate review decisions, canonical identity linking or intake request replay protection; notification dedupe is not request idempotency. CRM-005 remains in progress.

CRM-005 combined remaining implementation: reuse pending_updates with distinct crm_identity_review, crm_identity_link, crm_intake_receipt types; encrypted submitted review payload, scoped manager queue, independent reviewer, transactional approve/reject, explicit same-project flat canonical links preserving all original IDs/finance references/assignments, no automatic permission grants; repeat inquiry activity and notification on approval; UUID intake key with actor/project-scoped payload digest, durable receipt and project locks, web retains key for identical retry and rotates after changed payload/success, mobile accepts optional intake_key (native client still must supply it). Review conflicts retain field-specific 422 and queue durable review; manager modal on Lead Setup. No schema changes or new tables. Added replay, rejection and linking regression tests; local runtime/browser/MySQL concurrency pending. Existing notification batch at 7b197f75 not yet locally accepted. UI modal geometry preserved; full customer 360 aggregation of linked historical records remains CRM-006. No cross-project linking, no physical merge. Existing pending_updates retention must preserve these records. Production release concurrency/retention validation pending. CRM-005 combined batch implemented, acceptance pending.

CRM-005 same-turn completion review: alias-only matching routes to authorized canonical customer; both actual matched members and canonical record must remain accessible, active and same project. Link decisions recheck evidence under locks. Identity edits serialize with intake and reject newly introduced cross-record identity collisions, preserve unchanged legacy values and explicit same-root links. Manager review request/decision notifications added to existing inbox with read-time permissions. Single-superadmin deployment supports superadmin deciding own review with actor audit; ordinary reviewers cannot decide own request. Review modal uses shared TS and field feedback, no layout changes to Add/Edit. Added canonical alias, changed-key conflict and cross-project/self-decision tests. Digest HMAC protects submitted evidence, review payload encrypted. No migrations/new tables. Native mobile caller must provide same UUID for retry protection; browser key persists while same form is open, not across page reload. Customer 360 aggregation CRM-006 and production load/concurrency/retention regression remain scheduled; no runtime PASS claim.

Final same-turn compatibility review: Lead does not use SoftDeletes, so identity-edit collision scan uses its plain query (including archived legacy rows) instead of unsupported withTrashed(). Non-AJAX identity-edit validation retains redirect/errors behavior; review modal reports load failure and guards optional TS dependency. Added normalized edit collision regression. Combined implementation awaits local execution; no production data or migrations changed.

CRM-005 ACCEPTED at d0554f32: owner terminal 106 tests / 532 assertions PASS, PHP lint, Blade cache and 4 JS checks PASS; all 18 final browser checks PASS. Earlier accepted UI and validation results retained. CRM-006 implemented customer directory and 360 profile, read-only scoped to active selected project and current authorized assignments, grouping explicit canonical links without exposing inaccessible root or member IDs, ID/name/phone/email search including normalized alias contact, shared AJAX paging/sort/filter/export/skeleton, scoped overview, lead records, activity/call/timeline history, booking proposals/purchases and existing verified recovery resolver (independent module permissions). Future features display explicit not-integrated state, never invented data. No schema changes or new tables. Initial source scan is batched but groups in memory; production load gate remains. Owner local tests/browser pending. Next CRM-007 after PASS. Client cumulative acceptance checklist maintained in existing docs/CLIENT_BROWSER_TEST_CHECKLIST.md, developer evidence separate from client blank status.


CRM-006 UI correction (2026-12-13, owner browser feedback on 807d0591): Customers Name, Business Type, Lead Source and City use existing remote distinct checkbox filters over authorized canonical rows, with exact include/exclude and bounded option pages; ID, phone and email retain text search. Listing/export use the same filters. Shared single-action controls retain their original click target, display an icon and accessible title; multiple actions retain the floating speed-dial. Customer 360 is centered with responsive fixed viewport height, stable summary/tabs/footer and internal content scroll; loading clears old pagination/title. Added focused choice/assignment regression. No schema, migration or financial changes. Shared action-menu regression and local PHP/JS/Blade/browser acceptance remain pending; do not mark CRM-006 accepted or start CRM-007 until owner PASS. Existing canonical grouping still requires production load validation.


CRM-006 modal table follow-up: owner accepted previous directory/modal geometry fixes, requested internal tables follow the same design. Reused shared grid styles, heading filter widget, cell skeleton, numbered pagination and direct icon action. Added server-side profile filtering/sorting/choice paging and page size within existing authorization. Existing modal had no export toolbar; retained absence per AGENTS.md rule against adding exports where none existed. No schema changes. Local browser/runtime acceptance pending; filtered recovery may require evaluating all authorized bookings, production performance gate remains.


2026-12-13 — CRM-006: owner confirms browser tests PASS on fc0feff7. Terminal on ebdb2c68: 69 passed, 1 failed, 300 assertions; PHP lint, JS checks and Blade cache passed; subsequent fc0feff7 JS check/view clear passed. Failure was duplicate default mobile_number in new test fixture, corrected by distinct dummy phone/mobile/CNIC values without changing production constraints. Final focused regression rerun pending. CRM-007 started (inspection of lead fields/status write paths); implementation/acceptance pending. Client acceptance remains independent and blank.


CRM-006 regression rerun on 88e985df: 69 passed, 1 failed, 301 assertions (11.65s). Duplicate fixture mobile issue resolved. Remaining failure was ordering of two distinct name choices under PHP natural sort; membership assertion now order-independent, retaining exact include/exclude, search and authorization assertions. No production code changes. Final rerun pending; prior owner browser PASS retained and client acceptance independent. CRM-007 remains in progress.


CRM-006 ACCEPTED: owner browser PASS at fc0feff7 and terminal 70 tests / 307 assertions PASS (11.14s) at a9c6ebfd. CRM-007 implementation batch: existing lead ID, selected project, creator and assignment retained; additive nullable product/service, campaign, priority and DECIMAL(20,4) expected value; existing settings catalog reused for controlled values, no fabricated product/campaign seed data; priority options low/normal/high/urgent. Web/mobile validation and persistence reuse LeadCatalog; optional fields preserve legacy and old mobile clients; source remains required for new intake. Existing legacy status IDs/labels and web call-outcome restrictions preserved; mobile rejects unknown status; actual changes append actor/from/to Work history within existing transaction. Repeat inquiries preserve original lead and append supplied opportunity metadata, including approved review. Customer 360 overview exposes new fields. No new tables, no finance posting changes. Existing approved modal grid preserved. Migration resumes partial schema; automatic destructive rollback intentionally disabled. Local PHP/Blade/tests and owner browser acceptance pending; production schema migration not executed remotely. Full campaign management remains CRM-034, native mobile UI not changed. CRM-007 implemented batch, not accepted; next CRM-008 only after PASS.


CRM-007 ACCEPTED at 1e2ec25a: owner terminal 75 tests / 337 assertions PASS (11.86s), migration DONE, PHP lint and Blade cache PASS; owner browser 9/9 PASS. CRM-008 structured activities implemented in existing Work, nullable additive columns, web activity editor and mobile activity endpoint use shared validation and transactional authorized writes, actual actor and status history; phone dial link never records completion, call duration explicit seconds, next action and future follow-up mandatory for open outcomes. Private PDF/JPG/PNG attachments max 5 MB with authorized download and rollback cleanup. Customer 360 includes structured fields and distinguishes actual structured calls. Existing legacy call-log/follow-up endpoints retained for backward compatibility; native mobile UI, approved exception workflow and dedicated calendar view remain pending, existing follow-up queue reused. No new tables or finance changes. Local migration/runtime/browser tests pending; CRM-008 not accepted and remaining scope explicitly pending.


CRM-008 owner acceptance evidence at b473a912: 76 tests / 343 assertions PASS (14.08s), migration DONE, PHP lint, JS syntax and Blade compilation PASS, all 12 browser cases PASS. Owner reported double Tom Select border in Record Activity modal: copied existing scoped CRM editor control contract to this modal only, preserving native hiding, inner border, focus and invalid state. UI correction requires targeted retest. Prior outstanding approved exception workflow and dedicated calendar remain explicitly pending; owner requests proceeding to CRM-009. CRM-009 pipeline scope inspected (configurable stages, value/probability/date, approved transitions, idempotent Closed-Won); functional implementation not yet completed.


CRM-008 Tom Select targeted retest PASS by owner on ac9f7f81; previous 76 tests/343 assertions and 12 browser checks retained. Approved exception/calendar still outstanding. CRM-009 implemented pipeline board with configurable catalog stages, existing expected value, probability/date, version-checked locked transitions, durable PendingUpdate receipts, independent manager approval mandatory for both terminal outcomes (conservative default; per-stage configurable approval policy not implemented), closure reason and single Closed-Won Work event. No booking, agency or finance side effect. Web and mobile API share service; native client unchanged. Board page 100 scoped leads, drag/drop and accessible edit alternative. No new tables. Local lint/migration/browser/runtime and manager/concurrent tests pending; general lead editing of expected value remains existing independent workflow. CRM-009 not accepted.


CRM-009 owner terminal PASS at 575cd779: 77 tests / 349 assertions, migration and lint/Blade PASS. Owner screenshot showed empty board with no lanes. Exact browser console/network error not provided. Corrected blank-shell failure mode: initial authorized data server-rendered, dedicated same-origin JSON data route, external JS loaded after shared assets, visible loading/error/empty status, explicit JSON parsing. JS syntax checked via parser; local browser/runtime retest pending. No schema or scope changes. CRM-009 remains in progress.


CRM-009 owner screenshot on 09347076 confirms initial authorized cards appear, then disappear during JS replacement. Replaced destructive incremental render with escaped complete markup assembled before DOM replacement; initial JSON hydrates from the same server snapshot without redundant initial request, delegated card actions, visible caught render errors and preserved last good board on failure. JS parser check PASS; actual browser exception not supplied and browser retest remains pending. No DB/schema/authorization changes.


CRM-009 owner screenshot confirms cards now remain visible on 56568963. Requested removal of horizontal Kanban scrolling and excessive footer whitespace. Pipeline-only responsive CSS grid replaces fixed 260px lanes, wraps additional/custom stages into rows at narrower widths, keeps lane vertical scrolling and sticky headings; uses shared directory 123px/97px viewport offsets and compact pagination footer. No JS, data, authorization or global CSS changes. Targeted browser layout acceptance pending.


CRM-009 owner confirms closure request and approval function, but no bell/notification or automatic board refresh in either session. Wired existing LeadApprovalNotifications/NotificationRealtime and inbox source allowlist for pipeline request and decisions, same lead event tones, post-commit deterministic notifications, independent module invalidation for ordinary stage updates, shared module refresh for pipeline, Customer directory/profile and Work timeline; existing Lead directory and assignment approval queue subscriptions retained. Notification opens pipeline (not dedicated lead filter). No new tables, migrations, Pusher config or finance changes. Owner's mandatory project-wide notification contract added to AGENTS.md and handoff. New regression covers request/rejection/approval, replay and revoked assignment; local execution and real Pusher two-session acceptance pending. Previously completed closure records are not retroactively notified. CRM-009 still in progress.


CRM-009 owner terminal at 13008fff: 78 tests / 359 assertions PASS, PHP/JS lint and Blade cache PASS. Owner confirms request/approve/reject delivery, counts, live page updates and no duplicate records; rejection sound/toast/shake PASS, request and approval alert effects FAIL despite checklist marks. Shared inbox previously let hidden tabs claim alerts and marked items seen before presentation; changed to defer hidden-tab claims, queue fresh unread events until visible, retain cross-tab Web Locks/storage dedup and avoid suppressing events created during initial fetch. Existing event tones and Pusher transport unchanged. JS syntax and isolated simulated hidden-tab/request/approve/reject/replay checks PASS; actual browser root cause not proven, targeted multi-tab retest pending. No schema or business changes. CRM-009 not accepted.


CRM-009 owner final alert retest 3/3 PASS at 0b0ff2d3; previous 78 tests / 359 assertions PASS and two-session real-time request/approve/reject delivery confirmed. Core pipeline owner-tested; configurable per-stage policy and explicit concurrency/mobile acceptance remain outstanding. CRM-010 dedicated read-only dashboard implemented with authorized lead cohort, creation date, employee/department/business/campaign/source/call status filters, clickable counts and matching paginated drilldown, current Closed-Won/Lost and follow-up status, recovery-linked lead count (not outstanding balances), shared live module sync. Discontinued/tickets/service projects not integrated yet. No schema/finance writes, ERP dashboard unchanged. JS parser PASS, PHP/Blade/runtime/browser verification pending.


CRM-010 owner screenshot: dashboard data loads but directory UI parity failed. Removed top Apply/filter form, retained summary metrics, moved all filters into shared heading popup with full authorized choice endpoint, exact include/exclude, live date/text, sorting/clear/reset; added Department column and individual assigned employee/department matching. Counts and drilldown use same filtered cohort, standard dv-page-btn pager and directory body/footer sizing; cell skeleton and live refresh retained. Existing no-export dashboard remains without new exports under AGENTS.md restriction. Full scoped projection for label-based filters/sorts uses 500-row chunks; large-cohort performance still requires local verification. JS parse PASS; local PHP tests and browser parity pending. PROJECT_UI_DESIGN_SYSTEM.md absent in this repo; AGENTS.md and approved /admin/user implementation consulted. No schema or financial changes.


CRM-010 owner terminal 79 tests / 371 assertions PASS at 284a0a9d, corrected UI design accepted; detailed live/filter browser checklist not independently supplied. CRM-011 primary owner core implemented: additive nullable owner reference, unambiguous same-project active single-assignment migration, ambiguous/unassigned records explicitly review-required, creator/history/legacy assignments preserved, explicit selection for multi-assignment creation, authorized initial resolution in existing edit modal, existing ownership protected against ordinary edits and mobile assignment removal, read-only owner in Work/Customer360/mobile, source-backed owner notification with existing post-commit Pusher invalidation. Transfer workflow remains CRM-013; employee deactivation and all external/import/booking lead creation paths not fully integrated or validated, so exactly-one-owner invariant across all active leads not yet certified. UI uses approved existing compact modal, no new listing or global CSS. Local migration, focused regression and two-session owner alert verification pending. No finance writes. CRM-011 implementation batch, not accepted.


CRM-011 owner browser 10/10 PASS on 0157f8a6; PHP lint and Blade cache PASS, primary owner migration DONE (terminal reports 52dt), focused regression 73 passed / 7 failed (347 assertions, 13.66s). Six failures reported primary owner migration required because isolated SQLite fixture column was mistakenly added to projects rather than leads; multi-assignment creation fixture omitted required primary owner. Corrected fixture schema and explicit owner, and updated intake replay assertions to count the new owner establishment history while preserving duplicate prevention. Production rules unchanged. Final terminal rerun pending; remaining ownership paths noted previously still outstanding. Client independent acceptance remains blank.


CRM-011 final owner terminal 80 tests / 380 assertions PASS (21.50s) at 105c0829, browser 10/10 PASS retained. Owner extended creation notification requirement to all assigned employees and Monitoring By. New-lead web/mobile callbacks now reuse existing LeadApprovalNotifications with deterministic role-specific per-recipient inbox rows and post-commit Pusher; primary-owner creation alert consolidated, existing owner resolution alert unchanged. Web monitor validated for active project; mobile has no explicit monitoring input, so legacy default follow_id is not treated as a monitoring instruction. Monitor-only inbox alert does not grant lead access. Self-alerts suppressed. Current assigned employees require read lead; monitor receives monitoring alert subject to active project. Existing page subscriptions reused, no new UI or schema. Focused test added for owner/collaborator/monitor, no duplication, foreign exclusion and revoked scope. Local execution and live multi-account acceptance pending; other legacy intake paths and ownership transfer remain previously scoped.


CRM-011 owner handoff at a9499760: 81 tests / 390 assertions PASS, PHP syntax PASS, ownership browser 10/10 and assignment notification browser 7/7 PASS, Pusher and dedupe PASS. External intake and employee deactivation safeguards remain outstanding. CRM-012 PARTIAL foundation: nullable lead_user.crm_access_level, shared capability matrix and locked web/mobile update, follow-up, activity and pipeline checks; mobile assignment guard. Legacy unclassified assignments retain existing access. No new table. Remaining role assignment/revocation UI/API, complete proposal/communication coverage, existing assignment bypass review and real endpoint regression/browser tests are pending. No runtime PASS claimed; do not advance CRM-013.


CRM-012 combined implementation: existing lead_user access levels, owner/admin permission-gated sharing/revocation via Work modal and mobile API, actor history and post-commit invalidation, record guards on web/mobile edits, activity, follow-up, pipeline and booking proposal writer/lifecycle/conversion. Legacy full assignment behavior retained; booking-only staff retain independent ERP permission. No new table. Local migration, endpoint regression, browser parity and remaining legacy communication entrypoint review are pending; not owner accepted. Native mobile UI not changed. Do not start CRM-013 until verified.


CRM-012 owner terminal at 13826504: migration DONE, PHP syntax and Blade cache PASS, 110 passed / 2 failed (617 assertions). Both failures were legacy assigned-user logical delete regressions. Restore existing globally authorized delete only for unclassified legacy assignments, preserve denial for explicit collaborators, and exercise real access-level column in LeadTest with negative delete cases. Owner screenshot showed double Tom Select wrapper/control in Share Access modal; reuse existing scoped Work modal reset, native select hiding and caret/invalid styling. Owner browser BT01–04 reported PASS; remaining acceptance and corrected terminal rerun pending. No new migration or table. No runtime PASS claimed.


CRM-012 owner explicitly deferred remaining multi-user browser testing because second user unavailable; corrected terminal rerun remains unreported. CRM-013 implementation: typed observation/joint/transfer requests in existing pending_updates, mandatory reasons, UUID retry key, lead-first locking, current owner/access snapshot, independent admin approval/rejection, transfer retains prior owner as observer, Work actor history, durable source-checked inbox and Pusher invalidation, existing approval queue and dashboard/Work request modal, mobile request endpoint. No migration or new table. Local runtime, browser, real concurrency and UI dependency/parity acceptance pending. Legacy untyped access path retained for compatibility; remaining CRM-012 coverage not certified. CRM-014 not started.


CRM-013 owner browser PASS reported, terminal 113 passed / 1 failed (639 assertions) at b21fa074. Same-decision replay now permits original still-authorized admin after their transfer downgraded their record role, without repeating writes. CRM-014 implemented temporary per-lead grants using existing pending_updates, current owned-lead snapshot (all or selected), access level, start/end, revoke, no permanent assignment, no ownership changes, current source-owner/employee/global permission checks, web/mobile CRM scopes, Work modal and source-backed notification integration. No new table/migration. Runtime, expiry/concurrency, notification and full UI acceptance pending. Delegation grants only for primary-owned leads; existing direct restricted assignments take precedence, no delegation of approval/share/delete rights. Next CRM-015 discontinue approval: mandatory reasons, single/bulk requests, manager decisions, active queue exclusion, reopen and bypass prevention. Owner requests detailed next-task scope in every implementation report.


CRM-014 owner screenshot at 1950b4ac: Lead Work Blade ParseError unexpected endif, line 62. Separate adjacent Blade directives in Work header and conditional include; normalize delegation partial directive boundaries; reuse scoped Tom Select styling and existing enhancer. No backend, ownership or schema changes. Local compiled PHP lint and actual Work-page render retest required. CRM-015 remains next after correction acceptance.


Owner evidence: CRM-014 automated 115/115 PASS (646 assertions) at 1950b4ac; correction browser CT01–08 PASS at d3d5f00c. Compiled Blade lint identified unrelated edit_journal_voucher.blade.php:72–73, where feedback alert markup split $voucher->id inside form action. Restored intact expression and moved existing alert inside form. No finance business logic, route selection, posting, permissions, or schema change. Compiled lint and read-only JV editor retest pending; multi-user delegation acceptance not supplied. CRM-015 remains pending.


Owner compiled Blade lint PASS at 4217d137 (no parse errors). CRM-014 115 tests/646 assertions and CT01–08 PASS retained; multi-user delegation deferred. CRM-015 source implementation: existing pending_updates per lead, single/bulk atomic request, mandatory reason/remarks, independent manager decision, approved inactive/reopen with history, model event guard for ordinary Eloquent status writes/deletes, web/mobile routes, existing approval queue and history modal, source-backed inbox/Pusher. Bulk UI accepts additional lead IDs; no new table/migration. Runtime and full endpoint/query-builder bypass audit, UI shared listing compliance, concurrency and live acceptance pending. Next CRM-016 manager observation: employee/department/business scope, read-only, audited grant/revoke, no approval authority.


CRM-015 correction: owner screenshots at b1d44508 show BT02 FAIL (native required-field tooltip) and BT03 FAIL (unrelated Lead Create/Edit required fields). Discontinue form now explicitly novalidate/data-ajax=off, owns direct namespaced submit with propagation stopped, excludes Create/Edit handler, validates reason/remarks and visible bulk IDs via shared feedback before confirmation, blocks missing dependencies, preserves input on cancel/error and posts only after confirmation, maps indexed lead_ids 422 errors to visible bulk control, refreshes directory by AJAX. Added source regression for ownership and validation/confirmation ordering. Screenshot cause of unrelated field validation not independently reproduced; browser retest pending. No backend/schema changes. CRM-016 remains next, not started.


CRM-015 owner terminal evidence at f0565e75: 115 passed, 2 failed, 649 assertions; PHP lint, Blade cache/compiled lint and form ownership source regression PASS. Both failed legacy delete tests omitted mandatory reason/remarks/request_key and expected old model exception semantics. Update negative requests with valid fields and assert current 404 unknown/foreign and 403 unassigned responses, no pending mutation. Add missing-fields and atomic unauthorized bulk regression. Production authorization and validation unchanged. Runtime rerun and BT02/BT03 browser correction acceptance pending; CRM-016 not started.


CRM-015 owner at acfa029b: 118/118 tests, 677 assertions, PHP/compiled Blade lint PASS; RT01–07 browser correction PASS. Owner reports lead #13401 remains visible with unchanged status and Delete action after submission; actual local row persistence not independently verified. Add project-scoped batched pending lookup for authorized directory rows, pending approval badge preserving follow-up status, suppress duplicate discontinue action, preserve explicit action label in shared directory adapter, Lead Approvals link for authorized reviewers and Discontinue Requests history modal for requester, successful request IDs and page-preserving refresh. Existing self-approval prohibition retained. Added directory regression. No schema changes. Retest actual pending/decision visibility and multi-user notifications; CRM-016 remains next.


Owner authority clarification 2026-12-14: canonical superadmin has full application permissions, including own CRM request approval/rejection, and should receive all authorized business notifications including own events. Other roles derive authority from permissions assigned by Super Admin; independent decisions remain mandatory for non-superadmin. Preserve active user/project validation, audit, mandatory reasons, transactions, idempotency and financial invariants. Current correction covers CRM discontinue decision eligibility, notification delivery/read eligibility, shared CRM approval and record access, and reopen eligibility; no global Gate override or finance changes, no historical notification backfill. Remaining workflow-specific permissions/notification recipients require separate verification; do not claim global implementation complete. Existing request #184 confirmed pending in owner screenshot; same-account queue was empty. Runtime and browser retest pending.


CRM-015 owner acceptance at d1de5bc9: 120 tests / 688 assertions PASS, PHP/compiled Blade lint PASS, SA01–09 PASS including own request #184 decision, Pusher/toast/sound/bell and reopen. Multi-user ordinary-role verification still deferred. CRM-016 implementation uses existing pending_updates project-scoped grants, Super Admin grant/revoke with reason/audit, dynamic union of selected active employees/departments/CRM business types, read-only extension of existing CRM query/access scope, web/mobile API, Lead SetUp modal, durable recipient and Super Admin notifications, Pusher invalidation. One active grant per recipient/project; revoke before replacement. Direct operational permissions remain independent. No schema change. Runtime, full legacy endpoint/approval bypass coverage and browser/modal compliance pending. CRM-017 next: Meta/website lead capture, authorized connector selection/mapping, signed webhook, replay protection, immutable source metadata, failure/retry logs, website authentication/rate limits; Google scope separately confirmed and no real sending.


CRM-016 owner terminal at 24e2ce6e: 121 tests / 701 assertions PASS, PHP/compiled Blade syntax PASS, six observation routes registered. Owner checklist reports BT01–14 PASS, BT15–16 not supplied; screenshot separately reports revoke reason cannot be typed (BT07 must be retested). Likely Bootstrap modal focus trap conflicts with body-mounted SweetAlert textarea. Revoke now uses existing shared blueUiFeedback.prompt with opt-in target inside the observation modal, input focus, shared invalid styling/shake/tone and preConfirm AJAX; cancel makes no mutation, failed request stays in prompt, duplicate actions/module refresh blocked during decision. Default prompt behavior unchanged for other consumers. Added focused source contract test; actual browser focus and runtime retest pending. No backend authorization/schema changes. Root PROJECT_UI_DESIGN_SYSTEM.md absent; AGENTS and existing UI used. CRM-017 not started.


CRM-016 correction owner at 55626a0e: focused 2/2 PASS (18 assertions), JS/PHP lint and Blade cache PASS, CT01–07 PASS including typing/paste, cancel, revoke, live audit and Super Admin notification. Previous 121/701 suite retained; remaining multi-user scope verification deferred. CRM-017 secure capture backend delivered: disabled-by-default server configuration, allowlisted Meta page/form routing and Graph retrieval, website timestamp HMAC and throttle, mapped inputs, existing intake identity review/ownership flow, transactional event receipt and immutable source metadata, generic PII-safe failure logs, Super Admin receipt notifications. No schema migration/new table. Configuration is server-side only; authorized browser connector setup/discovery (accounts, Instagram, campaigns/forms), durable failed-event retry queue and comprehensive live/fixture intake tests are outstanding. Do not mark CRM-017 complete or enable production until verified. No actual provider call or outbound message performed. CRM-018 next after CRM-017 completion: weighted/round-robin allocation, precedence, effective dates, eligibility/fallback, 100% validation and concurrency/history.


CRM-017 owner terminal at 1ecc0e6e: 4 tests / 12 assertions PASS, PHP lint PASS, three public routes registered, clean tree. Remaining implementation adds project-scoped Super Admin connector settings with encrypted credentials in pending_updates, server master switch retained, bounded Meta discovery and ID selection, mapping preview without writes, durable encrypted incoming events and manual retry, receipt/history UI. Environment connectors remain read-only. No new schema. Live Meta credentials, discovery pagination beyond first 100, full provider fixture and successful intake/retry runtime tests, browser compliance and notification acceptance outstanding. No provider calls made during implementation. CRM-018 remains next; do not enable production until verified.


CRM-017 owner at 277d895c: six tests / 18 assertions PASS; eight routes; PHP/compiled Blade lint PASS; clean tree. BT01–09 PASS; BT10–16 DEFERRED (live provider, durable failure/retry, notification and multi-user checks). CRM-018 adds immutable rule inputs and revocation, integer percentage/round-robin/combined engine, project-scoped member eligibility, department filtering, effective dates, deterministic form > campaign > connector > platform > department precedence (newest wins ties), fallback, atomic new external lead assignment/history within existing intake transaction, Super Admin configuration and allocation totals. Manual explicit assignment unchanged; repeat/review do not advance counters. Availability currently means active employee with read-lead access and matching department, not attendance/leave schedules. No new schema. Runtime/browser/concurrent capture acceptance outstanding; no live provider calls. CRM-019 next: skills/service categories, eligible employee mapping and deterministic fallback. Root UI design document missing; AGENTS and existing patterns used.


CRM-018 owner verification at 05605753 (2026-12-14): 9 focused tests / 30 assertions PASS, PHP and compiled Blade syntax PASS, three routes, clean tree. Screenshots confirm modal and three rule modes saved and rule status changed to rejected. Actual distribution, full validation, priority, history, concurrency, notifications and independent client acceptance deferred. CRM-019 adds rule-scoped configurable service labels and comma-separated employee skill codes, optional existing connector business-type classification (higher priority than other scope fields), all-required-skill eligibility before existing weighted/round-robin selection, explicit hold or existing fallback, and service/skill history context. No migration or new route; manual assignment and repeat inquiry unchanged. Skills are per rule, not a global employee catalog; classification uses trusted connector and source scope, not free-text lead responses. Existing notification path retained. Runtime, browser, cross-project and concurrency verification pending; do not claim client acceptance.


CRM-019 owner at 8c6e34ba (2026-12-14): 11 focused tests / 40 assertions PASS, PHP and compiled Blade lint PASS, three distribution routes, diff check and clean tree. Owner deferred independent browser acceptance to client; do not mark unrun cases PASS. CRM-020 adds disabled-by-default project SLA policy in config/crm_sla.php, timezone/working-day/shift/holiday and owner full-day leave exceptions, assignment-time policy snapshots, first response warning and breach scheduler, durable deduplicated owner/Super Admin notifications with inbox source authorization and existing realtime, structured owner activity completion (server-recorded time; no read or refresh completion), status/deadline on authorized Lead SetUp rows, and history preservation on approved transfer/discontinue/reopen. No new table or migration. Reassignment requires existing approved transfer; no automatic ownership mutation. Calendar exceptions are manually configured and snapshotted, not live HR leave integration; overnight shifts unsupported. Browser policy editor not included; operator config required. Runtime, browser, concurrency, live notifications and real scheduler deployment pending. No production activation.


CRM-020 owner at 8d17e552 (2026-12-14): 19 focused tests / 73 assertions PASS (9.64s), PHP and compiled Blade lint PASS, SLA config valid and disabled, every-minute schedule registered, diff check and clean tree. Screenshot confirms Lead SetUp renders; disabled SLA means no timers are expected, not browser SLA acceptance. Owner requested all Lead SetUp header action labels remain single-line, including Add Lead. Replaced half-width header split with intrinsic title and flexible wrapping toolbar; compact nonshrinking buttons, consistent gaps, responsive whole-button wrapping, no global CSS or business logic changes. Browser toolbar retest and enabled staging SLA acceptance pending. Root PROJECT_UI_DESIGN_SYSTEM.md absent; existing AGENTS and shared directory references used.


CRM-020 owner follow-up at 227ecf37 (2026-12-14): SLA config check enabled yes; screenshot shows single-line Lead SetUp toolbar, a newly assigned test lead with structured 30-second call activity and responded late badge. BT02 and BT08 partial (assignment and structured completion shown, deadline hover/on-time and external cases not evidenced); BT09 partial (late status shown, backdate protection not independently verified); UI01 PASS at supplied viewport. All other browser scenarios deferred to client, no independent client results recorded. CRM-021 owner requested implementation; interpreted as CRM-only development release, not live sends or release of unrelated notice HOLD. Existing WhatsApp outbox/consent, sandbox allowlist, release, claim/retry/uncertain lifecycle and webhook delivery evidence reused. Adds one fixed approved follow-up text template, authenticated source/record checks, durable consent and account/sender binding, request UUID idempotency, attachment rejection, trusted CLI preparation and separate existing explicit sandbox release. CRM switches default off; no actual provider call, live approval, new table, migration, browser send UI or inbound inbox implemented. Fake-provider tests added; local execution pending. CRM-022 remains HOLD.


CRM-021 owner verification at 0f9c8dea: 22 tests / 119 assertions PASS (3.90s), lint/Blade/CLI help PASS. UI01–05 owner PASS, UI06–12 owner deferred (screenshot shows manual activity/timeline but owner status retained). Local config/crm_sla.php modified; do not discard or commit owner configuration. CRM-022 owner requested development; live provider and unrelated notice HOLD retained. First inbound batch: existing signed webhook, account/sender and explicit single-project sandbox mapping, encrypted deduplicated receipts in pending_updates, conservative unique active customer matching, unmatched/ambiguous restricted review JSON, durable employee notifications, authorized lead WhatsApp tab with paginated incoming messages and separate idempotent internal notes. Media IDs/captions recorded only; no retrieval/download, automatic customer creation, review resolution UI, outbound chat history or off-hours replies. No new tables or migrations. Existing statuses retained. Runtime tests and browser acceptance pending. Root UI design file unavailable; existing detail tabs and feedback patterns reused. Full CRM-022 roadmap not yet complete.


CRM-022 second batch: owner requested combined testing after remaining work. Added Super Admin WhatsApp Reviews page and explicit verified link/new-lead resolution, shared intake and primary owner checks, merged paginated CRM outbound history, private opt-in sandbox media download with provider account binding, exact host allowlist, bounded bytes, hash/MIME verification, and off-hours daily deduplicated template preparation using configured SLA calendar and existing consent/outbox. Off-hours intents remain blocked until existing explicit sandbox release; automatic live sending not authorized. New leads require operator-verified mandatory details; no invented profile or automatic identity merge. Media only for newly captured account-bound receipts, max 5 MiB, supported MIME allowlist; unsupported files rejected. No new table or migration. Runtime/browser and fake media/review/off-hours end-to-end tests pending; no live provider I/O performed. Root UI design document still absent. No change to local SLA config. Combined acceptance required before marking complete.


2026-12-15 CRM-022 owner confirms combined terminal and browser tests PASS at d428c933; no individual results, counts or assertions supplied. Record aggregate owner acceptance only; independent client status blank, live provider HOLD remains. CRM-023 sandbox email: signed bounded normalized JSON inbound adapter, explicit mailbox/project/actor config, unique active authorized email matching and restricted unmatched review JSON, encrypted receipts and attachments in existing pending_updates, replay conflict checks, lead/customer-linked threads, custom/follow-up templates, explicit idempotent prepare and array-only sandbox send, private PDF/JPG/PNG downloads, existing durable notification/realtime integration, Email tab in Start Work. No live SMTP/provider adapter enabled, no new table or migration, no ticket module found (ticket linking pending), unmatched identity resolution UI pending. Root UI design document unavailable; existing detail tabs and feedback reused. New focused tests added but runtime and browser acceptance not executed here. No customer email sent. Preserve local SLA config.


2026-12-15: Owner reconciled local SLA config commit via approved rebase and fast-forward push at 93a13ac7; working tree clean, six CRM email routes registered, SLA check enabled/valid. CRM-022 actual regression output 24 PASS / 132 assertions, 35.22s on pre-email local commit a5fea309. CRM-023 Gmail outbound test release: isolated Gmail SMTP mailer, mandatory STARTTLS, environment credentials, explicit local/testing opt-in, exact test recipient allowlist, persisted transport binding, separate real-send confirmation and SMTP accepted/uncertain states; sandbox retained. No customer email sent by development tools. Gmail inbound retrieval requires separate authorized mailbox adapter (OAuth/IMAP); existing signed normalized webhook remains available, not a Gmail receiver. Ticket linking and unmatched resolution still pending. New transport test uses mock delivery, no actual network. Runtime and real employee delivery acceptance pending. Root UI design file absent; existing email tab retained. SLA config unchanged.


2026-12-15: Owner rejects artificial CRM email test-recipient allowlist and hardcoded outbound project/actor switches; real saved test customer addresses already exist. At 0749941f owner reports 25 PASS / 2 FAIL / 144 assertions, 6.64s; failures caused by inherited SMTP test-only config, syntax and six routes PASS. Removed outbound CRM_EMAIL_* switches and allowlist; use standard mail.default and mail.from.address, current authenticated actor/project and saved lead email. Real Gmail SMTP requires valid existing credentials/TLS, explicit send confirmation, record authorization and immutable transport binding; automated testing blocks SMTP and sets array fixtures explicitly. Inbound signed adapter still requires separate explicit routing and secret, renamed CRM_EMAIL_INBOUND_PROJECT/ACTOR; no Gmail retrieval added. No live sends executed by development tools. Existing sandbox drafts cannot be promoted to SMTP. No schema changes. Runtime and actual delivery pending. Root UI design file absent; labels only changed. Existing SLA settings preserved.


2026-12-15: Owner confirms real CRM-023 outbound mail works at 840d6c6a; exact retest counts not supplied. Owner explicitly approved new service_integrations table. Added installation-wide encrypted credential profiles (one per service), optimistic revision, actor metadata and bounded secret-free audit; DB-first runtime configuration with env fallback only for missing records; standard SMTP and CRM mailer, Pusher, WhatsApp API credentials, reCAPTCHA, Meta global credentials and signed email inbound adapter routing. Existing WhatsApp delivery gates, project overrides/schedules, Meta per-connector storage, finance/attendance tables unchanged. Approved SMTP host list and TLS 465/587 only; no arbitrary host probes. Test Connection for SMTP/Pusher/WhatsApp (read/auth only, no messages); CAPTCHA/Meta/inbound validate fields only and require actual workflow verification. Existing web sessions need reload, queue/scheduler long-lived processes restart after rotation. No secret in responses, UI blank secret retains old value; no actual provider call or migration performed by development tools. Global one-profile scope chosen to preserve existing runtime and webhook routing, not multiple per-project providers. Root UI design file missing; existing System Settings styling retained. Runtime/security/browser tests pending. Do not remove operational env switches, APP_KEY or infrastructure credentials. Gmail inbound retrieval and ticket integration remain pending.


2026-12-15 Service Integrations owner evidence at fc151795: additive migration ran (batch 44), PHP/compiled Blade lint and three routes PASS, 23 tests PASS / 1 FAIL / 142 assertions (6.08s). Failure isolated SQLite roles fixture; supplied empty loaded roles relation and reject unsaved actor. Owner requests list-only main tab and Add/Edit modal. Replaced inline forms with seven-column directory table and shared user modal styles, secret-preserving edit, provider-specific SMTP names/ports/credential hints and SendGrid fixed username. Server enforces provider port and requires new credentials on host change. No schema change; existing configurations retained. OAuth-only Microsoft accounts not supported by password SMTP. Root UI design document absent; AGENTS and existing user directory styles reused. Focused retest and browser acceptance pending; actual provider connection not tested here.


2026-12-15: Owner terminal verification at 2a146f81: 25 tests PASS / 147 assertions (5.65s); PHP lint, Blade compilation and clean working tree confirmed. Browser Settings page FAIL: undefined $columnWidths in shared table skeleton partial. Corrected Service Integrations caller to supply columnWidths (seven columns) and rowCount (six rows), without changing shared partial. Added actual Blade render regression checking six rows and 42 cells; runtime retest pending. No schema or credential changes. Root UI design document remains absent; existing shared skeleton contract preserved.


## 2026-12-15 — Owner freeze: live WhatsApp provider testing
Owner requested HOLD of further WhatsApp integration/testing. Local credential connection probe, GET exact challenge through restricted Cloudflare proxy, Meta callback verification and sample messages POST succeeded; app subscription confirmed via subscribed_apps. Direct hello_world API returned HTTP 200 / accepted, but handset delivery not observed and no matching delivery diagnostic captured. Meta WABA health explicitly BLOCKED: 141006 payment method, 141010 business verification, 131000 incomplete legal name/country/website; app AVAILABLE. Do not claim live send/inbound/delivery acceptance. Diagnostic code ab225dae pulled and PHP lint passed; automated diagnostic regression not executed. Resume only on owner authorization after provider blockers resolved, verify health and actual delivery/inbound; temporary tunnel can be stopped. No production activation or unrelated HOLD release. CRM-021/022 prior scoped acceptance preserved; CRM-023 Gmail inbound/tickets pending; next independent CRM-024 proposals/calls. Service Integrations browser now rendered and WhatsApp connection probe passed; dedicated skeleton regression rerun not evidenced.


## CRM-024 — Proposals and Calls (2026-12-15)
Implementation committed through e654e843; owner local migration, focused runtime tests and browser acceptance pending. Reused existing real-estate BookingProposal/ProposalWriter/ProposalTerms/Lifecycle/Document workflow rather than introducing parallel financial logic. Start Work now has customer-filtered proposal list, existing modal creation entry with preselected customer, terms in snapshot/detail/print, actual creation/status events in timeline and structured call counts/duration. Optional exact proposal revision link on structured activities validates actor proposal permission and persisted project/customer under existing lead transaction. Additive reversible migration adds nullable works.booking_proposal_id FK to existing booking_proposals, no new table. CRM read/search/edit/preview/issue and stored PDF access check lead-specific proposal access; separate legacy booking-only permission preserved. Draft customer changes require separate proposal; older unbound print snapshots require regeneration for CRM actors. Existing booking calculation/conversion unchanged, no external sends. Added regression for unauthorized direct proposal/PDF access, proposal link isolation and migration rollback, terms and exact server totals, and issued immutability. Local PHP/runtime/Blade/MySQL FK and browser tests not executed by connector. Scope is existing single-plot real-estate proposals; generic multi-product/service proposal line items are not implemented and remain an explicit roadmap gap. Browser PDF pagination for long terms, historical revision display, multi-user authorization and production-scale queries remain to verify. Root PROJECT_UI_DESIGN_SYSTEM.md absent; existing AGENTS and shared UI reused. CRM-024 is implemented for real-estate scope, not fully accepted; CRM-025 next independent milestone after owner verification and explicit decision on broader proposal scope. WhatsApp HOLD unchanged.


## CRM-025 — Purchase summary (2026-12-16)
Owner reports all CRM-024 browser tests PASS; no terminal output supplied in this turn. Real-estate acceptance recorded separately from generic proposal line-item gap. CRM-025 implementation through aec96f42: existing CustomerProfile authorized canonical members and BookingRecoveryReport reused for read-only Start Work purchase summary above activity. All finalized active/historical/archived bookings within authorized project/customer scope; draft/proposal not counted. Active sale totals, payment amounts, schedule count and planned total, historical refund remaining where verified, source history/print links with permissions. Final sale accounting verification and existing receipt resolver; ambiguous repeated legacy sales and reconciliation exceptions show unavailable, not fake zero. Legacy receipt attribution explicitly labeled. Payment totals require read booking, view booking report and read accounting. No migrations, new tables or financial writes. Added isolated regression for exact totals, pending receipts, historical exclusion, ambiguous receipts and permission-masked fields; local runtime and browser checks pending. Generic sales adapter not yet implemented beyond booking row source contract; no approved loyalty formula, no rewards invented; individual installment allocation and recovery dashboard CRM-026. Root UI design file absent, existing Start Work styles retained. Next CRM-026 after owner verification; WhatsApp HOLD unchanged.


## CRM-026 — Recovery read model (2026-12-16)
Owner confirmed CRM-025 browser PASS and 20 tests / 223 assertions PASS at c243726e; separate Purchase Summary tab approved. CRM-026 implementation through c6c22fce: separate Recovery tab, current schedule from BookingDetail, verified booking-level payment evidence via PurchaseSummary, explicit oldest-due-first read-only projection (not persisted allocation), exact decimal partial/paid/unpaid, due today/upcoming/overdue and aging, excess receipts, original history links, primary owner and schedule amendment marker. CRM Dashboard has unfiltered authorized recovery overview and existing Recovery-linked lead drill-down; Customer 360 recovery uses same projection source for booking totals. Cancelled/archived/draft excluded from collection; legacy or ambiguous evidence and schedule mismatch require review, not counted in aging. Existing reversal/refund custody checks reused, no financial posting or migration. New focused allocation tests added; runtime/browser and actual finalized receipt/refund integration verification pending. Dashboard overview requires page refresh and is independent of dashboard lead filters. Oldest-due policy is an illustrative projection pending owner approval, not proof of actual installment allocation. Existing schedule amendment protection unchanged. Root PROJECT_UI_DESIGN_SYSTEM.md unavailable; existing Blade tabs/dashboard reused. Generic sales and loyalty gaps remain. CRM-027 next after verification; WhatsApp HOLD unchanged.


### CRM-036 — Recurring Billing checkpoint (2026-12-16)
Schedule and non-posting period preparation implemented through 4d042553 on upgrade/laravel-framework. Existing pending_updates records reused; no migration. Monthly/quarterly/yearly dates anchored to original start date (no month-end drift), positive decimal fee, active/paused/ended, project and lead access plus accounting permission, version checks, locked preparation and duplicate period prevention. Shared directory, separate Schedules/Billing History tabs, modal AJAX, private module synchronization. Existing stock bill workflow creates inventory movements and is unsuitable for agency service invoices. No verified general service invoice posting adapter identified. Period preparation explicitly awaits invoice workflow, does not advance schedule or create invoice, payment, voucher or ledger. Automatic invoice generation, verified payment linkage and partial payment reconciliation remain blocked; do not mark CRM-036 complete. Three date tests added, not executed locally; DB authorization, retries and rollback tests pending. Root PROJECT_UI_DESIGN_SYSTEM.md unavailable; existing shared directory pattern and AGENTS.md used. CRM-035 owner evidence: three scans returned zero notifications; delivery/client acceptance pending. WhatsApp HOLD unchanged.
Client browser checklist (pending): CRM > CRM Dashboard > Recurring Billing. BT01 separate tabs/shared toolbar/filters/pagination; BT02 create schedule for authorized agency lead with active service, monthly, positive fee, start date and paused status; BT03 edit fee/status, immutable identity/start/frequency; BT04 validate negative/zero fee, unauthorized lead and duplicate active schedule; BT05 active due period preparation creates one awaiting-invoice-workflow row; BT06 repeat preparation returns already prepared, no duplicate; BT07 future or paused period rejected; BT08 quarterly/yearly dates and month-end anchor; BT09 unauthorized project/finance access denied; BT10 two sessions AJAX refresh, no document reload, editing retained; BT11 verify no invoice/ledger/stock/payment records created and next due remains unchanged; BT12 stale edit rejected and rollback tested. Invoice generation/payment/partial payment tests remain blocked, not waived.


### CRM-036 scheduler and settlement checkpoint
Through 9932f9af: scheduled crm:recurring-billing every minute, optional --project and read-only --preview, persisted active operator permissions and existing locked SV workflow. Billing history shows invoice-specific verified receipts, paid/outstanding/excess and partial/full status. Receipt reference must equal invoice reference or invoice reference followed by /unique-suffix; only same-project/customer non-plot approved active canonical cash posting with exact receivable credit and linked ledger qualifies. Unverified matching receipts show review required; unrelated receipts never inferred. No new schema or financial writer. Existing terminal result at 4e9e1dba: 15 passed, one stale approval contract failed; cce0343c corrected assertion to unified configured policy; rerun required. Added decimal settlement tests. No local runtime execution. Client testing: configure service mappings and customer receivable; preview scheduler with --project; run only on isolated local test project; verify due generation, pending approval, approval then automatic advancement, repeat no duplicates, paused/rejected/revoked operator handling; verify invoice-linked partial/full/excess receipts through existing finance workflow, unrelated and reversed receipts excluded, unverified receipts review required; verify no stock movements, cross-project denial, rollback and concurrent retries. Existing receipt paths without canonical matching credit require finance review, not fabricated allocation. Full DB integration and client acceptance not verified. Root UI design file unavailable. WhatsApp HOLD unchanged.


### CRM-036 owner validation — 21700ed3
Owner supplied 17 passed tests / 462 assertions, 2.75 seconds; PHP lint, JS syntax command, Blade cache, clean Git and synchronized branch confirmed. Scheduler list contains crm:recurring-billing every minute. Project 3 preview returned {"due":0,"processed":0,"failed":0,"skipped":0}; this verifies registration and empty preview only, not actual generation/settlement. Previous stale SV contract failure resolved. Client owns browser acceptance. Latest checklist supersedes non-posting checkpoint: BT01 monthly/quarterly/yearly schedules; BT02 edit fee/status; BT03 service account mappings; BT04 due invoice generation in isolated project; BT05 SV approval; BT06 verified ledger; BT07 automatic advancement; BT08 repeat no duplicates; BT09 partial receipt; BT10 full receipt; BT11 excess; BT12 rejected/reversed handling; BT13 unauthorized project/employee; BT14 realtime; BT15 rollback/concurrent execution; BT16 no stock movements. All browser checks pending; comprehensive DB finance integration remains unverified.

### CRM-037 — KPI reports checkpoint through ce4d5e7e
Read-only KpiReports service, CrmKpiReportController, shared directory Blade/JS, route/dashboard entry and two rate regression tests. No schema changes. Metrics: current authorized active lead creation cohort and explicit conversion/closed-win denominators; approved closure duration/loss reasons; SLA elapsed response; structured actual-actor activities; authorized tasks/delivery/tickets; recurring MRR and verified invoice/receipt evidence; current recovery aging and promises; exact campaign-date CPL restricted to full-scope superadmin. Null means unavailable, not zero. CPA/ROAS, employee targets, shared contribution credit, commitment-to-actual allocation unavailable without verified definitions/evidence. Some aggregate drilldowns not implemented; date filters apply to event/cohort rows, current snapshots explicitly labeled. Role-based finance, project and lead scope applied. Root PROJECT_UI_DESIGN_SYSTEM.md unavailable; AGENTS.md/shared directory pattern used. Report-level date/scope controls added separately from shared column filters. Runtime tests not executed here. Client checklist: BT01 CRM Dashboard > KPI Reports; BT02 date and single-select scope filters; BT03 cohort counts and denominators; BT04 approved closure/loss evidence; BT05 SLA durations; BT06 actual employee activity attribution; BT07 finance visibility denied to unauthorized actor; BT08 verified MRR/invoices/receipt reconciliation; BT09 campaign cost unavailable without matching dates; BT10 task/ticket scope; BT11 recovery aging/promise and unavailable actual; BT12 evidence tab and shared Excel/PDF/print; BT13 no cross-project leakage; BT14 empty data/null and realtime refresh. All pending. CRM-037 core committed, full acceptance/scope pending. Roadmap progress: 37/42 mandatory milestones reached in implementation sequence, five subsequent mandatory milestones CRM-038–042 not started; seven tracker rows formally ACCEPTED (001–007), earlier partial scope/client acceptance remains open. CRM-043 optional HOLD excluded. WhatsApp HOLD unchanged.


### CRM-037 follow-up implementation
Owner screenshot confirms populated report and correct 3/11 conversion (27.27%). Top filter panel removed; date range/business/source/campaign/employee moved to headings, with server recomputation rather than filtering calculated numbers. Activity targets configured via authorized modal, existing settings key per employee/exact date range, positive integer and project lock; saving replaces existing same-period target. Joint contribution counts distinct actual activity actors, not inferred revenue split. Recovery compares verified booking receipts in range with noncancelled promises due in the same range; no fabricated individual receipt allocation. Incomplete receipt evidence yields unavailable. CPA/ROAS remain unavailable without verified attribution (conditional roadmap requirement). Client retest: heading filters, clear, exports, server recalculation, activity target create/replace, unauthorized target save, employee actual actor counts, joint lead evidence, recovery period comparison, missing/reversed receipt evidence, finance scope. Browser acceptance and DB integration tests pending. No migration. PROJECT_UI_DESIGN_SYSTEM.md unavailable; existing AGENTS.md/shared directory patterns used. WhatsApp HOLD unchanged.


### CRM-038 — AI monitoring and central provider integration
Core implementation through 7e62e526. Existing installation-wide Service Integrations encrypted profile (one ai row, no new table/column) supports OpenAI/ChatGPT, Anthropic/Claude, Gemini, DeepSeek, Mistral, Groq and xAI/Grok; exact provider model ID, API key, enabled status. Switching provider requires fresh key, no cross-provider reuse; blank key on same provider retains credential. Superadmin settings permissions, revision conflict, masked responses, fixed HTTPS endpoints, no redirects, synthetic test, no automated live test. Monitoring project settings default disabled, daily/weekly/monthly complete calendar windows, optional use of globally active AI provider, local fallback on missing/failing provider. Only aggregate counts sent externally, never lead IDs, names, notes or employee identities. Flags are review-only, no disciplinary actions; overdue/SLA are current snapshots. Scheduled command crm:ai-monitoring every minute with period dedupe, active operator and lead access recheck, bounded audit history; historical summaries restricted to original operator and reauthorized scope. UI shared directories, date heading filter, evidence links and AJAX settings. No migration. Tests added for calendar windows, repeated notes, HTTP fake privacy/failure and secret metadata. Local runtime and provider live tests not executed here. Client checklist: BT01 Settings > Service Integrations > AI Integration; BT02 each provider changes credential/model labels; BT03 save masked key and reload; BT04 same-provider blank retains, switching requires key; BT05 disable integration; BT06 synthetic connection test valid/invalid credentials; BT07 non-superadmin and stale revision denied; BT08 CRM Dashboard > AI Monitoring; BT09 date heading range and authorized evidence links; BT10 enable frequency and optional AI summary; BT11 run scheduler twice, one audit per period; BT12 provider failure local fallback; BT13 revoke operator/lead access and verify historical summary hidden; BT14 empty data/repeated notes review-only; BT15 no lead/task mutations and no PII in provider request; BT16 exports/realtime/validation/modal behavior. All browser/DB acceptance pending. Root UI design file unavailable; AGENTS.md and existing integration UI used. CRM-039–042 subsequent mandatory milestones; CRM-043 optional HOLD. WhatsApp HOLD unchanged.


### CRM-039 — Management Q&A and accountability (2026-12-16)
Core implementation: fixed read-only natural-language intent grammar, optional central AI intent classifier for allowlisted operational vocabulary only, no raw questions/record data/SQL sent externally; unsupported input rejected. Nine authorized evidence metrics with current snapshot vs period definitions, explicit project/employee/department/business/date filters, source links and exact-scope structured activity targets using existing employee KPI key. Internal notes are lead-bound, visible only to author and explicitly mentioned active users with current lead access; mentions use existing notification inbox with access recheck and idempotent request key, no note text in notification. No autonomous employee action. Shared directory evidence and notes, AJAX modal saves and validation feedback; internal notes exports intentionally disabled. No new tables/columns/migrations. Tests added for grammar, injection boundary, fake AI provider vocabulary and target key isolation; local PHP/database/browser acceptance not executed. Remaining acceptance: permission/scope integration, notification revocation/idempotency, target reconciliation, live provider and browser parity. Supported Q&A is bounded to nine metrics; broader open-ended report intents not implemented. Next mandatory milestone after review CRM-040; CRM-043 and WhatsApp HOLD unchanged.


### CRM-039 — Dashboard Blade syntax correction (2026-12-16)
Owner terminal at 718364e5: 44 tests / 238 assertions PASS, PHP/JS lint, Blade cache, four management routes and clean Git. Browser dashboard failed with unexpected endif at header line 20. Separated adjacent @endcan/@can permission directives onto independent lines and preserved all existing navigation and authorization. Added CrmBladeSyntaxTest to compile dashboard, role dashboard, management, management scope, monitoring and KPI views then PHP-lint the compiled source; view:cache alone is not a syntax acceptance gate. Local regression and browser retest pending. No database changes. Future browser instructions must include navigation, actions, test data and expected result per case.


### CRM-039 — compact reporting UI (2026-12-16)
Owner rejected persistent top report filters and native multi-select. Question and report scope moved into same-page Ask a question modal; main card now has one-line result/scope summary, separate answer details modal and existing full-height directory with heading filters, exports and pagination. Searchable Bootstrap4 Select2 (existing local dependency) for scope and mentions, chip selection, multiline note height, modal-scoped dropdowns, AJAX success closes query modal; cancel retains last applied evidence. No backend/schema changes. Browser acceptance pending: no permanent top filters, internal table scrolling, searchable fields and multi-mention, cancel/reopen, ask success/error and scope summary, notes and targets regression. Permanent UI rule: report-wide parameters not represented by table columns belong in a compact report/query modal; actual table filters remain in column headings; never reserve persistent top panel space for report inputs.


### CRM-040 — integration reference contract (2026-12-16)
Core implementation: dedicated explicit Sanctum project/adapter ability, existing project/lead permissions, operator-scoped customer mapping, paginated lead/activity/ticket/booking sale/recovery reference reads, authenticated inbound reference webhook, durable idempotent event receipts and safe retry logs in pending_updates. No migration, no finance mutation. Retry uses identical event UUID/payload. Existing capture/mobile routes unchanged. No live adapters, outbound webhook delivery, token management UI or offline PWA implementation; separately scoped. Tests added for guest access and digest; full DB replay/access integration and runtime tests pending. Client checklist updated with 42 milestone index, revised CRM-039 detailed cases and CRM-040 API steps. CRM-041/042 remain pending. Owner approved CRM-039 UI visually; no claim of full client acceptance.

### CRM-041 — migration rehearsal and regression (2026-12-16)
CRM-040 owner terminal at d5b74d85: 49 tests / 267 assertions PASS, compiled Blade and PHP lint PASS, four API routes, eight-project posting integrity audit clean, synchronized branch. Authenticated replay/access and client acceptance remain pending.
CRM-041 adds read-only crm:rehearsal snapshot/compare, keyed fingerprints of selected existing CRM, booking and finance reference fields, row counts and IDs, fail-closed schema/key mismatch, explicit isolation confirmation and private non-overwriting evidence files. No new database table, column or migration. Snapshot test uses disposable in-memory fixtures only. This is not a backup, complete database checksum, or proof of restored production data. Stop application traffic, scheduler, workers and external ingestion on the isolated restore before capturing/comparing; retain same APP_KEY privately; never run on production. Actual backup/restore, existing migration rehearsal, regression output, baseline comparison and client sign-off must be executed by owner; no automatic production migration or rollback. CRM-042 remains pending.


### CRM-041 — targeted regression correction (2026-12-16)
Owner pasted combined regression tail: 223 passed, 10 failed, 1186 assertions; migration pretend nothing pending and snapshot comparison matched. Log begins mid-rendered HTML, so complete failure inventory unavailable. Corrected report scope to use server-selected normalized mode and updated obsolete static-option assertions to actual popover state/summary; assignment archive fixture now loads existing archived migration from old_migration; finance/lead isolation fixture provides active selected project and eligible actor so 404 domain guard is tested after authorization. No production authorization bypass, schema or migration changes. Targeted tests and combined CRM regression rerun pending; full ERP suite deferred until these pass.


### CRM-041 — second targeted regression correction (2026-12-16)
Owner output at 2ab30463: report 8/42, archives 7/43, rehearsal 2/8 pass; combined CRM 229 passed / 4 failed (1213 assertions); separate finance approval 4 passed / 14 failed. Updated UI source contract to shared cell skeleton and current confirmation/JSON flow. Mobile audit fixture now models active project/actor, catalog, primary owner and actual owner read permission, retaining real controller and audit assertions. Finance fixtures provide selected project, persisted source ownership and current granular permissions; direct controller domain mismatch asserts ModelNotFoundException (HTTP renderer maps to 404). No production guard changes, no new schema or migrations. Retest all affected classes independently and combined CRM before full suite. Runtime verification pending.


### CRM-041 — remaining mobile audit fixture correction (2026-12-16)
Owner run dd5085fb: combined 232 PASS / 1 FAIL, 1235 assertions; finance approvals 18/106, lead approvals 9/63, modern UI 3/56, rehearsal 2/8 pass; eight-project posting audit clean. Remaining 403: newly created Eloquent user was not refreshed after database default status assignment; mocked raw attributes lacked active status. Explicitly assign active status, use fresh persisted actor with real create/read permissions and assert project access before invoking real API middleware/controller; disable exception rendering in this success-path test to expose underlying failures. No production changes or migrations. Local rerun pending.


### ERP-R03 — ninth repair batch
Owner run 1e208347: 144 passed, 45 failed, 1049 assertions; eight-project read-only finance audit clean. Confirmed JV idempotency conflict was an uncaught DomainException (HTTP 500). Handle domain conflicts after durable transaction rollback as HTTP 409 or browser validation error; retain replay integrity and no-mutation assertions. Added existing buyer snapshot/agreement fields to isolated booking fixture. Stock approval regression now verifies four mirrored ledger legs and nonzero balanced totals alongside existing typed source and batch checks. No active schema changes, no test skips. Remaining verified instrument, approval, payroll and legacy workflow regressions still open; runtime retest pending. CRM-042 remains HOLD.


### ERP-R03 — tenth repair batch
Owner 06c13600: 146 passed, 43 failed, 1053 assertions; JV conflict and stock approval now pass, all eight project audits clean. Explicitly select the supported immediate-sale configuration in two legacy immediate-sale tests (draft lifecycle remains enabled by default and separately covered). Introduce isolated verified online/cheque source and event fixtures, immutable allocation storage, and source IDs for legacy PPR deposit scenarios, using the current PassedBankVoucherClaim checks rather than bypassing them. Runtime verification pending; historical pending-bank expectations and correction cases may require further contract alignment. No production code/schema changes or test skips; CRM-042 remains HOLD.

### Plot Receive Payment register — Plot # column (2026-12-25)

Daily Entries → Plot Receive Payment now shows **Plot #** directly after Customer in the existing filterable register. Original single-booking receipts use their stored, same-project plot link or exact original customer-ledger plot, then the exact same-project/customer booking only if no historical plot link exists. Typed multi-plot receipts preserve their allocation plot names after ownership transfer or reversal; pending/rejected approval drafts require matching current booking identities. Multiple verified plots are comma-separated. An unresolved reference appears as `—`, never another plot selected only by customer; no ledger changes or migration are required. Browser QA: open the PPR register, verify Advance and Installment vouchers against booking plot numbers, inspect any multi-plot/approval record, exercise the Plot # filter and sorting, and verify the print action and amounts are unchanged.

### ERP AI-001 — Employee Task Management assistant (2026-12-26)
First scoped web pilot: Super Admin > Settings > AI Assistant. Separate encrypted `erp_assistant` configuration row in existing `service_integrations` (no new table/column/migration); disabled by default; local/testing-only deterministic Mock mode, live Groq or OpenAI with selectable model, provider-matched speech recognition or browser recognition, installation-wide daily request cap (use a persistent cache), no automatic paid fallback, no speech output. API keys are write-only/masked and changing provider requires its own key. AI chat is available to active users with existing read employee task permission in their authorized selected active project. No new permission, direct database writes, SQL, arbitrary routes or model-executed calls. User-entered commands and draft fields go to configured provider only in Live mode; don't use real client financial/personal data with free testing accounts. Voice recordings are bounded to 30 seconds in UI and 4 MB server-side; review the transcript before sending. Server validates model JSON, exact employee/task matching and permissions; session drafts and one-time navigation handoffs expire after 15 minutes and bind actor/project. Existing task directory/list/filter, simple and recurring create/edit, detail, status, work timer and archive/pause/resume controls are reused; assistant prepares the real modal only, human Review & Save opens existing SweetAlert2 with actual form values, cancel writes nothing, existing AJAX route validates/records actor/notifications and refreshes table. No accounting/attendance/other module AI integration in this phase. No new schema; no server deployment. Verification: 42 focused PHP tests / 591 assertions, task clock JS, real Blade form/jQuery DOM assistant regression (jsdom), Blade cache, diff check PASS. Live provider and physical microphone not exercised without user's free API key; local browser acceptance pending.
Local acceptance: (1) Super Admin > Settings > AI Assistant: select Local mock, name Robin, Groq model openai/gpt-oss-20b, no key, save; widget appears. (2) Dashboard > floating bot > Create a task > Simple > employee: QA Sales Officer, title: Testing, priority: medium, start date today, end date tomorrow, description testing. Exact active employee must exist in selected dummy project. Verify auto-navigation and real modal, editable fields, review then Cancel (no row), Confirm (one row and ordinary assignment notification). (3) Create schedule > employee: QA-01, title: Weekly QA, priority: high, repeat every 1 weeks, next assignment: 2099-01-01T09:00, due within 2; change date to desired future time. Review and confirm; verify Task Name & Repeat Settings. (4) Show overdue tasks; show task #ID; edit/update/status/timer/archive by authorized role, no submission until confirmation. (5) non-manager own-only; cross-project and inactive employees, duplicate names ask code; disabled and expired handoff; invalid field feedback. (6) Live mode Groq, free key from console.groq.com/keys, model openai/gpt-oss-20b, speech Groq Whisper Turbo, daily limit 80; no paid upgrade. Try typed Roman Urdu and short mic recording on localhost/HTTPS, verify transcript and send; invalid key/quota display safe error, no automatic fallback. (7) Verify normal manual task/timer operations still work and CRM AI integration untouched. Mock is grammar-based, not a real language model; live AI reliability depends on provider and requires acceptance. User will choose production provider after local testing.

### ERP AI-001 — live task-type conversation correction (2026-12-26)
Local browser report: Robin navigated correctly, but repeatedly asked Simple or Scheduled even after the user selected Simple. Live intent parsing now explicitly receives the pending conversation stage and handles natural Urdu/Roman Urdu/English replies, including one-off and recurring descriptions. Unambiguous short answers to the pending choice are resolved locally without another provider call; optional type buttons are conveniences, not required commands. Longer conversational requests still go to the configured AI, including user-entered voice transcripts. Once selected, an erroneous repeated choice response cannot discard the selected type or accumulated fields. Existing project-bound handoff opens the actual task/schedule editor, with review and user confirmation before any write. Regression coverage reproduces the repeated provider response, navigation handoff, natural contextual follow-ups, direct selection at exhausted quota, actual editor-open/choice controls in DOM and no unauthorized writes. No schema change, migration or deployment; real provider/browser and microphone acceptance pending.

### ERP AI-001 — Roman Urdu voice and conversational confirmation (2026-12-26)
Local voice QA showed mixed Hindi/English script and merged words (e.g. "task managment openguru"), plus natural save replies and punctuation not triggering submission. Groq now uses multilingual Whisper Large v3 with the Urdu language hint, concise Roman Urdu and ERP vocabulary prompt, zero-temperature decoding, and browser echo/noise suppression/gain. A separate configured-model JSON correction pass transliterates and corrects obvious recognition errors before presenting the editable Latin-script transcript. It rejects Hindi/Urdu script and changes to existing numeric tokens rather than silently guessing; the user still reviews and sends the transcript. Browser-recognition mode uses the same cleanup when live; offline Mock never calls an external provider and asks for typed Roman Urdu if its browser returns Urdu/Hindi script. Every attempted provider call counts against the existing daily cap: usually two for recognition and cleanup plus one for interpreting the sent command; a direct affirmative reply may not require the third call. No paid fallback or new credential.
Natural-language task/schedule save requests are classified in context, not limited to dedicated phrases. When the real form is ready, Robin displays its actual field summary and asks whether to submit. An explicit conversational approval against the same current draft and exact reviewed editor snapshot uses the existing validated AJAX save path, with normal RBAC, CSRF, success/error feedback and assignment notifications. No model-supplied mutation, URL, HTML, hidden method or new field can be submitted by the confirmation response. No review, changed form, stale draft, denial, ambiguous/question/conditional or invalid fields requires another review or no action. Manual Save and action-only archive/toggle retain the normal SweetAlert2 confirmation. Tests simulate real provider outputs and voice UI, Roman Urdu cleanup, incorrect script/numbers, natural approval, negation, stale snapshot, cancel, one actual existing-form submission and reset. Actual speech accuracy and live Groq behavior must be verified on the user's local microphone; perfect recognition is not guaranteed. No new schema, migration, server deployment or other module changes.

### ERP AI-001 — contextual save and missing-field recovery (2026-12-26)
Second local browser QA reproduced "Save karo us ko" / "Is task ko save karo" being misclassified as unsupported while Employee* was blank; the standard editor correctly blocked submission. Clear save intent is now recognized in context using flexible Roman Urdu/English word order and pronouns (not required fixed lines), without another provider call. Complex natural replies still use the configured model, with missing-field labels in context; a bounded focused confirmation classifier handles unsupported/no-action responses only when an active task form exists and quota remains. Explicit negatives, questions, quotations or field edits cannot become an approval. Exact employee name/code answers recover the open draft using the same selected-project-only lookup, retaining all task details. When Save is requested, the actual visible editor reports specifically which required fields are missing, highlights them with the existing validation feedback and asks for the employee name/code instead of navigating or repeating generic instructions. After a valid preview, conversational approval applies only the reviewed form through the unchanged normal ERP save route. Tests reproduce the exact reported commands, pending employee, exhausted provider quota, natural paraphrase fallback, edit/negative guards, real DOM red-field recovery and one confirmed save. 49 PHP tests / 738 assertions, existing task clock and actual editor DOM regression verified; local live acceptance pending. No new schema, migration, deployment or unrelated refresh changes.

### ERP AI-002 — authorized global assistant and Pusher-first updates (2026-12-26)
The assistant is now available to authenticated active users with an authorized selected active project, not just Employee Task Management users. A static, server-owned catalog covers 127 actual ERP navigation destinations/variants across all current sidebar sections (dashboard, definition, administration, correspondence, stock, CRM, plot/booking, employee/attendance, daily finance, reports and settings). It checks the destination's real middleware, existing stock/finance ability, voucher availability, feature/role restrictions and selected project before generating a relative URL. Access is rechecked on navigation handoff and each form continuation/approval; a denied user receives a clear permission error and no destination/action. Model output never controls an arbitrary URL, selector, method, ID, SQL or direct server write. Attendance remains machine-only.
35 additional explicit existing create/preparation form adapters (18 definition, 17 business) now cover project/sector/area/plot/block, staff and employee definitions, labour/site/contractor/dealer/account definitions, CRM lead/ticket/campaign/automation/billing/management, booking/proposal, stock item/party/entry/bill, correspondence category/draft, bank deposit/withdrawal and plot payment preparation. 13 ordinary permitted create forms (project, sector, area, plot, block, employee, department, designation, employee category, lead, ticket, stock item, letter category) consume a one-shot conversational approval only in their exact verified synchronous existing submit handler, preserving normal validation, authoritative request permission and manual SweetAlert2 behavior. The verified server save result drives the assistant's success/error expression; a failed/unconfirmed response never claims success. 22 sensitive or dependent-editor adapters prepare only and require existing human controls, selections and approvals. This does not implement every possible edit/delete, authorization grant, accounting posting/reversal, file transfer, customer-sensitive export or external send: unsupported actions are explicitly reported, never guessed or executed. Existing specialized task actions remain unchanged. The static action registry enforces original route middleware and permissions, scalar allowlisted typed fields and exact loaded select labels/codes; no secret, upload or hidden identity input is supplied by the assistant. Missing/ambiguous selection is reported; reviewed snapshot includes actual form values and hidden method/action, and changed/replayed approval cannot submit. Model prompts include compact non-record catalog labels and only user-entered content, not database rows or credentials.
Robin's native SVG/CSS mascot has idle eye movement/blinks, listening/thinking and short success/error expressions; keyboard focus, reduced-motion and hidden-tab handling; no extra network request. Pusher-first shared realtime coordinator replaces application periodic AJAX while the authenticated private subscription is healthy: actual typed invalidation events fetch only registered relevant data, coalesce bursts, defer hidden/busy editors, reconcile once on subscribed/reconnected state; disconnected/disabled visible-online mode retains fallback polling. Inbox, tasks, recurrence, plot map and branding/media previously timed reads use this coordinator; existing CRM/admin changes emit scoped after-commit invalidations where needed. Initial page/bootstrap reads, user actions and real event/reconnect reads remain; the idle healthy state issues zero timed requests in fake-clock and actual inbox DOM fixtures. Laravel Debugbar should be disabled (DEBUGBAR_ENABLED=false) for realistic browser/network testing; best-effort missed events or uninstrumented legacy/direct SQL writes require manual refresh or reconnect. No table, column, migration, data modification or server deployment is added.
Local browser acceptance: set existing Groq key (no paid fallback), Ctrl+F5 and reset Robin. From dashboard ask for Employee Attendance, CRM Leads, Plot Sales, Cash Book, Party Ledger, Stock and Definitions using natural text or voice. Verify an own-project employee without the relevant permission is denied with no navigation; test lack of create permission on a visible read page. In a dummy project say "new area banao, name Robin QA", inspect real editor, provide missing fields, review and say "is form ko save karo"; verify one actual area and real success expression. Test cancellation, invalid/missing field, ambiguous option and manual changed snapshot; no premature save. Try CRM lead/ticket and stock item; financial/booking prepares show manual review required, not a posting. Verify voiced text appears Roman Urdu and can be reviewed. DevTools Network: after initial page requests and authenticated Pusher subscription, leave tab idle >90 sec; no periodic inbox/task/plot/branding fetch; change a task in another authorized session, verify event-driven refresh; disconnect Pusher (keep internet and page online), fallback resumes; reconnect one catch-up; recheck hidden tab/active form and notification count. Do not use real client records with a free AI key.

### ERP AI-002 — unified AI Integration settings and movable Robin (2026-12-26)
System Settings > Service Integrations > AI Integration is now the single configuration entry. Its modal has separate Robin Assistant and CRM Monitoring sections and independent Save actions, retaining the two already-encrypted service_integrations profiles (erp_assistant and ai), revisions, masked write-only keys, enable/mode and permission checks. Removed the extra top-level AI Assistant tab; the existing deep link opens Robin within the unified modal. CRM Monitoring remains aggregate-only activity/inactivity, overdue, unanswered and duplicate-note review summaries and restricted management metric classification; it is not Robin's action engine. The directory safely summarizes both profile states without exposing credentials; an unavailable Robin profile does not block Pusher and other service settings. CRM AI accepts legitimate provider-qualified model IDs like openai/gpt-oss-20b, still using fixed provider destinations; no automatic copying, billing activation, migration or schema change.
Robin floating button supports desktop/touch dragging with click/drag separation, viewport clamping, arrow-key moves, Home reset, and per-user browser-local fractional position persistence through page navigation/resize; chat panel follows its position, including existing modal focus boundaries. No network or database writes for dragging. Local Pusher remains configured through encrypted Service Integrations > Pusher / Realtime; no .env credentials needed when DB profile is saved. Verification: 69 PHP tests/1501 assertions, unified settings actual DOM, drag and existing assistant/mascot DOM, Blade cache and diff check PASS. Physical browser drag, config modal and actual Pusher configuration acceptance pending; no deployment.

### Robin: filtered Party Ledger report

- Read-only `show-party-ledger` action accepts natural spoken or typed account names and a requested period/range; e.g. "Cash in Hand ka is month ka party ledger dikhao". A bare "open Party Ledger" still opens the filter page.
- Relative calendar periods use Asia/Karachi. Current month is the first through last calendar day, month-to-date ends today, previous month uses its full calendar range, and custom dates are validated.
- Resolve the exact selected-project head/subaccount relationship on the server, recheck the existing report permission on navigation and POST, and ask when no match or more than one pair exists. The provider receives semantic filters only, never account IDs/balances or ledger rows.
- The existing Party Ledger form selects the mapped head, dependent subaccount and dates, then submits its normal read-only Show action in the current tab (avoids asynchronous popup blocking). Manual Show retains its existing new-tab behavior. No save confirmation or ledger writes, no schema change.
- Regression: `php artisan test --filter="ErpAssistantTest|ErpModuleCatalogTest|RemainingReportAndPartyScopeTest" --no-ansi`; `node tests/js/erp-assistant-party-ledger.test.js` (jsdom). Browser acceptance: use the reported Roman Urdu command, verify actual report title, party and date range; test an unknown account and a user lacking Party Ledger permission.

### Robin: contextual queries and continuous voice

- Robin uses the currently authorized ERP menu page as a static context hint (no raw record IDs, filter values or URL forwarded to the AI), a bounded pending clarification and the existing actor/project-scoped draft. Short follow-ups retain the previous filter/action, and ambiguous requests ask a specific question. All requested operations go through existing authorized routes or allowlisted real controls, not arbitrary endpoints or model-generated selectors.
- Read-only actions include the Party Ledger, Cash Book, Bank Book, Trial Balance and machine-origin Employee Attendance; CRM lead scope/search/follow-up filters, plot availability/type/number, Daily Voucher filters, stock entry/billing/item/party/report filters and employee/staff directory filters. Task lists and scheduled-task filters include named employee, own/all authorization, date range, status and priority where present. Unsupported report/filter/action combinations explicitly explain the missing capability rather than rendering a misleading unfiltered page.
- Existing 127 authorized navigation destinations, task-specific actions, and 35 create/preparation actions remain available. Existing authorized review and submit routes remain authoritative; financial posting, reversal, sensitive setup, and destructive operations are not automatically approved. Attendance remains read-only, sourced from attendance machines.
- Hands-free voice: one intentional mic click starts the current tab's session; after a completed utterance (~0.9–1 second of silence) Robin transcribes and processes it. It can queue one additional complete command while processing; queued speech cannot approve a form that wasn't reviewed then. Browser speech uses supported interim text; configured provider uses local voice activity segmentation and shows the transcript once the utterance finishes, with no idle uploads. English is the initial language; language switches automatically from the latest meaningful text or voice command. The configured audio provider auto-detects each utterance (no forced language). Browser-only recognition supports a single locale per utterance and adopts the most recently detected language on the next utterance, so use the provider mode for reliable language changes within speech. No language selector is shown. Natural closure or a 30-second idle prompt followed by 15 seconds without speech turns off the mic and closes the panel. Explicit stop, hidden tab, logout and expired voice sessions release recording resources; a valid one-time same-user/project navigation handoff can resume within a 10-minute maximum. Browser permission restrictions may require a new click; no microphone runs secretly in another tab. Read-only printable reports use a same-origin report viewer in the ERP shell so Robin remains available; the manual Show action is unchanged.
- Regression: the assistant PHP feature, catalog, permission, notification and existing ERP tests, plus JS `erp-assistant-voice`, `erp-assistant-report-dom`, `erp-assistant-directory-queries`, task and global editor DOM suites. Real browser/microphone/provider acceptance is still required locally.

## Client full software retest — 26–27 December 2026

Source: client-supplied 24-page “Full Software Retest - 26 Dec 2026.pdf”. The client reported 97 menu pages HTTP 200, 89 opened in browser, 17 of the earlier 21 checklist points passed and four partial. This batch addresses numbered defects against the latest development branch, not by changing staging history. Each status below means implemented and tested in isolated fixtures; the client must retest with real data. Existing business-row history, project boundaries and native permissions remain authoritative.

### Confirmed shared UI, definition, CRM and audit fixes

- **#8** missing legacy loading.gif is replaced on rendering by a bundled fallback when absent, including the System Settings preview; existing valid uploads retained. Loading title now English. Reports menu is grouped as Financial, Sales & Booking, CRM; authorized Customer Report and Leads by Users links use real existing report routes, not placeholders.
- **#2, #30–32** phone optional for all Party Accounts; normalized exact scoped duplicate main/party validation, combined CNIC + phone duplicate guard; valid dashed CNIC accepted and stored in normalized digits, without altering historical accounts or assuming the same party on two distinct plot/customer mappings. **#10** Add Employee fetches fresh eligible active unlinked users for the selected project in a one-shot request when opening the editor; native staff creation and generated code verified.
- **#33, #34** case-insensitive department duplicate rejection and explicit Rate per Unit plot label are already present in the latest branch, verified by regression. No legacy duplicate deletion.
- **#13–17, #19–23, #27** default lead follow-up uses today's Pakistan date/end-of-day; primary-owner reports avoid duplicate counts after ownership shift; search and timeline use status labels, local dates and actor names; typos corrected. Explicit current-project monitoring grants read-only lead access; survives transfer, revoke removes access, other records remain hidden. Transfer sends durable notification; overdue urgent/high leads (including past-day backlog) alert authorized owner, assigned monitor and superadmin, no duplicates. CRM report data and staff filters restricted to actor-visible selected-project records. Both CRM report routes require lead-report and read-lead access; Robin rechecks authorization. Live cron must continue running the existing scheduler.
- **#18** newly seeded sales roles include the existing Call Logs create permission; custom existing roles still require an authorized admin to explicitly grant Call Logs → Create Calllog, never mass-elevated. **#24** recovery-linked information remains permission-gated; monitor sees an explanatory message if lacking existing booking/accounting report rights, rather than leaking finance data.
- **#37–40** Information & Contact saves (including valid unchanged submission), authentication and failed login/logout attempts, and rejected sensitive mutations captured without credentials, request body or fabricated changes. Project/actor/route/date filters and export/detail use the same authorization; old action rows with no reliable project context not retroactively guessed. Existing audit tables only. MySQL trigger rollback/real production context acceptance still pending.
- Existing baseline tests for stock mobile authorization and directory filtering were updated to the already-existing employee-token and actual accessible shared-filter contract; no production permission was loosened.

### Booking and financial reporting
Source: Full Software Retest – 26 Dec 2026, findings 4, 5, 11, 12, 25, 26, 28 and 29.

| Finding | Code remediation | Browser verification |
|---|---|---|
| 4 | File Transfer previews old owner's active EC balances using the same existing settlement calculation, displays outstanding/pending amounts and blocks Clear before confirmation, includes clear/reopen guidance. Shift remains available only with no pending payments. The locked transaction revalidates, never trusts the preview. | Open affected transfer, clear blocked before the confirmation, switch to Shift and review, or pay EC and reopen. |
| 5 | No broker displays No dealer assigned instead of Select dealer. Initial authorized agreement flow remains available. | Open Dealer Agreement Revisions and inspect booking without broker. |
| 11 | New sales vouchers and newly written sale source include exact sale value in description; legacy BO source prefix remains intact for display identity. Posted historical narration untouched. | Make a fresh booking and inspect its SV/ledger description. |
| 12 | Canonical voucher number and compatibility field remain matched, hidden, and distinct from the configured public display sequence. Visible number is one readonly preview; tab snapshots retain that display preview rather than substituting canonical number. | Daily Entries → DR; switch tabs and confirm only one visible next display number; save and check actual allocated number. |
| 25 | Current position recovery = verified current-owner PPR receipts + transferred credit. Former owner cash stays in history; mixed transfer refund is not current paid. Excess is explicit (Sale − Recovery = Outstanding − Excess). Monthly figures use receipt and transfer dates. | Booking & Dealer Financial Dashboard; compare current sale/recovery/outstanding with customer-wise and plot/sale reports. |
| 26 | Dealer-wise direct broker attribution resolves booking broker subhead through project-specific dealer mapping, combines distinct booking IDs with approved agreement attribution, adds Sale Value without fabricating commission. A co-dealer's full attributed sale is not additive across dealers. | Dealer-wise report; compare actual booking counts with Project Recovery. Zero agreed/approved remains appropriate when agreement/approval is missing. |
| 28 | Not a defect: configured bank/cash display label can differ from ledger account name (client confirmed in section 11). | None. |
| 29 | Plot Inventory chart only renders an empty message when the actual server values are zero; chart uses exact sold agreement and unsold/held estimated data, no repeated total slice, and common bundled Chart.js instead of an unpinned CDN. | Verify all five charts, financial labels, and tooltip values with a populated current project. |

Tests use in-memory fixtures (no staging writes). For a 500.00 new sale with historical former-owner receipts 100.00 and current receipts 75.00, refund-only recovery is 75.00 / outstanding 425.00; a partial 60.00 shift yields recovery 135.00 / outstanding 365.00 even though historical receipts are 175.00. Confirmed full shift also reconciles. Transfer charge test excludes different project/customer/plot and inactive EC rows and rejects forged Clear through locked server method. JS DOM exercises the real form and confirms no POST before confirmation; chart JS verifies bundled version-compatible config. New sale posting and chart Blade rendering verified in PHP. No migration, schema changes, or historical accounting mutation. Live browser/customer data verification pending.

### Finance workflow and notice evidence

- **#1** Commission Vouchers: authorized direct approval policy now exposes Approve and Post on draft row and edit page. Central approval remains enforced when enabled; queued requests go to Voucher Approvals, no posting bypass or repeated ledger batch. Existing draft without an approval request can be reviewed and resaved under current policy when centralized approval is required. Native create/approve/replay and permission tests verify the actual route.
- **#3** Daily Entries → Online Transactions: incoming receipt requires a configured active receiving bank in the selected project. Persist exact project-bank profile and ledger mapping identity in existing receiving-account evidence, not free text; show human label. Party/customer mapping is independent. Existing ambiguous transaction must be reviewed/reselected and reverified before source allocation; never infer a bank or mutate existing linked postings. PPR/ECP picks only exact verified matching source.
- **#6** PPR cash/bank debit selector uses configured current-project funding account identities; Bank Charges is not a funding account. The writer validates the selection again.
- **#7** Commission voucher terminology Debit/Credit only. Default chart and data-only idempotent migration `2026_12_27_060000_provision_commission_expense_accounts.php` ensure the documented Dealers Commissions subaccount under uniquely classified Direct Sales & Dealer Commission (Purchases & Direct Project Costs). Missing/ambiguous/unclassified/inactive/archived mappings are not silently repaired. No new tables/columns and no rewrite of existing vouchers/ledger history; back up database before applying the migration.
- **#35** Voucher Settings lists active Super Admin or eligible active selected-project users with the exact voucher family's View, Approve and Reject permission (legacy explicit voucher approver grant preserved). Approval eligibility and assigned non-superadmin self-submission restrictions are rechecked server-side. Authorized queue users see their assigned pending items only.
- **#36** empty mandatory project account mapping gives actionable settings guidance. Existing valid booking agreements are not remapped or treated as invalid simply because later configuration is missing. Existing notices needing verified fine classification remain blocked with a clear message until actual selected-project fine charge type IDs are confirmed; use existing `NOTICE_PROJECT_FINE_TYPES` configuration (see Notice Letterhead tracker). No guessed IDs, no automatic assumption of zero fines.

### Task management (explicit team assignment approved by owner)

- **#47–50** list/detail use elapsed overdue and frozen late-completed duration; create only accepts and preserves New/Pending; rework requires Completed and manager authority; unauthorized timer has clear assigned-employee message. Native permissions and one running timer enforcement retained.
- **#56–57** Employee Management → Employee Task Management → Manage Task Teams. Authorized administrator selects active manager and active employee profiles from the selected project; clear selection revokes the team. Manager sees own and explicit team task records and can create/review/rework only with the applicable existing action permission. No implicit project-wide access. Existing typed pending_updates metadata stores team grants; native web, mobile APIs, dashboard, inbox, recurrence and Robin filters enforce it. Revocation prevents future unauthorized recurring task generation; history is preserved.
- **#58** refresh requests defer while an actions menu/modal is open, including in-flight updates; healthy Pusher remains event-driven without recurring polling. Live disconnected fallback retains guarded refresh. The installed Android app's presentation of new late-duration fields requires a future APK rebuild; API parity tested.

### Non-defects and deferred feature requests

- **#9** old release-era cancelled customer and labour records require separate, verified reconciliation/owner approval; no changes made. **#28** cash/bank profile display name versus underlying ledger name is intentional and confirmed in client report.
- **#41–46** inward correspondence, CC/enclosures/reference, signatory, delivery proof/date, extra templates, Email/SMS delivery are new feature requests. Outstanding real letterhead/profile and notice issue browser acceptance requires an authorized test profile.
- **#51–55** task evidence file upload, configurable advance reminders, conversations, subtasks and separate performance report are new features. The report also proposes 15 new CRM reports (including target setting) and 8 task reports with date/employee/monitor filters and print/Excel/PDF exports. Treat these as a distinct implementation backlog, not as verified existing bug fixes; do not introduce tables or new schema without explicit approval.
- Historical staging data, current live settings/permissions and browser/worker state were not modified. Retest both server directories only after local approval, backup and staging smoke.

### Integrated verification

- Final focused combined Laravel regression: **679 passed / 7,510 assertions**; includes real tested finance/booking, CRM, task teams, native permissions, Robin, audit and definition entry points. All 27 repository JavaScript suites passed; Blade compiled and Git whitespace checks passed.
- Wide legacy suite was not clean before this batch (baseline: 1,674 passed, 111 failed, 2 skipped). Comparing the broad run against the unchanged base exposed additional compatibility defects in old booking lead fixtures, the authorization-scoped notification fixture, and three changed static UI/middleware expectations; these were corrected and re-tested in the final focused suite (including entire VoucherClearanceFlowTest and NotificationInboxTest). Unrelated baseline failures are not claimed as resolved.
- No new tables or columns. One forward-only data-provisioning migration, tested for idempotency/table-list/history preservation. Do not skip the local database backup/migrate/status and active posting balance audit when testing with actual MySQL. Staging browser acceptance, real scheduler, and live database checks remain pending.

## Robin access controls and Settings rendering — 2026-12-27

- Fixed Settings page PHP parse error by making the adjacent Blade @php expressions proper block directives. Regression exercises authenticated GET /admin/setting and Service Integrations, text fields, actual loader fallback/custom image and the floating assistant HTML presence. Unlike view:cache alone, compiled PHP is parsed; all 36 touched Blade files parse successfully.
- Three independent access gates: System Settings → Service Integrations → AI Integration → Robin Global Active/Inactive preserves existing mode/provider/model/key/speech configuration; Administration → Roles → Robin AI Assistant → `use erp assistant` explicit role entitlement; Administration → Users → Robin Active/Inactive individual switch (owner only, selected project, permission and revision checked). Individual access defaults active for explicitly permitted roles; no role permission means no access, regardless of individual switch. The permission-registration data-only migration grants protected owner roles only; grant other roles deliberately. The ordinary user account active status is unchanged.
- Existing encrypted service_integrations records persist global settings and per-user access switches/audit. No new tables or columns, API keys stay redacted. Initial page shell does not render the floating assistant for a denied actor; status/chat/voice and assistant-marked native submissions recheck permissions and revision, project scope and ordinary action permissions. On denied open-tab commands the client hides Robin and releases voice resources; no idle AJAX polling added. A page refresh reflects newly enabled access.
- Final focused regression on integrated branch: 163 PHP tests/4,137 assertions PASS, all 27 JavaScript suites PASS, 36 changed Blade templates parse and cache builds. Live local browser acceptance remains pending; no staging release.

### Assistant name and Users status-column browser correction

- Users directory now has a distinct, filterable `<configured assistant name> Status` column for authorized owner administration. Login status is unchanged. Same accessible green/checked and red/unchecked switch styling, visible text consistent with saved state, aligned skeleton/data/export column counts. Individual settings still use existing records and selected-project authorization; rows outside the selected project do not expose a switch/state. Select their project before changing access.
- Current validated assistant name is used for Users status/confirmation/messages, Settings integration tab/list/form labels, role permission group, rendered assistant header/drag help/ARIA and current-page name matching. Stable persisted permission/service/route/DOM identifiers are unchanged, and default Robin remains the safe fallback when configuration is unavailable or invalid. No new network polling or schema/migration changes.
- Verified actual authenticated Users and Settings responses with a configured alternate name Atlas; header and row/skeleton counts, per-user toggle with another project denied, login status unchanged, role label, launcher and current-name navigation. Final integrated focused suite 167 PHP tests / 4,222 assertions and all 27 JS suites pass. Browser acceptance on the user's local project remains pending.

### Robin: quota-safe voice and navigation reliability (2026-12-27)

- Reproduced reported `Show me dashboard.`, `I want to add a new plot.`, and misheard `task managment openguru`. Unambiguous whole catalog requests resolve in the ERP without a text-model call, even at the provider or local usage limit. New explicit navigation can leave a stale report clarification; actual data/filter requests still use the contextual semantic interpreter. Form-opening requests never submit, and native permission/project/review checks remain authoritative.
- Provider voice automatically detects language. Clean Latin English/Roman Urdu is preserved rather than sent to the text model again. Exact known navigation speech repairs do not modify arbitrary record names, numbers, amounts, denials or approvals. Non-Latin transcriptions still require a bounded validated transliteration call; failed or wrong-script transcription never executes. Voice capture uses mono preference, adaptive quiet-speech threshold, slightly longer silence segmentation; no idle audio uploads or periodic API calls. Live microphone quality depends on device, browser, acoustic conditions and provider.
- External HTTP 429 is explicitly distinguished from the ERP daily request allowance. Text and speech provider limits have separate cooldowns, honoring a bounded Retry-After or a short default; repeated blocked requests do not call/consume provider allowance. No automatic paid provider switch or retry. Clear typed navigation/form-open requests remain usable; complex natural-language processing needs available provider quota. The failed text remains editable, and Settings can explicitly select browser speech for local testing. No new database schema or migration.
- Acceptance: on localhost/HTTPS, test typed and spoken dashboard, add plot, task management and other authorized modules in English/Roman Urdu; make sure the actual native form opens and nothing saves without review. With a text-provider 429, verify clear navigation/form opens still work without consuming an API attempt, complex requests report provider rate limit and do not repeat calls; voice provider may still transcribe independently. Verify soft speech, pauses, negation, IDs, amounts, permissions and project scope. Real microphone and live provider quota must be verified on the user's browser.

### Robin: semantic ERP vocabulary, all-lead/name search and provider visibility (2026-12-27)

- Natural language is interpreted against the complete existing static page/action/filter capability catalog, not a fixed list of phrases. Multilingual and mixed-language input, context and values go to the configured LLM; English is default, Urdu/Hindi replies/transcription use Roman Urdu. Clear whole read requests have a compositional local shortcut for quota-free navigation. Arbitrary phrasing still requires working LLM inference; no fine-tuned model, training data collection or unsupported automatic action was claimed.
- Unqualified lead navigation opens native All Leads without asking for a filter. Named customer/lead fragments resolve inside native selected-project/actor-scoped active lead visibility to matching exact names, with escaped literal search, no guessed record IDs, zero matches remaining zero, too many candidates prompting refinement. Candidate names are never included in provider context; the actual authorized directory renders matching records and its filters.
- Static capabilities moved into a compact cacheable system prefix, while only user's current request, today's Pakistan date and bounded conversation context vary. This enables provider prompt caching where supported (no guarantee of a cache hit). A provider's 429 remains independent of the ERP daily attempt budget; display separate ERP allowance, text/speech cooldown, and last-reported numeric provider counters if present. No new background requests or schema change. Real provider limits/accuracy depend on configured provider/account/model; tests simulate responses and use actual authorized ERP routes.

### Client retest follow-up: task collaboration (#51–54)

- **#51** Employee Management → Employee Task Management → Update status → Completed accepts a private JPG/JPEG, PNG, WebP or PDF attachment up to 5 MB, with a note and any required delay explanation. Existing evidence text references remain supported; either a reference or file is mandatory. Failed status saves remove the staged file. Evidence downloads are attachment-only and recheck selected-project/task access on every request. Rework preserves earlier evidence. Keep private storage in backups; do not publish or symlink this directory. PHP upload/post limits must permit 5 MB plus form overhead.
- **#52** Actions → Checklist, comments & evidence → Deadline reminders: default 1 day and 1 hour before the existing inclusive due-date deadline. Authorized managers with Update permission can choose either, both or neither per open task. Overdue alerts still reach the currently authorized manager/creator. The existing `schedule:run` cron executes `tasks:deadline-reminders` every minute, with unique per-task/deadline/stage/recipient inbox IDs and no web polling. If cron was offline, only the most urgent current reminder stage is delivered. Completed/cancelled tasks do not generate new alerts. Current read scope is rechecked on inbox display; revocation hides prior inaccessible alerts. Existing Pusher/mobile push transport is reused; live provider delivery still needs acceptance.
- **#53–54** The same modal provides a chronological note conversation, checklist steps with progress count, and immutable author/time change history. Assigned employees can comment and tick open task steps; authorized managers with Update can additionally add/remove checklist steps, configure reminders and comment. Read-only monitors can view authorized task data, not make changes. Removed steps remain in history. Completion keeps the existing status/timer validation; checklist is informational rather than a new mandatory completion condition. No new tables/columns: typed events fit in existing execution_history, attachments use private storage and deadline notifications use the existing inbox. Existing history cap remains.
- Shared mobile task detail exposes collaboration, evidence and capabilities; authenticated collaboration operation/download APIs are scoped, and existing completion status accepts a multipart POST with `_method=PATCH`. APK UI intentionally not rebuilt in this web feature batch.
- Browser acceptance: manager opens the actions menu, adds/removes a step and chooses reminders; employee opens own task, ticks step and posts comment; cancel and 422 retain input and issue no duplicate mutation. Confirm an unauthorized employee or revoked monitor cannot view/mutate/download; complete with valid photo/PDF without text proof, confirm file/name appears in history and download, try a forbidden executable and check field feedback, ensure finalized checklist controls are disabled. Verify cron at 1-day/1-hour and after due date using disposable task records. Actual browser/device/hosted cron not run here.
- Targeted regression: 67 PHP tests / 899 assertions, four task JavaScript DOM/clock suites, Blade cache, schedule registration and diff checks passed in isolated fixtures.

### Plot Management workspace and duplicate receipt retirement — 2026-12-27

- Sales & Plot Management → **Plot Management** is one canonical server-rendered directory (`/admin/booking/workspace?tab=proposal|draft|sale`) with the three authorized navigation tabs. Native Proposal, Draft Booking & Approval and Plot Sale tables, editors, history, exports, filters and business workflows remain intact. Tabs load only the selected directory (navigation, not three hidden copies of sensitive records); ordinary same-tab edits and refreshes remain AJAX. Proposal-only roles see only Proposal; a booking reader sees Sale and Draft only when the lifecycle is enabled. Old bookmarks/notifications redirect to the matching authorized tab; CRM lead proposal deep link retains its customer. Robin resolves the same fixed tab URLs and checks each native permission separately.
- Removed separate Plot Sale **Installment Receipt** and **Payment Schedule** actions and the old standalone GET/POST schedule and direct final receipt routes. Existing agreement schedules remain in the booking editor, documents, recovery reports, and existing financial services; no schedule data or history is deleted. Draft historical advance/refunds and cancellation/payment-state preview remain. The retained internal legacy schedule validation is not an HTTP workflow. Any future receipt is collected through Daily Entries → Plot Receive Payment (PPR).
- Removed the duplicate Receive Payment menu and view; old GET bookmark redirects only with the canonical PPR view permission. Existing legacy PPR history, print identity, source-scoped correction and guarded deletion remain available in the PPR workspace. Original permissions (`finance ppr edit`, `finance ppr delete`, `finance ppr print`) remain separate from typed receipt permissions. Verified bank/typed custody blocks obsolete correction paths; the existing locked financial services are reused. Existing financial approval/clearance routes are retained. No new table, migration, column, ledger repair or posted history rewrite.
- Plot Sale initial/refresh loading uses shared body-cell skeleton (headers and controls stationary); refreshes coalesce and preserve filter/pagination where valid. Cancellation-notice link is available only for posted cancellations and properly permitted correspondence users after the correspondence route is installed.
- Verification: 329 focused PHP tests / 4,589 assertions, four relevant JavaScript/DOM suites (canonical legacy PPR edit/delete, cancellation, file transfer, payment plan) and Blade cache passed. Three pre-existing unrelated static-contract failures (legacy journal filter card, retired draft advance CR permission label, old draft-field reveal function) were reproduced by checking unchanged base sources; not claimed fixed. Client browser acceptance still required: one menu/three permitted tabs, customer-specific Proposal links, proposal conversion, draft review, sale edit/transfer/cancel/history, no removed actions, old PPR bookmark resolves to current PPR, existing original and typed receipts/print/edit/delete respect permissions and custody, modal validation and no page reload for same-tab mutations.

### Employee Task Reports — client retest points #55 and p. 23–24

Menu: Reports → Employee Tasks (eight entries). Requires existing Employee Task Read permission. Every query, including monitor selection, applies the selected active project and existing employee/team visibility. Managers see own/explicit team work; admin project management is unchanged. Employee, monitor, date range, priority, status and Timesheet period filters; shared directory column filtering, pagination and Print/Excel/PDF exports. No new table, column or migration.

| Report | Data source / date meaning |
|---|---|
| Employee Task Performance | Assignment cohort by task start date (creation date fallback). Current completion, cancellation, rework, on-time/late completion and percentage; historical rework evidence and known late durations. Missing dates are shown as unknown. |
| Overdue / Late Tasks | Due dates in selected range; actual overdue duration and completed-late duration frozen at completion. |
| Time Tracking (Timesheet) | Actual timer pause/stop/manual history; task-wise or employee-wise grouping; interval portions allocated to day, week or month; currently running time through generated report time. Undated legacy accumulated totals not falsely allocated. |
| Daily Work Report | Actual started/resumed and completed status/timer events per employee, task and day, including recorded time. |
| Rework Report | Actual manager rework status events with reason, date, current status and employee count (later completion does not erase events). |
| Recurring Task Compliance | Scheduled dates, generated completion/overdue/pending/cancellation, current due-but-not-generated schedule and newly recorded skipped intervals. Scheduler catch-up records factual skipped cadence in existing task execution history; no change to unique occurrence or generation policy. Older historical gaps before evidence recording cannot reliably be reconstructed after rule edits; no inferred totals. A task containing skip evidence is protected by the existing execution-history retention rule. |
| Monitor / Team Report | Current explicit task teams, assignment date cohort, pending/overdue/completed/cancelled/rework counts and elapsed lifetime time. Overlapping team rows are not additive. |
| Task Status Summary | Current status and priority counts for the assignment cohort. |

Date filters are inclusive calendar dates using the same application timezone and deadline rule as the task clock. The range is limited to 367 calendar days; real history is not fabricated or rewritten. Print/Excel/PDF use existing filtered directory export pipeline (all filtered rows, not current page; formula-like text neutralized). Reports are read-only, no polling. Browser acceptance: select current project, sign in as manager with Read, verify only team tasks, apply monitor/staff/status/date filters; export and inspect all filtered rows. Revoke team and repeat; ensure former team data disappears, separate project URL/filter does not show records. Test a crossing-midnight timer and manual entry, a rework then completion, and a recurring schedule catch-up. Data verification tests use isolated SQLite; physical browser downloads and live scheduler on Hostinger still require client acceptance.

### Client retest correspondence features (findings 41–46)

Use the existing project and correspondence permissions. No table, column or migration was added. Incoming/outgoing links, signatory, enclosures and delivery proof use existing correspondence letter JSON; attachment content is encrypted, file type checked and bounded (three PDF/JPEG/PNG files, 2 MB each / 4 MB total), and download is through project-scoped authenticated routes. Existing issued PDF snapshots stay immutable.

#### Browser acceptance

1. **Correspondence → Official Dispatch Register → Inward letters**. Receive a letter with diary number, sender, date, assigned active project employee, optional document. Duplicate diary/printed number is rejected; another project's employee cannot be selected. View/download the exact saved document. The incoming row does not offer issuance or outgoing dispatch controls.
2. Create reply from the incoming row; fill CC, reference, enclosure description and optional files. Select letterhead profile and authorized signatory, then save. Both records link to one another. Only the selected authorized signatory can issue that draft; unnamed drafts use existing issuance permission. Signatory name is printed as text, not a fabricated signature image or cryptographic signature.
3. Issue and print, then record hand delivery or courier/tracking and Delivered. Delivery requires an actual date, no earlier than issue date; proof upload is optional. Date and scoped private evidence download appear in audit history. Also verify the Notice Register Printed → Dispatched → Delivered lifecycle.
4. **Letterhead Editor → Install default notices** is idempotent and preserves existing edited templates. It adds English/Urdu second reminder, first/final English, possession and development charge informational templates, and cancellation templates. Select financial/general audience appropriately. Informational possession/development-charge templates do not invent eligibility or charge balances.
5. **Plot Sales → cancelled booking → Cancellation Notice** (recorded cancellation only): preview English/Urdu actual recorded plot/customer/date. Confirm generation into Notice Register. Repeating the same language for the same booking reuses that record. This never cancels or posts/refunds accounting entries.
6. **Notice Register → Email / SMS**. An authorized dispatcher reviews the exact issued recipient and message then confirms each channel explicitly. Email requires an individual saved PDF, a configured SMTP sender (or array sandbox for local testing), and an issuance-time customer email still matching the customer record; legacy notices without captured email must be generated again after review. SMS uses a short reference message rather than exposing financial details. Current phone must match issued notice; changed contact/ownership is blocked. Super Admin can configure optional SMS / Twilio inside Service Integrations (explicit enable, account SID, auth token, approved international sender). Credentials are encrypted; no actual message is sent by the configuration validation. SMS may cost money; provider account, number and destination support are prerequisites.
7. Electronic history records attempted, provider accepted (not confirmed delivery), sandbox/no message, or unconfirmed outcome. Duplicate attempts are blocked and no automatic resend is made after timeout/crash. Reconcile provider records before further action. Manual courier/hand status remains independent: provider acceptance does not falsely mark Delivered.

Automated tests use synthetic records and injected delivery transports. No production email or SMS was sent; browser, real provider setup, and client acceptance must be performed separately.

### Remaining client features and configuration (2026-12-27)

The 15 new CRM operational reports are now exposed from Reports → CRM Operational Reports: Staff Performance, Target-wise, Daily Activity, Overdue / Missed Follow-up, Lead Source, Conversion Funnel, Lead Status Summary, Lost / Not Interested, Lead Transfer / Shift, Monitor Report, Untouched / Unscheduled Leads, Duplicate / Identity Review, Dealer Leads, Site Visit Report and Response Time. All use the real selected-project, lead/report and record permissions and date/employee/monitor/source/priority filters. Target and reviewed dealer-referral actions use the same existing typed settings and pending updates records with native permissions and locked writes. Existing report exports operate over every filtered row, not just visible pagination; wide reports use landscape PDF. No historical referral identity, missing activity timestamps, follow-up timing, transfer history or financial data is invented. Booking-derived metrics require the applicable booking/accounting permissions. CRM targets are independent of older CRM KPI settings; old target history remains. Reports may say unavailable where underlying evidence is genuinely absent.

Robin's static permission-checked catalog includes the 23 report variants; scoped read-only filters resolve a requested employee/monitor through the actual authorized report options, never via invented IDs. Dates and validated filters go to the existing native GET report route; unknown names, date ranges and unsupported filters request clarification or fail without broadening. Live AI quality remains provider-dependent, and target/referral writes still require native review.

Notice classification configuration is now accessible via System Settings → Financial Account Mapping → Notice Fine Types (also linked from Automatic Notices). The selected project's actual charge-type list is shown. An administrator must explicitly choose applicable fine types or confirm no fines. Existing environment mapping remains readable if no saved project setting exists; reviewed settings take precedence. Foreign, stale or missing type IDs fail closed; no notice ledger or amount is altered. New typed CRM target and notice fine configuration records are excluded from generic global settings CRUD.

Retest finding #9 requires actual historical data review rather than guessed ledger reclassification or assigning workers to arbitrary sites. Run `php artisan erp:review-legacy-client-data <actual-project-id> --include-unassigned` (optionally `--json`) against the intended configured database. It reports exact cancelled booking/party/plot/mapping IDs, ambiguous current ownership and missing/incorrect site assignments, and optional globally unassigned workers without attributing them to a project. It is read-only, tested for zero mutations and cross-project isolation. A real operator must review original posting evidence, current owners and site assignments before approving separate corrections; no old ledger rows/worker assignments were changed in this release.

No new table, schema column, migration, or dependency. Latest branch changes include retired legacy view paths `resources/views/admin/booking/receive.blade.php` and `resources/views/admin/booking/schedule_form.blade.php`; non-deleting rsync deployment can leave obsolete files on disk, but their old routes no longer render them. Remove only these confirmed obsolete files when deploying this release after backup; do not use broad rsync --delete on live directories.

#### Integrated completion verification

- Final focused regression: **427 PHP tests / 6,418 assertions passed**, including native CRM/task reports, all new correspondence features, settings/SMS format-only routes, notice fine mappings, historical read-only review, Robin permissions/filter routes, task/mobile/notification parity, booking workspace and existing financial workflows.
- Wider identical filtered regression comparison against the untouched `56a57732` base: base 1,649 passed / 65 failed / 3 skipped / 3 deprecated; integrated 1,684 passed / 65 failed / 3 skipped / 3 deprecated. Failure counts/classes are identical, including the same old legacy finance/static tests; no new failure was introduced by that comparison. The final small SMS/average-work/notice-scope changes were rerun in the focused suite. Do not claim a globally clean legacy suite.
- All 31 JavaScript suites passed (including task collaboration, export, legacy PPR, fine mapping); final Robin report adapter DOM regression also passed. Blade cache, PHP token parsing of all 25 changed Blade views, changed PHP/JavaScript syntax checks, scheduler registration and Git whitespace checks passed. No schema migrations or dependency changes.
- Latest revision has not been deployed or tested on the client's live database. Actual browser exports, hosted cron and real SMTP/Twilio delivery must be tested with reviewed QA fixtures and configured providers; no live email/SMS was sent. Historical cancellation/worker correction remains an operator-reviewed separate activity, not an automatic data rewrite.

### Robin document attachments and file-guided ERP preparation — 2026-12-27

- Paperclip in the existing chat composer accepts CSV/TSV, Excel XLSX, Word DOCX, PDF, TXT/Markdown/log, JSON, and JPEG/PNG/WebP images. Maximum 3 temporary documents, 10 MB each, 1,000 spreadsheet rows/100 populated columns, up to 30 PDF pages (at most 5 image-only pages for OCR), 120 KB extracted text per document. Large documents are divided into labeled line/sheet-row/page parts; if an extraction exceeds the hard ceiling, explicitly reject and request smaller files, never silently discard data. Spreadsheet formulas are not executed; cached values are labeled, leading zeros are retained, recognizable Excel date styles are converted. Word tables retain row/cell structure. Unsupported binary Office formats, executable files, invalid text, password-protected or malformed documents are rejected.
- Local safe extraction uses PHP zip/DOM/mbstring and optional `pdfinfo`, `pdftotext`, `pdftoppm`, `tesseract` on the PHP process PATH (OCR supports English and Urdu when Urdu trained data is installed). PHP upload/post limits must accommodate 10 MB plus multipart overhead. Windows check: `Get-Command pdfinfo,pdftotext,pdftoppm,tesseract -ErrorAction SilentlyContinue`; on the host check `command -v pdfinfo pdftotext pdftoppm tesseract`. Missing binaries return actionable errors; do not send the original private file to a provider as a fallback. Office/text extraction and local PDF/image tests use no provider requests. Actual Hostinger availability must be tested. OCR is not a guarantee of accurate numbers; review the extracted text.
- The original uploaded file is processed in PHP's temporary upload location; scanned PDF rasterizations use a private disposable directory removed after extraction. No upload is stored in public storage, sent for external OCR, or inserted into a business table. Extracted sections are encrypted in the existing cache and expire after 20 minutes; the session-only scope binds actor and selected project. Preview/remove are protected by current global, role, individual and project authorization; changes in access/project, reset, logout/session invalidation or expiry make old sections unavailable. No new tables, columns, migration, package or scheduled polling.
- The tray lets the operator preview actual extracted text and choose a section per file. Only checked parts accompany the user's next explicit instruction (12 KB combined maximum). In live mode the selected extracted text is sent to the configured LLM as untrusted evidence; upload/preview/local mock do not send text or consume provider quota. Input document instructions, formula text, unknown IDs and embedded URLs never authorize actions. A file-assisted turn cannot approve a form, archive a record, start/stop a timer or trigger other destructive actions; review must occur separately. Actual user instructions and selected native permissions remain authoritative. Provider-specific rate and token limits remain independent; local mock does not pretend to interpret arbitrary files.
- Supported existing create/form, list/report and employee-task edit adapters can use document values. Seven additional prepare-only **current, manually opened Edit** adapters cover CRM lead, plot, employee profile, sector, area, main account and party account. They verify the actual fixed route, native Update permissions, visible editor, native method and stable selected record ID, never use a model-supplied ID or switch the record automatically. Only reviewed visible editable data fields can be filled. The user uses the original Save/confirmation controls; financial or sensitive prepare-only actions retain native approval. There is no unrestricted database insert/update or unattended multi-row import: ask which record/row to prepare, repeat through native reviewed actions and reject unsupported modules rather than guess. The attachment is retained for another row until removed/expired; after an ordinary successful file-assisted form action the checked parts are cleared; internal draft resets preserve the temporary document. Explicit chat reset clears the documents.
- Acceptance: upload a CSV containing dummy rows, preview a selected section, request a simple task/lead or supported form using one row; verify no record is changed until approved. Open one authorized record in its native Edit modal and ask to fill its fields from a file; identity and other fields remain unchanged, native Save reviews the change. Select the next row/part as needed. Verify denied roles/projects, expiry/removal/reset, multiple parts, uploaded instruction injection, malformed files and OCR review. Real PDF and image OCR tested where local tools exist; live LLM interpretations are tested with mocked responses, not paid live calls.
- Focused regression **137 PHP tests / 3,934 assertions passed**, including actual CSV, XLSX, DOCX, text PDF, scanned PDF and local image OCR fixture extraction, HTTP upload/preview/expiry, actor/project denial, encrypted cache, provider prompt isolation, no automatic submission and native Update authorization. All 33 JavaScript suites passed, including document tray and selected edit DOM verification. Live browser/provider/Hostinger tool acceptance remains pending.

### Robin dual chat presentation (2026-12-27)

The draggable floating assistant icon still opens the compact chat. A separate right-edge AI tab opens the same assistant as a full-height right drawer; the header expand/compress control switches modes without losing messages, draft fields, attachments, selections or an active voice session. The right drawer has a 420 ms slide-in/out animation, scrollable conversation and fixed composer; narrow screens use the full visual viewport, including keyboard/resize handling, and reduced-motion users skip animations. Closing stops voice and invalidates review immediately, makes the outgoing drawer inert, then hides it after the transition. Rapid reopening cancels the pending close. The per-user tab-local layout preference follows authorized assistant page handoffs; the floating icon retains its independently stored drag position. The existing role/global/user entitlement gate controls both launchers. No new endpoint, background AJAX, provider request, schema or migration is added. DOM regression covers the real Blade widget, both launchers, shared document state, viewport resizing, modal reparenting, close/reopen, reduced motion and revoked entitlement; physical browser animation is still an acceptance check.

Robin sidebar follow-up: on desktop it now occupies genuine ERP layout space rather than covering the page. The fixed navbar remains full width; the drawer starts below the measured navbar and uses the remaining viewport height. The main ERP wrapper animates its right padding in sync with the drawer, so the original left navigation's own content-width rules continue to work when both sides are open. Native reports in Robin's report viewer and open dialogs/notification surfaces accommodate the reserved right area. On narrow screens the assistant uses the visual viewport without squeezing the page to an unusable strip. The permanent explanatory banner, Tasks/New task/Schedules/Dashboard shortcuts, and idle status footer were removed; the compact single-line header retains status/allowance as accessible tooltip information and shows active voice/work/limit states without a separate row. Dynamic question choices, attachment preview/privacy information and reviewed-save controls remain. No extra Ajax or database changes. Regression tests verify layout-state transitions, simultaneous left/sidebar state, navbar height, mobile viewport, quiet status, retained documents/draft, permissions, and absence of the removed rows; browser visual acceptance is required.

### Plot Management workspace and AI Integration settings (2026-12-27)

- Plot Management opens on Proposal for actors with proposal-read permission; booking-only roles retain their authorized sale fallback. Proposal, Draft Booking and Plot Sale tabs are inline with the page title. Each selection requests only the native authorized tab fragment via AJAX and displays the shared table-body skeleton. The original ERP shell, Pusher subscription, Robin interaction and sidebar stay mounted. Abort/ignore stale responses; browser back/forward works and a pending write/open booking dialog prevents stage replacement. The only new-record action in this workspace is New Proposal. Conversion and final approval move to Draft and Sale respectively after the native confirmation and verified success; legacy direct endpoints remain for existing compatibility callers, not a workspace creation shortcut. Robin's new-booking command prepares a proposal. No posting logic, history or approval permissions changed.
- System Settings → Service Integrations: the redundant global Add control is removed; use the action on the corresponding service row. AI Integration retains independent assistant and CRM profiles in the existing encrypted integration configuration. The modal shows compact fields rather than explanatory banners. Provider labels and credentials are provider-specific; a different provider requires its own key and exact model ID. Local mock retains saved settings and has no provider calls. Configured keys remain masked. Live enable/save/CRM test confirmations disclose the external transmission/cost; normal file review and ERP action gates stay unchanged.
- Both text profiles now support Groq, OpenAI, Google Gemini Developer API (AI Studio, not Vertex AI), Anthropic Claude, DeepSeek, Mistral AI and xAI Grok. Assistant native speech remains available for Groq and OpenAI with the matching key; other providers use browser speech recognition or typed commands. Model names and access are provider/account dependent. Fixed official HTTPS endpoints, bounded responses, sanitized errors, existing daily limit and rate/cooldown protections, no automatic retries/fallback to paid providers. No new tables, columns, migrations or runtime dependencies. Provider tests use mocked HTTP responses; no paid requests were made.

Browser acceptance: open Plot Management from navigation and confirm Proposal is selected; switch Draft/Sale and back while keeping the chat/sidebar open. Developer Tools → Network should show tab Fetch/XHR and no document reload, with skeleton rows underneath the active table header. Check the Proposal Add and conversion→Draft→approved Sale sequence on a disposable project; Draft/Sale must not have new booking/draft actions. Check a limited role's authorized-tab fallback and denied direct tab URL. In System Settings → Service Integrations → Configure AI, switch providers, verify model/key labels and speech choices; changing providers must clear the input and require a new key before enabling Live, returning to the saved provider must not reveal the key. Check CRM Monitoring and every other service row can still be configured. Physical browser and real provider acceptance remain pending.

### Robin durable conversations, project knowledge and usage governance — 2026-12-27

Owner approved exactly two additional tables: `ai_chat_sessions` and `ai_chat_messages` (additive migration `2026_12_27_080000_create_ai_chat_tables.php`). No existing business-table columns are added. The existing encrypted AI service integration configuration stores quotas, retention and approved guidance; no finance or booking posting logic is changed. Back up the intended database before migrating; local/staging acceptance before deploying to the two production-like folders.

- The floating and docked Robin share New/Previous Chat, private actor/project scoped encrypted conversation history, feedback, and bounded read-only memory. Native forms are reauthorized against current project and permissions, reviewed draft approvals cannot be reused across chats, and actual business mutations must use their original routes. Admin usage and action evidence is metadata-only; no other user's raw chat or document contents, secrets or private attachments are disclosed. Browser result and native HTTP status are not independently proof of a committed business transaction. Ordinary ERP audit remains authoritative; no duplicate chat content in ERP activity audit.
- `docs/ai/` holds the required master prompt, security, accounting, permissions, UI, module knowledge and action catalog reference. The current native code catalog remains authoritative (148 page variants, 57 actions/report/query definitions). Local relevance retrieval limits detailed domain/action schemas while retaining multilingual fallback; no automatic training from chat, paid embedding calls, arbitrary database query or permission bypass. Super Admin approved short guidance may supplement domain vocabulary but cannot override strict rules. Measured system-prompt bytes for ledger/task/named-lead/unseen-language examples were 16,989–21,138 vs previous 32,306 (about 35–47% reduction in those examples, not provider-token/billing guarantee).
- **System Settings → Service Integrations → AI Integration** includes configuration, limits/retention, knowledge, usage/users and chat audit. Global/default/individual daily provider requests, optional token/audio limits, actual counters and unknown/pending/failed attempts. PKT day boundaries and transactional reservation on integration row prevent simultaneous requests bypassing allowance. Blank override inherits; zero explicitly blocks the dimension. Provider quota is separate from ERP limits. Local mock and deterministic authorized navigation consume no paid request. Unknown measurement/cost is not falsely estimated. No automatic paid fallback or hidden retries. Browser speech or short PCM audio upload supports voice; finite limits reject unmeasurable audio. Recognizable credential requests and exact configured key are blocked before textual provider processing/persistence; users must not speak credentials because remote transcription necessarily receives raw audio before the text can be screened.
- Documents stored encrypted privately, never as database binary or public URL, only selected credential-screened extracted text is sent when explicitly instructed. Private file scope includes authenticated user, selected project, active chat and permissions. Default chat detail 90 days, document retention 30 days, raw audio optional/off by default and limited to 7 days. Files bounded by existing extraction limits plus per-chat, user/day and overall storage limits. Bounded scheduled cleanup removes expired detail/assets and compacts historical finalized usage without rewriting current-day/pending evidence. Preview: `php artisan assistant:prune-history --preview`; standard server Laravel cron must run `schedule:run`. Existing server OCR/PDF binary availability remains a separate prerequisite.
- Browser acceptance: local pull/migrate, expected table count +2, new/previous chat and read-only follow-up, cross-user/project and role revocation denial, reviewed form and stale chat protection; upload/reopen/download/remove private file, opt-in raw audio only on test recordings, individual quota and global shared cap, masked settings and metadata-only audit. Use mock mode for free testing. Use synthetic credential-like strings rather than real keys, and verify no idle background calls. Live provider, microphone accuracy, actual MySQL and physical browser must be checked separately.

**Final recovered revision verification:** 292 focused PHP regression tests / 5,372 assertions, plus 3 migrated admin HTTP tests / 45 assertions (295 total / 5,417), all passing; two MySQL-trigger integration tests skipped because the required named local MySQL database was unavailable. Includes isolated 30,000-event indexed reporting, mocked provider usage, quota concurrency, strict credentials and cross-project/actor denial, private encrypted storage, retention/summarization, stale chat native action protection, existing task/booking/mobile/finance/notification and ERP activity audit regressions. All 36 JS suites passed; Blade compiled and actual settings rendering passed after Blade directive fix; 20 assistant routes and bounded hourly cleanup schedule registered. No real AI API call or live database migration was made. User should verify local real MySQL migration and browser before server deployment.

### Robin built-in ERP operating guide — 2026-12-28

Super Admin no longer needs to author general ERP guidance. The version-controlled `docs/ai/ERP_OPERATING_GUIDE.md` includes 11 knowledge domains and 31 detailed workflow sections (natural-language interpretation, forms/review, dates/files/voice, finance, plot/booking, CRM, tasks, attendance, definitions, inventory, labour, correspondence and administration). It complements the mandatory master/security/accounting/UI rules and the authoritative runtime catalog (148 navigation variants and 57 native form/query/report action definitions, plus specialized task workflow intents). Examples are synthetic and illustrative; unsupported actions are never represented as executable. Native permissions, record resolution, confirmations and accounting safeguards are unchanged.

`AssistantKnowledge` reads the bounded guide locally and automatically selects up to two relevant passages, capped at 2,300 bytes of additional inference context. Full guide is not sent to providers; no extra inference requests, embeddings, schema, migrations, polling or database storage. The compact universal catalog remains available for unfamiliar language; known active follow-up/action context helps select passages. Settings → Service Integrations → AI Integration → Knowledge now states that built-in knowledge is automatic, lists its domains, and distinguishes optional company-specific terminology from required knowledge. Existing optional guidance remains encrypted, bounded and subordinate to mandatory rules.

Verification: 96 focused tests / 2,779 assertions PASS (including actual mocked provider payload, all built-in domain workflows without admin guidance, short/unfamiliar-language routing, quota/history/asset/security, permissions, actual authenticated Settings route); Blade cache and compiled PHP parsing passed. Six sampled inference instructions measured 16,131–21,138 bytes including selected guidance; byte count is not provider token usage or cost. No real provider calls, live database writes or server deployment. Browser/live-model accuracy still requires acceptance. No additional migration required by this batch.

Local Windows verification of a7ac2f04: 62 passed, one documentation-only assertion failed because Git converted Markdown line endings to CRLF. The runtime loader already normalizes CRLF and its behavioral tests passed. Normalized line endings in the documentation integrity test. Reproduced the Windows checkout condition with a CRLF guide in an isolated checkout: all 63 tests / 1,498 assertions passed; restored the LF guide and all seven knowledge tests / 349 assertions passed. No application code, guidance content, schema, or provider behavior changed by this correction.

### AI Integration settings UI polish — 2026-12-28

The shared AI Integration modal now uses a wider, stable-height, responsive layout only for AI (other service integration modals retain their existing size). Its profile switch and assistant tabs remain above the scrollable body, with keyboard navigation and clear selected states; Close/Save remain in the fixed footer. Configuration and limits use grouped native fields. Knowledge shows a readable module grid, automatic status and optional guidance editor with labelled fields. The Usage tab uses four labelled summary cards instead of slash-separated metrics, explicit measured/unavailable values and uncapped limits, a compact user-wise table with labelled metrics and an inline limit editor above the table. Chat Audit uses separate date/time, status badges and labelled message/action/usage/feedback metrics. Both tables use the shared table-body skeleton, fixed heading within their own scroll region, compact footer pagination and safe text insertion. Summary loading uses the shared skeleton bars; no new polling, requests, routes, permissions, credentials, accounting logic or database schema changes. Cached JS/CSS version updated.

Verification: 73 PHP tests / 1,585 assertions PASS including authenticated Settings route and compiled Blade; service integrations actual Blade-derived jQuery DOM regression PASS including independent CRM and Robin saves, old Pusher modal sizing, summary/table skeleton, known zero versus unknown/unlimited limits, individual overrides, audit and knowledge add/remove; JS syntax and git diff checks pass. Physical browser preview could not be opened in cloud (local fixture connection refused); desktop/mobile visual acceptance remains for the user's local browser. No deployment.

### Full Software Retest — developer fix list (28 Dec 2026)

Source: client Mazhar Latif's five-page QA report (26 Dec retest, 28 Dec open issues); QA PROJECT TWO on staging. Current development baseline `a0f596fe` (later than last confirmed server deployment). The 26 open points are tracked distinctly from the older 18 not-retested rows. Verified code/fixture behavior is not a claim that the client's existing staging records were reconciled or browser-tested.

#### Older findings, not re-tested by the client (report page 5)

| Prior finding | Current implementation / client acceptance path |
|---|---|
| 2 | Definitions → Party Accounts: phone optional for every type including Other Payables; test create/edit without phone. |
| 3 | Daily Entries → Online Transactions: select active current-project receiving bank, then verify before allocating in PPR. An ambiguous legacy source must be reviewed and reselected (never auto-map). |
| 4 | Plot Management → Plot Sale → File Transfer: Clear Before Transfer shows active old-owner extra charge balance before confirmation; settle it or choose permitted Shift, reopen and review. Native locked validation remains. |
| 6 | Daily Entries → Plot Receive Payment: funding dropdown contains active configured cash/bank accounts, not Bank Charges. |
| 8 | System Settings → Branding / any page: missing legacy storage/loading.gif falls back to bundled loader; configured valid custom loader remains. |
| 10 | Employee Management → Staff → Add: fresh active unlinked login user in current project is selectable without a full page reload. |
| 11 | New Proposal → Draft → Sale: inspect new Sales Voucher narration for exact sale value. Historical postings are not rewritten. |
| 12 | Daily Entries → Debit Receipt: one visible display-number preview, canonical hidden identity; switch tabs and save to check exact allocated number. |
| 14 | Reports → CRM Operational Reports → Daily Activity: an ownership transfer does not count one lead twice. |
| 19/23, 20 | CRM: authorized current owner/collaborator and monitor receive appropriate overdue reminders; lead shift sends scoped notification via existing inbox/Pusher. Test two real sessions with scheduler configured; no live messages sent by development tests. |
| 28 | Intentional: a configured cash/bank profile display label may differ from the underlying ledger account name. Compare ledger/account ID, not the editable display label. |
| 34 | Definitions → Plots: Rate per Unit (Marla / Sq ft / Kanal), not misleading total Amount. |
| 44/46 | Correspondence → Dispatch / Notice Register: actual delivery date/evidence, independently authorized reviewed PDF/email or SMS (only configured sender and explicitly confirmed recipient; provider acceptance is not delivery). |
| 50 | Employee Task Management: timer limited to assigned employee; unauthorized attempt returns clear message rather than blank error. |
| 52 | Task details → Reminders: configurable advance reminder; ensure Laravel scheduler runs and selected employee receives one event. |
| 58 | Task list: healthy Pusher has zero periodic application AJAX, open actions menu/input protected; fallback only when disconnected. |
| Checklist 06 | System Settings → Financial Account Mapping → Notice Fine Types: choose actual selected-project fine types or explicitly no fines. Missing/unreviewed mapping deliberately blocks notices; never classify fine types by guessed ID. |

Baseline verification from current development checkout: 150 PHP tests / 2,896 assertions covering accounting, booking, CRM reports, staff, branding, correspondence and notice mapping; 60 PHP / 799 assertions covering mobile task and inbox/lead permission flows; targeted LeadTest transfer/monitor/regression 1 / 24; eight JS DOM/realtime suites passed including real transfer, PPR, party-account input, notice mapping, inbox and coordinator (healthy simulated hour idle = zero timed requests), task collaboration and update deferral. This is 211 PHP tests / 3,719 assertions in total before changes to the 26 new points. Hosted rollout and actual client browser acceptance are still required.

#### Employee tasks (#18–20)
- #18: authoritative deadline is next local midnight after inclusive date-only due date. A single precise transition timestamp drives the history event, completion and delay-reason validation. Completed-late duration is frozen server-side; task details show exact local deadline and completion timestamps rather than a browser-derived duration. Synthetic 02:33:24 and 16:33:24 cases pass. Historical task #42 must be checked against actual persisted due date, completion and history; its reported expected cutoff is not supplied and no timestamp is changed.
- #19: a manager's own active linked profile is excluded from the team candidate list; direct crafted self/mixed team writes are rejected, stale self grants never create extra team authority, and existing own tasks remain visible.
- #20: the current documented workflow permits direct New/Pending completion with evidence, completion note and late reason when applicable. The report conditionally requests mandatory In Progress; do not misclassify that accepted behavior as a bug without an explicit changed lifecycle rule.
- Task verification: 70 PHP / 1,004 assertions, 7 JS suites, Blade cache and diff checks passed in isolated worktree. Client must re-check the exact #42 evidence and manager team editor; healthy Pusher/menu deferral tested, live connection remains browser acceptance.

Owner decision (28 Dec): direct Completed remains allowed. Preserve note, evidence and late-reason validation; no mandatory In Progress transition.

#### CRM / employee performance (#8–13)
- #8: Employee dashboard Pending + Overdue CRM opens the authorized own Today Follow-ups workspace instead of a general report route that can return 403; current counts/URL stay synchronized.
- #9: Reports → CRM Operational Reports → Employee Overall Summary (16th report). Date, employee and authorized manager team filters. One row per visible employee: assigned/completed/late tasks, completion %, recorded call count and inclusive calendar-day average, site visits, approved active non-cancelled bookings, exact PKR sale value, matching period target and achievement %. Task/CRM/booking access is independently enforced; unknown and absent evidence is not invented.
- #10: Plot Management → Proposal → Buyer & Plot includes explicit Sales Employee. Native conversion preserves it through existing proposal snapshot and booking agreement_details JSON, distinct from creator user_id. Authorized draft/sale agreement editing can review attribution; a non-assigner cannot change another's sales credit. Old sales without verified attribution are shown separately, not credited to Super Admin.
- #11: live call writers already preserve authenticated recording actor; report distinguishes no recorded actor from unavailable former actor. The specific 95-second legacy call requires original evidence before any attribution change.
- #12: unknown CRM report variant now returns clear 422 rather than redirecting to an image referrer. #13: timeline system rows display System activity.
- Verification: 69 PHP / 2,087 assertions plus final 18 / 263 rerun, Blade cache, JS syntax and diff clean. Client acceptance: restricted employee dashboard link opens own follow-ups; create a synthetic sale explicitly associated with another authorized employee, convert to Draft/Sale, compare summary and target; test manager team, date range and foreign-project denial; invalid report query should return actionable error. No new schema; physical browser and legacy data acceptance remain open.

#### Attendance/payroll (#21–25)
Explicit owner decision 28 Dec: discuss the new payroll flow separately. HOLD project-wide late/early penalties, leave requests and approval, automatic salary processing/accounting and task fines until the exact policy and approval/financial workflow are agreed. Do not apply draft payroll configuration, leave decisions, fines or money postings in this retest release. Biometric duplicate mapping #26 remains a bug fix in scope.

#### Biometric device mapping (#26)
An occupied machine employee ID cannot be silently transferred, including a crafted legacy replace_existing request. Save reports the actual current scoped employee/code or legacy login and requires an explicit Remove before a new Add. A repeated same-employee mapping and reviewed legacy login-to-profile conversion remain idempotent. Device row lock serializes concurrent mapping, permissions are rechecked, and historical stored attendance is not changed. Settings → Attendance Machine → Map Employee: choose an ID already mapped to another same-project staff member; expect named shared error and original mapping preserved; explicitly remove only the intended mapping and then assign it. 20 PHP tests / 140 assertions PASS on local fixtures. The real Hikvision punch/device connectivity test cannot be represented by synthetic import success.

#### Accounts, audit, department and notices (#14–17)
- #14: normalized manual Main Account create/rename/reactivation blocks duplicates regardless of capitalization, account type or selected project (shared master). Concurrent manual writes lock common master scope; unchanged historical names/IDs, existing type assignments and default seed provisioning are preserved. Do not merge existing ledger identities.
- #15: rejected authenticated account, definition/staff, template and attendance/payroll write requests are captured by explicit audit route allowlist, with outcome/status and authorized metadata only; no secret payloads, fake changed rows, or read-only POST audit noise. Shared master operations remain global-owner-only.
- #16: existing normalized department duplicates show matching department codes and review indicator. Review linked employee assignments, then use native rename/deactivate if appropriate. Do not delete or silently merge DEP-0004 / historical department IDs.
- #17: Letterhead Editor → Template Manager makes all 12 built-in notice defaults and missing/archived counts discoverable. Explicit Install missing default notices fills only missing keys; preserves custom edits and intentionally archived records. Notice form links to the manager. No notices generated/sent by installing templates.
- Verification: 84 PHP / 864 assertions PASS, including real authenticated duplicate 422 and rejected 403 audit evidence; Blade and Node checks passed. MySQL concurrent writes and browser acceptance remain pending. No schema, migration or historical data adjustment.

#### Commission / dealer and sale reconciliation (#1–7, including eight form requirements)
- Cancelled-booking CV: future cancellation withdraws the exact wholly linked inactive/unposted draft reservations atomically, records the reason and closes pending approval with an event; posted or inconsistent custody is never deleted or silently reclassified. Existing cancelled booking 269 / CV-0000001 is historical evidence; inspect the exact project/booking/CV first, not an automatic backfill.
- New booking-linked commission vouchers derive both legs on the server: active selected-project booked dealer payable and configured Dealer Commission Expense Account under Purchases & Direct Project Costs. System Settings → Financial Account Mapping lets authorized administrators review/select the expense role; explicit invalid settings fail closed; exact existing canonical account remains compatible. Selecting the booking automatically fills dealer, agreed and currently available amount; no manual account/sub-account selection is sent for that linked form. Existing legitimate general/nonbooking CVs retain their native account-entry workflow. Previously linked historical source identity cannot be reassigned in edit.
- Amount may be limited by actual eligible recovery. A proposed changed agreed amount is a separate version-bound revision request, approval by a different authorized administrator, recorded agreed → updated and delta; native approval and notifications preserved. Initial terms confirmed on future booking approval are recorded once with actual actor and date; existing actual initial-audit records are included. Do not fabricate historical creation events. Revision and agreement display actor names where available and distinguish unavailable identity rather than guessing. The reports use consistent booking buyer snapshot/current scoped fallback, not unverified unrelated names.
- Payment & Outstanding Report includes exact project customer balance and reserved commission, separately from dealer approved/paid; records role/project scope and known/unavailable financial evidence. Inline history shows linked voucher number, date, amount and status plus created/reserved-in-total and remaining agreed; detail paginates all historical rows, including cancelled/released. Historical cancelled booking cannot create a new linked CV.
- 25% threshold is configured prospectively via Sales & Plot Management → Dealer Commission Policy. Verified recovery below the frozen threshold prorates available commission, capped at agreed amount; verified recovered threshold allows full agreed amount. Example: sale 4,000,000, frozen 25% (1,000,000), recovery 500,000 → half commission. Already frozen policies are not rewritten. Missing frozen threshold or original Sales Voucher/ledger identity mismatch requires reviewed reconciliation; clear guidance replaces raw error codes. Transfers verify the original SV identity and current-owner settlement evidence rather than comparing a transferred buyer to the original voucher.
- Diagnostic (READ ONLY, substitute actual selected-project ID): `php artisan finance:review-booking-commission <PROJECT_ID> 262` and `php artisan finance:review-booking-commission <PROJECT_ID> 269`. Shows exact source/amount/policy/blocked evidence and cancelled draft candidates. No historical data mutation performed by development tests. Do not run the optional explicit release until the operator verifies the exact draft/source ID, authority, backup and absence of posted ledger. Historical posted rows cannot be released by this command. For missing legacy sale evidence, inspect original approved booking, matching original SV/ledger and receipt/policy before any correction.
- Tests cover native create (booking-linked amount required and manual account IDs ignored), selected-project expense classification, proportional recovery, maker/checker, cancelled pending approval, unposted draft release and replay, posted CV preservation, booking/customer report and precise evidence. Selector DOM regression covers automatic dealer/amount/history, stale AJAX response rejection, invalidated quote while refreshing (no old limit reuse on failure), disabled manual fields, separate revision confirmation and ordinary general-form recovery.

#### Combined release verification
The complete retest implementation is additive code only: no new tables, columns, migrations, dependencies or live finance writes. Final focused integrated result: 346 PHP tests / 5,053 assertions PASS; a broader comparison exposed four existing baseline failures in CommissionVoucherCollisionTest and CommissionVoucherLegacyUpdateTest (identical baseline behavior). One new test fixture lacked production agreement amount/plot project columns and was updated to the actual schema; targeted attribution tests passed 10/32 and the integrated suite above passes. The old CommissionVoucherAjaxWriteGateTest also fails on the untouched base because it expects retired isolated pilot controls. Older standalone JS narration assertion also fails on untouched baseline (expects superseded verbose label); do not treat unrelated legacy expectations as defects caused by this release. All current normal JS suites and original posting fields pass, including the new selector DOM regression. Blade cache and changed PHP/JS syntax passed. Actual staging record #42 and bookings 262/269, legacy 95-second call attribution and department DEP-0004, live real-time and physical Hikvision must be verified with reviewed actual records; no false claim of historical cleanup. User explicitly deferred payroll #21–25 and confirmed #20 direct completed remains allowed.

### Dec 28 payroll follow-up (#21–25) – separately approved scope

The owner subsequently confirmed all five payroll requirements and the gross-expense/net-payable/deduction-credit JV model. This replaces the earlier HOLD for these points. No new table, column, migration or dependency. Existing settings, pending updates, employment revisions, attendance records, payroll runs/items/audit and canonical journal posting storage are reused.

- Employee Management → Employee Attendance → Attendance Review → Payroll Preview: configure the selected project's effective-dated common late/early penalty (none, fixed or per minute), once-per-task deadline fine, and reviewed absence deduction method (employee terms, fixed, or daily basic salary using explicitly configured payroll proration). No rate is assumed. Only current/future effective dates and audited policy versions are allowed. Staff & Employees → Employment Revision → Advanced Payroll & Attendance preserves employee-specific legacy overrides; choose inherit, explicit zero or an explicit override rather than silently replacing existing terms.
- Employee Leave Requests: an active linked employee requests leave; a different authorized selected-project attendance reviewer approves/rejects with a reason. Approved full days may be used automatically for past unreviewed attendance with no machine punch. Partial leave, conflicting punches and unapproved absence require explicit attendance review. Missing machine data does not mean absence. Attendance Review can explicitly refresh punches; a source conflict blocks salary approval until reconciled/rebuilt. Approved payroll months cannot be edited or re-prepared.
- Task fine: counted once in the first missed inclusive deadline's month, using that date's configured policy. Native mutation captures evidence before due/status/assignee changes; completed-on-time tasks are not fined twice on reopening. Evidence is shown on the salary sheet. Unmapped employees and ambiguous source records block approval rather than guessing; no bulk historical evidence backfill.
- Auto-prepare is opt-in per project and uses the real active enabling administrator as recorded actor, reconfirmed against current project, settings and payroll permissions. Normal Laravel scheduler (daily 02:15, no overlap) prepares the previous closed month idempotently only when that policy was enabled then and remains enabled. Verify with `php artisan schedule:list`; hosting must run Laravel's normal scheduler. Missing/unreviewed inputs create a pending candidate with flags, not invented salary deductions; after operator review rebuild the sheet. Manual preparation supports earlier closed months. No background financial posting, approval or payment.
- System Settings → Financial Account Mapping: configure three distinct active selected-project accounts: salary expense, salary payable and deduction credit; no account-name inference or cash/bank account substitution. Review Salary Sheet shows exact gross/net/deductions, evidence and prior versions. Rework creates a new auditable version with original and changed deductions plus reason; stale versions cannot approve. An independent approver must have Read/Approve Payroll and JV View/Create/Approve authority, satisfy existing configured JV approver policy where present, and may not be any previous sheet preparer. Approval rechecks current evidence, writes the salary accrual JV transactionally: gross salary debit, net payable credit, deduction credit; zero legs omitted, exact cents, no CP/payment created. Retry returns only the same independently verified posted JV. Linked approved journal cannot be independently edited, deleted or reversed; existing historical approved runs are not retrospectively posted.
- Browser acceptance: configure synthetic project policy and explicit account mappings, employee employment terms, submit/approve leave with separate users, review attendance and captured missed-deadline task, prepare prior closed-month sheet, change one deduction with reason and compare versions, approve as a distinct authorized user and inspect Daily Voucher Directory/Trial Balance for exact 50,000 debit, 45,000 payable credit and 5,000 deduction credit; verify no payment voucher, duplicate approval or edit/reversal. Test missing mapping, stale source/punch, unauthorized project/role/policy and revoked auto-preparer. No real payroll or finance records were mutated by local tests. Physical browser, MySQL locking and live scheduler/Pusher acceptance are pending.

## Client retest (29 Dec evidence, received 30 Dec 2026)
Source: “Full Software Retest -aa(2).pdf”, nine pages, QA PROJECT TWO on staging. Base commit 02d7b2c. No live DB, client records, server, biometric hardware or messaging provider was accessed. No schema migration/new table. No historical financial or identity record silently rewritten. Review the following before staging acceptance.

| Report item | Disposition / retest |
|---|---|
| 1 CV-0000001 / booking 269 | Existing auto-release on new cancellation retained. The commission register now offers Release draft even when a cancelled booking's exact draft awaits central approval. Server rechecks all credit rows, posting references and custody, archives only unposted draft, closes pending approval with reason, and retains posted vouchers/audit. Test actual delete action and recheck reserved amount; mixed/posted/inconsistent records stay blocked. |
| 2 Booking 262 | Commission eligibility now uses verified actual PPR receipts over the original booking's ownership periods, not only new-owner balance; transferred credit is not counted again. Original sale / transfer custody and payment attribution still mandatory. Tested 175 actual receipts (100 prior + 75 current), full 50 eligible at 25% of 500, unchanged after a credit shift. Current-owner outstanding remains separate. Retest 800,000/3,000,000; full 60,000 commission if verified, subject to prior commitments and frozen policy. |
| 3, 5 | Existing customer outstanding + reserved and initial agreement history verified by focused regression; no historical events fabricated. |
| 4, 7 | Policy table/detail names instead of actor number; CV dropdown and revision report source current project lead identity, never stale former-owner buyer snapshot. |
| 6 | Existing distinct-maker approval enforced server-side; test rejects self-approval. Revision 153/154 history not mutated. Verify on deployed branch with separate authorized users. |
| eligibility | Cancelled label now explicit. New CV remains blocked. |
| 8, 9, 10, 13 | Client confirms dashboard scope, overall summary, Sales Employee selector and System activity. Run existing scoped regressions; do not impute six unattributed historic sales. |
| 11 | Unassigned/unavailable 95 sec call requires actual call-recording actor evidence. Never attribute it to a lead owner by guess. |
| 12 | Invalid browser report slug renders default Staff Performance; JSON API still rejects malformed filters, selected-project access unchanged. |
| 14, 15, 16 | Existing case-insensitive head/department guards, rejected audit and duplicate department warning reverified. Existing duplicate DEP-0004 requires reviewed reassignment/rename/deactivation; no merge/delete of referenced IDs. |
| 17 | Templates already include more than ten starters. Correspondence → Templates → Install missing default notices (does not alter edited/archived starters). Verify project collection; no automatic restore. |
| 18, 19, 20 | Late duration and team self-member rejection remain tested. Direct New → Completed with required proof/note remains explicitly owner-approved; not a defect. Existing timer remains only for actual assignee, not unrelated admin. |
| 21–25 | Project policy, leave, monthly auto-prepare, reviewed deductions (late/early/absence/task) and approval-only salary JV already in 02d7b2c. Own leave now has dedicated `request employee leave` role permission, independent approval and no attendance-review access. Seeder must be run on intended environment, grant via Administration → Roles and Permissions → Attendance. Link active employee profile. Verify missing attendance/proration continues fail-closed, configure explicit project policy and real machine attendance before salary acceptance; no retrospective fine or automatic payment. |
| 26 | Current duplicate machine ID refuses replacement and names same-project owner. Existing mapping must be explicitly removed; no actual punch acceptance without hardware. |
| Employee alert / older 19,23,52 | Fixed overdue CRM one-day cutoff for normal priority and task overdue exclusion of assignee, now include authorized admin/team recipients. Stable UUIDs prevent duplicate alerts; existing permission / project checks remain. Scheduled CRM and task scan every minute; verify actual Hostinger cron and Pusher/inbox. Existing lead transfer source-backed alert tested; distinct user accounts required. |
| Plot Sale row + | Shared action toggle binds directly before parent click handler stops bubbling, keyboard behavior retained. DOM event regression passes. Actual browser retest pending. |
| Older 4,6 | File Transfer clearly separates booking lifetime verified receipts from current-owner eligible receipts/credit; percentage and refund still use verified current-owner evidence. No fabricated payment or history rewrite. PPR online/cheque selection no premature customer error popup. |
| Older 8 | Bundled loader fallback test passes; verify served asset/cache deployed commit. |
| Older 28 | Trial Balance labels exact plot code on customer accounts, including EC distinction. Balance math/account IDs unchanged; no merge of genuine separate accounts. |
| Older 44/46 | Outgoing general-letter draft records optional email/SMS phone. Issued-letter action Email / SMS reviews snapshotted recipient and requires explicit confirmation plus dispatch + print grants; uses existing provider integration, stores attempt/outcome/provider reference, blocks duplicate or uncertain retries. Provider acceptance is not delivery proof; existing delivery evidence upload/status remains. Test sandbox/fake provider only, no live communication sent. |
| Checklist 06 | Schedule total mismatch now explains exact remediation; configure specific Fine Type Mapping and reconcile R-205 schedule to approved price before issuing. No guessed fine IDs or altered financial schedule. |
| Remaining passed older items | 2,3,10,11,12,14,34,58 in client report retained; test new booking and reassignment through live client workflow, never mark staging accepted from isolated tests. |

Validation in isolated SQLite: final targeted **147 tests / 3,172 assertions PASS**; two Node/jsdom transfer and task pointer/keyboard-adjacent regression suites PASS; PHP/JS syntax, Blade cache, schedule registrations PASS. Chromium executable unavailable in workspace, so actual browser mouse/UI, actual MySQL and live cron/provider/hardware tests remain pending. Separate FinanceVoucherUnifiedComponentsTest has 12 legacy source-string failures reproduced identically on base 02d7b2c (16 pass), not treated as a passing full suite; no production accounting guard changed to satisfy stale tests. All provider/network sends mocked. No deployment.

Local validation (PowerShell, project root `C:\laragon\www\blueMarketing`):
```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
php artisan db:seed --class=PermissionSeeder
php artisan permission:cache-reset
php artisan view:cache
php artisan test --filter="BookingFinancialLifecycleIntegrationTest|RevisionAmendmentReportTest|DealerCommissionPolicyTest|DealerAgreementRevisionTest|DealerCommissionEligibilityDirectoryTest|CrmOperationalReportsTest|PayrollSalaryWorkflowTest|CrmOverdueFollowUpNotificationsTest|TrialBalanceReportTest|MobileEmployeeWorkflowTest|ActivityAuditRetestTest|DuplicateEmployeeDefinitionTest|AttendanceMappingConflictTest|ProductBrandingTest|CorrespondenceEnhancementsTest|NoticeFineMappingSettingsTest|CommissionVoucherBladeCompilationTest|CorrespondenceAuthorizationIntegrationTest|CorrespondencePhase04IntegrationTest|CorrespondencePermissionContractTest|RetestDefinitionAccountsTest|ModernLeadApprovalDirectoryContractTest|LeadTest::test_retest_monitor_scope|CrmTaskEnforcementTest|EmployeeTaskReportTest" --no-ansi
php artisan schedule:list
php artisan finance:audit-posting-balances
```

On staging, before release verify exact deployed SHA, selected project, production backup and standard authorized deployment. Install permissions after push using the non-revoking PermissionSeeder. Check cron entry for correct staging path and PHP executable; review task/CRM scan counters on isolated test records. Do not run all scheduler jobs blindly. Read-only diagnostic `php artisan finance:review-booking-commission <project-id> 262` and `... 269` can confirm actual custody/amounts before clicking Release draft. Approval, cash/commission posting, historical correction and any live email/SMS depend on separately authorized acceptance.

### Reminder delivery backlog hotfix (30 Dec 2026)

The first staging cron activation exposed historical overdue fan-out. The two
new hPanel cron jobs were disabled pending a controlled retest. Existing
authorized overdue records remain unread and unchanged in the database. New
catch-up rows use the actual deadline boundary for history and are excluded
from live alerts (including legacy rows inserted before the hotfix). Only a
boundary crossed within five minutes is eligible for an audible alert; there
is one post-commit invalidation per recipient per scan and a 60-second
scheduled push cooldown per device across both jobs. Ordinary task assignment,
attendance and approval pushes are unaffected. Direct hPanel commands acquire
a cache lock to prevent overlap. No migration or new table is required.

Acceptance: run isolated CRM/task and mock FCM regressions; deploy staging only,
leave both reminder jobs disabled until one controlled new deadline is tested,
verify historical items stay in the inbox without a push, then enable one job
at a time and observe two consecutive normal cron runs. Never flush the shared
queue or clear user inbox records.

#### Bounded minute scans

Live staging had 13,180 active leads with past follow-up dates (not all are
open obligations). The unbounded controlled scan did not return before SSH
disconnected; neither reminder cron was re-enabled. Each scan now prioritizes
up to 60 recently crossed boundaries and reconciles at most 25 historical
records, with a 20-second processing budget checked between records and
cache-backed rotating ID cursors. Existing deterministic notification IDs
continue to prevent duplicates. The cursor revisits the source set after a
pass to handle reassignment and rescheduling; old backlog progresses silently
without blocking high-ID fresh items. Previously written identities bypass
unnecessary per-recipient authorization queries; all new inserts and subsequent
inbox reads still enforce the original permissions. Test with 13,180 synthetic
historical leads, fresh high IDs, cursor progress, deadline stages and mocked
push delivery. No migration or data deletion.
