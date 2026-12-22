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
            'filters'=>'nullable|json|max:12000','sort'=>'nullable|string|max:30','dir'=>'nullable|in:asc,desc',
            'choice'=>'nullable|string|max:30','search'=>'nullable|string|max:120','choice_page'=>'nullable|integer|min:1|max:100000',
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
        $now=now();$today=$now->toDateString();
        $queryFor=function(string $metric)use($scope,$project,$today,$now,$canRecovery){
            $q=clone $scope;
            switch($metric){
                case 'new':$q->where('follow_status',6)->where(fn($x)=>$x->whereNull('crm_stage')->orWhereNotIn('crm_stage',[SalesPipeline::WON,SalesPipeline::LOST]));break;
                case 'won':$q->where('crm_stage',SalesPipeline::WON);break;
                case 'lost':$q->where('crm_stage',SalesPipeline::LOST);break;
                case 'due':case 'overdue':case 'unscheduled':case 'scheduled':
                    $q->whereIn('follow_status',FollowUpStatus::OPEN)->where(fn($x)=>$x->whereNull('crm_stage')->orWhereNotIn('crm_stage',[SalesPipeline::WON,SalesPipeline::LOST]));
                    if($metric==='unscheduled')$q->whereNull('follow_up');
                    elseif($metric==='overdue')$q->whereNotNull('follow_up')->where('follow_up','<',$now);
                    elseif($metric==='due')$q->whereNotNull('follow_up')->whereDate('follow_up',$today)->where('follow_up','>=',$now);
                    else $q->whereNotNull('follow_up')->whereDate('follow_up','>',$today);
                    break;
                case 'recovery':
                    abort_unless($canRecovery,403);
                    $q->whereIn('leads.id',Booking::query()->where('project_id',$project)->where('status','active')->where('cancel_status','0')->whereNull('cancel_posted_at')->select('customer_id'));
                    break;
            }
            return $q;
        };
        $choiceKeys=['name','employee','department','business','campaign','source','status','stage'];
        $dateKeys=['created_at','follow_up'];
        $keys=array_merge(['id'],$choiceKeys,$dateKeys);
        $filters=json_decode($data['filters']??'{}',true);
        $rules=['filters'=>'array:'.implode(',',$keys)];
        foreach($keys as $key){
            if(in_array($key,$choiceKeys,true)){
                $rules["filters.$key"]='array:exclude,values';
                $rules["filters.$key.exclude"]="required_with:filters.$key|boolean";
                $rules["filters.$key.values"]="present_with:filters.$key|array|max:100";
                $rules["filters.$key.values.*"]='string|max:255';
            }elseif(in_array($key,$dateKeys,true)){
                $rules["filters.$key"]='array:from,to';
                $rules["filters.$key.from"]='nullable|date_format:Y-m-d';
                $rules["filters.$key.to"]='nullable|date_format:Y-m-d';
            }else $rules["filters.$key"]='string|max:120';
        }
        $filters=validator(['filters'=>$filters],$rules)->validate()['filters'];
        foreach($filters as $key=>$filter){
            if(in_array($key,$choiceKeys,true)&&(!array_key_exists('exclude',$filter)||!array_key_exists('values',$filter)))
                throw \Illuminate\Validation\ValidationException::withMessages(['filters'=>'Invalid choice filter.']);
        }
        $sort=$data['sort']??'id';$dir=$data['dir']??'desc';
        abort_unless(in_array($sort,$keys,true),422);
        $metric=$data['metric']??'all';$length=(int)($data['length']??25);
        abort_if($metric==='recovery'&&!$canRecovery,403);
        $projectRows=function($query)use($project,$catalog){
            return $query->with(['users'=>fn($q)=>$q->select('users.id','users.name','users.department')->where('users.project_id',$project)->where('users.status_id',1)->whereNull('users.deleted_at')])
                ->lazyById(500,'leads.id','id')->map(function(Lead $lead)use($catalog){
                    $stage=$lead->crm_stage;
                    $employee=$lead->users->pluck('name')->map(fn($v)=>(string)$v)->values()->all();
                    $department=$lead->users->pluck('department')->filter(fn($v)=>$v!==null&&$v!=='')->map(fn($v)=>(string)$v)->unique()->values()->all();
                    return ['id'=>(int)$lead->id,'name'=>trim($lead->first_name.' '.$lead->last_name),
                        'employee'=>implode(', ',$employee),'department'=>implode(', ',$department),
                        'business'=>$catalog['business_type'][$lead->crm_business_type]['label']??$lead->crm_business_type,
                        'campaign'=>$catalog['campaign'][$lead->crm_campaign]['label']??$lead->crm_campaign,
                        'source'=>$catalog['source'][$lead->crm_source]['label']??$lead->crm_source,
                        'status'=>\Setting::getCallStatus($lead->follow_status),'stage'=>$catalog['stage'][$stage]['label']??($stage??'Unclassified'),
                        'created_at'=>$lead->created_at?->toDateString(),'follow_up'=>$lead->follow_up,
                        '_employee'=>$employee?:[''],'_department'=>$department?:[''],
                        'work_url'=>route('lead.work',['id'=>$lead->id,'status'=>1],false)];
                });
        };
        $valuesFor=fn($row,$key)=>in_array($key,['employee','department'],true)?$row['_'.$key]:[(string)($row[$key]??'')];
        if(isset($data['choice'])){
            $key=$data['choice'];abort_unless(in_array($key,$choiceKeys,true),422);
            $search=mb_strtolower($data['search']??'');$values=[];
            foreach($projectRows(clone $scope) as $row)foreach($valuesFor($row,$key) as $value){
                if(str_contains(mb_strtolower($value),$search))$values[$value]=true;
            }
            $values=array_map('strval',array_keys($values));usort($values,fn($a,$b)=>strnatcasecmp($a,$b)?:strcmp($a,$b));
            $offset=((int)($data['choice_page']??1)-1)*100;
            return ['values'=>array_slice($values,$offset,100),'more'=>count($values)>$offset+100];
        }
        // Filter the full authorized cohort, never just the displayed page.
        // Multi-assignment choices match individual visible names/departments.
        if($filters){
            $ids=[];
            foreach($projectRows(clone $scope) as $row){
                foreach($filters as $key=>$filter){
                    if(in_array($key,$choiceKeys,true)){
                        $hit=count(array_intersect($valuesFor($row,$key),$filter['values']))>0;
                        if($hit===(bool)$filter['exclude'])continue 2;
                    }elseif(in_array($key,$dateKeys,true)){
                        $date=substr((string)($row[$key]??''),0,10);
                        if((!empty($filter['from'])&&($date===''||$date<$filter['from']))||(!empty($filter['to'])&&($date===''||$date>$filter['to'])))continue 2;
                    }elseif(!str_contains((string)$row[$key],$filter))continue 2;
                }
                $ids[]=$row['id'];
            }
            $scope->whereIntegerInRaw('leads.id',$ids);
        }
        $counts=[];
        foreach(self::METRICS as $key)$counts[$key]=$key==='recovery'&&!$canRecovery?null:$queryFor($key)->count();
        $total=$counts[$metric];$page=min((int)($data['page']??1),max(1,(int)ceil($total/$length)));
        if($sort==='id'){
            $ids=$queryFor($metric)->orderBy('leads.id',$dir)->forPage($page,$length)->pluck('leads.id')->all();
            $rows=$projectRows((clone $scope)->whereIntegerInRaw('leads.id',$ids))->all();
            usort($rows,fn($a,$b)=>($dir==='asc'?1:-1)*($a['id']<=>$b['id']));
        }else{
            $rows=$projectRows($queryFor($metric))->all();
            usort($rows,fn($a,$b)=>($dir==='asc'?1:-1)*(strnatcasecmp((string)($a[$sort]??''),(string)($b[$sort]??''))?:($a['id']<=>$b['id'])));
            $rows=array_slice($rows,($page-1)*$length,$length);
        }
        $rows=array_map(function($row){unset($row['_employee'],$row['_department']);return $row;},$rows);
        return compact('counts','rows','total','page','length','metric');
    }
}
