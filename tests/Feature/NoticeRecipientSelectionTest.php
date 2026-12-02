<?php
namespace Tests\Feature;

use App\Services\Correspondence\NoticeRecipientSelection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class NoticeRecipientSelectionTest extends TestCase
{
    public function test_financial_selection_excludes_unverified_rows():void
    {
        $rows=[['booking_id'=>1,'evidence_status'=>'Verified'],['booking_id'=>2,'evidence_status'=>'Review required'],['booking_id'=>3,'evidence_status'=>'Verified']];
        $this->assertSame([1,3],NoticeRecipientSelection::ids($rows,'all'));
        $this->assertSame([3,1],array_column(NoticeRecipientSelection::validate($rows,[3,1],'all'),'booking_id'));
    }
    public function test_general_selection_does_not_require_financial_evidence():void
    {
        $rows=[['booking_id'=>1,'evidence_status'=>'Not required'],['booking_id'=>2,'evidence_status'=>'Not required']];
        $this->assertSame([1,2],NoticeRecipientSelection::ids($rows,'general'));
        $this->assertSame([2],array_column(NoticeRecipientSelection::validate($rows,[2],'general'),'booking_id'));
        $this->assertSame([],NoticeRecipientSelection::ids($rows,'all'));
    }
    public function test_stale_foreign_duplicate_and_unverified_ids_rejected():void
    {
        $rows=[['booking_id'=>1,'evidence_status'=>'Verified'],['booking_id'=>2,'evidence_status'=>'Review required']];
        foreach([[99],[2],[1,2],[1,1],[]] as $ids){
            try{NoticeRecipientSelection::validate($rows,$ids,'all');$this->fail('Invalid selection accepted');}
            catch(ValidationException $e){$this->assertArrayHasKey('booking_ids',$e->errors());}
        }
    }
}
