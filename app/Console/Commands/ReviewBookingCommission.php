<?php

namespace App\Console\Commands;

use App\Models\{Booking,User};
use App\Services\Booking\{BookingSalesAccountingResolver,BookingTransferRecoveryHistory,CancelledBookingCommission,CommissionAgreementSummary,DealerCommissionReservation};
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Command;

/** No database write without exact reviewed source ID and explicit operator. */
final class ReviewBookingCommission extends Command
{
    protected $signature='finance:review-booking-commission {project : Selected project ID} {booking : Exact booking ID}
        {--release= : Exact unposted cancelled booking CV source ID (review first)}
        {--actor= : Active authorized user ID required when releasing}';
    protected $description='Read-only commission reconciliation evidence for a single booking; optionally release one verified cancelled-booking draft.';

    public function handle(CancelledBookingCommission $cancelled,CommissionAgreementSummary $summary):int
    {
        foreach([$this->argument('project'),$this->argument('booking')] as $id)
            if(!preg_match('/^[1-9][0-9]*$/D',(string)$id))return self::FAILURE;
        $project=(int)$this->argument('project');$id=(int)$this->argument('booking');
        $booking=Booking::lifecycleQuery()->where('project_id',$project)->find($id);
        if(!$booking){$this->error('Booking is not available in this project.');return self::FAILURE;}
        $release=$this->option('release');
        if($release!==null){
            if(!preg_match('/^[1-9][0-9]*$/D',(string)$release)||!preg_match('/^[1-9][0-9]*$/D',(string)$this->option('actor')))return self::FAILURE;
            $actor=User::where('status_id',1)->find((int)$this->option('actor'));
            if(!$actor||(!$actor->hasRole('superadmin')&&(int)$actor->project_id!==$project)||!$actor->can('finance cv delete')||!$actor->can('approve booking draft')){
                $this->error('An active authorized project operator is required.');return self::FAILURE;
            }
            try{$cancelled->release($project,$id,(int)$release,(int)$actor->id);}
            catch(\DomainException $e){$this->error(DealerCommissionReservation::message($e->getMessage()));return self::FAILURE;}
            $this->info('Unposted draft archived; posted ledger records are unchanged.');
            return self::SUCCESS;
        }
        $this->info('READ-ONLY booking #'.$id.', project #'.$project.'; no changes made.');
        $this->line('Booking state: '.$booking->lifecycle_status.' / '.$booking->status.' / cancelled='.$booking->cancel_status);
        $this->line('Frozen threshold: '.($booking->agreement_details['dealer_commission_policy']['threshold']??'not recorded'));
        if((string)$booking->cancel_status!=='1'){
            try{
                $history=BookingTransferRecoveryHistory::forCurrentOwner($booking);
                $sale=app(BookingSalesAccountingResolver::class)->resolve($history['original']??$booking);
                // Exact IDs, totals and block codes only: no customer contact information.
                $this->line(json_encode($sale->toArray(),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
            }catch(\DomainException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface){
                $this->warn('Original sale custody or transfer history needs review.');
            }
        }
        foreach(DB::table('booking_dealer_agreements')->where('booking_id',$id)->pluck('id') as $agreement){
            $data=$summary->read($project,(int)$agreement);
            $evidence=$data['evidence'];
            $this->line(json_encode(['agreement_id'=>$agreement,'agreed'=>(string)$data['agreement']->agreed_amount,
                'recorded_sale'=>$evidence['recorded_sale']??null,'verified_sale'=>$evidence['sale']??null,
                'recovery'=>$evidence['paid']??null,'threshold'=>$evidence['threshold']??null,
                'created'=>$evidence['created']??null,'eligible'=>$evidence['eligible']??null,
                'available'=>$evidence['available']??null,'blocker'=>$evidence['blocker']??null,
                'message'=>isset($evidence['blocker'])?DealerCommissionReservation::message($evidence['blocker']):null,
                'vouchers'=>$data['rows']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        }
        if((string)$booking->cancel_status==='1'){
            $this->line('Draft release candidates (each requires exact ownership and unposted custody validation):');
            $this->line(json_encode($cancelled->candidates($project,$id),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        }
        return self::SUCCESS;
    }
}
