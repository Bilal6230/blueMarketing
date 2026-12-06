<?php
namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CommissionReversalEvidence
{
    private function fail():never
    {
        throw new \DomainException('CV_REVERSAL_RECONCILIATION_REQUIRED');
    }

    /** Both original and inverse remain active, so live ledger net is zero.
     * Historical reversals with retired originals fail closed, not repaired here.
     */
    public function assertVerified(int $project,int $voucher,int $batchId):void
    {
        if(DB::transactionLevel()<1)$this->fail();
        $original=DB::table('finance_posting_batches')->where('id',$batchId)
            ->where('project_id',$project)->where('voucher_series','CV')->whereNull('reversal_of_batch_id')->first();
        $reversals=DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batchId)->get();
        if(!$original||!$original->posted_at||($original->archived_at??null)!==null||$reversals->count()!==1)$this->fail();
        $reverse=$reversals->first();
        if((int)$reverse->project_id!==$project||$reverse->voucher_series!=='REV'||!$reverse->posted_at
            ||($reverse->archived_at??null)!==null||(string)$reverse->effective_date<(string)$original->effective_date
            ||(string)$reverse->voucher_number!==(string)$original->voucher_number
            ||DB::table('finance_posting_batches')->where('reversal_of_batch_id',$reverse->id)->exists()
            ||DB::table('finance_posting_source_claims')->where('posting_batch_id',$reverse->id)->exists()
            ||!DB::table('finance_posting_source_claims')->where('posting_batch_id',$batchId)->where('source_kind','commission')->exists())$this->fail();
        PostedVoucherLedgerGate::assertLinked($project,$batchId);
        PostedVoucherLedgerGate::assertLinked($project,(int)$reverse->id);
        $details=DB::table('commision_voucher_details')->where('commision_voucher_id',$voucher)->whereNull('deleted_at')->get()->keyBy('id');
        $lines=fn($id)=>DB::table('finance_posting_lines')->where('posting_batch_id',$id)
            ->when(Schema::hasColumn('finance_posting_lines','is_active'),fn($q)=>$q->where('is_active',1))->get();
        $old=$lines($batchId);$new=$lines($reverse->id);
        if($details->count()<2||$old->count()!==$details->count()||$new->count()!==$old->count())$this->fail();
        if(DB::table('finance_posting_lines')->where('posting_batch_id',$reverse->id)->count()!==$new->count())$this->fail();
        $expected=[];$actual=[];$seen=[];
        $canonical=fn($account,$dr,$cr)=>(int)$account.'|'.bcadd((string)$dr,'0',2).'|'.bcadd((string)$cr,'0',2);
        foreach($old as $line){
            $link=DB::table('finance_commission_line_sources')->where('posting_line_id',$line->id)->first();
            $detail=$link?$details->get($link->commision_voucher_detail_id):null;
            if(!$detail||isset($seen[$detail->id]))$this->fail();
            $seen[$detail->id]=true;
            if($canonical($detail->account_id,$detail->debit,$detail->credit)!==$canonical($line->project_head_subhead_id,$line->debit,$line->credit))$this->fail();
            $leg=DB::table('ledgers')->where('id',$line->legacy_ledger_id)->where('type','CV')->where('type_id',$voucher)
                ->where('commision_voucher_detail_id',$detail->id)->where('is_active',1)->first();
            if(!$leg)$this->fail();
            $expected[]=$canonical($line->project_head_subhead_id,$line->credit,$line->debit);
        }
        foreach($new as $line){
            $leg=DB::table('ledgers')->where('id',$line->legacy_ledger_id)->where('type','REV')
                ->where('type_id',$reverse->id)->where('is_active',1)->first();
            if(!$leg)$this->fail();
            $actual[]=$canonical($line->project_head_subhead_id,$line->debit,$line->credit);
        }
        sort($expected);sort($actual);
        if($expected!==$actual)$this->fail();
        if(DB::table('ledgers')->where('type','CV')->where('type_id',$voucher)->where('is_active',1)->count()!==$old->count()
            ||DB::table('ledgers')->where('type','REV')->where('type_id',$reverse->id)->where('is_active',1)->count()!==$new->count())$this->fail();
    }
}
