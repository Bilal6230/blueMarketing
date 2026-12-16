<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use App\Models\PendingUpdate;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTask;
use App\Notifications\EmployeeTaskNotification;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AgencyProjects
{
    public static function applicable(Lead $lead): bool
    {
        return $lead->crm_business_type==='digital_agency';
    }

    private function template(string $service): array
    {
        $default=['Collect client brief','Confirm delivery scope and milestones','Prepare delivery plan'];
        $raw=DB::table('settings')->where('type','crm_agency_template')->where('key','crm.agency.template.'.$service)->whereNull('deleted_at')->value('value');
        if($raw===null)return $default;
        $tasks=json_decode($raw,true);
        if(!is_array($tasks)||!array_is_list($tasks)||count($tasks)<1||count($tasks)>20)
            throw ValidationException::withMessages(['stage'=>'Agency onboarding template is invalid.']);
        foreach($tasks as $task)if(!is_string($task)||trim($task)===''||mb_strlen($task)>160)
            throw ValidationException::withMessages(['stage'=>'Agency onboarding template is invalid.']);
        return array_values(array_unique(array_map('trim',$tasks)));
    }

    // Only invoked by SalesPipeline within its locked approval transaction.
    public function provision(Lead $lead,User $actor,PendingUpdate $approval): void
    {
        if(!self::applicable($lead))return;
        abort_unless(DB::transactionLevel()>0,500);
        abort_unless(Schema::hasTable('agency_projects')&&Schema::hasColumn('employee_tasks','agency_project_id'),503,'Agency project migration required.');
        abort_unless($lead->crm_stage===SalesPipeline::WON && $approval->table_name===SalesPipeline::REQUEST
            && $approval->status==='pending' && (int)$approval->record_id===(int)$lead->id
            && (int)$approval->new_values['project_id']===(int)$lead->project_id
            && ($approval->new_values['input']['stage']??null)===SalesPipeline::WON
            && (int)$approval->submitted_by!==(int)$actor->id
            && app(SalesPipeline::class)->mayApprove($actor,(int)$lead->project_id),403);
        LeadRecordAccess::require($actor,$lead,'pipeline');
        $existing=DB::table('agency_projects')->where('project_id',$lead->project_id)->where('lead_id',$lead->id)->first();
        if($existing){abort_unless((int)$existing->approval_id===(int)$approval->id,409);return;}
        $service=(string)$lead->crm_product;
        $catalog=app(LeadCatalog::class)->all()['product'];
        if(!preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$service)||empty($catalog[$service]['active']))
            throw ValidationException::withMessages(['stage'=>'Select an active agency service in the lead product catalog before approval.']);
        $owner=PrimaryLeadOwner::describe($lead)['id'];
        $user=$owner?User::where('project_id',$lead->project_id)->where('status_id',1)->find($owner):null;
        $profiles=$owner?EmployeeProfile::where('project_id',$lead->project_id)->where('is_active',true)->where('user_id',$owner)->limit(2)->get():collect();
        if(!$user||!$user->can('read employee task')||$profiles->count()!==1)
            throw ValidationException::withMessages(['stage'=>'Agency onboarding requires an active primary owner with exactly one employee profile and task access.']);
        $tasks=$this->template($service);
        $id=DB::table('agency_projects')->insertGetId(['project_id'=>$lead->project_id,'lead_id'=>$lead->id,
            'approval_id'=>$approval->id,'service'=>$service,'title'=>$catalog[$service]['label'],
            'status'=>'onboarding','start_date'=>now()->toDateString(),'due_date'=>null,'created_by'=>$actor->id,
            'template_snapshot'=>json_encode($tasks,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
        foreach($tasks as $title){
            $task=new EmployeeTask(['project_id'=>$lead->project_id,'assigned_to'=>$owner,'employee_profile_id'=>$profiles->first()->id,
                'created_by'=>$actor->id,'title'=>$title,'description'=>'Agency project #'.$id,'priority'=>'medium','status'=>'new',
                'start_date'=>now()->toDateString()]);
            $task->agency_project_id=$id;$task->save();
            $user->notify(new EmployeeTaskNotification($task,'Agency onboarding task assigned.','task.assigned'));
        }
        Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Agency project #'.$id.' created from approved Closed-Won opportunity.']);
        app(NotificationRealtime::class)->changed($user);
        app(NotificationRealtime::class)->taskChanged((int)$lead->project_id,[$owner]);
    }

    public function listing(User $actor,Lead $lead): ?array
    {
        if(!Schema::hasTable('agency_projects')||!$actor->can('read lead')||!LeadRecordAccess::allows($actor,$lead,'view'))return null;
        $project=DB::table('agency_projects')->where('project_id',$lead->project_id)->where('lead_id',$lead->id)->first();
        if(!$project&&!self::applicable($lead))return null;
        if(!$project)return ['project'=>null,'tasks'=>collect()];
        $tasks=collect();
        if($actor->can('read employee task')){
            $tasks=EmployeeTask::where('project_id',$lead->project_id)->where('agency_project_id',$project->id)
                ->when(!$actor->hasRole('superadmin')&&!$actor->can('create employee task')&&!$actor->can('update employee task')&&!$actor->can('delete employee task'),
                    fn($q)=>$q->where('assigned_to',$actor->id))->with('assignee:id,name')->orderBy('id')->get();
        }
        return ['project'=>$project,'tasks'=>$tasks];
    }
}
