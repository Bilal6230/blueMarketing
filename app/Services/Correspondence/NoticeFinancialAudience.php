<?php
namespace App\Services\Correspondence;

use App\Services\Finance\FinancialAmountColumns;

use Illuminate\Support\Facades\DB;
use DomainException;

/** Read-only current-date financial audience. Unreconciled rows never become zero balances. */
final class NoticeFinancialAudience
{
    public const MONEY=['sale_cents','paid_cents','transferred_credit_cents','pending_cents','due_cents','short_cents','fine_outstanding_cents','upcoming_cents'];
    public const FIELDS=['sale_cents','paid_cents','transferred_credit_cents','pending_cents','due_cents','short_cents','fine_outstanding_cents','upcoming_cents','oldest_unpaid_date','next_unpaid_date','overdue_days','block_name','evidence_status'];

    public static function matches(array $row,array $filters):bool
    {
        if(($filters['mode']??'all')==='upcoming' && ($row['evidence_status']!=='Verified'||($row['upcoming_cents']??0)<=0))return false;
        if(isset($filters['min_overdue_days']) && ($row['evidence_status']!=='Verified'||($row['short_cents']??0)<=0||($row['overdue_days']??0)<(int)$filters['min_overdue_days']))return false;
        if(!empty($filters['evidence_status'])&&$row['evidence_status']!==$filters['evidence_status'])return false;
        foreach(self::MONEY as $key){
            if(isset($filters[$key])&&$filters[$key]!==''){
                if(!isset($row[$key])||bccomp(bcdiv((string)$row[$key],'100',2),(string)$filters[$key],2)!==0)return false;
            }
        }
        if(!empty($filters['due_from'])&&(!isset($row['oldest_unpaid_date'])||$row['oldest_unpaid_date']<$filters['due_from']))return false;
        if(!empty($filters['due_to'])&&(!isset($row['oldest_unpaid_date'])||$row['oldest_unpaid_date']>$filters['due_to']))return false;
        return true;
    }

    /** Same independent approved/cleared PPR parity check, aggregated once per candidate batch. */
    public static function statementTotals(int $project,array $plotIds,string $today):array
    {
        if(!$plotIds)return [];
        $rows=DB::table('customer_ledger')->where('project_id',$project)->whereIn('plot_id',$plotIds)
            ->where('transaction_type','PPR')->where('is_active',1)->whereDate('date','<=',$today)->where('is_approve',1)
            ->where(function($q)use($today){$q->where('payment_type',1)->orWhere(fn($b)=>$b->whereIn('payment_type',[2,3])->where('passing_status',1)->whereNotNull('bank_post_at')->whereDate('bank_post_at','<=',$today));})
            ->select(['plot_id','customer_id'])->selectRaw(FinancialAmountColumns::sourceSumsSql(true))
            ->groupBy('plot_id','customer_id')->get();
        $totals=[];
        foreach($rows as $row)$totals[$row->plot_id.':'.$row->customer_id]=['debit'=>(string)$row->total_debit,'credit'=>(string)$row->total_credit];
        return $totals;
    }

    public function read(int $project,array $filters,string $today):array
    {
        $audience=new NoticeAudience;
        $query=$audience->listing($project,$filters);
        if(isset($filters['selected_booking_ids']))$query->whereIn('b.id',$filters['selected_booking_ids']);
        $blocks=NoticeBlockMap::read($project);
        $general=($filters['mode']??'all')==='general';
        if(!empty($filters['block_name']))$query->whereIn('b.plot_id',array_keys(array_filter($blocks,fn($name)=>$name===$filters['block_name'])));
        // Bounded computation; do not silently omit eligible recipients.
        $base=$query->limit(2001)->get();
        if($base->count()>2000)throw \Illuminate\Validation\ValidationException::withMessages(['audience'=>'Narrow the audience to at most 2,000 bookings before calculating balances.']);
        if($base->isEmpty())return [];
        $bookings=$general?collect():DB::table('bookings')->where('project_id',$project)->whereIn('id',$base->pluck('booking_id'))->get()->keyBy('id');
        $reader=new NoticeEvidenceReader;
        $groups=[];$statementTotals=[];$globalFailure=false;
        if(!$general)try{
            $groups=$reader->groups($project,$today);
            $statementTotals=self::statementTotals($project,$bookings->pluck('plot_id')->unique()->values()->all(),$today);
        }catch(\Throwable $e){report($e);$globalFailure=true;}
        $rows=[];
        foreach($base as $item){
            $row=$audience->present($item)+array_fill_keys(self::FIELDS,null);
            $row['block_name']=$blocks[$item->plot_id]??null;
            if(!empty($filters['block_name'])&&$row['block_name']!==$filters['block_name'])continue;
            if($general){$row['evidence_status']='Not required';$row['evidence_reason']=null;$rows[]=$row;continue;}
            $row['evidence_status']='Review required';
            $row['evidence_reason']='EVIDENCE_UNAVAILABLE';
            if(!$globalFailure){
                try{
                    $booking=$bookings->get($item->booking_id);
                    if(!$booking)throw new DomainException('BOOKING_CHANGED');
                    $result=$reader->read($project,$booking,$today,(int)($filters['upcoming_days']??7),$groups);
                    // Verify parity independently with the existing report's active PPR balance.
                    $totals=$statementTotals[$booking->plot_id.':'.$booking->customer_id]??['debit'=>'0','credit'=>'0'];
                    if(isset($result['current_receipt_ids'])){
                        // Returning owners can have receipts in multiple
                        // periods; sum the independent active, approved source
                        // columns for the current period only.
                        $current=DB::table('customer_ledger')->where('project_id',$project)
                            ->where('plot_id',$booking->plot_id)->where('customer_id',$booking->customer_id)
                            ->whereIn('id',$result['current_receipt_ids'])->where('transaction_type','PPR')
                            ->where('is_active',1)->whereDate('date','<=',$today)->where('is_approve',1)
                            ->where(function($q)use($today){$q->where('payment_type',1)->orWhere(fn($b)=>$b->whereIn('payment_type',[2,3])->where('passing_status',1)->whereNotNull('bank_post_at')->whereDate('bank_post_at','<=',$today));})
                            ->selectRaw(FinancialAmountColumns::sourceSumsSql(true))->first();
                        $totals=['debit'=>(string)$current->total_debit,'credit'=>(string)$current->total_credit];
                        unset($result['current_receipt_ids']);
                    }
                    NoticeReconciliation::assertStatement($result,$totals);
                    $row=array_replace($row,$result,['evidence_status'=>'Verified','evidence_reason'=>null]);
                }catch(DomainException $e){
                    $reason=$e->getMessage();
                    $row['evidence_reason']=preg_match('/^[A-Z0-9_]{1,100}$/D',$reason)?$reason:'EVIDENCE_REVIEW_REQUIRED';
                }catch(\Throwable $e){report($e);}
            }
            if(self::matches($row,$filters))$rows[]=$row;
        }
        $sort=$filters['sort']??'booking_id';
        if(in_array($sort,self::FIELDS,true)){
            $descending=($filters['direction']??'desc')==='desc';
            usort($rows,static function($a,$b)use($sort,$descending){
                $x=$a[$sort];$y=$b[$sort];
                if($x===null||$y===null)return ($x===null)<=>($y===null)?:($a['booking_id']<=>$b['booking_id']);
                return ($descending?($y<=>$x):($x<=>$y))?:($a['booking_id']<=>$b['booking_id']);
            });
        }
        return $rows;
    }
}
