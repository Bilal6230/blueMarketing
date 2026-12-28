<?php
namespace App\Services\Dashboard;

use App\Models\BookingEditAudit;
use App\Services\Booking\DealerAgreementRevision;
use Illuminate\Support\Facades\{DB,Schema};

final class RevisionAmendmentReport
{
    public const OPERATIONS=['booking_price_amendment','draft_correction','broker_update','metadata_update',
        DealerAgreementRevision::INITIAL,DealerAgreementRevision::REQUEST,DealerAgreementRevision::APPROVE,DealerAgreementRevision::REJECT];

    public function report(int $project):array
    {
        $events=BookingEditAudit::query()->where('project_id',$project)->whereIn('operation',self::OPERATIONS)->orderByDesc('id')->get();
        $bookings=DB::table('bookings')->where('project_id',$project)->whereIn('id',$events->pluck('booking_id')->unique())
            ->get(array_merge(['id','final_booking_number','plot_id','customer_id'],Schema::hasColumn('bookings','buyer_snapshot')?['buyer_snapshot']:[]))->keyBy('id');
        $plots=DB::table('plots')->where('project_id',$project)->whereIn('id',$bookings->pluck('plot_id')->unique())->get(['id','name'])->keyBy('id');
        $customers=DB::table('leads')->where('project_id',$project)->whereIn('id',$bookings->pluck('customer_id')->unique())->get(['id','first_name','last_name'])->keyBy('id');
        $actors=Schema::hasTable('users')?DB::table('users')->whereIn('id',$events->pluck('user_id')->filter()->unique())->pluck('name','id'):collect();
        $rows=[];
        foreach($events as $event){
            $booking=$bookings->get($event->booking_id);
            // Missing historical identity must not expose another project's record.
            $old=$event->old_values??[];$new=$event->new_values??[];
            $agreement=in_array($event->operation,[DealerAgreementRevision::INITIAL,DealerAgreementRevision::REQUEST,DealerAgreementRevision::APPROVE,DealerAgreementRevision::REJECT],true);
            $before=$agreement?($old['agreed_amount']??null):$event->old_total;
            $after=$agreement?($new['terms']['agreed_amount']??null):$event->new_total;
            $status=match($event->operation){
                DealerAgreementRevision::INITIAL=>'Initial agreement',DealerAgreementRevision::REQUEST=>'Requested',DealerAgreementRevision::APPROVE=>'Approved',DealerAgreementRevision::REJECT=>'Rejected',default=>'Recorded'};
            $plot=$plots->get($booking?->plot_id);$customer=$customers->get($booking?->customer_id);
            $snapshot=json_decode((string)($booking?->buyer_snapshot??''),true);
            $customerName=trim((string)($snapshot['buyer_name']??''));
            if($customerName==='')$customerName=$customer?trim($customer->first_name.' '.$customer->last_name):'Unavailable';
            $rows[]=['id'=>$event->id,'date'=>(string)$event->created_at,'booking'=>$booking?->final_booking_number?:'#'.$event->booking_id,
                'plot'=>$plot?->name??'Unavailable','customer'=>$customerName,
                'operation'=>ucfirst(str_replace('_',' ',$event->operation)),'status'=>$status,'category'=>$agreement?'Commission':'Booking',
                'before'=>$before,'after'=>$after,'delta'=>is_numeric($before)&&is_numeric($after)?bcsub((string)$after,(string)$before,2):null,
                'actor'=>$actors[$event->user_id]??'Unavailable user','reason'=>$event->reason,'journal'=>$event->journal_voucher_id,
                'agreement'=>$agreement?($new['agreement_id']??null):null,'request'=>$new['request_id']??null,
                'identity_complete'=>(bool)$booking];
        }
        return $rows;
    }
}
