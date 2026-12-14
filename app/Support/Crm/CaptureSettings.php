<?php
namespace App\Support\Crm;

use App\Models\PendingUpdate;
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

final class CaptureSettings
{
    public const TYPE='crm_capture_connector';
    public const FIELDS=['first_name','last_name','phone_number','email','office_address','city','whatsapp_number'];

    public static function all(): array
    {
        $all=config('crm_capture.connectors',[]);
        if(!Schema::hasTable('pending_updates'))return $all;
        foreach(PendingUpdate::where('table_name',self::TYPE)->where('status','approved')->get() as $row){
            $v=$row->new_values;
            $c=json_decode(Crypt::decryptString($v['configuration']),true,32,JSON_THROW_ON_ERROR);
            $all[$v['key']]=$c+['connector_key'=>$v['key']];
        }
        return $all;
    }

    public static function manage(User $actor,int $project): void
    {
        abort_unless($actor->hasRole('superadmin') && LeadApprovalNotifications::projectAccess($actor,$project),403);
    }

    public function save(User $actor,int $project,array $input): void
    {
        self::manage($actor,$project);
        $v=validator($input,[
            'key'=>'required|regex:/^[a-z0-9_-]{1,64}$/D','kind'=>'required|in:meta,website',
            'enabled'=>'required|boolean','owner_id'=>'required|integer|min:1',
            'page_id'=>'required_if:kind,meta|nullable|regex:/^[0-9]{1,32}$/D',
            'form_id'=>'required_if:kind,meta|nullable|regex:/^[0-9]{1,32}$/D',
            'instagram_id'=>'nullable|regex:/^[0-9]{1,32}$/D',
            'ad_account_id'=>'nullable|regex:/^(act_)?[0-9]{1,32}$/D',
            'campaign_id'=>'nullable|regex:/^[0-9]{1,32}$/D',
            'secret'=>'nullable|string|min:32|max:512','access_token'=>'nullable|string|max:4096',
            'gender'=>'required|string|max:20','lead_type'=>'required|integer|min:1',
            'area_id'=>'required|integer|exists:areas,id','office_address'=>'required|string|max:1000',
            'business_type'=>'nullable|string|max:40','mapping'=>'required|array:first_name,last_name,phone_number,email,office_address,city,whatsapp_number',
            'mapping.first_name'=>'required|string|max:100','mapping.last_name'=>'required|string|max:100',
            'mapping.phone_number'=>'required|string|max:100','mapping.*'=>'nullable|string|max:100',
        ])->validate();
        $owner=User::find($v['owner_id']);
        abort_unless($owner && (int)$owner->project_id===$project && $owner->can('read lead') && LeadApprovalNotifications::projectAccess($owner,$project),422,'Select an eligible owner.');
        if(!empty($v['business_type']))abort_unless(app(LeadCatalog::class)->all()['business_type'][$v['business_type']]['active']??false,422);
        DB::transaction(function()use($actor,$project,$v){
            app(IntakeWorkflow::class)->lock();
            $key=$v['key'];
            $all=self::all();
            $old=$all[$key]??null;
            abort_if($old && (int)$old['project_id']!==$project,404);
            abort_if(isset(config('crm_capture.connectors',[])[$key]),409,'Environment connectors are read-only.');
            if($old)abort_unless($old['kind']===$v['kind'],409,'Connector type cannot change.');
            $c=$v;
            unset($c['key']);
            foreach(['secret','access_token'] as $field)$c[$field]=!empty($v[$field])?$v[$field]:($old[$field]??null);
            $c['enabled']=(bool)$v['enabled'];$c['project_id']=$project;$c['actor_id']=(int)$actor->id;
            abort_unless($c['kind']==='website'?strlen($c['secret']??'')>=32:!empty($c['access_token']),422,'Credential required.');
            if($c['kind']==='meta'){
                foreach($all as $otherKey=>$other){
                    abort_if($otherKey!==$key && ($other['kind']??null)==='meta'
                        && (string)$other['page_id']===(string)$c['page_id'] && (string)$other['form_id']===(string)$c['form_id'],409,'Page/form already configured.');
                }
            }
            $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->where('status','approved')->where('new_values->key',$key)->first();
            $values=['key'=>$key,'configuration'=>Crypt::encryptString(json_encode($c,JSON_THROW_ON_ERROR))];
            if($row)$row->update(['new_values'=>$values,'approved_by'=>$actor->id]);
            else PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'submitted_by'=>$actor->id,'approved_by'=>$actor->id,'status'=>'approved','old_values'=>[],'new_values'=>$values]);
        },3);
    }

    public function discover(array $c,string $resource): array
    {
        $version=config('crm_capture.meta_graph_version');
        abort_unless(is_string($version)&&preg_match('/^v[0-9]+\.[0-9]+$/D',$version)&&!empty($c['access_token']),422,'Configure Graph version and token.');
        [$path,$fields]=match($resource){
            'pages'=>['me/accounts','id,name'],
            'instagram'=>[$c['page_id'],'id,instagram_business_account{id,username}'],
            'accounts'=>['me/adaccounts','id,name'],
            'campaigns'=>['act_'.preg_replace('/^act_/','',(string)($c['ad_account_id']??'' )).'/campaigns','id,name'],
            'forms'=>[$c['page_id'].'/leadgen_forms','id,name,status'],
            'fields'=>[$c['form_id'],'id,name,questions'],
        };
        abort_unless(preg_match('~^(me|[0-9]{1,32}|act_[0-9]{1,32})(/[a-z_]+)?$~D',$path),422);
        try{
            $response=Http::withToken($c['access_token'])->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->get('https://graph.facebook.com/'.$version.'/'.$path,['fields'=>$fields,'limit'=>100]);
            abort_unless($response->successful(),502,'Provider discovery failed.');
            $data=$response->json();
            abort_unless(is_array($data),502);
            // Never return paging URLs, access tokens, or arbitrary provider fields.
            if($resource==='instagram')return isset($data['instagram_business_account'])?[array_intersect_key($data['instagram_business_account'],array_flip(['id','username']))]:[];
            if($resource==='fields')return array_map(fn($q)=>array_intersect_key($q,array_flip(['key','label','type'])), $data['questions']??[]);
            return array_map(fn($r)=>array_intersect_key($r,array_flip(['id','name','status'])),array_slice($data['data']??[],0,100));
        }catch(\Throwable){abort(502,'Provider discovery unavailable. Check token permissions and selected IDs.');}
    }
}
