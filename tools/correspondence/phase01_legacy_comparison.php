<?php
// Read-only comparison of legacy customer-facing receipts, never issue-ready.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

$project=filter_var($argv[1]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$project || !app()->environment('local','testing')) exit(1);
$today=now()->toDateString();
$bookings=DB::table('bookings as b')->join('plots as p','p.id','=','b.plot_id')
 ->where('b.project_id',$project)->where('p.project_id',$project)->where('p.sold',1)
 ->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.deleted_at')->whereNull('p.deleted_at')->get(['b.*']);
echo "PROVISIONAL CUSTOMER LEDGER COMPARISON — NOT VERIFIED FOR ISSUE\n";
foreach($bookings as $b){
 $history=DB::table('bookings')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->count();
 $owners=$bookings->where('plot_id',$b->plot_id)->count();
 if($history!==1||$owners!==1){echo "BOOKING {$b->id} AMBIGUOUS_OWNERSHIP\n";continue;}
 $q=DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->where('transaction_type','PPR')->where('is_active',1)->whereDate('date','<=',$today);
 $all=(clone $q)->sum(\App\Services\Finance\FinancialAmountColumns::columns('customer_ledger',true)['credit']);
 $cash=(clone $q)->where('payment_type',1)->where(fn($q)=>$q->whereNull('passing_status')->orWhere('passing_status',0))->sum(\App\Services\Finance\FinancialAmountColumns::columns('customer_ledger',true)['credit']);
 $bank=(clone $q)->whereIn('payment_type',[2,3])->where('passing_status',1)->whereNotNull('bank_post_at')->sum(\App\Services\Finance\FinancialAmountColumns::columns('customer_ledger',true)['credit']);
 $candidate=bcadd((string)$cash,(string)$bank,2);
 $due=DB::table('booking_details')->where('booking_id',$b->id)->whereNull('deleted_at')->whereDate('due_date','<=',$today)->sum('amount');
 $short=bcsub((string)$due,$candidate,2);
 echo json_encode(['booking_id'=>$b->id,'plot_id'=>$b->plot_id,'sale'=>(string)$b->total_price,'scheduled_due'=>(string)$due,'active_ppr_all'=>(string)$all,'legacy_cash_candidate'=>(string)$cash,'legacy_cleared_bank_candidate'=>(string)$bank,'provisional_paid'=>$candidate,'provisional_short'=>bccomp($short,'0',2)<0?'0.00':$short,'approved_ppr_count'=>(clone $q)->where('is_approve',1)->count(),'pre_booking_ppr_count'=>(clone $q)->whereDate('date','<',substr((string)$b->booking_date,0,10))->count(),'issue_allowed'=>false],JSON_THROW_ON_ERROR)."\n";
}
echo "No records changed. Compare provisional amounts to actual customer statements and supporting receipts; never use this output to issue notices.\n";
