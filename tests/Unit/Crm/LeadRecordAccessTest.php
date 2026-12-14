<?php
namespace Tests\Unit\Crm;

use App\Support\Crm\LeadRecordAccess;
use PHPUnit\Framework\TestCase;

final class LeadRecordAccessTest extends TestCase
{
    public function test_granular_capabilities_do_not_overlap_or_escalate(): void
    {
        foreach (LeadRecordAccess::LEVELS as $level) {
            self::assertTrue(LeadRecordAccess::permits($level,'view'));
            self::assertFalse(LeadRecordAccess::permits($level,'share'));
        }
        foreach (['update','follow_up','conversation','proposal','pipeline'] as $operation) {
            self::assertFalse(LeadRecordAccess::permits('observer',$operation));
            self::assertTrue(LeadRecordAccess::permits('full',$operation));
        }
        self::assertTrue(LeadRecordAccess::permits('follow_up','follow_up'));
        self::assertFalse(LeadRecordAccess::permits('follow_up','conversation'));
        self::assertTrue(LeadRecordAccess::permits('conversation','conversation'));
        self::assertFalse(LeadRecordAccess::permits('conversation','proposal'));
        self::assertTrue(LeadRecordAccess::permits('proposal','proposal'));
        self::assertFalse(LeadRecordAccess::permits('proposal','update'));
        self::assertFalse(LeadRecordAccess::permits('unknown','view'));
    }
}
