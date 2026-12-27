<?php

namespace App\Services\Assistant;

use App\Models\EmployeeProfile;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskRecurrence;
use App\Models\Project;
use App\Models\User;
use App\Support\Crm\TaskEnforcement;
use App\Support\Crm\TaskTeamAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A provider may suggest a draft. Only the normal, authorized task UI may submit it. */
final class TaskAssistant
{
    public const INTENTS = ['list_tasks','list_schedules','create_choice','create_task','create_schedule',
        'view_task','edit_task','status_task','timer_task','archive_task','edit_schedule','toggle_schedule','continue','unsupported'];

    public function project(User $actor): int
    {
        $project = (int)getSelectedTown();
        abort_unless($actor->exists && (int)$actor->status_id === 1 && $actor->deleted_at === null, 403, 'Your account is inactive.');
        abort_unless($actor->can('read employee task'),403,'You do not have permission to access Employee Task Management.');
        abort_unless($project > 0 && ($actor->hasAnyRole(['superadmin','super-admin']) || (int)$actor->project_id === $project)
            && Project::whereKey($project)->where('is_active',true)->exists(), 403, 'Select an authorized project.');
        return $project;
    }

    public function draft(array $answer, array $previous): array
    {
        $input = validator($answer, [
            'intent'=>['required',Rule::in(self::INTENTS)],
            'fields'=>['present','array:employee,task,title,description,priority,start_date,due_date,status,completion_note,proof,delay_reason,timer_action,minutes,note,repeat_every,repeat_unit,next_run_at,ends_at,due_after_days,is_active,filter_status,search,task_scope,list_period,from_date,to_date,schedule_status,next_from,ends_before'],
            'fields.employee'=>['nullable','string','max:150'], 'fields.task'=>['nullable','string','max:255'],
            'fields.title'=>['nullable','string','max:255'], 'fields.description'=>['nullable','string','max:5000'],
            'fields.priority'=>['nullable',Rule::in(['low','medium','high','urgent'])],
            'fields.start_date'=>['nullable','date_format:Y-m-d'], 'fields.due_date'=>['nullable','date_format:Y-m-d'],
            'fields.status'=>['nullable',Rule::in(['new','pending','in_progress','completed','rework','cancelled'])],
            'fields.completion_note'=>['nullable','string','max:2000'],'fields.proof'=>['nullable','string','max:2000'],'fields.delay_reason'=>['nullable','string','max:2000'],
            'fields.timer_action'=>['nullable',Rule::in(['start','pause','stop','manual'])],
            'fields.minutes'=>['nullable','integer','between:1,1440'],'fields.note'=>['nullable','string','max:1000'],
            'fields.repeat_every'=>['nullable','integer','between:1,365'],'fields.repeat_unit'=>['nullable',Rule::in(['days','weeks','months'])],
            'fields.next_run_at'=>['nullable','date_format:Y-m-d\TH:i'],'fields.ends_at'=>['nullable','date_format:Y-m-d\TH:i'],
            'fields.due_after_days'=>['nullable','integer','between:0,365'],'fields.is_active'=>['nullable','boolean'],
            'fields.filter_status'=>['nullable',Rule::in(['new','pending','pending_work','in_progress','completed','rework','cancelled','overdue','due_today'])],
            'fields.search'=>['nullable','string','max:150'],
            'fields.task_scope'=>['nullable','in:mine,all'],
            'fields.list_period'=>['nullable','in:today,current_week,previous_week,current_month,month_to_date,previous_month'],
            'fields.from_date'=>['nullable','date_format:Y-m-d'],'fields.to_date'=>['nullable','date_format:Y-m-d'],
            'fields.schedule_status'=>['nullable','in:active,paused'],
            'fields.next_from'=>['nullable','date_format:Y-m-d'],'fields.ends_before'=>['nullable','date_format:Y-m-d'],
        ])->validate();
        $intent = $input['intent'];
        // A model that repeats the type question after the user already chose
        // must not discard the selected type or any accumulated form fields.
        if ($intent==='create_choice' && in_array($previous['intent']??null,['create_task','create_schedule'],true)) $intent='continue';
        if ($intent==='unsupported') return ['intent'=>'unsupported','fields'=>[],'id'=>(string)Str::uuid()];
        if ($intent==='continue' && empty($previous['intent'])) return ['intent'=>'unsupported','fields'=>[],'id'=>(string)Str::uuid()];
        $same = $intent==='continue' || (!in_array($intent,['list_tasks','list_schedules'],true)&&$intent===($previous['intent']??null))
            || (($previous['intent']??null)==='create_choice' && in_array($intent,['create_task','create_schedule'],true));
        $original=$same?($previous['fields']??[]):[];
        if (in_array($intent,['list_tasks','list_schedules','continue'],true)) {
            if (isset($input['fields']['list_period'])) unset($original['from_date'],$original['to_date']);
            if (isset($input['fields']['from_date'])||isset($input['fields']['to_date'])) unset($original['list_period']);
            if (isset($input['fields']['employee'])) unset($original['task_scope']);
            if (isset($input['fields']['task_scope'])) unset($original['employee']);
        }
        $fields = array_replace($original,$input['fields']);
        $fields = array_filter($fields, fn($x)=>$x!==null);
        return ['intent'=>$intent==='continue'?$previous['intent']:$intent,'fields'=>$fields,
            'id'=>$same?($previous['id']??(string)Str::uuid()):(string)Str::uuid()];
    }

    public function plan(User $actor,int $project,array $draft): array
    {
        $intent=$draft['intent'];$f=$draft['fields'];$manager=EmployeeTask::canManageFor($actor);
        $canCreate=$manager && $actor->can('create employee task');
        $canUpdate=$manager && $actor->can('update employee task');
        $isSchedule=in_array($intent,['list_schedules','create_schedule','edit_schedule','toggle_schedule'],true);
        $base=$isSchedule?'employee-task-recurrences.index':'employee-tasks.index';
        $plan=['draft_id'=>$draft['id'],'intent'=>$intent,'url'=>route($base,[],false),'page'=>$isSchedule?'schedules':'tasks',
            'target'=>null,'fields'=>[],'operation'=>null,'ready'=>false,'missing'=>[],'message'=>'','navigate'=>false];
        if ($intent==='unsupported') {
            $plan['message']='I can help with Employee Tasks and Repeat Schedules. Try “show overdue tasks” or “create a simple task”.';
            return $plan;
        }
        if ($isSchedule) abort_unless($manager && ($actor->can('create employee task')||$actor->can('update employee task')),403,'You do not have permission to access task schedules.');
        if ($intent==='create_choice') {
            abort_unless($canCreate,403,'You do not have permission to create employee tasks.');
            $plan['navigate']=true;$plan['message']='Which task do you want to create: Simple or Scheduled?';return $plan;
        }
        if (in_array($intent,['list_tasks','list_schedules'],true)) {
            $q=array_intersect_key($f,array_flip(['search','priority']));
            if (($f['task_scope']??null)==='all') abort_unless(EmployeeTask::hasProjectManagement($actor),403,'You do not have permission to view every employee’s tasks.');
            if (($f['task_scope']??null)==='mine') $q['scope']='mine';
            if ($isSchedule) {
                unset($q['priority']);
                if (isset($f['schedule_status'])) $q['status']=$f['schedule_status'];
                $q+=array_intersect_key($f,array_flip(['repeat_unit','next_from','ends_before']));
                if (isset($f['list_period'])||isset($f['from_date'])||isset($f['to_date'])) {
                    $plan['message']='For repeat schedules, specify the next assignment date or the end date. No filtered list was opened.';
                    return $plan;
                }
            } else {
                if (isset($f['filter_status'])) $q['status']=$f['filter_status'];
                $q+=array_intersect_key($f,array_flip(['from_date','to_date']));
                if (isset($f['list_period'])) {
                    $today=CarbonImmutable::today('Asia/Karachi');
                    [$from,$to]=match($f['list_period']){
                        'today'=>[$today,$today],
                        'current_week'=>[$today->startOfWeek(),$today->endOfWeek()],
                        'previous_week'=>[$today->subWeek()->startOfWeek(),$today->subWeek()->endOfWeek()],
                        'current_month'=>[$today->startOfMonth(),$today->endOfMonth()],
                        'month_to_date'=>[$today->startOfMonth(),$today],
                        'previous_month'=>[$today->subMonthNoOverflow()->startOfMonth(),$today->subMonthNoOverflow()->endOfMonth()],
                    };
                    if ((isset($q['from_date'])&&$q['from_date']!==$from->toDateString())||
                        (isset($q['to_date'])&&$q['to_date']!==$to->toDateString())) {
                        throw ValidationException::withMessages(['fields.list_period'=>'The task date range conflicts with the requested period.']);
                    }
                    $q['from_date']=$from->toDateString();$q['to_date']=$to->toDateString();
                }
                if (isset($q['from_date'],$q['to_date'])&&$q['from_date']>$q['to_date'])
                    throw ValidationException::withMessages(['fields.to_date'=>'To Date cannot be before From Date.']);
            }
            if (isset($f['employee'])) {
                if ($manager) {
                    [$staff,$error]=$this->employee($actor,$project,$f['employee']);
                    if (!$staff) {$plan['message']=$error;return $plan;}
                    $q['employee_id']=$staff->id;
                } else {
                    // Do not silently ignore another employee's filter or reveal
                    // whether that person's profile exists in the selected project.
                    $name=mb_strtolower(trim($f['employee']));
                    $own=EmployeeProfile::where('project_id',$project)->where('user_id',$actor->id)->where('is_active',true)
                        ->where(fn($query)=>$query->whereRaw('LOWER(name) = ?',[$name])->orWhereRaw('LOWER(employee_code) = ?',[$name]))->exists();
                    abort_unless($own||$name===mb_strtolower(trim($actor->name)),403,'You only have permission to view your own tasks.');
                }
            }
            $plan['url']=route($base,$q,false);$plan['navigate']=true;
            $plan['message']=$isSchedule?'Opening repeat schedules.':'Opening the authorized task list.';
            return $plan;
        }
        $create=in_array($intent,['create_task','create_schedule'],true);
        if ($create) abort_unless($canCreate,403,'You do not have permission to create employee tasks.');
        if (in_array($intent,['edit_task','edit_schedule','toggle_schedule'],true)) abort_unless($canUpdate,403,'You do not have permission to update employee tasks.');
        if ($intent==='archive_task') abort_unless($manager && $actor->can('delete employee task'),403,'You do not have permission to archive employee tasks.');
        $target=null;
        if (!$create) {
            if (empty($f['task'])) {$plan['message']='Which task or schedule? Enter its exact title or #ID.';return $plan;}
            $query=$isSchedule?EmployeeTaskRecurrence::where('project_id',$project):EmployeeTask::where('project_id',$project);
            $query->visibleTo($actor);
            $needle=trim($f['task']);
            if (preg_match('/^#(\d+)$/D',$needle,$m)) $query->whereKey((int)$m[1]);
            else $query->whereRaw('LOWER(title) = ?', [mb_strtolower($needle)]);
            $matches=$query->limit(6)->get();
            if ($matches->count()!==1) {
                $plan['message']=$matches->isEmpty()?'No authorized matching task or schedule. Use the exact title or #ID.':
                    'More than one match. Choose the #ID: '.$matches->take(5)->map(fn($x)=>'#'.$x->id.' '.$x->title)->implode('; ');
                return $plan;
            }
            $target=$matches->first();
            $plan['target']=(int)$target->id;
            if ($isSchedule && in_array($intent,['edit_schedule','toggle_schedule'],true)) abort_unless(EmployeeTask::canManageRecord($actor,$target),403,'You do not manage this schedule.');
            if (!$isSchedule) {
                $assigned=(int)$target->assigned_to===(int)$actor->id
                    || ((int)$target->staffAssignee?->project_id===$project && (int)$target->staffAssignee?->user_id===(int)$actor->id);
                if (in_array($intent,['edit_task','archive_task','edit_schedule','toggle_schedule'],true))
                    abort_unless(EmployeeTask::canManageRecord($actor,$target),403,'You do not manage this task.');
                if ($intent==='status_task') abort_unless(($canUpdate && EmployeeTask::canManageRecord($actor,$target))||$assigned,403,'You do not have permission to change this task status.');
                if ($intent==='timer_task') abort_unless($assigned&&!TaskEnforcement::finalized($target),403,'You do not have permission to run this task timer.');
                if ($intent==='edit_task') abort_if(TaskEnforcement::finalized($target)||$target->timer_started_at,409,'Finalized or running tasks cannot be edited.');
                if ($intent==='archive_task') abort_if(TaskEnforcement::finalized($target)||$target->timer_started_at||!empty($target->execution_history),409,'Task execution history must be retained.');
                $plan['url']=route($base,['highlight_task'=>$target->id],false);
            }
        }
        $form=[];
        if (in_array($intent,['create_task','create_schedule','edit_task','edit_schedule'],true)) {
            $allowed=$isSchedule?['title','description','priority','repeat_every','repeat_unit','next_run_at','ends_at','due_after_days']:
                ['title','description','priority','start_date','due_date'];
            $form=array_intersect_key($f,array_flip($allowed));
            if ($intent==='create_task' && isset($f['status'])) {
                if (!in_array($f['status'],EmployeeTask::PENDING_STATES,true))
                    throw ValidationException::withMessages(['fields.status'=>'New tasks must start as New or Pending.']);
                $form['status']=$f['status'];
            }
            if (isset($f['employee'])) {
                [$staff,$error]=$this->employee($actor,$project,$f['employee']);
                if (!$staff) {$plan['missing']=['employee'];$plan['message']=$error;return $plan;}
                $form['employee_profile_id']=(string)$staff->id;
            }
        } elseif ($intent==='status_task') {
            $form=array_intersect_key($f,array_flip(['status','completion_note','proof','delay_reason']));
            if ((!$canUpdate || !EmployeeTask::canManageRecord($actor,$target)) && isset($form['status'])&&!in_array($form['status'],['pending','in_progress','completed'],true)) abort(403);
            if (($form['status']??null)==='rework' && $target->status!=='completed')
                throw ValidationException::withMessages(['fields.status'=>'Only completed tasks may be sent for rework.']);
        } elseif ($intent==='timer_task') {
            $form=array_intersect_key($f,array_flip(['minutes','note']));
            if (isset($f['timer_action'])) $form['action']=$f['timer_action'];
        } elseif ($intent==='toggle_schedule' && array_key_exists('is_active',$f)) {
            if ((bool)$f['is_active']===(bool)$target->is_active) {$plan['message']='The schedule is already in the requested state.';return $plan;}
        }
        $missing=[];
        $required=match($intent) {
            'create_task'=>['employee_profile_id'=>'employee','title'=>'title','priority'=>'priority'],
            'create_schedule'=>['employee_profile_id'=>'employee','title'=>'title','priority'=>'priority','repeat_every'=>'repeat interval','repeat_unit'=>'days/weeks/months','next_run_at'=>'next assignment date and time','due_after_days'=>'due within days'],
            'status_task'=>['status'=>'new status'],
            'timer_task'=>['action'=>'timer action'],
            default=>[],
        };
        if ($intent==='status_task' && in_array($form['status']??null,['completed','rework'],true)) $required['completion_note']='completion/rework note';
        if ($intent==='status_task' && ($form['status']??null)==='completed') $required['proof']='work evidence';
        if ($intent==='timer_task' && ($form['action']??null)==='manual') $required+=['minutes'=>'minutes','note'=>'reason'];
        foreach ($required as $k=>$label) if (!isset($form[$k])||$form[$k]==='') $missing[]=$label;
        $plan['fields']=$form;$plan['operation']=$intent;$plan['navigate']=true;
        $plan['ready']=!$missing;$plan['missing']=$missing;
        $plan['message']=$intent==='view_task'?'Opening task details.':(in_array($intent,['archive_task','toggle_schedule'],true)?
            ($intent==='archive_task'?'Archive task #'.$target->id.' ('.$target->title.')?':'Change schedule #'.$target->id.' ('.$target->title.') to '.($target->is_active?'paused':'active').'?').' Review and confirm in the existing ERP dialog.':
            ($missing?'The form still needs '.implode(', ',$missing).'. '.(in_array('employee',$missing,true)?'Which employee should I assign it to? Tell me the name or employee code. ':'').'You can also fill the remaining fields manually.':
                'The form is ready. Review the fields, then tell me whether to submit it or use Review & Save. Nothing has been submitted.'));
        return $plan;
    }

    /** Resolve an exact, user-supplied employee answer in the pending selected project only. */
    public function pendingEmployeeAnswer(int $project,array $draft,string $message): ?array
    {
        if (!in_array($draft['intent']??null,['create_task','create_schedule','edit_task','edit_schedule'],true)) return null;
        if (!empty($draft['fields']['employee'])&&$this->employee(auth()->user(),$project,$draft['fields']['employee'])[0]) return null;
        $needle=trim(preg_replace('/[.!،,۔]+$/u','',trim($message))??$message);
        if ($needle===''||mb_strlen($needle)>150) return null;
        [$staff]=$this->employee(auth()->user(),$project,$needle);
        return $staff?['intent'=>'continue','fields'=>['employee'=>$needle]]:null;
    }

    /** A whole task-start request with no record values or filters. */
    public function directTaskStart(string $message,string $name): bool
    {
        $text=mb_strtolower(trim($message));
        $text=preg_replace('/^(?:(?:hi|hello|hey|salam) +)?(?:'.preg_quote(mb_strtolower($name),'/').'|robin)[ ,!:.-]+/u','',$text)??$text;
        $text=preg_replace('/[.!،,۔]+$/u','',$text)??$text;
        $text=preg_replace('/^(?:(?:please|kindly|mujhe|mujhy|mujhay) +)+/u','',$text)??$text;
        $text=preg_replace('/^(?:i (?:want|need|would like) to |can you |could you |would you |let me )/u','',$text)??$text;
        return preg_match('/^(?:(?:create|add|assign|generate) (?:a |an |the )?(?:new )?task|(?:(?:aik|ek|ak|new|naya|nayi) +)*task (?:create|add|assign|generate|bana|bna) (?:kar(?:o|u| do|na hai)|kr(?:o|u| do|na hai)|do)|new task)(?: please)?$/uD',$text)===1;
    }

    /** Only labels from the existing draft, no employee directory or DB data. */
    public function pendingFields(array $draft): array
    {
        $required=match($draft['intent']??null){
            'create_task'=>['employee','title','priority'],
            'create_schedule'=>['employee','title','priority','repeat_every','repeat_unit','next_run_at','due_after_days'],
            default=>[],
        };
        return array_values(array_filter($required,fn($field)=>!isset($draft['fields'][$field])||$draft['fields'][$field]===''));
    }

    private function employee(User $actor,int $project,string $name): array
    {
        $needle=mb_strtolower(trim($name));
        $matches=TaskTeamAccess::staff($actor,$project)
            ->where(fn($q)=>$q->whereRaw('LOWER(name) = ?',[$needle])->orWhereRaw('LOWER(employee_code) = ?',[$needle]))
            ->limit(6)->get(['id','name','employee_code']);
        if ($matches->count()===1) return [$matches->first(),null];
        if ($matches->isEmpty()) return [null,'No active matching employee in this project. Enter the exact employee name or code.'];
        return [null,'Multiple employees match. Choose the employee code: '.$matches->take(5)->map(fn($x)=>$x->employee_code.' '.$x->name)->implode('; ')];
    }
}
