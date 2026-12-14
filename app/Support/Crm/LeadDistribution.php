<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class LeadDistribution
{
    public const RULE='crm_distribution_rule';
    public const HISTORY='crm_distribution_history';

    public static function authorize(User $actor,int $project): void
    {
        abort_unless($actor->hasRole('superadmin') && LeadApprovalNotifications::projectAccess($actor,$project),403);
    }

    public static function eligible(User $user,int $project): bool
    {
        return (int)$user->project_id===$project && $user->can('read lead')
            && LeadApprovalNotifications::projectAccess($user,$project);
    }

    public function save(User $actor,int $project,array $input): PendingUpdate
    {
        self::authorize($actor,$project);
        $v=validator($input,[
            'name'=>'required|string|max:100','mode'=>'required|in:percentage,round_robin,combined',
            'platform'=>'nullable|in:facebook,instagram,meta,website',
            'connector'=>'nullable|regex:/^[a-z0-9_-]{1,64}$/D',
            'campaign_id'=>'nullable|regex:/^[0-9]{1,32}$/D','form_id'=>'nullable|regex:/^[0-9]{1,32}$/D',
            'business_type'=>'nullable|string|max:40',
            'service_category'=>'nullable|string|max:100',
            'required_skills'=>'nullable|string|max:500',
            'skill_fallback'=>'nullable|in:hold,existing',
            'department'=>'nullable|string|max:120','starts_at'=>'required|date_format:Y-m-d H:i:s',
            'ends_at'=>'nullable|date_format:Y-m-d H:i:s|after:starts_at',
            'members'=>'required|array|min:1|max:100','members.*.employee_id'=>'required|integer|distinct',
            'members.*.weight'=>'required|integer|min:1|max:100',
            'members.*.skills'=>'nullable|string|max:500',
            'fallback_id'=>'nullable|integer|min:1','request_key'=>'required|uuid',
        ])->validate();
        $v['members']=array_map(fn($m)=>['employee_id'=>(int)$m['employee_id'],'weight'=>(int)$m['weight'],'skills'=>self::skills($m['skills']??'')],$v['members']);
        $v['required_skills']=self::skills($v['required_skills']??'');
        $v['service_category']=trim($v['service_category']??'');
        $v['skill_fallback']=$v['skill_fallback']??'hold';
        if($v['required_skills'] && $v['service_category']==='')
            throw ValidationException::withMessages(['service_category'=>'Name the service category for skill routing.']);
        if(!empty($v['business_type']) && !(app(LeadCatalog::class)->all()['business_type'][$v['business_type']]['active']??false))
            throw ValidationException::withMessages(['business_type'=>'Select an active business type.']);
        if($v['mode']!=='round_robin' && array_sum(array_column($v['members'],'weight'))!==100)
            throw ValidationException::withMessages(['members'=>'Percentage allocation must total exactly 100%.']);
        if($v['mode']==='round_robin')foreach($v['members'] as &$m)$m['weight']=1;
        unset($m);
        return DB::transaction(function()use($actor,$project,$v){
            app(IntakeWorkflow::class)->lock();
            $prior=PendingUpdate::where('table_name',self::RULE)->where('record_id',$project)->where('new_values->request_key',$v['request_key'])->first();
            if($prior){
                $old=$prior->new_values['input'];
                if(!array_key_exists('required_skills',$old)){
                    $old['members']=array_map(fn($m)=>$m+['skills'=>[]],$old['members']);
                    $old+=['required_skills'=>[],'service_category'=>'','skill_fallback'=>'hold'];
                }
                // Compare associative keys independent of insertion order, preserving member order.
                ksort($old);$incoming=$v;ksort($incoming);
                abort_unless($old===$incoming,409);
                return $prior;
            }
            foreach(array_unique(array_merge(array_column($v['members'],'employee_id'),array_filter([$v['fallback_id']??null]))) as $id){
                $user=User::find($id);
                abort_unless($user && self::eligible($user,$project),422,'Select eligible employees in this project.');
                if(!empty($v['department']) && in_array((int)$id,array_column($v['members'],'employee_id'),true))
                    abort_unless((string)$user->department===$v['department'],422,'Member is outside the selected department.');
            }
            if(!empty($v['connector'])){
                $c=CaptureSettings::all()[$v['connector']]??null;
                abort_unless($c && (int)$c['project_id']===$project,422,'Invalid connector.');
            }
            return PendingUpdate::create(['table_name'=>self::RULE,'record_id'=>$project,'submitted_by'=>$actor->id,
                'approved_by'=>$actor->id,'status'=>'approved','old_values'=>[],
                'new_values'=>['request_key'=>$v['request_key'],'input'=>$v,'scores'=>[],'counts'=>[],'cursor'=>0,'pool'=>'']]);
        },3);
    }

    public function revoke(User $actor,int $project,int $id): void
    {
        self::authorize($actor,$project);
        DB::transaction(function()use($actor,$project,$id){
            app(IntakeWorkflow::class)->lock();
            $row=PendingUpdate::where('table_name',self::RULE)->where('record_id',$project)->lockForUpdate()->findOrFail($id);
            if($row->status==='rejected')return;
            $v=$row->new_values;$v['revoked_by']=$actor->id;$v['revoked_at']=now()->toDateTimeString();
            $row->update(['status'=>'rejected','new_values'=>$v]);
        },3);
    }

    // Skill codes are explicit administrator configuration, not inferred from customer text.
    public static function skills(string $value): array
    {
        $skills=array_values(array_unique(array_filter(array_map(fn($s)=>strtolower(trim($s)),explode(',',$value)),fn($s)=>$s!=='')));
        if(count($skills)>20)throw ValidationException::withMessages(['required_skills'=>'At most 20 skill codes per list.']);
        foreach($skills as $skill)if(!preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/D',$skill))
            throw ValidationException::withMessages(['required_skills'=>'Use comma-separated skill codes (letters, digits, underscore or hyphen).']);
        sort($skills,SORT_STRING);
        return $skills;
    }

    public static function matchesSkills(array $required,array $member): bool
    {
        return !array_diff($required,$member);
    }

    // Deterministic integer arithmetic. Counts/scores are reset when eligible membership changes.
    public static function next(array $weights,string $mode,array $state): array
    {
        $ids=array_keys($weights);$total=array_sum($weights);
        if(!$ids || $total<=0)throw new \InvalidArgumentException('Empty distribution pool.');
        $pool=hash('sha256',json_encode($weights,JSON_THROW_ON_ERROR));
        if(($state['pool']??'')!==$pool)$state=['pool'=>$pool,'scores'=>[],'counts'=>[],'cursor'=>0];
        $cursor=(int)$state['cursor'];
        if($mode==='round_robin')$winner=$ids[$cursor%count($ids)];
        else{
            $winner=null;$best=null;
            foreach($weights as $id=>$weight){
                if($mode==='combined'){
                    $score=($state['scores'][$id]??0)+$weight;
                    $state['scores'][$id]=$score;
                }else $score=($cursor+1)*$weight-($state['counts'][$id]??0)*$total;
                if($best===null || $score>$best){$best=$score;$winner=$id;}
            }
            if($mode==='combined')$state['scores'][$winner]-=$total;
        }
        $state['counts'][$winner]=($state['counts'][$winner]??0)+1;
        $state['cursor']=$cursor+1;
        return [$winner,$state];
    }

    // Called only from the existing new-lead callback, inside the intake transaction.
    public function select(User $actor,int $project,array $connector,array $metadata): array
    {
        $fallback=(int)($connector['owner_id']??0);
        $platform=$connector['kind']==='website'?'website':match(strtolower((string)($metadata['platform']??''))){
            'fb','facebook'=>'facebook','ig','instagram'=>'instagram',default=>'meta'};
        $context=['platform'=>$platform,'connector'=>$connector['connector_key']??null,
            'campaign_id'=>$metadata['campaign_id']??null,'form_id'=>$metadata['form_id']??null,
            'business_type'=>$connector['business_type']??null];
        $rules=Schema::hasTable('pending_updates')?PendingUpdate::where('table_name',self::RULE)->where('record_id',$project)
            ->where('status','approved')->orderBy('id')->lockForUpdate()->get():collect();
        $candidates=[];
        foreach($rules as $row){
            $v=$row->new_values['input'];
            if($v['starts_at']>now()->toDateTimeString() || (!empty($v['ends_at']) && $v['ends_at']<=now()->toDateTimeString()))continue;
            $score=0;
            foreach(['form_id'=>16,'campaign_id'=>8,'connector'=>4,'platform'=>2] as $field=>$priority){
                if(empty($v[$field]))continue;
                if($field==='platform' && $v[$field]==='meta' && in_array($platform,['facebook','instagram'],true)){$score+=$priority;continue;}
                if((string)$v[$field]!==(string)$context[$field])continue 2;
                $score+=$priority;
            }
            if(!empty($v['business_type'])){
                if($v['business_type']!==$context['business_type'])continue;
                $score+=32;
            }
            if(!empty($v['department']))$score++;
            $candidates[]=[$score,(int)$row->id,$row];
        }
        usort($candidates,fn($a,$b)=>($b[0]<=>$a[0])?:($b[1]<=>$a[1]));
        $row=$candidates[0][2]??null;
        $reason='connector_fallback';$owner=null;
        if($row){
            $state=$row->new_values;$rule=$state['input'];$weights=[];
            $required=$rule['required_skills']??[];
            $context['service_category']=$rule['service_category']??null;
            $context['required_skills']=$required;
            foreach($rule['members'] as $member){
                $user=User::whereKey($member['employee_id'])->lockForUpdate()->first();
                if(!$user || !self::eligible($user,$project) || (!empty($rule['department']) && $user->department!==$rule['department']))continue;
                if(!self::matchesSkills($required,$member['skills']??[]))continue;
                $weights[(int)$user->id]=(int)$member['weight'];
            }
            if($weights){
                [$id,$next]=self::next($weights,$rule['mode'],$state);
                $owner=User::find($id);$reason=($required?'skill_':'').$rule['mode'];
                $row->update(['new_values'=>array_replace($state,$next)]);
            }elseif($required && ($rule['skill_fallback']??'hold')==='hold'){
                abort(409,'No eligible employee with required skills.');
            }elseif(!empty($rule['fallback_id'])){
                $user=User::whereKey($rule['fallback_id'])->lockForUpdate()->first();
                if($user && self::eligible($user,$project)){$owner=$user;$reason=$required?'skill_rule_fallback':'rule_fallback';}
            }
        }
        if(!$owner){
            $owner=User::whereKey($fallback)->lockForUpdate()->first();
            if(!empty($required))$reason='skill_connector_fallback';
        }
        abort_unless($owner && self::eligible($owner,$project),409,'No eligible distribution owner.');
        PrimaryLeadOwner::choose($actor,$project,[(int)$owner->id],(int)$owner->id);
        return [$owner,$row?->id,$reason,$context];
    }

    public function record(Lead $lead,User $actor,?int $rule,string $reason,array $context): void
    {
        PendingUpdate::create(['table_name'=>self::HISTORY,'record_id'=>(int)$lead->project_id,'submitted_by'=>$actor->id,
            'status'=>'approved','old_values'=>[],'new_values'=>['lead_id'=>(int)$lead->id,'owner_id'=>(int)$lead->primary_owner_id,
                'rule_id'=>$rule,'reason'=>$reason,'context'=>$context]]);
    }
}
