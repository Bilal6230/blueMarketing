<?php
namespace App\Support\Crm;

use App\Models\PendingUpdate;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class CaptureRetry
{
    public const TYPE='crm_capture_retry';

    public function receive(array $c,string $key,string $event,array $fields=[]): bool
    {
        $project=(int)$c['project_id'];
        $digest=hash_hmac('sha256',json_encode($fields,JSON_THROW_ON_ERROR),(string)config('app.key'));
        $row=DB::transaction(function()use($c,$key,$event,$fields,$project,$digest){
            app(IntakeWorkflow::class)->lock();
            $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)
                ->where('new_values->connector',$key)->where('new_values->event',$event)->first();
            if($row){
                abort_unless(hash_equals($row->new_values['digest'],$digest),409,'Event payload changed.');
                return $row;
            }
            return PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'submitted_by'=>$c['actor_id'],
                'status'=>'pending','old_values'=>[],'new_values'=>['connector'=>$key,'kind'=>$c['kind'],'event'=>$event,
                    'digest'=>$digest,'payload'=>Crypt::encryptString(json_encode($fields,JSON_THROW_ON_ERROR)),
                    'attempts'=>0,'error'=>null]]);
        },3);
        return $this->attempt($row->id,$project);
    }

    public function attempt(int $id,int $project): bool
    {
        return DB::transaction(function()use($id,$project){
            app(IntakeWorkflow::class)->lock();
            $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->lockForUpdate()->findOrFail($id);
            if($row->status==='approved')return true;
            $v=$row->new_values;
            try{
                $c=ExternalLeadCapture::connector($v['connector'],$v['kind']);
                abort_unless((int)$c['project_id']===$project,403);
                $capture=app(ExternalLeadCapture::class);
                $fields=json_decode(Crypt::decryptString($v['payload']),true,16,JSON_THROW_ON_ERROR);
                $metadata=[];
                if($v['kind']==='meta'){
                    [$fields,$metadata]=$capture->metaFields($c,$v['event']);
                    $metadata['page_id']=$c['page_id'];
                }
                $capture->capture($c+['connector_key'=>$v['connector']],$v['event'],$fields,$metadata);
                $v['attempts']++;$v['error']=null;unset($v['payload']);
                $row->update(['status'=>'approved','new_values'=>$v]);
                return true;
            }catch(\Throwable $e){
                $v['attempts']++;$v['error']=$e instanceof \Illuminate\Validation\ValidationException?'validation_failed':'capture_unavailable';
                $row->update(['status'=>'pending','new_values'=>$v]);
                Log::warning('CRM capture retry pending.',['receipt_id'=>$id]);
                return false;
            }
        },3);
    }
}
