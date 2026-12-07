<?php
namespace App\Services\Booking;

use App\Models\Work;
use Illuminate\Support\Facades\{DB,Schema};

final class DealerCrmActivity
{
    public function record(int $project,int $dealer,string $key,string $comment,int $actor):void
    {
        // Legacy isolated fixtures and pre-migration installations remain compatible.
        if(!Schema::hasTable('dealer_crm_activity_events'))return;
        if(DB::transactionLevel()<1)throw new \LogicException('CRM activity requires the business transaction.');
        DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
        $row=DB::table('dealers as d')->join('leads as l','l.id','=','d.lead_id')
            ->where('d.project_id',$project)->where('l.project_id',$project)->where('d.id',$dealer)
            ->first(['d.lead_id']);
        if(!$row)throw new \DomainException('Dealer CRM identity is missing or outside project.');
        $existing=DB::table('dealer_crm_activity_events')->where('project_id',$project)
            ->where('dealer_id',$dealer)->where('event_key',$key)->first();
        if($existing)return;
        $work=Work::create(['lead_id'=>$row->lead_id,'user_id'=>$actor,'comment'=>'[System · Dealer] '.$comment]);
        DB::table('dealer_crm_activity_events')->insert([
            'project_id'=>$project,'dealer_id'=>$dealer,'lead_id'=>$row->lead_id,'work_id'=>$work->id,
            'event_key'=>$key,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function booking(int $project,int $booking,int $audit,string $status,int $actor):void
    {
        if(!Schema::hasTable('dealer_crm_activity_events'))return;
        $rows=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->where('b.project_id',$project)->where('b.id',$booking)->get(['a.id','a.dealer_id','a.agreed_amount']);
        foreach($rows as $r)$this->record($project,(int)$r->dealer_id,"booking:$booking:audit:$audit:agreement:$r->id",
            "Booking #$booking — $status; agreement #$r->id, agreed commission PKR $r->agreed_amount.",$actor);
    }

    public function commissionRows(int $project,int $voucher):\Illuminate\Support\Collection
    {
        if(!Schema::hasTable('dealer_crm_activity_events'))return collect();
        return DB::table('commision_voucher_details as d')->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
            ->join('booking_dealer_agreements as a','a.id','=','d.booking_dealer_agreement_id')
            ->join('bookings as b','b.id','=','a.booking_id')
            ->where('v.project_id',$project)->where('b.project_id',$project)->where('v.id',$voucher)
            ->whereNull('d.deleted_at')->where('d.credit','>',0)->get(['d.id','d.credit','a.dealer_id','a.booking_id','v.voucher_number']);
    }

    public function commission(int $project,int $voucher,string $event,int $actor):void
    {
        foreach($this->commissionRows($project,$voucher) as $r)$this->record($project,(int)$r->dealer_id,"cv:$voucher:detail:$r->id:$event",
            "CV-$r->voucher_number — $event; booking #$r->booking_id, credit PKR $r->credit.",$actor);
    }

    public function commissionCorrection(int $project,int $voucher,\Illuminate\Support\Collection $before,int $actor):void
    {
        if(!Schema::hasTable('dealer_crm_activity_events'))return;
        $after=$this->commissionRows($project,$voucher);
        // Each actual correction has its own sequence under the project lock.
        $revision=1+(int)DB::table('dealer_crm_activity_events')->where('project_id',$project)
            ->where('event_key','like',"cv:$voucher:correction:%")->max('id');
        foreach($before->pluck('dealer_id')->merge($after->pluck('dealer_id'))->unique() as $dealer){
            $old=$before->where('dealer_id',$dealer)->map(fn($r)=>"#{$r->id}: PKR {$r->credit}")->implode(', ');
            $new=$after->where('dealer_id',$dealer)->map(fn($r)=>"#{$r->id}: PKR {$r->credit}")->implode(', ');
            $number=app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->lookup($project,'commission_voucher',$voucher)??'CV source #'.$voucher;
            $this->record($project,(int)$dealer,"cv:$voucher:correction:$revision",
                "$number — draft corrected; previous credits: ".($old?:'none')."; current credits: ".($new?:'none').".",$actor);
        }
    }

    public function payment(int $project,int $source,string $event,int $actor):void
    {
        if(!Schema::hasTable('dealer_crm_activity_events')||!Schema::hasTable('dealer_commission_payment_allocations'))return;
        $rows=DB::table('dealer_commission_payment_allocations as p')->join('customer_ledger as c','c.id','=','p.customer_ledger_id')
            ->where('p.project_id',$project)->where('c.project_id',$project)->where('c.id',$source)
            ->get(['p.id','p.dealer_id','p.series','p.amount','p.commision_voucher_detail_id','c.type_id']);
        $number=app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->lookup($project,'customer_ledger',$source);
        foreach($rows as $r)$this->record($project,(int)$r->dealer_id,"payment:$source:allocation:$r->id:$event",
            ($number??"$r->series-$r->type_id")." — $event; CV detail #$r->commision_voucher_detail_id, allocated PKR $r->amount.",$actor);
    }
}
