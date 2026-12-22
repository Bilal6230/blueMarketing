<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\FundingBookReport;
use PHPUnit\Framework\TestCase;

final class FundingBookReportTest extends TestCase
{
    public function test_opening_closing_exact_counter_source_and_account_filter(): void
    {
        $row = static fn($id,$account,$type,$source,$d,$c,$date,$name,$batch=null) => [
            'id'=>$id,'project_head_subheads_id'=>$account,'type'=>$type,'customer_ledger_id'=>$source,
            'debit'=>$d,'credit'=>$c,'date'=>$date,'head_account_name'=>$name,'posting_batch_id'=>$batch,
        ];
        $rows = [
            $row(1,1,'CCR',10,'5000.00','0','2026-12-21','Cash'),
            $row(2,2,'CCR',10,'0','5000.00','2026-12-21','Customer'),
            $row(3,1,'CDR',11,'0','3000.00','2026-12-22','Cash'),
            $row(4,3,'CDR',11,'3000.00','0','2026-12-22','Expense'),
            $row(5,4,'CDR',12,'3000.00','0','2026-12-22','Unrelated'),
            $row('V2-6',1,'CR',null,'10.25','0','2026-12-22','Cash',99),
            $row('V2-7',5,'CR',null,'0','10.25','2026-12-22','Other customer',99),
            $row(8,6,'CCR',20,'1000.00','0','2026-12-22','Other cash'),
        ];
        $book = (new FundingBookReport())->build($rows,[1],'2026-12-22');
        self::assertSame('5000.00',$book['opening_balance']);
        self::assertSame('2010.25',$book['closing_balance']);
        self::assertCount(2,$book['rows']);
        self::assertSame('Expense',$book['rows'][0]['counter_account']);
        self::assertSame('2000.00',$book['rows'][0]['balance_amount']);
        self::assertSame('Other customer',$book['rows'][1]['counter_account']);
        $empty = (new FundingBookReport())->build($rows,[1],'2026-12-23');
        self::assertSame([],$empty['rows']);
        self::assertSame('2010.25',$empty['opening_balance']);
        self::assertSame('2010.25',$empty['closing_balance']);
    }
}
