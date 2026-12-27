<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BookingDraftAdvanceUiContractTest extends TestCase
{
    public function test_advance_modal_uses_existing_posting_endpoint_and_guards(): void
    {
        $root=dirname(__DIR__,2);
        $modal=file_get_contents($root.'/resources/views/admin/booking/partials/draft-advance.blade.php');
        foreach(["route('booking.drafts.advance'",'name="request_key"','data-receipt-limit','data-refund-limit','$canReceive=false','finance dr create','Verified net advance','Advance transaction history'] as $fragment){
            self::assertStringContainsString($fragment,$modal);
        }
        $directory=file_get_contents($root.'/resources/views/admin/booking/drafts.blade.php');
        $directory.=file_get_contents($root.'/resources/views/admin/booking/partials/workspace-draft-script.blade.php');
        foreach(["@include('admin.booking.partials.draft-advance')",'query.draft_booking_id','reserved_for_draft','item.remaining_amount','updateAdvance(','bm:account-refresh'] as $fragment){
            self::assertStringContainsString($fragment,$directory);
        }
        // Receipt posting is now handled by PPR; this legacy modal must not
        // revive its receipt action. The shared backend still authorizes
        // historical compatibility calls and refund posting separately.
        $controller=file_get_contents($root.'/app/Http/Controllers/BookingController.php');
        self::assertStringContainsString("?'finance cr create':'finance dr create'", $controller);
        $picker=file_get_contents($root.'/app/Http/Controllers/Finance/PassedBankSourcePickerController.php');
        foreach(['draft_booking_id','PendingDraftInstrument::open($project)','reserved_for_draft',"whereIn('lifecycle_status',['draft','returned'])"] as $fragment){
            self::assertStringContainsString($fragment,$picker);
        }
    }
}
