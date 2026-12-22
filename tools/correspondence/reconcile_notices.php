<?php
// Read-only local reconciliation using the same evidence path as issuance.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\Correspondence\{NoticeAudience,NoticeFinancialAudience,NoticeReconciliation,LegacyNoticeReceipt};
use Illuminate\Support\Facades\DB;

if(!app()->environment('local','testing')){fwrite(STDERR,"Local/testing only.\n");exit(1);}
$arg=$argv[1]??'';
if($arg!=='--all'&&!ctype_digit($arg)){fwrite(STDERR,"Usage: php tools/correspondence/reconcile_notices.php PROJECT_ID|--all [--receipts]\n");exit(1);}
$projects=DB::table('projects')->where('is_active',1)->when($arg!=='--all',fn($q)=>$q->where('id',(int)$arg))->pluck('id');
if($projects->isEmpty()){fwrite(STDERR,"No matching active projects.\n");exit(1);}
$today=now()->toDateString();
$details=in_array('--receipts',$argv,true);
$receiptReasons=[];
echo "Charge types (confirm fine IDs with accounts): ".DB::table('charge_types')->get(['id','name'])->toJson().PHP_EOL;
$summary=['verified'=>0,'review_required'=>0,'report_differences'=>0,'reasons'=>[]];
foreach($projects as $project){
    $project=(int)$project;
    $ids=(new NoticeAudience)->query($project)->orderBy('b.id')->pluck('b.id')->all();
    foreach(array_chunk($ids,100) as $chunk){
        $rows=(new NoticeFinancialAudience)->read($project,['selected_booking_ids'=>$chunk],$today);
        foreach($rows as $row){
            $verified=$row['evidence_status']==='Verified';
            $summary[$verified?'verified':'review_required']++;
            $reason=$row['evidence_reason']??null;
            if($reason)$summary['reasons'][$reason]=($summary['reasons'][$reason]??0)+1;
            $report=NoticeReconciliation::report($project,$row['booking_id'],$today);
            if(!$verified&&$details){
                $booking=DB::table('bookings')->where('project_id',$project)->where('id',$row['booking_id'])->first();
                if($booking){
                    $receipts=DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$booking->plot_id)->where('customer_id',$booking->customer_id)->where('transaction_type','PPR')->where('is_active',1)->whereDate('date','<=',$today)->orderBy('id')->get();
                    foreach($receipts as $receipt){
                        $diagnostic=LegacyNoticeReceipt::diagnostic($receipt,LegacyNoticeReceipt::legs((int)$receipt->id),$today);
                        if($diagnostic['legacy_state']==='verified')continue;
                        foreach($diagnostic['reasons'] as $flag)$receiptReasons[$flag]=($receiptReasons[$flag]??0)+1;
                        echo 'RECEIPT '.json_encode(['project_id'=>$project,'booking_id'=>$row['booking_id'],'receipt_id'=>(int)$receipt->id,'amount'=>(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),'payment_type'=>(int)$receipt->payment_type,'approval'=>(int)$receipt->is_approve,'passing_status'=>$receipt->passing_status]+$diagnostic,JSON_THROW_ON_ERROR).PHP_EOL;
                    }
                }
            }
            if(bccomp($report['difference'],'0',2)!==0)$summary['report_differences']++;
            echo json_encode(['project_id'=>$project,'as_of'=>$today,'status'=>$row['evidence_status'],'reason'=>$reason,
                'financial_selection_eligible'=>$verified,'verified_paid_cents'=>$row['paid_cents']??null,
                'verified_short_cents'=>$row['short_cents']??null,'verified_fine_cents'=>$row['fine_outstanding_cents']??null]+$report,JSON_THROW_ON_ERROR).PHP_EOL;
        }
        $missing=array_diff($chunk,array_column($rows,'booking_id'));
        foreach($missing as $id){$summary['review_required']++;$summary['reasons']['AUDIENCE_CHANGED']=($summary['reasons']['AUDIENCE_CHANGED']??0)+1;echo json_encode(['project_id'=>$project,'booking_id'=>$id,'status'=>'Review required','reason'=>'AUDIENCE_CHANGED','financial_selection_eligible'=>false]).PHP_EOL;}
    }
}
if($details)echo "LEGACY RECEIPT DIAGNOSTIC SUMMARY ".json_encode($receiptReasons,JSON_THROW_ON_ERROR).PHP_EOL;
echo "RECONCILIATION SUMMARY ".json_encode($summary,JSON_THROW_ON_ERROR).PHP_EOL;
echo "Read only. Eligibility does not bypass fresh issuance validation or missing template values.\n";
exit($summary['review_required']||$summary['report_differences']?2:0);
