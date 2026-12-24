<?php
namespace App\Services\Correspondence;

use App\Services\Finance\FinancialAmountColumns;

use Illuminate\Support\Facades\DB;
use DomainException;

/** Read-only reconciliation of a verified calculation against independent source totals. */
final class NoticeReconciliation
{
    public static function assertStatement(array $result,array $totals):void
    {
        $shift=(int)($result['transferred_credit_cents']??0);
        $statement=bcsub(bcsub(bcadd(bcdiv((string)$result['due_cents'],'100',2),$totals['debit'],2),$totals['credit'],2),bcdiv((string)$shift,'100',2),2);
        $candidate=bcdiv((string)($result['due_cents']-$result['paid_cents']-$shift),'100',2);
        if(bccomp($statement,$candidate,2)!==0)throw new DomainException('STATEMENT_BALANCE_MISMATCH');
    }

    /** Raw report values are diagnostic only, never a substitute for verified evidence. */
    public static function report(int $project,int $booking,string $today):array
    {
        $b=DB::table('bookings')->where('project_id',$project)->where('id',$booking)->first();
        if(!$b)throw new DomainException('BOOKING_NOT_FOUND');
        $due=(string)DB::table('booking_details')->where('booking_id',$booking)->whereNull('deleted_at')->whereDate('due_date','<=',$today)->sum('amount');
        $q=DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->where('transaction_type','PPR')->where('is_active',1);
        $raw=$q->selectRaw(FinancialAmountColumns::sourceSumsSql(true))->first();
        $eligible=NoticeFinancialAudience::statementTotals($project,[(int)$b->plot_id],$today)[$b->plot_id.':'.$b->customer_id]??['debit'=>'0','credit'=>'0'];
        $rawBalance=bcsub(bcadd($due,(string)$raw->total_debit,2),(string)$raw->total_credit,2);
        $eligibleBalance=bcsub(bcadd($due,$eligible['debit'],2),$eligible['credit'],2);
        return ['booking_id'=>$booking,'plot_id'=>(int)$b->plot_id,'scheduled_due'=>$due,
            'report_received'=>(string)$raw->total_credit,'report_balance'=>$rawBalance,
            'approved_cleared_received'=>$eligible['credit'],'approved_cleared_balance'=>$eligibleBalance,
            'difference'=>bcsub($eligibleBalance,$rawBalance,2),'diagnostic_only'=>true];
    }
}
