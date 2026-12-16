<?php

namespace App\Support\Crm;

use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\BookingRecoveryReport;
use App\Services\Booking\BookingSalesAccountingResolver;
use App\Services\Booking\FinalBookingRefund;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Read-only adapter for existing booking purchases; no inferred sales or rewards. */
final class PurchaseSummary
{
    public function forLead(User $actor,int $project,int $leadId): ?array
    {
        if (!$actor->can('read booking') || !Schema::hasTable('bookings')) return null;
        [, $members]=app(CustomerProfile::class)->members($actor,$project,$leadId);
        $ids=$members->filter(fn($lead)=>LeadRecordAccess::allows($actor,$lead,'view'))->pluck('id')->all();
        $financial=$actor->can('view booking report') && $actor->can('read accounting');
        $rows=Booking::query()->withTrashed()->where('project_id',$project)->whereIn('customer_id',$ids)
            ->orderByDesc('booking_date')->orderByDesc('id')->get()->map(fn($booking)=>$this->row($booking,$financial,$actor->can('print booking'),$actor->can('view booking report')))->all();
        return ['rows'=>$rows,'totals'=>$this->totals($rows,$financial),'financial'=>$financial];
    }

    public function row(Booking $booking,bool $financial,bool $print=false,bool $history=false): array
    {
        $cancelled=(string)$booking->cancel_status==='1'||$booking->cancel_posted_at!==null;
        $active=!$cancelled && $booking->deleted_at===null && $booking->status==='active';
        $state=$cancelled?'Cancelled':($booking->deleted_at!==null?'Archived':($active?'Active':'Inactive'));
        $row=['id'=>(int)$booking->id,'source'=>'booking','reference'=>$booking->final_booking_number??('Booking #'.$booking->id),
            'date'=>(string)$booking->booking_date,'plot_id'=>(int)$booking->plot_id,
            'plot'=>(Schema::hasTable('plots')?$booking->plot()->where('project_id',$booking->project_id)->value('name'):null)??('Plot #'.$booking->plot_id),
            'status'=>$state,'active'=>$active,'sale'=>bcadd((string)$booking->total_price,'0',2),
            'paid'=>null,'outstanding'=>null,'refund_remaining'=>null,'schedule_count'=>null,'scheduled'=>null,
            'payment_state'=>$financial?'Review required':'Restricted','evidence'=>null,
            'history_url'=>$financial&&$history&&$booking->deleted_at===null?route('booking.history',$booking->id,false):null,
            'print_url'=>$financial&&$print&&$booking->deleted_at===null?route('booking.documents.preview',['final',$booking->id],false):null];
        if (Schema::hasTable('booking_details')) {
            $schedule=$booking->bookingDetails()->get(['amount']);
            $row['schedule_count']=$schedule->count();
            $row['scheduled']=$schedule->reduce(fn($sum,$line)=>bcadd($sum,(string)$line->amount,2),'0.00');
        }
        if (!$financial) return $row;
        try {
            if ($booking->lifecycle_status==='approved') {
                $sale=app(BookingSalesAccountingResolver::class)->resolve($booking);
                if (!$sale->isStructurallyValid() || !$sale->amountsConsistent) throw new \DomainException('SALE_RECONCILIATION_REQUIRED');
            } else {
                // Legacy receipts can only be attributed by existing historical rules;
                // a repeated customer/plot sale cannot be treated as a zero balance.
                $unique=Booking::query()->withTrashed()->where('project_id',$booking->project_id)
                    ->where('customer_id',$booking->customer_id)->where('plot_id',$booking->plot_id)->count()===1;
                if (!$unique) throw new \DomainException('PAYMENT_ATTRIBUTION_REQUIRED');
            }
            $paid=app(BookingRecoveryReport::class)->paid($booking);
            $row['paid']=$paid;
            $row['evidence']=$booking->lifecycle_status==='approved'?'Verified receipts':'Legacy attribution';
            if ($cancelled && $booking->lifecycle_status==='approved') {
                $row['refund_remaining']=app(FinalBookingRefund::class)->state($booking)['remaining'];
            }
            if ($active) {
                $row['outstanding']=bcsub($row['sale'],$paid,2);
                $row['payment_state']=bccomp($row['outstanding'],'0',2)<=0?'Paid / credit':(bccomp($paid,'0',2)>0?'Partially paid':'Unpaid');
            } else $row['payment_state']='Historical';
        } catch (\DomainException|HttpExceptionInterface|\Illuminate\Validation\ValidationException $e) {
            $row['paid']=$row['outstanding']=$row['refund_remaining']=null;
            $row['evidence']='Financial reconciliation required';
        }
        return $row;
    }

    public function totals(array $rows,bool $financial): array
    {
        $out=['count'=>0,'sale'=>'0.00','paid'=>$financial?'0.00':null,'outstanding'=>$financial?'0.00':null,'unverified'=>0];
        foreach ($rows as $row) {
            if (!$row['active']) continue;
            ++$out['count'];
            $out['sale']=bcadd($out['sale'],$row['sale'],2);
            if (!$financial) continue;
            if ($row['paid']===null || $row['outstanding']===null) { ++$out['unverified']; continue; }
            $out['paid']=bcadd($out['paid'],$row['paid'],2);
            $out['outstanding']=bcadd($out['outstanding'],$row['outstanding'],2);
        }
        if ($out['unverified']>0) $out['paid']=$out['outstanding']=null;
        return $out;
    }
}
