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
        $raw = (string) $request->getContent();
        $length = strlen($raw);
        if ($length === 0 || $length > 65536) {
            return response()->json(['message' => 'Unsupported payload size'], 413);
        }
        $type = strtolower((string) $request->header('Content-Type', ''));
        if (!preg_match('~^(application/json|application/xml|text/xml|text/plain|application/octet-stream)(?:;|$)~', $type)) {
            return response()->json(['message' => 'Unsupported payload format'], 415);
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

        return response()->json([
            'accepted' => true,
            'message' => 'Event received for diagnostic review; no attendance records changed.',
        ], 200)->header('Cache-Control', 'no-store');
    }
}
