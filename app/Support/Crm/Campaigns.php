<?php
namespace App\Support\Crm;

use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class Campaigns
{
    public const STATES=['draft','active','paused','completed'];
    public const FIELDS=['crm_business_type','crm_source','crm_category','crm_product','crm_campaign','crm_priority','crm_stage','city'];
    public function authorize(User $actor,int $project): void
    {
        abort_unless($actor->can('read lead') && LeadApprovalNotifications::projectAccess($actor,$project),403);
    }
    public function manage(User $actor,int $project): bool
    {
        return LeadApprovalNotifications::projectAccess($actor,$project)&&$actor->can('read lead')&&$actor->can('update setting');
    }
    private function prefix(int $project,string $kind): string
    {
        return 'crm.'.$kind.'.'.$project.'.';
    }
    private function configurations(int $project,string $kind): array
    {
        $prefix=$this->prefix($project,$kind);$out=[];
        foreach(DB::table('settings')->where('type','crm_'.$kind)->where('key','like',$prefix.'%')->whereNull('deleted_at')->get(['key','name','value']) as $row){
            $value=json_decode($row->value,true);
            if(!is_array($value))continue;
            $code=substr($row->key,strlen($prefix));
            $out[$code]=array_merge($value,['code'=>$code,'name'=>$row->name]);
        }
        return $out;
    }
    public static function matches(array $record,array $criteria): bool
    {
        foreach($criteria as $field=>$values){
            if(!in_array($field,self::FIELDS,true)||!is_array($values))return false;
            if($values&&!in_array((string)($record[$field]??''),$values,true))return false;
        }
        return true;
    }
    public function data(User $actor,int $project): array
    {
        $this->authorize($actor,$project);
        $manage=$this->manage($actor,$project);
        $campaigns=$this->configurations($project,'campaign');
        $segments=$this->configurations($project,'segment');
        $catalog=app(LeadCatalog::class)->all()['campaign'];
        $counts=[];$segmentCounts=[];
        foreach(app(CustomerProfile::class)->scope($actor,$project)->lazyById(200) as $lead){
            if(!LeadRecordAccess::allows($actor,$lead,'view'))continue;
            $code=(string)$lead->crm_campaign;
            if($code!==''){
                $counts[$code]['leads']=($counts[$code]['leads']??0)+1;
                if($lead->crm_stage===SalesPipeline::WON)$counts[$code]['won']=($counts[$code]['won']??0)+1;
            }
            foreach($segments as $key=>$segment)if(self::matches($lead->only(self::FIELDS),$segment['criteria']??[]))$segmentCounts[$key]=($segmentCounts[$key]??0)+1;
        }
        $rows=[];
        foreach(array_unique(array_merge(array_keys($campaigns),array_keys($counts))) as $code){
            $row=$campaigns[$code]??['code'=>$code,'name'=>$catalog[$code]['label']??$code,'status'=>'unconfigured'];
            $row['leads']=$counts[$code]['leads']??0;$row['won']=$counts[$code]['won']??0;
            if(!$manage)unset($row['budget'],$row['spend'],$row['manager_id'],$row['updated_by']);
            $rows[]=$row;
        }
        foreach($segments as $key=>&$segment)$segment['members']=$segmentCounts[$key]??0;
        unset($segment);
        return ['campaigns'=>$rows,'segments'=>array_values($segments),'can_manage'=>$manage];
    }
    public function save(User $actor,int $project,array $input): void
    {
        abort_unless($this->manage($actor,$project),403);
        $common=['kind'=>'required|in:campaign,segment','code'=>['required','string','regex:/^[a-z][a-z0-9_]{0,39}$/D'],'name'=>'required|string|max:120','version'=>'required|integer|min:0'];
        $d=validator($input,$common)->validate();
        $kind=$d['kind'];$code=$d['code'];
        if($kind==='campaign'){
            $catalog=app(LeadCatalog::class)->all();
            $extra=validator($input,[
                'platform'=>'required|string|max:100','source'=>['required',Rule::in(array_keys(array_filter($catalog['source'],fn($x)=>$x['active'])))],
                'status'=>['required',Rule::in(self::STATES)],'start_date'=>'required|date_format:Y-m-d','end_date'=>'nullable|date_format:Y-m-d|after_or_equal:start_date',
                'budget'=>['required','regex:/^\\d{1,16}(?:\\.\\d{1,4})?$/D'],'spend'=>['required','regex:/^\\d{1,16}(?:\\.\\d{1,4})?$/D'],
                'manager_id'=>'nullable|integer|min:1','target'=>'required|integer|min:0|max:100000000','audience'=>'nullable|string|max:500'
            ])->validate();
            if(!empty($extra['manager_id'])){
                $manager=User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at')->findOrFail($extra['manager_id']);
                abort_unless($manager->can('read lead'),422,'Manager requires CRM access.');
                $extra['manager']=$manager->name;
            }
            foreach(['budget','spend'] as $field)$extra[$field]=bcadd($extra[$field],'0',4);
        }else{
            $extra=validator($input,['criteria'=>'required|json|max:4000','tags'=>'nullable|string|max:500'])->validate();
            $criteria=json_decode($extra['criteria'],true);
            $rules=['criteria'=>'array:'.implode(',',self::FIELDS)];
            foreach(self::FIELDS as $field){$rules['criteria.'.$field]='array|max:30';$rules['criteria.'.$field.'.*']='string|max:100';}
            $extra['criteria']=validator(['criteria'=>$criteria],$rules)->validate()['criteria'];
            $extra['tags']=array_values(array_unique(array_filter(array_map('trim',explode(',',$extra['tags']??'')))));
        }
        DB::transaction(function()use($actor,$project,$kind,$code,$d,$extra){
            // Serialize configuration writes within the existing project row.
            DB::table('projects')->where('id',$project)->lockForUpdate()->first();
            abort_unless($this->manage($actor,$project),403);
            $key=$this->prefix($project,$kind).$code;
            $old=DB::table('settings')->where('key',$key)->lockForUpdate()->first();
            abort_if($old&&($old->type!=='crm_'.$kind||$old->deleted_at!==null),409);
            $previous=$old?json_decode($old->value,true):[];
            abort_unless((int)($previous['version']??0)===(int)$d['version'],409,'Configuration changed. Reopen the editor.');
            if($kind==='campaign'){
                $catalog=app(LeadCatalog::class)->all()['campaign'];
                abort_unless(isset($catalog[$code]),422,'Create the campaign code in the existing CRM catalog first.');
            }
            $value=$extra+['version'=>(int)$d['version']+1,'updated_by'=>$actor->id];
            $row=['name'=>$d['name'],'type'=>'crm_'.$kind,'category'=>'information','value'=>json_encode($value,JSON_THROW_ON_ERROR),'updated_at'=>now()];
            if($old)DB::table('settings')->where('id',$old->id)->update($row);
            else DB::table('settings')->insert($row+['key'=>$key,'created_at'=>now()]);
            app(\App\Services\Communication\NotificationRealtime::class)->campaignChanged($project);
        },3);
    }
}
