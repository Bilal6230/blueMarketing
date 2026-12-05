<?php
namespace Tests\Unit;

use App\Services\Booking\BookingDirectoryStatus;
use PHPUnit\Framework\TestCase;

final class BookingDirectoryStatusTest extends TestCase
{
    public function test_specific_stages_and_cancellation_precedence(): void
    {
        $base=['deleted_at'=>null,'cancel_status'=>'0','cancel_posted_at'=>null,'cancel_type'=>null,'lifecycle_status'=>'approved','status'=>'active'];
        foreach ([
            [[],false,'Active'],
            [[],true,'File transferred'],
            [['cancel_status'=>'1','cancel_type'=>'payment_not_received'],true,'Cancelled — Payment not received'],
            [['cancel_posted_at'=>'2026-12-05','cancel_type'=>'plot_purchase'],false,'Cancelled — Plot purchase'],
            [['cancel_status'=>'1','cancel_type'=>'re_sale'],false,'Cancelled — Resale'],
            [['cancel_status'=>'1'],false,'Cancelled'],
            [['status'=>'inactive'],false,'Inactive'],
            [['lifecycle_status'=>'submitted'],false,'Submitted'],
            [['lifecycle_status'=>'returned'],false,'Returned'],
            [['lifecycle_status'=>'rejected'],false,'Rejected'],
            [['deleted_at'=>'2026-12-05'],false,'Archived'],
        ] as [$changes,$transferred,$expected]) {
            self::assertSame($expected,BookingDirectoryStatus::label((object)array_replace($base,$changes),$transferred));
        }
    }
}
