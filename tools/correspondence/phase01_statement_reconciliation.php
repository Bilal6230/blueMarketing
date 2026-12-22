<?php
// Phase 01: project-scoped read-only reconciliation of the customer report and
// correspondence candidate figures. Never changes approval or authorizes issue.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$project=filter_var($argv[1]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$project||!app()->environment('local','testing')){fwrite(STDERR,"Local/testing only; provide project ID.\n");exit(1);}
$today=now()->toDateString();
$sectors=DB::table('project_zones as pz')->join('zones as z','z.id','=','pz.zone_id')->where('pz.project_id',$project)->whereNull('z.deleted_at')->where('z.is_active',1)->get(['pz.id','z.zone_name']);
echo "SECTOR DEFINITIONS ".json_encode($sectors)."\n";
echo "No plot-to-sector FK exists in inspected schema; no block assignments inferred.\n";
$bookings=DB::table('bookings as b')->join('plots as p','p.id','=','b.plot_id')->where('b.project_id',$project)->where('p.project_id',$project)->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.deleted_at')->whereNull('p.deleted_at')->where('p.sold',1)->get(['b.*']);
$summary=['bookings'=>0,'candidate_matches_statement'=>0,'differences'=>0,'ownership_conflicts'=>0,'prebooking_receipts'=>0,'unverified_receipts'=>0,'charge_rows'=>0];
foreach($bookings as $b){
 $summary['bookings']++;
 $history=DB::table('bookings')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->count();
 if($history!==1||$bookings->where('plot_id',$b->plot_id)->count()!==1){$summary['ownership_conflicts']++;continue;}
 $due=(string)DB::table('booking_details')->where('booking_id',$b->id)->whereNull('deleted_at')->whereDate('due_date','<=',$today)->sum('amount');
 $scope=DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->where('is_active',1);
 $receipts=(clone $scope)->where('transaction_type','PPR')->get();
 $statementIn=$statementOut=$candidate='0.00';$reasons=[];$pre=0;$unverified=0;
 foreach($receipts as $r){
  // Existing customer report includes all active receipts, even future/pending.
  $statementIn=bcadd($statementIn,(string)\App\Services\Finance\FinancialAmountColumns::debit($r,true),2);
  $statementOut=bcadd($statementOut,(string)\App\Services\Finance\FinancialAmountColumns::credit($r,true),2);
  if((string)$r->date>$today){$reasons['FUTURE_RECEIPT']=true;continue;}
  if((string)$r->date<substr((string)$b->booking_date,0,10)){$pre++;$reasons['PRE_BOOKING_RECEIPT']=true;}
  $method=(int)$r->payment_type;$status=(int)$r->passing_status;
  $eligible=($method===1&&$status===0)||(in_array($method,[2,3],true)&&$status===1&&!empty($r->bank_post_at)&&substr((string)$r->bank_post_at,0,10)<=$today);
  if($eligible)$candidate=bcadd($candidate,(string)\App\Services\Finance\FinancialAmountColumns::credit($r,true),2);
  else $reasons['PAYMENT_NOT_CASH_OR_CLEARED']=true;
  if(bccomp((string)\App\Services\Finance\FinancialAmountColumns::debit($r,true),'0',2)!==0)$reasons['PPR_DEBIT_PRESENT']=true;
  // Diagnostic flags only: not an assertion of verified posting.
  $link=DB::table('booking_vouchers')->where('booking_id',$b->id)->where('customer_ledger_id',$r->id)->where('voucher_series','PPR')->exists();
  if(!$link||(int)$r->is_approve!==1){$unverified++;$reasons['LEGACY_EVIDENCE_REQUIRED']=true;}
 }
 $charges=(clone $scope)->whereIn('transaction_type',['EC','ECP'])->count();
 if($charges)$reasons['CHARGE_RECONCILIATION_REQUIRED']=true;
 $statement=bcsub(bcadd($due,$statementIn,2),$statementOut,2);
 $provisional=bcsub($due,$candidate,2);
 $delta=bcsub($provisional,$statement,2);
 $match=bccomp($delta,'0',2)===0;
 $summary[$match?'candidate_matches_statement':'differences']++;
 $summary['prebooking_receipts']+=$pre;$summary['unverified_receipts']+=$unverified;$summary['charge_rows']+=$charges;
 echo json_encode(['booking_id'=>$b->id,'plot_id'=>$b->plot_id,'scheduled_due'=>$due,'statement_received'=>$statementOut,'statement_balance'=>$statement,'candidate_paid'=>$candidate,'candidate_balance'=>$provisional,'difference'=>$delta,'reasons'=>array_keys($reasons),'issue_allowed'=>false],JSON_THROW_ON_ERROR)."\n";
}
echo "RECONCILIATION SUMMARY ".json_encode($summary)."\n";
echo "Read-only statement parity report. A matching balance is not independent receipt certification.\n";
exit($summary['bookings']?0:2);
