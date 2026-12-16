<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use App\Models\PendingUpdate;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class SalesPipeline
{
    public const REQUEST='crm_pipeline_transition';
    public const WON='closed_won';
    public const LOST='closed_lost';
    public const FIELDS=['crm_stage','crm_probability','crm_closing_date','crm_pipeline_version'];

    public function stages(): array {
        return app(LeadCatalog::class)->all()['stage'];
    }

    public function scope(User $actor,int $project) {
        abort_unless($actor->can('read lead') && LeadApprovalNotifications::projectAccess($actor,$project),403);
        abort_unless(Schema::hasColumns('leads',self::FIELDS),503,'CRM pipeline migration required.');
        return Lead::query()->where('project_id',$project)->where('is_active',1)
            ->when(!$actor->hasRole('superadmin'),fn($q)=>$q->crmAccessible((int)$actor->id));
    }

    public function snapshot(Lead $lead): array {
        return ['id'=>(int)$lead->id,'name'=>trim($lead->first_name.' '.$lead->last_name),
            'stage'=>$lead->crm_stage,'value'=>$lead->crm_expected_value===null?null:(string)$lead->crm_expected_value,
            'probability'=>$lead->crm_probability,'closing_date'=>$lead->crm_closing_date,
            'version'=>(int)$lead->crm_pipeline_version];
    }

    public function mayApprove(User $actor,int $project): bool {
        return $actor->can('read lead') && $actor->can('update lead')
            && $actor->hasAnyRole(['admin','superadmin']) && LeadApprovalNotifications::mayApprove($actor,$project);
    }

    public function board(User $actor,int $project,string $search='',int $page=1): array {
        $query=$this->scope($actor,$project);
        if ($search!=='') $query->where(fn($q)=>$q->where('first_name','like','%'.$search.'%')->orWhere('last_name','like','%'.$search.'%'));
        $rows=$query->orderByDesc('id')->paginate(100,['*'],'page',$page);
        $pending=PendingUpdate::query()->where('table_name',self::REQUEST)->where('status','pending')
            ->whereIn('record_id',$rows->pluck('id'))->get()->keyBy('record_id');
        return ['stages'=>$this->stages(),'total'=>$rows->total(),'page'=>$rows->currentPage(),'last_page'=>$rows->lastPage(),
            'rows'=>$rows->getCollection()->map(function($lead)use($pending,$actor,$project){
                $request=$pending->get($lead->id);
                return $this->snapshot($lead)+['pending'=>$request?->id,
                    'can_update'=>$actor->can('update lead') && \App\Support\Crm\LeadRecordAccess::allows($actor,$lead,'pipeline'),
                    'may_decide'=>$request && (int)$request->submitted_by!==(int)$actor->id && $this->mayApprove($actor,$project) && \App\Support\Crm\LeadRecordAccess::allows($actor,$lead,'pipeline')];
            })->all(),
            'can_update'=>$actor->can('update lead')];
    }

    public function transition(User $actor,int $project,int $id,array $input): array {
        abort_unless($actor->can('update lead'),403);
        $data=validator($input,[
            'stage'=>['required','string','max:40'],'version'=>'required|integer|min:0',
            'value'=>['required','regex:/^\\d{1,16}(?:\\.\\d{1,4})?$/D'],
            'probability'=>'required|integer|min:0|max:100','closing_date'=>'required|date_format:Y-m-d',
            'reason'=>'nullable|string|max:1000','request_key'=>'required|uuid',
        ])->validate();
        return DB::transaction(function()use($actor,$project,$id,$data){
            $lead=$this->scope($actor,$project)->lockForUpdate()->findOrFail($id);
            \App\Support\Crm\LeadRecordAccess::require($actor,$lead,'pipeline');
            $prior=PendingUpdate::query()->where('table_name',self::REQUEST)->where('record_id',$id)
                ->where('new_values->request_key',$data['request_key'])->first();
            if ($prior) {
                abort_unless((int)$prior->submitted_by===(int)$actor->id && $prior->new_values['input']===$data,409);
                return ['status'=>$prior->status,'lead'=>$this->snapshot($lead)];
            }
            abort_unless((int)$lead->crm_pipeline_version===(int)$data['version'],409,'Pipeline changed. Refresh and retry.');
            abort_if(in_array($lead->crm_stage,[self::WON,self::LOST],true),409,'Closed opportunities cannot be reopened here.');
            abort_if(PendingUpdate::query()->where('table_name',self::REQUEST)->where('record_id',$id)->where('status','pending')->exists(),409,'Approval already pending.');
            $this->validateStage($data);
            $requiresApproval=in_array($data['stage'],[self::WON,self::LOST],true);
            $request=PendingUpdate::create(['table_name'=>self::REQUEST,'record_id'=>$id,'submitted_by'=>$actor->id,
                'status'=>$requiresApproval?'pending':'approved','old_values'=>$this->snapshot($lead),
                'new_values'=>['project_id'=>$project,'request_key'=>$data['request_key'],'input'=>$data]]);
            if (!$requiresApproval) $this->apply($lead,$data,$actor,$request);
            app(LeadApprovalNotifications::class)->pipelineRecorded($request,$project,$requiresApproval?'request':'changed');
            return ['status'=>$request->status,'lead'=>$this->snapshot($lead)];
        });
    }

    private function validateStage(array $data): void {
        $stages=$this->stages();
        validator($data,['stage'=>['required',Rule::in(array_keys(array_filter($stages,fn($s)=>$s['active'])))]])->validate();
        if (in_array($data['stage'],[self::WON,self::LOST],true)) {
            validator($data,['reason'=>'required|string|max:1000','probability'=>'required|integer|in:'.($data['stage']===self::WON?'100':'0')])->validate();
        }
    }

    public function decide(User $actor,int $project,int $id,int $requestId,string $decision): array {
        abort_unless($this->mayApprove($actor,$project),403);
        validator(['decision'=>$decision],['decision'=>'required|in:approve,reject'])->validate();
        return DB::transaction(function()use($actor,$project,$id,$requestId,$decision){
            $lead=$this->scope($actor,$project)->lockForUpdate()->findOrFail($id);
            \App\Support\Crm\LeadRecordAccess::require($actor,$lead,'pipeline');
            abort_unless(\App\Support\Crm\LeadRecordAccess::level($actor,$lead)!==null || $actor->hasRole('superadmin'),403);
            $request=PendingUpdate::query()->where('table_name',self::REQUEST)->where('record_id',$id)->lockForUpdate()->findOrFail($requestId);
            abort_unless((int)$request->new_values['project_id']===$project && (int)$request->submitted_by!==(int)$actor->id,403);
            $status=$decision==='approve'?'approved':'rejected';
            if ($request->status===$status) return ['status'=>$status,'lead'=>$this->snapshot($lead)];
            abort_unless($request->status==='pending',409);
            if ($decision==='approve') {
                $data=$request->new_values['input'];
                abort_unless((int)$lead->crm_pipeline_version===(int)$data['version'] && !in_array($lead->crm_stage,[self::WON,self::LOST],true),409);
                $this->validateStage($data);
                $this->apply($lead,$data,$actor,$request);
                if($data['stage']===self::WON) app(AgencyProjects::class)->provision($lead,$actor,$request);
            }
            $request->update(['status'=>$status,'approved_by'=>$actor->id]);
            app(LeadApprovalNotifications::class)->pipelineRecorded($request,$project,$status);
            return ['status'=>$status,'lead'=>$this->snapshot($lead)];
        });
    }

    private function apply(Lead $lead,array $data,User $actor,PendingUpdate $request): void {
        $previous=$lead->crm_stage??'unclassified';
        $lead->forceFill(['crm_stage'=>$data['stage'],'crm_expected_value'=>$data['value'],
            'crm_probability'=>$data['probability'],'crm_closing_date'=>$data['closing_date'],
            'crm_pipeline_version'=>(int)$lead->crm_pipeline_version+1])->save();
        Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,
            'comment'=>'Pipeline #'.$request->id.': '.$previous.' -> '.$data['stage']
                .($data['stage']===self::WON?' | Closed-Won event':'')
                .(!empty($data['reason'])?' | Reason: '.$data['reason']:'')]);
    }
}
