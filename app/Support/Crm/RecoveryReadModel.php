<?php
namespace App\Support\Crm;

use App\Models\Booking;
use App\Models\User;
use App\Models\Lead;
use App\Models\BookingEditAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Current recovery projection only; never writes allocations or accounting entries. */
final class RecoveryReadModel
{
    public static function permitted(User $actor): bool
    {
        return $actor->can('read lead') && $actor->can('read booking')
            && $actor->can('view booking report') && $actor->can('read accounting');
    }

    public function forLead(User $actor,int $project,int $id): ?array
    {
        if (!self::permitted($actor) || !Schema::hasTable('bookings') || !Schema::hasTable('booking_details')) return null;
        return DB::transaction(function()use($actor,$project,$id){
            [, $members]=app(CustomerProfile::class)->members($actor,$project,$id);
            $members=$members->filter(fn($lead)=>LeadRecordAccess::allows($actor,$lead,'view'))->keyBy('id');
            $rows=[];
            foreach($this->query($project)->whereIntegerInRaw('customer_id',$members->keys()->all())->orderBy('id')->get() as $booking)
                $rows[]=$this->booking($booking,$members->get($booking->customer_id));
            return ['rows'=>$rows,'totals'=>$this->totals($rows),'as_of'=>now()->toDateString()];
        });
    }

    public function dashboard(User $actor,int $project): ?array
    {
        if (!self::permitted($actor) || !Schema::hasTable('bookings') || !Schema::hasTable('booking_details')) return null;
        return DB::transaction(function()use($actor,$project){
            $scope=app(CustomerProfile::class)->scope($actor,$project);
            $scope->whereIn('leads.id',$this->query($project)->select('customer_id'));
            $totals=$this->totals([]);
            foreach($scope->lazyById(200) as $lead){
                if (!LeadRecordAccess::allows($actor,$lead,'view')) continue;
                foreach($this->query($project)->where('customer_id',$lead->id)->lazyById(200) as $booking){
                    $part=$this->totals([$this->booking($booking)]);
                    foreach(['overdue','due_today','upcoming','credit'] as $key)$totals[$key]=bcadd($totals[$key],$part[$key],2);
                    foreach($totals['aging'] as $key=>$value)$totals['aging'][$key]=bcadd($value,$part['aging'][$key],2);
                    $totals['review']+=$part['review'];$totals['count']+=$part['count'];
                }
            }
            return $totals;
        });
    }

    public function query(int $project)
    {
        return Booking::query()->where('project_id',$project)->where('status','active')
            ->where('cancel_status','0')->whereNull('cancel_posted_at');
    }

    public function booking(Booking $booking,?Lead $lead=null): array
    {
        $purchase=app(PurchaseSummary::class)->row($booking,true,false,true);
        $row=['id'=>(int)$booking->id,'customer_id'=>(int)$booking->customer_id,'plot_id'=>(int)$booking->plot_id,
            'reference'=>$purchase['reference'],'plot'=>$purchase['plot'],'sale'=>$purchase['sale'],
            'received'=>$purchase['paid'],'outstanding'=>$purchase['outstanding'],'state'=>'Review required',
            'owner'=>$lead?(PrimaryLeadOwner::describe($lead)['name']??'Review required'):'Review required',
            'history_url'=>$purchase['history_url'],'rescheduled'=>false,'installments'=>[],
            'overdue'=>null,'due_today'=>null,'upcoming'=>null,'credit'=>null,'aging'=>null,
            'evidence'=>$purchase['evidence'],
            'confirmations'=>app(PaymentConfirmation::class)->forBooking($booking,$purchase)];
        if (!$purchase['active'] || $purchase['paid']===null || $purchase['outstanding']===null) return $row;
        if (bccomp($purchase['outstanding'],bcsub($purchase['sale'],$purchase['paid'],2),2)!==0) return $row;
        if ($booking->lifecycle_status!=='approved') {
            // Legacy attribution cannot prove reversal custody. Do not age it as verified.
            $row['state']='Legacy attribution — review required';
            return $row;
        }
        $schedule=$booking->bookingDetails()->orderBy('due_date')->orderBy('id')->get(['id','installment_details','due_date','amount']);
        try {
            $result=$this->allocate($schedule->map(fn($line)=>['id'=>(int)$line->id,'name'=>$line->installment_details,
                'date'=>(string)$line->due_date,'amount'=>(string)$line->amount])->all(),$purchase['sale'],$purchase['paid'],now()->toDateString());
        } catch (\DomainException $e) {
            $row['evidence']='Schedule reconciliation required';
            return $row;
        }
        if (Schema::hasTable('booking_edit_audits')) {
            $row['rescheduled']=BookingEditAudit::where('project_id',$booking->project_id)->where('booking_id',$booking->id)
                ->where('operation','payment_schedule_amendment')->exists();
        }
        return array_replace($row,$result,['state'=>'Verified booking / projected allocation']);
    }

    public function allocate(array $schedule,string $sale,string $paid,string $today): array
    {
        if (!$schedule || bccomp($sale,'0',2)<=0 || bccomp($paid,'0',2)<0) throw new \DomainException('INVALID_SCHEDULE');
        $sum='0.00';$ids=[];
        foreach($schedule as &$line){
            $line['date']=substr($line['date'],0,10);
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$line['date']);
            if (!$date || $date->format('Y-m-d')!==$line['date'] || bccomp($line['amount'],'0',2)<=0 || isset($ids[$line['id']]))
                throw new \DomainException('INVALID_SCHEDULE');
            $ids[$line['id']]=true;$sum=bcadd($sum,$line['amount'],2);
        }
        unset($line);
        if (bccomp($sum,$sale,2)!==0) throw new \DomainException('SCHEDULE_TOTAL_MISMATCH');
        usort($schedule,fn($a,$b)=>strcmp($a['date'],$b['date'])?:($a['id']<=>$b['id']));
        $left=$paid;
        $out=['installments'=>[],'overdue'=>'0.00','due_today'=>'0.00','upcoming'=>'0.00','credit'=>'0.00',
            'aging'=>array_fill_keys(['1-30','31-60','61-90','91+'],'0.00')];
        foreach($schedule as $line){
            $amount=bcadd($line['amount'],'0',2);
            $applied=bccomp($left,$amount,2)>=0?$amount:$left;
            $left=bcsub($left,$applied,2);$due=bcsub($amount,$applied,2);
            $timing=$line['date']<$today?'overdue':($line['date']===$today?'due_today':'upcoming');
            $status=bccomp($due,'0',2)===0?'Paid':(bccomp($applied,'0',2)>0?'Partial':'Unpaid');
            $out['installments'][]=array_replace($line,['amount'=>$amount,'allocated'=>$applied,'remaining'=>$due,'status'=>$status,'timing'=>$timing]);
            $out[$timing]=bcadd($out[$timing],$due,2);
            if($timing==='overdue'){
                $days=(int)(new \DateTimeImmutable($line['date']))->diff(new \DateTimeImmutable($today))->format('%a');
                $bucket=$days<=30?'1-30':($days<=60?'31-60':($days<=90?'61-90':'91+'));
                $out['aging'][$bucket]=bcadd($out['aging'][$bucket],$due,2);
            }
        }
        $out['credit']=$left;
        return $out;
    }

    public function totals(array $rows): array
    {
        $keys=['overdue','due_today','upcoming','credit'];
        $totals=array_fill_keys($keys,'0.00')+['review'=>0,'count'=>count($rows),'aging'=>array_fill_keys(['1-30','31-60','61-90','91+'],'0.00')];
        foreach($rows as $row){
            if($row['aging']===null){++$totals['review'];continue;}
            foreach($keys as $key)$totals[$key]=bcadd($totals[$key],$row[$key],2);
            foreach($totals['aging'] as $key=>$value)$totals['aging'][$key]=bcadd($value,$row['aging'][$key],2);
        }
        return $totals;
    }
}
