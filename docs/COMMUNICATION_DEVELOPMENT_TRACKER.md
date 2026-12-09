# Central Communication — Development Tracker

Owner-authorized sequence 2026-12-09: A infrastructure → B WhatsApp → C real-time notifications → D acceptance.
Baseline source commit: 35f7d9492e294725c1bb29e3adfc512c4aad9f69. Requirements: [COMMUNICATION_REQUIREMENTS.md](COMMUNICATION_REQUIREMENTS.md).
Progress: 0/26 accepted; C01 source portion delivered, runtime verification pending. No runtime implementation yet. Tick only after evidence. Use existing branch, small atomic commits, no new feature branch.

| ID | Milestone | Status |
|---|---|---|
| C01 | Existing infrastructure audit | PARTIAL — source inventory delivered; local read-only checks pending |
| C02 | Database foundation | Pending |
| C03 | Central dispatcher | Pending |
| C04 | Reliability and security | Pending |
| W01 | WhatsApp configuration | Pending |
| W02 | Central WhatsApp service | Pending |
| W03 | WhatsApp outbox | Pending |
| W04 | Free assisted mode | Pending |
| W05 | Notice integration | Pending |
| W06 | Scheduler and queue | Pending |
| W07 | Official Cloud API | Pending |
| W08 | Webhook and delivery tracking | Pending |
| W09 | WhatsApp acceptance | Pending |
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
