<?php
namespace App\Support\Crm;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\User;
use App\Services\Crm\FollowUpStatus;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class CrmDashboard
{
    public const METRICS=['all','new','won','lost','due','overdue','unscheduled','scheduled','recovery'];
    public function data(User $actor,int $project,array $input): array
    {
        $scope=app(CustomerProfile::class)->scope($actor,$project);
        abort_unless(Schema::hasColumns('leads',array_merge(LeadCatalog::FIELDS,SalesPipeline::FIELDS)),503,'CRM schema upgrade required.');
        $data=validator($input,[
            'from'=>'nullable|required_with:to|date_format:Y-m-d','to'=>'nullable|required_with:from|date_format:Y-m-d|after_or_equal:from',
            'employee'=>'nullable|integer|min:1','department'=>'nullable|string|max:120','business'=>'nullable|string|max:40',
            'campaign'=>'nullable|string|max:40','source'=>'nullable|string|max:40',
            'status'=>['nullable',Rule::in(FollowUpStatus::VALUES)],'metric'=>['nullable',Rule::in(self::METRICS)],
            'page'=>'nullable|integer|min:1|max:100000','length'=>'nullable|integer|in:10,25,50,100',
        ])->validate();
        $employees=User::query()->where('project_id',$project)->where('status_id',1)->whereNull('deleted_at')
            ->whereHas('leads',fn($q)=>$q->whereIn('leads.id',(clone $scope)->select('leads.id')))
            ->orderBy('name')->get(['id','name','department']);
        $catalog=app(LeadCatalog::class)->all();
        $options=['employee'=>$employees->map(fn($u)=>['value'=>(string)$u->id,'label'=>$u->name])->all(),
            'department'=>$employees->pluck('department')->filter()->unique()->sort()->values()->map(fn($v)=>['value'=>(string)$v,'label'=>(string)$v])->all()];
        foreach(['business'=>'crm_business_type','campaign'=>'crm_campaign','source'=>'crm_source'] as $key=>$column){
            $kind=$key==='business'?'business_type':$key;
            $options[$key]=(clone $scope)->whereNotNull($column)->where($column,'<>','')->distinct()->orderBy($column)->pluck($column)
                ->map(fn($v)=>['value'=>$v,'label'=>$catalog[$kind][$v]['label']??$v])->all();
        }
        if(isset($data['employee'])||isset($data['department'])){
            $ids=$employees->filter(fn($u)=>(!isset($data['employee'])||(int)$u->id===(int)$data['employee'])
                &&(!isset($data['department'])||$u->department===$data['department']))->pluck('id')->all();
            $scope->whereHas('users',fn($q)=>$q->whereIn('users.id',$ids));
        }
        foreach(['business'=>'crm_business_type','campaign'=>'crm_campaign','source'=>'crm_source','status'=>'follow_status'] as $key=>$column)
            if(isset($data[$key]))$scope->where($column,$data[$key]);
        if(isset($data['from'],$data['to']))$scope->whereDate('created_at','>=',$data['from'])->whereDate('created_at','<=',$data['to']);
        $canRecovery=$actor->can('read booking')&&$actor->can('view booking report')&&$actor->can('read accounting')
            &&Schema::hasTable('bookings')&&Schema::hasColumns('bookings',['project_id','customer_id','status','cancel_status','cancel_posted_at','deleted_at']);
        $today=now()->toDateString();
        $queryFor=function(string $metric)use($scope,$project,$today,$canRecovery){
            $q=clone $scope;
            switch($metric){
                case 'new':$q->where('follow_status',6)->where(fn($x)=>$x->whereNull('crm_stage')->orWhereNotIn('crm_stage',[SalesPipeline::WON,SalesPipeline::LOST]));break;
                case 'won':$q->where('crm_stage',SalesPipeline::WON);break;
                case 'lost':$q->where('crm_stage',SalesPipeline::LOST);break;
                case 'due':case 'overdue':case 'unscheduled':case 'scheduled':
                    $q->whereIn('follow_status',FollowUpStatus::OPEN)->where(fn($x)=>$x->whereNull('crm_stage')->orWhereNotIn('crm_stage',[SalesPipeline::WON,SalesPipeline::LOST]));
                    if($metric==='unscheduled')$q->whereNull('follow_up');
                    else $q->whereNotNull('follow_up')->whereDate('follow_up',match($metric){'due'=>'=','overdue'=>'<',default=>'>'},$today);
                    break;
                case 'recovery':
                    abort_unless($canRecovery,403);
                    $q->whereIn('leads.id',Booking::query()->where('project_id',$project)->where('status','active')->where('cancel_status','0')->whereNull('cancel_posted_at')->select('customer_id'));
                    break;
            }
            return $q;
        };
        $counts=[];
        foreach(self::METRICS as $key)$counts[$key]=$key==='recovery'&&!$canRecovery?null:$queryFor($key)->count();
        $metric=$data['metric']??'all';$length=(int)($data['length']??25);$total=$counts[$metric];
        abort_if($total===null,403);
        $page=min((int)($data['page']??1),max(1,(int)ceil($total/$length)));
        $rows=$queryFor($metric)->orderByDesc('leads.id')->forPage($page,$length)
            ->with(['users'=>fn($q)=>$q->select('users.id','users.name')->where('users.project_id',$project)->where('users.status_id',1)->whereNull('users.deleted_at')])
            ->get()->map(function(Lead $lead)use($catalog){
                $stage=$lead->crm_stage;
                return ['id'=>(int)$lead->id,'name'=>trim($lead->first_name.' '.$lead->last_name),'employee'=>$lead->users->pluck('name')->join(', '),
                    'business'=>$catalog['business_type'][$lead->crm_business_type]['label']??$lead->crm_business_type,
                    'campaign'=>$catalog['campaign'][$lead->crm_campaign]['label']??$lead->crm_campaign,
                    'source'=>$catalog['source'][$lead->crm_source]['label']??$lead->crm_source,
                    'status'=>\Setting::getCallStatus($lead->follow_status),'stage'=>$catalog['stage'][$stage]['label']??($stage??'Unclassified'),
                    'created_at'=>$lead->created_at?->toDateString(),'follow_up'=>$lead->follow_up,
                    'work_url'=>route('lead.work',['id'=>$lead->id,'status'=>1],false)];
            })->all();
        return compact('counts','options','rows','total','page','length','metric');
    }
}
