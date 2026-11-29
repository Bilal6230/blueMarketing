<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class HikvisionPreviewDiagnosisContractTest extends TestCase
{
    public function test_preview_explains_unrecognized_events_without_changing_import_rules(): void
    {
        $root = dirname(__DIR__, 3);
        $command = file_get_contents($root.'/app/Console/Commands/SyncHikvisionAttendance.php');
        $reader = file_get_contents($root.'/app/Services/Attendance/HikvisionIsapiReader.php');

        self::assertStringContainsString("'Events matching the current verification allowlist (before employee mapping): '", $command);
        self::assertStringContainsString("'Events not recognized by current rules: '", $command);
        self::assertStringContainsString("'Events missing device user ID: '", $command);
        self::assertStringContainsString("'Event types (major/minor = count, top 15): '", $command);
        self::assertStringContainsString("'Device user IDs found in raw events (ID=count, top 30): '", $command);
        self::assertStringContainsString("'Mapped staff employee IDs configured for this device: '", $command);
        self::assertStringContainsString("'PREVIEW ONLY. No database records changed.", $command);

        self::assertStringContainsString('HikvisionIsapiReader::normalize($event)', $command);
        self::assertStringContainsString('in_array($minor, [1, 22, 38, 75], true)', $reader);
        self::assertStringNotContainsString('print_r($event', $command);
        self::assertStringNotContainsString('json_encode($event', $command);
    }

    public function test_import_still_requires_explicit_flag_and_existing_mapping(): void
    {
        $command = file_get_contents(dirname(__DIR__, 3).'/app/Console/Commands/SyncHikvisionAttendance.php');
        self::assertStringContainsString("if (!\$this->option('import'))", $command);
        self::assertStringContainsString('if (!isset($mappings[$number]))', $command);
        self::assertStringContainsString("if (!\$selected)", $command);
        self::assertStringContainsString('DB::transaction(function () use (', $command);
    }
}
