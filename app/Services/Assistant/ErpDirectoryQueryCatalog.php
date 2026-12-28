<?php

namespace App\Services\Assistant;

use App\Models\User;
use App\Repository\Lead\LeadRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Read-only directory actions, using fixed GET filters or existing page controls. */
final class ErpDirectoryQueryCatalog
{
    public function __construct(private ErpModuleCatalog $modules) {}

    private function entries(): array
    {
        return [
            'query-leads'=>['module'=>'crm.lead.index','label'=>'Find CRM leads/customer records by name, phone, status or assignee; no criteria means all; overdue uses Schedule Now','fields'=>[
                'scope'=>'enum:overdue,today,all','name'=>'text','name_search'=>'text','phone'=>'text','assignee'=>'text',
                'status'=>'enum:invalid_number,interested,schedule_later,not_interested,sale_done,new_lead,town_visit,outside_meeting,unknown',
                'from'=>'date','to'=>'date']],
            'query-plots'=>['module'=>'project.plot.index','label'=>'Find available, sold or held plots in the selected project','fields'=>[
                'availability'=>'enum:available,sold,held,all','number'=>'text','type'=>'enum:residential,commercial,others']],
            'query-vouchers'=>['module'=>'finance.daily-vouchers.index','label'=>'Filter Daily Voucher Directory by series, status, number or date','fields'=>[
                'series'=>'enum:CR,DR,CCR,CDR,BOR,BOP','status'=>'enum:Approved,Pending,Posted,Rejected,Inactive','number'=>'text','from'=>'date','to'=>'date']],
            'query-stock-entries'=>['module'=>'stocks.index.entries','label'=>'Find stock entries by item, search or stock movement','fields'=>[
                'flow'=>'enum:IN,OUT','item'=>'text','search'=>'text']],
            'query-stock-bills'=>['module'=>'stocks.index.billing','label'=>'Find stock bills by purchase/sale type, party or search','fields'=>[
                'type'=>'enum:purchase,sale','party'=>'text','search'=>'text']],
            'query-stock-items'=>['module'=>'stocks.index.items','label'=>'Search stock item definitions','fields'=>['search'=>'text']],
            'query-stock-parties'=>['module'=>'stocks.index.parties','label'=>'Find stock suppliers, consumers or sites','fields'=>['search'=>'text','type'=>'enum:Supplier,Consumer,Site']],
            'query-stock-report'=>['module'=>'stocks.index.stock','label'=>'Filter inventory stock report by item and date range','fields'=>['item'=>'text','from'=>'date','to'=>'date']],
            'query-staff'=>['module'=>'staff.index','label'=>'Filter staff directory by exact employee, department, designation or status','fields'=>[
                'employee'=>'text','department'=>'text','designation'=>'text','status'=>'enum:Active,Inactive']],
            'query-crm-insights'=>['module'=>'report.crm-insights.index.staff','label'=>'Show a new CRM operational report with native project and date/employee/monitor/source/priority filters (Employee Overall Summary uses date/employee/monitor as team only)','fields'=>[
                'report'=>'enum:'.implode(',',array_keys(\App\Support\Crm\OperationalReports::REPORTS)),
                'from'=>'date','to'=>'date','employee'=>'text','monitor'=>'text','source'=>'text','priority'=>'text','days'=>'text']],
            'query-task-reports'=>['module'=>'report.employee-tasks.index.performance','label'=>'Show a new employee task report with native project/team, dates, staff, monitor, priority or status','fields'=>[
                'report'=>'enum:'.implode(',',array_keys(\App\Services\Tasks\EmployeeTaskReport::TITLES)),
                'from'=>'date','to'=>'date','employee'=>'text','monitor'=>'text','priority'=>'enum:low,medium,high,urgent',
                'status'=>'enum:new,pending,in_progress,completed,rework,cancelled,overdue',
                'period'=>'enum:day,week,month','group_by'=>'enum:task,employee']],
        ];
    }

    public function modelLabels(): array
    {
        $labels=[];
        foreach($this->entries() as $key=>$entry) {
            $fields=[];
            foreach($entry['fields'] as $name=>$rule) {
                $fields[$name]=['label'=>ucfirst(str_replace('_',' ',$name)).(str_starts_with($rule,'enum:')?' (one of '.substr($rule,5).')':' (only if explicitly requested)'),
                    'type'=>$rule==='date'?'date':'text'];
            }
            $labels[$key]=['label'=>$entry['label'],'fields'=>$fields];
        }
        return $labels;
    }

    public function accepts(string $key): bool { return isset($this->entries()[$key]); }
    public function actionForModule(string $module): ?string
    {
        if (preg_match('/^finance\.daily-vouchers\.index\.(CR|DR|CCR|CDR|BOR|BOP)$/D',$module)) return 'query-vouchers';
        if ($this->operationalReport($module)!==null) return str_starts_with($module,'report.crm-insights.')?'query-crm-insights':'query-task-reports';
        foreach ($this->entries() as $key=>$entry) if ($entry['module']===$module) return $key;
        return null;
    }

    public function operationalReport(string $module): ?string
    {
        foreach ([
            'report.crm-insights.index.'=>\App\Support\Crm\OperationalReports::REPORTS,
            'report.employee-tasks.index.'=>\App\Services\Tasks\EmployeeTaskReport::TITLES,
        ] as $prefix=>$reports) {
            if (str_starts_with($module,$prefix)) {
                $report=substr($module,strlen($prefix));
                return array_key_exists($report,$reports)?$report:null;
            }
        }
        return null;
    }

    private function isOperational(string $key): bool
    {
        return in_array($key,['query-crm-insights','query-task-reports'],true);
    }

    public function pendingFields(string $key,array $fields): array
    {
        if ($this->isOperational($key)) {
            if (!isset($fields['report'])) return ['report name'];
            if (!array_diff_key($fields,['report'=>true])) return ['requested filter'];
            if (isset($fields['from']) xor isset($fields['to'])) return [isset($fields['from'])?'to date':'from date'];
        } elseif (!$fields) return ['requested filter'];
        if ($key==='query-stock-report'&&(isset($fields['from']) xor isset($fields['to'])))
            return [isset($fields['from'])?'to date':'from date'];
        return [];
    }

    public function validateFields(string $key,array $fields): array
    {
        abort_unless($this->accepts($key),422,'Unsupported directory query.');
        $entry=$this->entries()[$key];
        $rules=['fields'=>['array:'.implode(',',array_keys($entry['fields']))]];
        foreach($entry['fields'] as $name=>$rule) {
            $rules['fields.'.$name]=['nullable','string',match(true) {
                $rule==='date'=>'date_format:Y-m-d',
                str_starts_with($rule,'enum:')=>'in:'.substr($rule,5),
                default=>'max:100',
            }];
        }
        $fields=validator(['fields'=>$fields],$rules)->validate()['fields']??[];
        $fields=array_map('trim',array_filter($fields,fn($v)=>$v!==null&&trim($v)!==''));
        if($key==='query-leads'&&isset($fields['name'],$fields['name_search'])) {
            throw ValidationException::withMessages(['fields.name_search'=>'Use either the exact name or a name search, not both.']);
        }
        if ($key==='query-crm-insights' && isset($fields['days'])
            && (!ctype_digit($fields['days']) || (int)$fields['days']<1 || (int)$fields['days']>365)) {
            throw ValidationException::withMessages(['fields.days'=>'Select between 1 and 365 days.']);
        }
        if ($key==='query-crm-insights' && isset($fields['report'],$fields['days']) && $fields['report']!=='untouched') {
            throw ValidationException::withMessages(['fields.days'=>'The untouched lead report supports this inactivity filter.']);
        }
        if ($key==='query-task-reports' && isset($fields['report']) && $fields['report']!=='timesheet'
            && (isset($fields['period']) || isset($fields['group_by']))) {
            throw ValidationException::withMessages(['fields.period'=>'Timesheet is the report with a grouping period.']);
        }
        if(isset($fields['from'],$fields['to'])&&$fields['from']>$fields['to']) {
            throw ValidationException::withMessages(['fields.to'=>'To Date must not be before From Date.']);
        }
        return $fields;
    }

    public function resolve(User $actor,int $project,string $key,array $fields): array
    {
        abort_unless($this->accepts($key),422,'Unsupported directory query.');
        $entry=$this->entries()[$key];
        $fields=$this->validateFields($key,$fields);
        $module=$entry['module'];
        if ($this->isOperational($key) && isset($fields['report'])) {
            $module=($key==='query-crm-insights'?'report.crm-insights.index.':'report.employee-tasks.index.').$fields['report'];
        }
        if($key==='query-vouchers'&&isset($fields['series'])) $module.='.'. $fields['series'];
        $destination=$this->modules->resolve($actor,$project,$module);
        $plan=['intent'=>'module_query','page'=>'module','operation'=>'module_query','action_key'=>$key,
            'url'=>$destination['url'],'project'=>$project,'navigate'=>false,'ready'=>false,
            'fields'=>$fields,'missing'=>[],'browser'=>null,'message'=>''];
        $pending=$this->pendingFields($key,$fields);
        if($pending && $this->isOperational($key)) {
            return array_replace($plan,['missing'=>$pending,'message'=>'Please specify the '.implode(' and ',$pending).'. No report was run.']);
        }
        if(!$fields) {
            return array_replace($plan,['missing'=>['requested filter'],'message'=>'Which '.$destination['label'].' filter should I apply? No directory query was run.']);
        }
        // Require a complete report range to avoid silently using the page's
        // last-30-days default when the user supplied only one boundary.
        if($key==='query-stock-report'&&(isset($fields['from']) xor isset($fields['to']))) {
            return array_replace($plan,['missing'=>[isset($fields['from'])?'to date':'from date'],'message'=>'Please specify both stock report dates.']);
        }
        $query=[];
        $browser=['adapter'=>'url'];
        if($key==='query-leads') {
            $statuses=['invalid_number'=>'Invalid Number','interested'=>'Interested','schedule_later'=>'Schedule Later','not_interested'=>'Not Interested','sale_done'=>'Sale Done','new_lead'=>'New Lead','town_visit'=>'Town Visit','outside_meeting'=>'Outside Meeting','unknown'=>'Unknown'];
            $query['filter']=match($fields['scope']??'all'){'overdue'=>'schedule','today'=>'today',default=>'all'};
            $filters=[];
            if(isset($fields['name']))$filters[1]=['exclude'=>false,'values'=>[$fields['name']]];
            if(isset($fields['name_search'])) {
                // Resolve a name fragment only inside the exact native lead
                // scope. Return native name checkbox labels, never guessed IDs,
                // and never send candidate names back to the model.
                abort_unless((int)auth()->id()===(int)$actor->id,403,'Lead search is restricted to the authorized user.');
                $expression=DB::connection()->getDriverName()==='sqlite'
                    ? "TRIM(COALESCE(leads.first_name, '') || ' ' || COALESCE(leads.last_name, ''))"
                    : "TRIM(CONCAT(COALESCE(leads.first_name, ''), ' ', COALESCE(leads.last_name, '')))";
                $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($fields['name_search'])).'%';
                $labels=LeadRepository::getLeadsListQuery($actor->id,$query['filter'])
                    ->where('leads.project_id',$project)
                    ->whereRaw("LOWER($expression) LIKE ? ESCAPE '!'",[$pattern])
                    ->selectRaw($expression.' AS label')->distinct()->orderBy('label')->limit(61)->pluck('label');
                if($labels->count()>60) return array_replace($plan,['missing'=>['more specific name'],
                    'message'=>'Several leads match. Please give a more specific customer name or phone number.']);
                $filters[1]=['exclude'=>false,'values'=>$labels->map(fn($label)=>(string)$label)->values()->all()];
            }
            if(isset($fields['phone']))$filters[2]=$fields['phone'];
            if(isset($fields['status']))$filters[3]=[$statuses[$fields['status']]];
            if(isset($fields['assignee']))$filters[5]=['exclude'=>false,'values'=>[$fields['assignee']]];
            if($filters)$query['lead_filters']=json_encode((object)$filters,JSON_THROW_ON_ERROR);
            $dates=array_intersect_key($fields,array_flip(['from','to']));
            if($dates)$query['lead_dates']=json_encode((object)[7=>$dates],JSON_THROW_ON_ERROR);
        } elseif($key==='query-plots') {
            $query=array_intersect_key($fields,array_flip(['availability','number','type']));
        } elseif ($this->isOperational($key)) {
            $filters=$this->operationalFilters($actor,$project,$key,$fields);
            if (isset($filters['missing'])) {
                return array_replace($plan,['missing'=>[$filters['missing']],'message'=>'No unique authorized '.$filters['missing'].' matches. Please check the name or filter. No report was run.']);
            }
            $query=$filters;
        } else {
            $browser=['adapter'=>match($key){
                'query-vouchers'=>'voucher','query-staff'=>'staff',default=>'stock',
            },'filters'=>$fields];
        }
        if($query)$plan['url'].=(str_contains($plan['url'],'?')?'&':'?').http_build_query($query,'','&',PHP_QUERY_RFC3986);
        return array_replace($plan,['navigate'=>true,'ready'=>true,'browser'=>$browser,
            'message'=>'Opening '.$destination['label'].' with the requested filters.']);
    }

    private function operationalFilters(User $actor,int $project,string $key,array $fields): array
    {
        // Dates and enum filters are native GET controls. Never accept a model
        // record ID or widen an unresolved name search to the entire project.
        $query=array_intersect_key($fields,array_flip(['from','to','status','period','group_by','days']));
        if (isset($query['from'],$query['to']) && \Carbon\CarbonImmutable::parse($query['from'])->diffInDays(
            \Carbon\CarbonImmutable::parse($query['to']))>366) {
            throw ValidationException::withMessages(['fields.to'=>'Select at most 367 calendar days.']);
        }
        $find=static function (array $options,string $value): int|string|null {
            $needle=mb_strtolower(trim($value)); $matches=[];
            foreach ($options as $id=>$labels) {
                foreach ((array)$labels as $label) {
                    if (mb_strtolower(trim((string)$label))===$needle) { $matches[]=$id; break; }
                }
            }
            return count($matches)===1?$matches[0]:null;
        };
        if ($key==='query-crm-insights') {
            $names=array_intersect_key($fields,array_flip(['employee','monitor','source','priority']));
            if ($names) {
                // The native report service is authoritative for permitted
                // dropdown values, including historical/monitor visibility.
                $day=\Carbon\CarbonImmutable::today('Asia/Karachi')->toDateString();
                $scope=app(\App\Support\Crm\OperationalReports::class)->data($actor,$project,
                    ['report'=>($fields['report']??null)==='overall'?'overall':'status','from'=>$day,'to'=>$day]);
                foreach ($names as $field=>$value) {
                    $options=match($field){
                        'employee'=>$scope['employeeOptions'],'monitor'=>$scope['monitorOptions'],
                        'source'=>$scope['sources'],'priority'=>$scope['priorities'],
                    };
                    if (in_array($field,['source','priority'],true)) {
                        foreach ($options as $id=>&$label) $label=[$id,$label];
                        unset($label);
                    }
                    $resolved=$find($options,$value);
                    if ($resolved===null) return ['missing'=>$field];
                    $query[$field]=$resolved;
                }
            }
        } else {
            if (isset($fields['employee'])) {
                $options=\App\Support\Crm\TaskTeamAccess::staff($actor,$project)
                    ->get(['id','employee_code','name'])->mapWithKeys(fn($p)=>[$p->id=>[$p->name,$p->employee_code,$p->name.' ('.$p->employee_code.')']])->all();
                $id=$find($options,$fields['employee']);
                if ($id===null) return ['missing'=>'employee'];
                $query['employee']=$id;
            }
            if (isset($fields['monitor'])) {
                $options=app(\App\Services\Tasks\EmployeeTaskReport::class)->teams($actor,$project)->map(fn($t)=>$t['name'])->all();
                $id=$find($options,$fields['monitor']);
                if ($id===null) return ['missing'=>'monitor'];
                $query['monitor']=$id;
            }
            if (isset($fields['priority'])) $query['priority']=$fields['priority'];
        }
        return $query;
    }

}
