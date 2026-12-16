<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use App\Models\EmployeeTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class DeliveryKanban
{
    public const STAGES=['onboarding'=>'Brief','agreement'=>'Agreement','planning'=>'Planning','creation'=>'Creation','internal_review'=>'Internal review','client_review'=>'Client review','revision'=>'Revision','approval'=>'Approval','scheduled'=>'Scheduled','live'=>'Live','completed'=>'Completed'];

    public static function allowed(string $from,string $to): bool
    {
        $next=['onboarding'=>['agreement'],'agreement'=>['planning'],'planning'=>['creation'],'creation'=>['internal_review'],'internal_review'=>['client_review','revision'],'client_review'=>['approval','revision'],'revision'=>['internal_review'],'approval'=>['scheduled','revision'],'scheduled'=>['live'],'live'=>['completed']];
        return in_array($to,$next[$from]??[],true);
    }

    public static function mayMove(User $actor,Lead $lead): bool
    {
        return $actor->can('update lead') && $actor->can('update employee task')
            && LeadRecordAccess::allows($actor,$lead,'pipeline');
    }

    public function move(User $actor,int $project,int $leadId,array $input): void
    {
        $data=validator($input,['from'=>['required',Rule::in(array_keys(self::STAGES))],
            'stage'=>['required',Rule::in(array_keys(self::STAGES))],
            'version'=>'required|string|max:40','reason'=>'required|string|max:1000',
            'request_key'=>'required|uuid','due_date'=>'nullable|date_format:Y-m-d'])->validate();
        DB::transaction(function()use($actor,$project,$leadId,$data){
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($leadId);
            abort_unless(self::mayMove($actor,$lead),403);
            abort_unless(Schema::hasTable('agency_projects'),503);
            $row=DB::table('agency_projects')->where('project_id',$project)->where('lead_id',$leadId)->lockForUpdate()->first();
            abort_unless($row,404);
            $key='Agency delivery #'.$row->id.' request '.$data['request_key'];
            $comment=$key.' | '.$data['from'].' -> '.$data['stage'].' | Deadline: '.($data['due_date']??'unchanged').' | '.$data['reason'];
            $prior=Work::where('lead_id',$leadId)->where('comment','like',$key.' | %')->first();
            if($prior){abort_unless((int)$prior->user_id===(int)$actor->id && $prior->comment===$comment,409);return;}
            abort_unless($row->status===$data['from'] && (string)$row->updated_at===$data['version'],409,'Delivery changed. Refresh and retry.');
            abort_unless(self::allowed($row->status,$data['stage']),422,'Invalid delivery stage transition.');
            if(in_array($data['stage'],['approval','completed'],true))
                abort_unless(app(SalesPipeline::class)->mayApprove($actor,$project),403);
            $tasks=EmployeeTask::where('project_id',$project)->where('agency_project_id',$row->id)->lockForUpdate()->get();
            if(in_array($data['stage'],['agreement','completed'],true))
                abort_if($tasks->isEmpty() || $tasks->contains(fn($task)=>$task->status!=='completed'),422,'Complete all linked tasks first.');
            if(!empty($data['due_date']))abort_if($data['due_date']<$row->start_date,422,'Deadline precedes project start.');
            DB::table('agency_projects')->where('id',$row->id)->where('project_id',$project)->update([
                'status'=>$data['stage'],'due_date'=>$data['due_date']??$row->due_date,'updated_at'=>now()]);
            Work::create(['lead_id'=>$leadId,'user_id'=>$actor->id,'type'=>1,'comment'=>$comment]);
        },3);
    }
}
