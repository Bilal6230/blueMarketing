<?php
namespace Tests\Feature;

use App\Services\Booking\ProposalTerms;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class BookingProposalTermsTest extends TestCase
{
    private function input(): array
    {
        return ['plot_rate'=>'100.00','payment_schedule'=>['advance'=>'20.00','start_date'=>'2026-12-05','frequency'=>1,
            'regular'=>[['date'=>'2027-01-05','amount'=>'180.00']]]];
    }

    public function test_proposal_price_and_schedule_reconcile_without_booking_or_receipt(): void
    {
        $terms=ProposalTerms::calculate($this->input(),'2.0000',null);
        self::assertSame('200.00',$terms['pricing']['total_price']);
        self::assertSame('20.00',$terms['payment_schedule']['advance']);
        self::assertArrayNotHasKey('dealers',$terms);
    }

    public function test_terms_are_snapshotted_without_changing_server_total(): void
    {
        $data=$this->input()+['proposal_terms'=>'  Valid subject to inventory.  ','total_price'=>'0.01'];
        $terms=ProposalTerms::calculate($data,'2.0000',null);
        self::assertSame('Valid subject to inventory.',$terms['proposal_terms']);
        self::assertSame('200.00',$terms['pricing']['total_price']);
    }

    public function test_unreconciled_schedule_is_rejected(): void
    {
        $data=$this->input();
        $data['payment_schedule']['regular'][0]['amount']='179.99';
        $this->expectException(ValidationException::class);
        ProposalTerms::calculate($data,'2.0000',null);
    }

    public function test_nonpositive_rate_is_rejected(): void
    {
        $data=$this->input();$data['plot_rate']='0';
        $this->expectException(ValidationException::class);
        ProposalTerms::calculate($data,'2.0000',null);
    }
}
