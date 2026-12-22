<?php
namespace App\Services\Booking;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use DomainException;

final class DealerCommissionPolicy
{
    public static function threshold(mixed $value):string
    {
        $value=(string)$value;
        if(!preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D',$value)||bccomp($value,'0',4)<=0||bccomp($value,'100',4)>0)
            throw new DomainException('INVALID_COMMISSION_THRESHOLD');
        return bcadd($value,'0',4);
    }
    public static function version(array $state):string
    {
        $normalize=function(array $value)use(&$normalize):array{
            if(!array_is_list($value))ksort($value);
            foreach($value as &$item)if(is_array($item))$item=$normalize($item);
            return $value;
        };
        return hash('sha256',json_encode($normalize($state),JSON_THROW_ON_ERROR));
    }
    public function read(int $project):array
    {
        $raw=DB::table('projects')->where('id',$project)->value('dealer_commission_policy');
        return $raw===null?['current'=>null,'history'=>[]]:json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    }
    public function change(int $project,string $threshold,string $reason,int $actor,string $version,?int $sourceRevision=null):array
    {
        $threshold=self::threshold($threshold);
        $reason=trim($reason);
        abort_if($reason===''||mb_strlen($reason)>1000,422,'A valid change reason is required.');
        return DB::transaction(function()use($project,$threshold,$reason,$actor,$version,$sourceRevision){
            abort_unless(DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->first(),404);
            $state=$this->read($project);
            abort_unless(hash_equals(self::version($state),$version),409,'Policy changed. Review the latest policy before saving.');
            if($sourceRevision!==null)abort_unless(collect($state['history'])->contains(fn($row)=>(int)$row['revision']===$sourceRevision && ($row['action']??'set')==='set'),409,'Source policy revision unavailable.');
            if(($state['current']['threshold']??null)===$threshold)throw \Illuminate\Validation\ValidationException::withMessages(['threshold'=>'Recovery threshold is already set to '.rtrim(rtrim($threshold,'0'),'.').'%. No changes were made.']);
            $next=['revision'=>((int)collect($state['history'])->max('revision'))+1,'threshold'=>$threshold,'reason'=>$reason,'actor_id'=>$actor,'changed_at'=>now()->toDateTimeString()];
            if($sourceRevision!==null)$next['source_revision']=$sourceRevision;
            $state['current']=$next;
            $state['history'][]=$next;
            DB::table('projects')->where('id',$project)->update(['dealer_commission_policy'=>json_encode($state,JSON_THROW_ON_ERROR)]);
            return $state;
        },3);
    }
    public function deactivate(int $project,int $revision,string $reason,int $actor,string $version):array
    {
        $reason=trim($reason);
        abort_if($reason===''||mb_strlen($reason)>1000,422,'A valid change reason is required.');
        return DB::transaction(function()use($project,$revision,$reason,$actor,$version){
            abort_unless(DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->first(),404);
            $state=$this->read($project);
            abort_unless(hash_equals(self::version($state),$version),409,'Policy changed. Review the latest policy before saving.');
            abort_unless((int)($state['current']['revision']??0)===$revision,409,'Only the current policy can be deactivated. Historical revisions are retained.');
            $state['history'][]=['revision'=>((int)collect($state['history'])->max('revision'))+1,'threshold'=>$state['current']['threshold'],'action'=>'deactivate','source_revision'=>$revision,'reason'=>$reason,'actor_id'=>$actor,'changed_at'=>now()->toDateTimeString()];
            $state['current']=null;
            DB::table('projects')->where('id',$project)->update(['dealer_commission_policy'=>json_encode($state,JSON_THROW_ON_ERROR)]);
            return $state;
        },3);
    }
    public function freezeAtApproval(Booking $booking):void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Policy snapshot requires booking transaction.');
        $hasDealerAgreement=$booking->exists && Schema::hasTable('booking_dealer_agreements')
            && DB::table('booking_dealer_agreements')->where('booking_id',$booking->id)->exists();
        $details=$booking->agreement_details??[];
        if(array_key_exists('dealer_commission_policy',$details)){
            abort_if($hasDealerAgreement && empty($details['dealer_commission_policy']['threshold']),422,
                'The dealer commission policy snapshot is missing; authorized reconciliation is required.');
            return;
        }
        if(!Schema::hasColumn('projects','dealer_commission_policy')){
            abort_if($hasDealerAgreement,422,'Configure the project Dealer Commission Policy before approving a booking with dealer agreements.');
            return;
        }
        $state=$this->read((int)$booking->project_id);
        $current=$state['current'];
        abort_if($hasDealerAgreement && empty($current['threshold']),422,
            'Configure the project Dealer Commission Policy before approving a booking with dealer agreements.');
        $details['dealer_commission_policy']=['revision'=>$current['revision']??null,'threshold'=>$current['threshold']??null,'frozen_at'=>now()->toDateTimeString()];
        $booking->agreement_details=$details;
    }
    public function frozenThreshold(Booking $booking):string
    {
        $value=$booking->agreement_details['dealer_commission_policy']['threshold']??null;
        if($value===null)throw new DomainException('BOOKING_COMMISSION_POLICY_REQUIRED');
        return self::threshold((string)$value);
    }
}
