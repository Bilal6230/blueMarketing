<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingEditAudit;
use Illuminate\Support\Facades\DB;

final class PendingDraftInstrument
{
    public static function open(int $project,?int $booking=null): array
    {
        $rows=BookingEditAudit::where('project_id',$project)->whereIn('operation',['draft_bank_link','draft_bank_release'])
            ->when($booking!==null,fn($q)=>$q->where('booking_id',$booking))->orderBy('id')->get();
        $open=[];
        foreach($rows as $row){
            $v=$row->new_values;$key=$v['method'].':'.$v['instrument_id'];
            if($row->operation==='draft_bank_link')$open[$key]=['booking_id'=>(int)$row->booking_id]+$v;
            else unset($open[$key]);
        }
        return $open;
    }
    public static function change(Booking $booking,array $data,int $actor): void
    {
        abort_unless(DB::transactionLevel()>0 && in_array($booking->lifecycle_status,['draft','returned','rejected'],true),409,'Draft bank attribution unavailable.');
        $project=(int)$booking->project_id;
        $method=$data['method'];$id=(int)$data['instrument_id'];
        abort_unless(in_array($method,['online','cheque'],true) && $id>0 && in_array($data['action'],['link','release'],true) && trim($data['reason'])!=='',422,'Invalid bank attribution.');
        DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
        $key=$method.':'.$id;$open=self::open($project);$previous=$open[$key]??null;
        $table=$method==='online'?'finance_online_intakes':'finance_cheque_intakes';
        $instrument=DB::table($table)->where('project_id',$project)->where('id',$id)->lockForUpdate()->first();
        abort_unless($instrument,404);
        if($data['action']==='link'){
            abort_unless(in_array($booking->lifecycle_status,['draft','returned'],true) && !$previous,409,'Instrument already attributed or draft not editable.');
            abort_unless($method==='online'?($instrument->type==='receipt' && $instrument->status==='pending'):($instrument->direction==='in' && in_array($instrument->status,['received','deposited'],true)),409,'Select an incoming pending instrument.');
            abort_if(DB::table('finance_bank_voucher_allocations')->where('project_id',$project)->where('source_method',$method)->where('source_id',$id)->exists(),409,'Instrument already allocated.');
            $claims=$method==='online'?'finance_online_voucher_claims':'finance_cheque_voucher_claims';
            $column=$method==='online'?'online_intake_id':'cheque_intake_id';
            abort_if(DB::table($claims)->where('project_id',$project)->where($column,$id)->exists(),409,'Instrument already claimed.');
        }else{
            abort_unless($previous && $previous['booking_id']===(int)$booking->id,409,'Instrument attribution missing.');
        }
        BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>$actor,'operation'=>$data['action']==='link'?'draft_bank_link':'draft_bank_release','reason'=>$data['reason'],
            'old_values'=>$previous,'new_values'=>['method'=>$method,'instrument_id'=>$id,'status'=>$instrument->status],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
    }
    /** Release only inside the same transaction that posts the verified CR. */
    public static function consume(Booking $booking,string $method,int $id,int $actor,string $amount): void
    {
        $project=(int)$booking->project_id;
        $owner=self::open($project)[$method.':'.$id]??null;
        if(!$owner)return;
        abort_unless($owner['booking_id']===(int)$booking->id,409,'Instrument reserved for another draft.');
        $verified=app(\App\Services\Finance\VerifiedBankInstrument::class)->inspectLocked($project,'CR',$method,$id,$amount,(int)$booking->id);
        abort_unless(bccomp($verified['remaining_amount'],$amount,2)===0,422,'Allocate the full reserved instrument or explicitly release it first.');
        self::change($booking,['action'=>'release','method'=>$method,'instrument_id'=>$id,'reason'=>'Atomic verified advance conversion'],$actor);
    }

    public static function assertAvailable(int $project,string $method,int $id,?int $booking=null): void
    {
        if(!\Illuminate\Support\Facades\Schema::hasTable('booking_edit_audits'))return;
        $owner=self::open($project)[$method.':'.$id]??null;
        if($owner && $owner['booking_id']!==$booking)throw new \DomainException('Bank instrument is reserved for a draft booking.');
    }
}
