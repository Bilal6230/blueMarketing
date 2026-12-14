<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class ExternalLeadCapture
{
    public const TYPE='crm_external_capture';

    public static function connector(string $key,string $kind): array
    {
        $all=CaptureSettings::all();
        $c=$all[$key]??null;
        abort_unless(config('crm_capture.enabled')===true && is_array($c)
            && ($c['enabled']??false)===true && ($c['kind']??null)===$kind,404);
        return $c;
    }

    public static function signed(string $body,?string $signature,?string $secret): bool
    {
        return is_string($secret) && strlen($secret)>=16 && is_string($signature)
            && hash_equals('sha256='.hash_hmac('sha256',$body,$secret),$signature);
    }

    public function metaFields(array $c,string $id): array
    {
        $version=config('crm_capture.meta_graph_version');
        abort_unless(is_string($version)&&preg_match('/^v[0-9]+\.[0-9]+$/D',$version)
            && !empty($c['access_token']),503);
        $response=Http::withToken($c['access_token'])->acceptJson()->connectTimeout(5)->timeout(15)
            ->withoutRedirecting()->get('https://graph.facebook.com/'.$version.'/'.$id,[
                'fields'=>'id,created_time,form_id,ad_id,adset_id,campaign_id,platform,field_data',
            ]);
        abort_unless($response->successful(),503,'Provider retrieval unavailable.');
        $data=$response->json();
        abort_unless(is_array($data)&&(string)($data['id']??'')===$id
            && (string)($data['form_id']??'')===(string)$c['form_id'],409);
        foreach(['campaign_id','ad_id'] as $field){
            if(!empty($c[$field]))abort_unless((string)($data[$field]??'')===(string)$c[$field],409);
        }
        $fields=[];
        foreach($data['field_data']??[] as $field){
            if(is_string($field['name']??null)&&is_string($field['values'][0]??null))
                $fields[$field['name']]=$field['values'][0];
        }
        return [$fields,array_intersect_key($data,array_flip(['id','created_time','form_id','ad_id','adset_id','campaign_id','platform']))];
    }

    public function capture(array $c,string $event,array $fields,array $metadata): void
    {
        $project=(int)($c['project_id']??0);
        $actor=User::find((int)($c['actor_id']??0));
        $owner=User::find((int)($c['owner_id']??0));
        abort_unless($actor&&LeadApprovalNotifications::projectAccess($actor,$project)
            && $actor->can('create lead')&&$actor->can('read lead'),403);
        $kind=$c['kind'];
        $key=hash('sha256',$kind.':'.($kind==='meta'?$c['page_id'].':'.$c['form_id']:$c['connector_key']).':'.$event);
        $workflow=app(IntakeWorkflow::class);
        DB::transaction(function()use($workflow,$c,$event,$fields,$metadata,$project,$actor,$owner,$kind,$key){
            $workflow->lock();
            $prior=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)
                ->where('new_values->key',$key)->first();
            ksort($fields);ksort($metadata);
            $digest=hash_hmac('sha256',json_encode([$fields,$metadata],JSON_THROW_ON_ERROR),(string)config('app.key'));
            if($prior){
                abort_unless(hash_equals($prior->new_values['digest'],$digest),409,'Event payload changed.');
                return;
            }
            $allowed=['first_name','last_name','phone_number','email','office_address','city','whatsapp_number'];
            $input=[];
            foreach($c['mapping']??[] as $destination=>$source){
                if(in_array($destination,$allowed,true)&&is_string($source)&&isset($fields[$source])&&is_string($fields[$source]))
                    $input[$destination]=trim($fields[$source]);
            }
            $input['phone_number']=preg_replace('/[+ ()-]/','',$input['phone_number']??'');
            $input['crm_source']=$kind==='meta'?'integration_meta':'integration_website';
            $input['crm_business_type']=$c['business_type']??null;
            if($input['crm_business_type']!==null)abort_unless((app(LeadCatalog::class)->all()['business_type'][$input['crm_business_type']]['active']??false)===true,422);
            $input['gender']=$c['gender']??null;
            $input['type']=$c['lead_type']??null;
            $input['area_id']=$c['area_id']??null;
            $input['office_address']=$input['office_address']??($c['office_address']??null);
            $input['follow_id']=(int)$c['owner_id'];
            $input['is_active']=1;
            $input=validator($input,[
                'first_name'=>'required|string|max:25','last_name'=>'required|string|max:25',
                'phone_number'=>'required|regex:/^[0-9]{7,25}$/D','email'=>'nullable|email:rfc|max:254',
                'office_address'=>'required|string|max:1000','city'=>'nullable|string|max:100',
                'whatsapp_number'=>'nullable|string|max:30','gender'=>'required|string|max:20',
                'type'=>'required|integer|min:1','area_id'=>'required|integer|exists:areas,id',
                'crm_business_type'=>'nullable|string|max:40','crm_source'=>'required|string',
                'follow_id'=>'required|integer','is_active'=>'required|boolean',
            ])->validate();
            $result=$workflow->execute($input,$actor,$project,function()use($input,$project,$actor,$c,$metadata){
                $distribution=app(LeadDistribution::class);
                [$owner,$rule,$reason,$context]=$distribution->select($actor,$project,$c,$metadata);
                $input['follow_id']=$owner->id;
                $lead=Lead::create($input+['project_id'=>$project,'create_by'=>$actor->id]);
                $lead->users()->sync([$owner->id]);
                PrimaryLeadOwner::establish($lead,$actor,(int)$owner->id,false);
                $distribution->record($lead,$actor,$rule,$reason,$context);
                app(LeadApprovalNotifications::class)->created($lead,$actor,true);
                return $lead;
            });
            $receipt=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'submitted_by'=>$actor->id,
                'status'=>'approved','old_values'=>[],'new_values'=>[
                    'key'=>$key,'digest'=>$digest,'source'=>$kind,'event_id'=>$event,
                    'metadata'=>$metadata,'outcome'=>$result['outcome'],
                    'lead_id'=>$result['id']??null,'review_id'=>$result['review_id']??null,
                ]]);
            app(\App\Services\Communication\ExternalCaptureNotifications::class)->record($receipt);
        },3);
    }

    public static function failed(string $kind): void
    {
        // No raw payload, provider response, credentials, contact data or exception text.
        Log::warning('CRM external capture failed.',['source'=>$kind]);
    }
}
