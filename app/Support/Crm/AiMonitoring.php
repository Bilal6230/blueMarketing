<?php
namespace App\Support\Crm;

use App\Models\{User,Lead,Work,PendingUpdate};
use App\Services\Communication\{LeadApprovalNotifications,NotificationRealtime};
use Illuminate\Support\Facades\{DB,Http,Log};
use Carbon\CarbonImmutable;

final class AiMonitoring
{
    public const CONFIG='crm_ai_monitor_config';
    public const AUDIT='crm_ai_monitor_run';
    public const PERIODS=['daily','weekly','monthly'];
    public const FLAGS=['inactivity'=>'No structured activity in review window','overdue'=>'Recorded follow-up is overdue','unanswered'=>'First-response SLA still awaiting response','repeated'=>'Repeated note text for review'];

    public static function allowed(User $actor,int $project): bool
    {
        return $actor->can('read lead')&&LeadApprovalNotifications::mayApprove($actor,$project);
    }
    public static function manages(User $actor,int $project): bool
    {
        return self::allowed($actor,$project)&&$actor->can('update setting')&&$actor->hasAnyRole(['admin','superadmin','super-admin']);
    }
    private function configs(int $project)
    {
        return PendingUpdate::where('table_name',self::CONFIG)->where('record_id',$project)->where('status','approved');
    }
    public function configuration(User $actor,int $project): array
    {
        abort_unless(self::allowed($actor,$project),403);
        $v=$this->configs($project)->first()?->new_values??[];
        return ['enabled'=>(bool)($v['enabled']??false),'frequency'=>$v['frequency']??'daily','provider'=>(bool)($v['provider']??false),'version'=>(int)($v['version']??0)];
    }
    public function save(User $actor,int $project,array $input): void
    {
        abort_unless(self::manages($actor,$project),403);
        $d=validator($input,['enabled'=>'required|boolean','frequency'=>'required|in:daily,weekly,monthly','provider'=>'required|boolean','version'=>'required|integer|min:0'])->validate();
        DB::transaction(function()use($actor,$project,$d){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            abort_unless(self::manages($actor,$project),403);
            $row=$this->configs($project)->lockForUpdate()->first();
            abort_unless((int)($row?->new_values['version']??0)===(int)$d['version'],409,'Configuration changed. Reopen settings.');
            $v=['enabled'=>(bool)$d['enabled'],'frequency'=>$d['frequency'],'provider'=>(bool)$d['provider'],'version'=>(int)$d['version']+1,'actor_id'=>(int)$actor->id];
            if($row)$row->update(['old_values'=>$row->new_values,'new_values'=>$v]);
            else PendingUpdate::create(['table_name'=>self::CONFIG,'record_id'=>$project,'status'=>'approved','submitted_by'=>$actor->id,'old_values'=>[],'new_values'=>$v]);
            app(NotificationRealtime::class)->campaignChanged($project);
        },3);
    }
    public static function window(string $frequency,CarbonImmutable $now): array
    {
        return match($frequency){
            'daily'=>[$now->startOfDay()->subDay(),$now->startOfDay()->subSecond()],
            'weekly'=>[$now->startOfWeek()->subWeek(),$now->startOfWeek()->subSecond()],
            'monthly'=>[$now->startOfMonth()->subMonth(),$now->startOfMonth()->subSecond()],
            default=>throw new \InvalidArgumentException('Unsupported frequency'),
        };
    }
    public static function repeated(iterable $notes): bool
    {
        $seen=[];
        foreach($notes as $note){
            $value=mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$note)??''));
            if(mb_strlen($value)<20)continue;
            $hash=hash('sha256',$value);
            if(isset($seen[$hash]))return true;
            $seen[$hash]=true;
        }
        return false;
    }
    public function evidence(User $actor,int $project,CarbonImmutable $from,CarbonImmutable $to): array
    {
        abort_unless(self::allowed($actor,$project),403);
        abort_unless($from<=$to&&$from->diffInDays($to)<=366,422);
        $counts=array_fill_keys(array_keys(self::FLAGS),0);$rows=[];$total=0;$activities=0;
        $scope=app(CustomerProfile::class)->scope($actor,$project)->where('created_at','<=',$to);
        foreach($scope->lazyById(100) as $lead){
            if(!LeadRecordAccess::allows($actor,$lead,'view'))continue;
            if(in_array($lead->crm_stage,[SalesPipeline::WON,SalesPipeline::LOST],true))continue;
            ++$total;
            $work=Work::where('lead_id',$lead->id)->whereNotNull('activity_type')->whereBetween('activity_at',[$from,$to])->where('created_at','<=',$to);
            $n=(clone $work)->count();$activities+=$n;
            $flags=[];
            if(!$n&&$lead->created_at&&$lead->created_at->lte($from))$flags[]='inactivity';
            // Follow-up and SLA are current snapshots, not reconstructed historical state.
            if($lead->follow_up&&substr((string)$lead->follow_up,0,10)<now()->toDateString())$flags[]='overdue';
            if(PendingUpdate::where('table_name',LeadSla::TYPE)->where('record_id',$lead->id)->where('status','pending')->where('new_values->project_id',$project)->where('new_values->due_at','<=',now()->timestamp)->exists())$flags[]='unanswered';
            if(self::repeated((clone $work)->pluck('comment')))$flags[]='repeated';
            foreach($flags as $flag){
                ++$counts[$flag];
                $rows[]=['lead_id'=>(int)$lead->id,'reference'=>'Lead #'.$lead->id,'flag'=>$flag,'reason'=>self::FLAGS[$flag],'activities'=>$n];
            }
        }
        return ['total'=>$total,'activities'=>$activities,'counts'=>$counts,'rows'=>$rows];
    }
    /** Only aggregate counts leave this application. No notes, names, IDs or contact data. */
    private function summarize(array $evidence,bool $enabled): array
    {
        if(!$evidence['total'])return ['state'=>'insufficient_evidence','summary'=>'No eligible authorized active leads in this review.'];
        $fallback='Review only: '.$evidence['total'].' eligible leads; '.$evidence['activities'].' structured activities; '.array_sum($evidence['counts']).' possible review flags. Flags may overlap and do not establish misconduct.';
        if(!$enabled)return ['state'=>'local_summary','summary'=>$fallback];
        $key=config('services.crm_monitor.key');$model=config('services.crm_monitor.model');
        if(!$key||!$model)return ['state'=>'provider_unconfigured','summary'=>$fallback];
        try{
            $response=Http::withToken($key)->acceptJson()->connectTimeout(5)->timeout(20)->post('https://api.openai.com/v1/chat/completions',[
                'model'=>$model,'messages'=>[
                    ['role'=>'system','content'=>'Summarize the supplied aggregate review counts in at most 100 words. State that flags overlap and are not proof of misconduct. Do not rank, evaluate or recommend actions about employees. Do not invent facts.'],
                    ['role'=>'user','content'=>json_encode(['eligible_leads'=>$evidence['total'],'activities'=>$evidence['activities'],'review_flags'=>$evidence['counts']],JSON_THROW_ON_ERROR)],
                ],'max_completion_tokens'=>300,
            ])->throw();
            $value=$response->json('choices.0.message.content');
            if(!is_string($value)||trim($value)===''||mb_strlen($value)>2000)throw new \DomainException('Invalid summary');
            return ['state'=>'ai_summary','summary'=>$value];
        }catch(\Throwable){
            return ['state'=>'provider_failed','summary'=>$fallback];
        }
    }
    public function listing(User $actor,int $project,array $input): array
    {
        abort_unless(self::allowed($actor,$project),403);
        $d=validator($input,['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d'])->validate();
        $from=CarbonImmutable::parse($d['from']??now()->subDays(7)->toDateString())->startOfDay();
        $to=CarbonImmutable::parse($d['to']??now()->toDateString())->endOfDay();
        $e=$this->evidence($actor,$project,$from,$to);
        $config=$this->configuration($actor,$project);
        $audit=[];
        // Stored aggregate summaries may only be read by their original scoped operator.
        if(self::manages($actor,$project))foreach(PendingUpdate::where('table_name',self::AUDIT)->where('record_id',$project)->where('submitted_by',$actor->id)->latest('id')->limit(100)->get() as $r){
            $v=$r->new_values;
            // Recheck every source lead before exposing a historical aggregate.
            $allowedIds=[];foreach(app(CustomerProfile::class)->scope($actor,$project)->whereIntegerInRaw('id',$v['scope_ids']??[])->lazyById(100) as $lead)if(LeadRecordAccess::allows($actor,$lead,'view'))$allowedIds[]=(int)$lead->id;
            if(count(array_unique($allowedIds))!==count($v['scope_ids']??[]))continue;
            $audit[]=array_intersect_key($v,array_flip(['frequency','from','to','state','summary']));
        }
        return ['configuration'=>$config,'can_manage'=>self::manages($actor,$project),'summary'=>$this->summarize($e,false),'rows'=>array_map(function($r){$r['url']=route('lead.work',['id'=>$r['lead_id'],'status'=>1],false);unset($r['lead_id']);return $r;},$e['rows']),'audit'=>$audit];
    }
    public function scan(): array
    {
        $result=['generated'=>0,'skipped'=>0,'failed'=>0];
        foreach(PendingUpdate::where('table_name',self::CONFIG)->where('status','approved')->lazyById(100) as $row){
            $v=$row->new_values;$project=(int)$row->record_id;$actor=User::find($v['actor_id']??0);
            if(empty($v['enabled'])||!$actor||!self::manages($actor,$project)){++$result['skipped'];continue;}
            try{
                [$from,$to]=self::window($v['frequency'],CarbonImmutable::now());
                $key=$v['frequency'].':'.$from->toDateString();
                $done=DB::transaction(function()use($row,$v,$project,$actor,$from,$to,$key){
                    $locked=$this->configs($project)->whereKey($row->id)->lockForUpdate()->first();
                    if(!$locked||$locked->new_values!==$v||!self::manages($actor,$project))return false;
                    if(PendingUpdate::where('table_name',self::AUDIT)->where('record_id',$project)->where('new_values->key',$key)->exists())return false;
                    $scopeIds=[];foreach(app(CustomerProfile::class)->scope($actor,$project)->where('created_at','<=',$to)->lazyById(100) as $lead)if(LeadRecordAccess::allows($actor,$lead,'view'))$scopeIds[]=(int)$lead->id;
                    $e=$this->evidence($actor,$project,$from,$to);
                    // Keep audit payload bounded; do not truncate scope and misrepresent totals.
                    if(count($scopeIds)>20000)throw new \DomainException('Review scope exceeds audit capacity');
                    $summary=$this->summarize($e,(bool)$v['provider']);
                    PendingUpdate::create(['table_name'=>self::AUDIT,'record_id'=>$project,'status'=>'approved','submitted_by'=>$actor->id,'old_values'=>[],'new_values'=>['key'=>$key,'frequency'=>$v['frequency'],'from'=>$from->toDateString(),'to'=>$to->toDateString(),'scope_ids'=>$scopeIds]+$summary]);
                    app(NotificationRealtime::class)->campaignChanged($project);
                    return true;
                },1);
                ++$result[$done?'generated':'skipped'];
            }catch(\Throwable $e){++$result['failed'];Log::warning('CRM monitoring run failed.',['error_type'=>get_class($e)]);}
        }
        return $result;
    }
}
