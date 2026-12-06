<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\DB;
use DomainException;

final class DealerCommissionPolicy
{
    public static function threshold(mixed $value):string
    {
        $s=(string)$value;
        if(!preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D',$s)||bccomp($s,'0',4)<=0||bccomp($s,'100',4)>0)
            throw new DomainException('INVALID_ELIGIBILITY_POLICY');
        return bcadd($s,'0',4);
    }

    public function save(int $project,string $threshold,int $actor):void
    {
        $threshold=self::threshold($threshold);
        DB::transaction(function()use($project,$threshold,$actor){
            $row=DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            $policy=json_decode($row->dealer_commission_policy??'null',true)??[];
            if(($policy['threshold']??null)===$threshold)return;
            $history=$policy['history']??[];
            $history[]=['threshold'=>$threshold,'actor_id'=>$actor,'at'=>now()->toDateTimeString()];
            DB::table('projects')->where('id',$project)->update(['dealer_commission_policy'=>json_encode(['threshold'=>$threshold,'history'=>$history],JSON_THROW_ON_ERROR)]);
        },3);
    }

    public function snapshot(object $project):?array
    {
        $policy=json_decode($project->dealer_commission_policy??'null',true);
        if(!isset($policy['threshold']))return null;
        return ['threshold'=>self::threshold($policy['threshold']),'captured_at'=>now()->toDateTimeString()];
    }
}
