# Hikvision HTTP Listening → BlueMarketing (diagnostic pilot)

Scope: **first inbound connectivity/payload verification only**. This build does not create employee punches, review snapshots, or payroll entries. Do not describe this as completed automatic attendance synchronization.

## Server deployment

1. Deploy updated `app`, `routes`, `resources/views`, `database/migrations` and associated tests.
2. Set production `.env` `APP_URL=https://<your-public-erp-domain>`. HTTPS must have a trusted, valid certificate. Do not set `APP_ENV=local` on a public server.
3. Run `php artisan migrate --path=database/migrations/2026_11_30_210000_add_attendance_device_push_inbox.php --force`.
4. Run `php artisan optimize:clear`, `php artisan view:cache` and `php artisan route:list --path=api/v1/attendance/push`.
5. Run `php artisan test --filter=HikvisionCloudPushReceiverContractTest`. Use normal isolated test database, not a production DB for test fixtures.
6. Ensure web server forwards `/api` requests to Laravel, and its reverse proxy / WAF permits bounded HTTPS POST bodies (JSON/XML and multipart).
7. **Secret URLs in access logs:** The device cannot be assumed to support custom auth headers. The secret is in the URL path. Configure web/access/error logs and monitoring to redact the `/api/v1/attendance/push/<device>/<token>` path, restrict log access, and rotate the URL if disclosed.

## ERP

Settings → Attendance Machine → choose saved device → Cloud Push Setup → Generate / Rotate URL. A one-time secret path is shown only once. Generating again immediately invalidates the previous path. Do not share full URL screenshots.

Copy fields to Hikvision → Configuration → Network → Network Service → HTTP Listening:

- Event Alarm IP/Domain Name: **Domain** only (no `https://`).
- URL: exact **URL / Path** from ERP, beginning with `/api/...`.
- Port: `443` (this is the **destination server** port, not the device login port).
- Protocol: `HTTPS`.
- Save once after checking that the device can resolve and reach the host and trusts its certificate.

Trigger an authorized test punch / event, then select **Check Received Events** in ERP. The panel shows registration status, last-seen time, distinct payload count, and latest format/size. It never shows raw credentials or unredacted event data.

If no event arrives, verify device DNS, default gateway, outbound 443, certificate trust, web server routing, WAF, and POST format. If the machine returns HTTP 415/422, inspect sanitized server-side payload metadata. Some firmware sends `multipart/form-data` where the JSON/XML text is in the `event_log` part; photos are deliberately not saved. Other multipart field names require explicit review and support.

## Data boundaries

- Per-device 256-bit random URL credential stored only as SHA-256 hash.
- One new table `attendance_device_push_receipts` holds encrypted diagnostic event text. Do not share encrypted or decrypted sensitive values publicly.
- Idempotency on device + raw event text hash; identical retries do not create new rows.
- Payload sizes capped at 64 KiB of event text; max 2 MiB multipart transport (image parts discarded).
- No remote direct connection to `192.168.x.x` is attempted.
- Automatic punch mapping, event classification, reconnect backfill and retention schedule are **not** activated in this diagnostic batch. They must be implemented and tested against a real, safely redacted machine event first.
