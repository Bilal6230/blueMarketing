<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AttendancePushController extends Controller
{
    /**
     * Inbound Hikvision HTTP Listening diagnostic. Does not create punches.
     * Token is deliberately not a query string and is never logged by us.
     * Configure access-log URL redaction at reverse proxy before production use.
     */
    public function receive(Request $request, int $device, string $token)
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return response()->json(['message' => 'Unauthorized device'], 401);
        }
        if (!Schema::hasTable('attendance_device_push_receipts')) {
            return response()->json(['message' => 'Receiver not initialized'], 503);
        }

        $machine = AttendanceDevice::query()->find($device);
        if (!$machine || !$machine->push_token_hash ||
            !hash_equals((string) $machine->push_token_hash, hash('sha256', $token))) {
            return response()->json(['message' => 'Unauthorized device'], 401);
        }

        // Deliberately bounded intake; no decoding of unverified vendor event data.
        $type = strtolower((string) $request->header('Content-Type', ''));
        if (!preg_match('~^(application/json|text/json|application/xml|text/xml|text/plain|application/octet-stream|multipart/form-data)(?:;|$)~', $type)) {
            return response()->json(['message' => 'Unsupported payload format'], 415);
        }
        // Some terminals attach a photo to multipart notifications. Permit a
        // bounded transport body but retain ONLY the small text event part.
        $transportLimit = str_starts_with($type, 'multipart/form-data') ? 2097152 : 65536;
        if ((int) $request->server('CONTENT_LENGTH', 0) > $transportLimit) {
            return response()->json(['message' => 'Unsupported payload size'], 413);
        }
        $raw = (string) $request->getContent();
        if (str_starts_with($type, 'multipart/form-data')) {
            // PHP may consume multipart bodies before Laravel reads raw input.
            // Capture only the textual Hikvision event part; discard photos/files.
            $event = $request->input('event_log') ?? $request->input('event')
                ?? $request->input('EventNotificationAlert');
            if (!is_string($event) || trim($event) === '') {
                return response()->json(['message' => 'Multipart event text was not found'], 422);
            }
            $raw = $event;
        }
        $length = strlen($raw);
        if ($length === 0 || $length > 65536) {
            return response()->json(['message' => 'Unsupported payload size'], 413);
        }

        $fingerprint = hash('sha256', $raw);
        $now = now();
        DB::table('attendance_device_push_receipts')->insertOrIgnore([
            'project_id' => $machine->project_id,
            'attendance_device_id' => $machine->id,
            'payload_hash' => $fingerprint,
            'content_type' => mb_substr($type, 0, 120),
            'payload_bytes' => $length,
            'encrypted_payload' => Crypt::encryptString($raw),
            'processing_status' => 'diagnostic_only',
            'received_at' => $now,
        ]);
        $machine->forceFill(['push_last_seen_at' => $now])->save();

        // Only opted-in devices may create punches. Never fail HTTP delivery
        // acknowledgement for a parsing/import error: the encrypted receipt
        // remains available for inspection and explicit historical replay.
        $imported = false;
        if ($machine->cloud_auto_import) {
            try {
                $result = app(\App\Services\Attendance\HikvisionCloudEventImporter::class)
                    ->importRaw($machine, $raw);
                $imported = ($result['imported'] ?? 0) > 0;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'accepted' => true,
            'mode' => $machine->cloud_auto_import ? 'auto_import' : 'diagnostic_only',
            'message' => $imported ? 'Event received and attendance updated.'
                : 'Event received and stored.',
        ], 200)->header('Cache-Control', 'no-store');
    }
}
