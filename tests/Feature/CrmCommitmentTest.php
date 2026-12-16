<?php
namespace Tests\Feature;

use App\Support\Crm\Commitments;
use Tests\TestCase;

final class CrmCommitmentTest extends TestCase
{
    public function test_reminder_boundary_and_retry(): void
    {
        $v=['due_at'=>100000,'offset'=>60];
        self::assertNull(Commitments::event($v,96399));
        self::assertSame('reminder',Commitments::event($v,96400));
        $v['reminder_at']=96400;
        self::assertNull(Commitments::event($v,100000));
        self::assertSame('missed',Commitments::event($v,100001));
        $v['missed_at']=100001;
        self::assertNull(Commitments::event($v,100002));
    }
    public function test_at_due_and_late_scheduler(): void
    {
        $v=['due_at'=>100000,'offset'=>0];
        self::assertNull(Commitments::event($v,99999));
        self::assertSame('reminder',Commitments::event($v,100000));
        self::assertSame('missed',Commitments::event($v,100001));
    }
}
