<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\VerifiedBankVoucherNarration;
use PHPUnit\Framework\TestCase;

final class VerifiedBankVoucherNarrationTest extends TestCase
{
    public function test_online_receipt_includes_verified_source_and_preserves_user_note(): void
    {
        $value=VerifiedBankVoucherNarration::compose(
            'BOR','online',79,'BOR-5','HBL','TX-900','2026-11-10',
            '2026-11-12','R-44','Plot booking payment');
        $this->assertSame(
            "Plot booking payment\nOnline | Trx: TX-900 | R Bank: HBL | Date: 2026-11-10",
            $value);
    }

    public function test_cheque_payment_uses_bop_and_cheque_reference(): void
    {
        $value=VerifiedBankVoucherNarration::compose(
            'BOP','cheque',17,'BOP-2','Meezan','8768678','2026-11-11',
            '2026-11-12',null,'Vendor payment');
        $this->assertSame("Vendor payment\nCheque | Chq: 8678 | Bank: Meezan | Passing Date: 2026-11-11",$value);
        $this->assertStringNotContainsString('Ref: ',$value);
    }

    public function test_bank_backed_cr_and_dr_use_same_metadata_contract(): void
    {
        foreach (['CR','DR'] as $series) {
            $value=VerifiedBankVoucherNarration::compose(
                $series,'online',4,$series.'-11',null,'T4',null,'2026-11-12',null,'memo');
            $this->assertSame("memo\nOnline | Trx: T4",$value);
        }
    }

    public function test_missing_optional_bank_reference_and_note_do_not_produce_empty_labels(): void
    {
        $value=VerifiedBankVoucherNarration::compose(
            'BOR','online',10,'BOR-10',null,null,null,null,null,null);
        $this->assertSame('Online',$value);
    }

    public function test_invalid_source_or_method_is_rejected(): void
    {
        foreach ([
            ['BOR','cash',12,'BOR-1'],
            ['BOP','online',0,'BOP-1'],
            ['JV','online',3,'JV-1'],
            ['BOR','cheque',3,''],
        ] as [$series,$method,$id,$number]) {
            try {
                VerifiedBankVoucherNarration::compose(
                    $series,$method,$id,$number,null,null,null,null,null,null);
                $this->fail('Invalid narration identity should be rejected: '.$series.'/'.$method);
            } catch (\DomainException $e) {
                $this->assertNotSame('',$e->getMessage());
            }
        }
    }
}
