<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\ObservationNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class ManagerObservation
{
    public const TYPE='crm_manager_observation';

    public static function grants(User $actor,int $project)
    {
        return PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)
            ->where('status','approved')->where('new_values->employee_id',(int)$actor->id);
    }

    public static function eligible(User $actor,int $project): bool
    {
        return $actor->can('read lead') && LeadApprovalNotifications::projectAccess($actor,$project);
    }

    public static function appendScope($query,User $actor,int $project): void
    {
        if(!Schema::hasTable('pending_updates') || !self::eligible($actor,$project))return;
        foreach(self::grants($actor,$project)->get() as $grant){
            $v=$grant->new_values;
            if((int)($v['project_id']??0)!==$project)continue;
            $employees=$v['employees']??[];$departments=$v['departments']??[];$businesses=$v['businesses']??[];
            if(!$employees&&!$departments&&!$businesses)continue;
            $query->orWhere(function($q)use($project,$employees,$departments,$businesses){
                $q->where('leads.project_id',$project)->where('leads.is_active',1)
                    ->where(function($match)use($project,$employees,$departments,$businesses){
                        if($employees||$departments)$match->whereHas('users',function($u)use($project,$employees,$departments){
                            $u->where('users.project_id',$project)->where('users.status_id',1)->whereNull('users.deleted_at')
                                ->where(function($s)use($employees,$departments){
                                    if($employees)$s->whereIn('users.id',$employees);
                                    if($departments)$s->orWhereIn('users.department',$departments);
                                });
                        });
                        if($businesses)$match->orWhereIn('leads.crm_business_type',$businesses);
                    });
            });
        }
    }

    public static function allows(User $actor,Lead $lead): bool
    {
        $project=(int)$lead->project_id;
        if(!Schema::hasTable('pending_updates') || !self::eligible($actor,$project) || (int)$lead->is_active!==1)return false;
        $query=Lead::whereKey($lead->id)->where(function($q)use($actor,$project){
            $q->whereRaw('1=0');
            self::appendScope($q,$actor,$project);
        });
        return $query->exists();
    }

    public static function observationOnly(User $actor,Lead $lead): bool
    {
        return !$actor->hasRole('superadmin') && LeadRecordAccess::level($actor,$lead)===null
            && self::allows($actor,$lead) && !LeadDelegation::allows($actor,$lead,'view');
    }

    public function grant(User $actor,int $project,array $input): PendingUpdate
    {
        abort_unless($actor->hasRole('superadmin') && LeadApprovalNotifications::projectAccess($actor,$project),403);
        $v=validator($input,[
            'employee_id'=>'required|integer|min:1','employees'=>'nullable|array|max:100','employees.*'=>'integer|min:1|distinct',
            'departments'=>'nullable|array|max:100','departments.*'=>'string|max:120|distinct',
            'businesses'=>'nullable|array|max:100','businesses.*'=>'string|max:40|distinct',
            'reason'=>'required|string|min:3|max:1000','request_key'=>'required|uuid',
        ])->validate();
        $v['employees']=array_map('intval',$v['employees']??[]);
        $v['departments']=$v['departments']??[];$v['businesses']=$v['businesses']??[];
        foreach(['employees','departments','businesses'] as $key)sort($v[$key]);
        $v['employee_id']=(int)$v['employee_id'];$v['reason']=trim($v['reason']);
        if(!$v['employees']&&!$v['departments']&&!$v['businesses'])throw ValidationException::withMessages(['employees'=>'Select at least one employee, department or business.']);
        validator($v,['reason'=>'required|string|min:3|max:1000'])->validate();
        return DB::transaction(function()use($actor,$project,$v){
            $target=User::whereKey($v['employee_id'])->lockForUpdate()->firstOrFail();
            abort_unless((int)$target->project_id===$project && !$target->hasRole('superadmin') && self::eligible($target,$project),403);
            $staff=User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at');
            if((clone $staff)->whereIn('id',$v['employees'])->count()!==count($v['employees']))throw ValidationException::withMessages(['employees'=>'Select active employees in this project.']);
            $departments=(clone $staff)->whereIn('department',$v['departments'])->distinct()->pluck('department')->all();
            if(array_diff($v['departments'],$departments))throw ValidationException::withMessages(['departments'=>'Select existing project departments.']);
            $businesses=array_keys(array_filter(app(LeadCatalog::class)->all()['business_type'],fn($b)=>$b['active']));
            if(array_diff($v['businesses'],$businesses))throw ValidationException::withMessages(['businesses'=>'Select active business types.']);
            $prior=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)
                ->where('new_values->employee_id',$target->id)->where('new_values->request_key',$v['request_key'])->first();
            if($prior){
                abort_unless(($prior->new_values['input']??null)===$v,409,'Request key already used.');
                return $prior;
            }
            abort_if(self::grants($target,$project)->exists(),409,'Revoke the existing observation grant before replacing it.');
            $row=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'submitted_by'=>$actor->id,
                'approved_by'=>$actor->id,'status'=>'approved','old_values'=>[],
                'new_values'=>$v+['project_id'=>$project,'input'=>$v]]);
            app(ObservationNotifications::class)->record($row,'granted');
            return $row;
        },3);
    }

    public function revoke(User $actor,int $project,int $id,array $input): void
    {
        abort_unless($actor->hasRole('superadmin') && LeadApprovalNotifications::projectAccess($actor,$project),403);
        $reason=trim(validator($input,['reason'=>'required|string|min:3|max:1000'])->validate()['reason']);
        validator(['reason'=>$reason],['reason'=>'required|string|min:3|max:1000'])->validate();
        DB::transaction(function()use($actor,$project,$id,$reason){
            $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->lockForUpdate()->findOrFail($id);
            abort_unless((int)$row->new_values['project_id']===$project,404);
            if($row->status==='rejected')return;
            abort_unless($row->status==='approved',409);
            $v=$row->new_values;$v['revoked_by']=$actor->id;$v['revoke_reason']=$reason;$v['revoked_at']=now()->toDateTimeString();
            $row->update(['status'=>'rejected','new_values'=>$v]);
            app(ObservationNotifications::class)->record($row,'revoked');
        },3);
    }
}
