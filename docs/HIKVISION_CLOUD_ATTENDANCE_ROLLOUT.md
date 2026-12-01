# Hikvision Cloud Attendance — controlled release

## Scope

The existing Hikvision HTTP Listening push receiver now supports a safe and explicit attendance workflow.

- The existing encrypted cloud inbox stays in `attendance_device_push_receipts`.
- The same `attendance_device_events` and `punches` tables already used by LAN attendance import are reused. No duplicate attendance domain/tables are created.
- Heartbeats, connectivity-test payloads, inactive notifications, unknown access event codes and unmapped users never create punches.
- Supported verified ISAPI codes use the existing `HikvisionIsapiReader::normalize` allowlist (major 5, minor 1/22/38/75).
- Manual attendance days are never overwritten, and `insertOrIgnore` prevents duplicate machine event imports.
- A protected manual preview scans the most recent 5000 encrypted payloads and classifies them. The preview shows machine IDs only to project-authorized attendance settings managers.
- The explicit historical backfill is bounded at 5000 receipts and is safe to retry; larger inboxes refuse bulk import instead of claiming completion.
- Automatic future imports are OFF by default, per device. A project administrator must explicitly enable them after mapping at least one active Staff employee.
- The push HTTP response remains 200 after storing an event even if an opt-in attendance import fails; a failure is logged for manual replay.
- Cloud Push receipt is an independent signal from local ISAPI verification.

## Deployment — once, on current branch

1. Pull `upgrade/laravel-framework` and deploy modified `app`, `routes`, `resources`, and the new `database/migrations/2026_12_01_120000_add_attendance_cloud_auto_import_flag.php`.
2. Do NOT overwrite the production `.env`, `storage`, existing database, or `vendor` directory.
3. Run on the server from the directory containing `artisan`:
   ```bash
   php artisan migrate --path=database/migrations/2026_12_01_120000_add_attendance_cloud_auto_import_flag.php --force
   php artisan optimize:clear
   php artisan view:cache
   php artisan route:list --path=attendance/device
   ```
4. Do not rotate the working Hikvision Cloud Push URL. No terminal network configuration change is needed.

## Browser acceptance steps

1. Open Settings → Attendance Machine → select Office Hikvision → Cloud Push Setup.
2. Check Received Events. Existing inbox count and recent structural details should still appear.
3. Click **Preview Attendance Events**. Review recognized vs non-attendance counts and event codes. Test PowerShell events must classify as `connectivity_test`, not attendance.
4. If unknown codes dominate, do not enable auto-import. Capture event code diagnostics and review firmware-specific codes first.
5. For eligible unmapped machine IDs, click **Map ID**, choose the correct existing Staff Employee and save. Standalone Staff should be created from Staff & Employees before mapping; mapping does not create ERP logins.
6. Reopen the modal, preview again, confirm mapped events, then click **Import Recognized History**. Inspect Employee Attendance records and test re-running import for zero duplicate daily punches.
7. Only once a real mapped punch is verified should you toggle **Auto-import future recognized events** on. Test new check-in/check-out, confirm latest daily first and last timestamps, and ensure manually entered attendance remains untouched.
8. Toggle auto-import OFF to stop automatic posting while still collecting encrypted cloud diagnostics.

## Known limits

- Classification is intentionally strict until actual firmware-specific access event codes are verified in preview.
- Current daily attendance semantics match the existing LAN importer: first verified event of a calendar day is punch-in; last distinct verified event is punch-out. In/out labels on unverified firmware payloads are never blindly trusted.
- Event cards show only bounded recent results. No biometric images, templates, raw encrypted contents, secrets, or passwords are returned.
- Preview scans up to 5000 receipts. For larger histories, implement a controlled chunked job before historical replay.
- There is no claim of a successful live end-to-end staff punch until the project admin maps a real machine ID and browser-tests import.
