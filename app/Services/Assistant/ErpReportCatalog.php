<?php

namespace App\Services\Assistant;

use App\Models\ProjectHeadSubhead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Models\EmployeeProfile;
use Illuminate\Validation\ValidationException;

/**
 * Read-only report actions. The model describes filters by name; only the
 * ERP resolves identities and the existing authorized form runs the report.
 */
final class ErpReportCatalog
{
    public const PARTY_LEDGER = 'show-party-ledger';

    public function __construct(private ErpModuleCatalog $modules) {}

    private const REPORTS = [
        'show-cash-book'=>['Cash Book','finance.reports.show_ledger','funding_account'],
        'show-bank-book'=>['Bank Book','finance.reports.bank_book','funding_account'],
        'show-trial-balance'=>['Trial Balance','finance.reports.trial_balance',null],
        'show-employee-attendance'=>['Employee Attendance','attendance.index',null],
    ];

    public function actionForModule(string $module): ?string
    {
        if ($module==='finance.reports.details_index') return self::PARTY_LEDGER;
        foreach(self::REPORTS as $key=>$report) if($report[1]===$module) return $key;
        return null;
    }

    public function modelLabels(): array
    {
        $labels=[self::PARTY_LEDGER => [
            'label'=>'Show filtered Party Ledger report (read only)',
            'fields'=>[
                'subaccount'=>['label'=>'Exact subaccount name spoken by user','type'=>'text','required'=>true],
                'head'=>['label'=>'Exact head account name, only if specified','type'=>'text'],
                'period'=>['label'=>'current_month, month_to_date, previous_month, today, or custom','type'=>'text'],
                'start_date'=>['label'=>'Explicit From Date YYYY-MM-DD','type'=>'date'],
                'end_date'=>['label'=>'Explicit To Date YYYY-MM-DD','type'=>'date'],
            ],
        ]];
        foreach(self::REPORTS as $key=>[$label,$module,$required]) {
            $fields=array_intersect_key($labels[self::PARTY_LEDGER]['fields'],array_flip(['period','start_date','end_date']));
            if($required) $fields[$required]=['label'=>'Exact displayed funding account name, or explicit all accounts','type'=>'text','required'=>true];
            if($key==='show-employee-attendance') $fields['employee']=['label'=>'Exact employee display name or employee code, only if specified','type'=>'text'];
            $labels[$key]=['label'=>'Show filtered '.$label.' (read only)','fields'=>$fields];
        }
        return $labels;
    }

    public function accepts(string $key): bool
    {
        return $key === self::PARTY_LEDGER || isset(self::REPORTS[$key]);
    }

    public function validateFields(array $fields,string $key=self::PARTY_LEDGER): array
    {
        abort_unless($this->accepts($key),422,'This report action is not supported.');
        $allowed=array_keys($this->modelLabels()[$key]['fields']);
        $validated = validator(['fields'=>$fields],[
            'fields'=>['array:'.implode(',',$allowed)],
            'fields.funding_account'=>['nullable','string','max:255'],
            'fields.employee'=>['nullable','string','max:255'],
            'fields.subaccount'=>['nullable','string','max:255'],
            'fields.head'=>['nullable','string','max:255'],
            'fields.period'=>['nullable','in:current_month,month_to_date,previous_month,today,custom'],
            'fields.start_date'=>['nullable','date_format:Y-m-d'],
            'fields.end_date'=>['nullable','date_format:Y-m-d'],
        ])->validate()['fields']??[];
        $validated=array_filter($validated,fn($v)=>$v!==null && trim($v)!=='');
        return array_map('trim',$validated);
    }

    public function pendingFields(array $fields,string $key=self::PARTY_LEDGER): array
    {
        $missing=[];
        if ($key===self::PARTY_LEDGER&&!isset($fields['subaccount'])) $missing[]='subaccount name';
        if (in_array($key,['show-cash-book','show-bank-book'],true)&&!isset($fields['funding_account'])) $missing[]='funding account name or explicit all accounts';
        if ((!isset($fields['period'])||$fields['period']==='custom')
            && (!isset($fields['start_date'])||!isset($fields['end_date']))) $missing[]='report date range';
        return $missing;
    }

    public function merge(array $previous,array $fields,string $key=self::PARTY_LEDGER): array
    {
        $fields=$this->validateFields($fields,$key);
        if (isset($fields['period']) && $fields['period']!=='custom') {
            unset($previous['start_date'],$previous['end_date']);
        } elseif (isset($fields['start_date']) || isset($fields['end_date'])) {
            $fields['period']='custom';
        }
        // A genuinely new subaccount may belong to a different head.
        if (isset($fields['subaccount']) && self::normal($fields['subaccount'])!==self::normal($previous['subaccount']??'')
            && !isset($fields['head'])) unset($previous['head']);
        return array_replace($previous,$fields);
    }

    public function resolve(User $actor,int $project,string $key,array $fields): array
    {
        abort_unless($this->accepts($key),422,'This report action is not supported.');
        if($key!==self::PARTY_LEDGER) return $this->resolveOther($actor,$project,$key,$fields);
        $destination=$this->modules->resolve($actor,$project,'finance.reports.details_index');
        // Distinct GET and POST route names: verify the actual report POST too.
        $post=Route::getRoutes()->getByName('finance.reports.details_show');
        abort_unless($post,403,'Party Ledger report is not available.');
        $url=route('finance.reports.details_show',[],false);
        $this->modules->authorizeActionRoute($actor,$post,$url,'view Party Ledger');
        $fields=$this->validateFields($fields);
        $plan=[
            'intent'=>'module_report','page'=>'module','operation'=>'module_report',
            'action_key'=>$key,'url'=>$destination['url'],'submit_url'=>$url,
            'project'=>$project,'navigate'=>false,'ready'=>false,'fields'=>$fields,
            'missing'=>[],'message'=>'',
        ];
        [$from,$to]=$this->dates($fields);
        $plan['missing']=$this->pendingFields($fields);
        if ($plan['missing']) {
            $plan['message']='Please provide the '.implode(' and ',$plan['missing']).' for the Party Ledger. No report was run.';
            return $plan;
        }

        // Use the same project account mappings displayed by the actual report.
        // A repeated mapping under the same pair is one filter; distinct pairs
        // with the same visible name are ambiguous and must never be guessed.
        $matches=ProjectHeadSubhead::query()->where('project_id',$project)
            ->with(['headAccounting','subheadAccounting'])->get()
            ->filter(fn($mapping)=>$mapping->headAccounting && $mapping->subheadAccounting
                && self::normal($mapping->subheadAccounting->name)===self::normal($fields['subaccount'])
                && (!isset($fields['head'])||self::normal($mapping->headAccounting->name)===self::normal($fields['head'])))
            ->unique(fn($mapping)=>$mapping->head_accounting_id.':'.$mapping->subhead_accounting_id)->values();
        if ($matches->isEmpty()) {
            $plan['missing']=['subaccount name'];
            $plan['message']='No matching subaccount was found in the selected project. Please check its name or head account. No report was run.';
            return $plan;
        }
        if ($matches->count()!==1) {
            $heads=$matches->map(fn($m)=>$m->headAccounting->name)->unique()->take(8)->implode(', ');
            $plan['missing']=['exact head/subaccount'];
            $plan['message']='More than one account matches. Please specify the exact head and subaccount (matching heads: '.$heads.'). No report was run.';
            return $plan;
        }
        $mapping=$matches->first();
        $filters=[
            'head_id'=>(string)$mapping->head_accounting_id,
            'subaccount_id'=>(string)$mapping->subhead_accounting_id,
            'head'=>$mapping->headAccounting->name,
            'subaccount'=>$mapping->subheadAccounting->name,
            'from'=>$from->format('d-m-Y'),
            'to'=>$to->format('d-m-Y'),
        ];
        return array_replace($plan,[
            'navigate'=>true,'ready'=>true,'filters'=>$filters,
            'message'=>'Preparing Party Ledger for '.$filters['subaccount'].' ('.$filters['head'].') from '.$filters['from'].' to '.$filters['to'].'.',
        ]);
    }

    private function dates(array $fields): array
    {
        $today=CarbonImmutable::today('Asia/Karachi');
        [$from,$to]=match($fields['period']??'custom'){
            'current_month'=>[$today->startOfMonth(),$today->endOfMonth()],
            'month_to_date'=>[$today->startOfMonth(),$today],
            'previous_month'=>[$today->subMonthNoOverflow()->startOfMonth(),$today->subMonthNoOverflow()->endOfMonth()],
            'today'=>[$today,$today],
            default=>[
                isset($fields['start_date'])?CarbonImmutable::createFromFormat('!Y-m-d',$fields['start_date'],'Asia/Karachi'):null,
                isset($fields['end_date'])?CarbonImmutable::createFromFormat('!Y-m-d',$fields['end_date'],'Asia/Karachi'):null,
            ],
        };
        if (!$from||!$to) return [null,null];
        if ($from->gt($to)) throw ValidationException::withMessages(['fields.end_date'=>'To Date must not be before From Date.']);
        if (($fields['period']??'custom')!=='custom'
            && ((isset($fields['start_date'])&&$fields['start_date']!==$from->toDateString())
                || (isset($fields['end_date'])&&$fields['end_date']!==$to->toDateString()))) {
            throw ValidationException::withMessages(['fields.period'=>'The supplied dates conflict with the requested period. Please clarify the report date range.']);
        }

        return [$from,$to];
    }

    private function resolveOther(User $actor,int $project,string $key,array $fields): array
    {
        [$label,$module]=self::REPORTS[$key];
        $destination=$this->modules->resolve($actor,$project,$module);
        $fields=$this->validateFields($fields,$key);
        $plan=['intent'=>'module_report','page'=>'module','operation'=>'module_report','action_key'=>$key,
            'url'=>$destination['url'],'project'=>$project,'navigate'=>false,'ready'=>false,'fields'=>$fields,
            'missing'=>$this->pendingFields($fields,$key),'message'=>''];
        $funding=in_array($key,['show-cash-book','show-bank-book'],true);
        if($funding) {
            $post=Route::getRoutes()->getByName('fetch-data-url');
            abort_unless($post,403,'You do not have permission to view '.$label.'.');
            $this->modules->authorizeActionRoute($actor,$post,route('fetch-data-url',[],false),'view '.$label);
        }
        if($plan['missing']) return array_replace($plan,['message'=>'Please provide the '.implode(' and ',$plan['missing']).' for '.$label.'. No report was run.']);
        [$from,$to]=$this->dates($fields);
        $filters=['from'=>$from->toDateString(),'to'=>$to->toDateString()];
        $query=[];
        if($funding) {
            $query=['start_date'=>$filters['from'],'end_date'=>$filters['to'],'funding_account_id'=>''];
            if(self::normal($fields['funding_account'])!=='all accounts') {
                $accounts=DB::table($key==='show-bank-book'?'project_bank_accounts':'project_cash_accounts')
                    ->where('project_id',$project)->get(['account_mapping_id','display_title'])
                    ->filter(fn($a)=>self::normal($a->display_title)===self::normal($fields['funding_account']))
                    ->unique('account_mapping_id')->values();
                if($accounts->count()!==1) return array_replace($plan,['missing'=>['exact funding account name'],
                    'message'=>'No unique matching funding account exists in the selected project. Please provide its exact displayed name. No report was run.']);
                $query['funding_account_id']=(string)$accounts->first()->account_mapping_id;
                $filters['funding_account']=$accounts->first()->display_title;
            } else $filters['funding_account']='All accounts';
            $filters['funding_account_id']=$query['funding_account_id']??'';
            $plan['submit_url']=route('fetch-data-url',[],false);
        } elseif($key==='show-employee-attendance') {
            $query=$filters+['employee_profile_id'=>'','employee_choices'=>'','user_id'=>''];
            if(isset($fields['employee'])) {
                $manage=$actor->hasAnyRole(['admin','superadmin']);
                $employees=EmployeeProfile::query()->where('project_id',$project)->where('is_active',true)
                    ->when(!$manage,fn($q)=>$q->where('user_id',$actor->id))->with('user:id,name')->get()
                    ->filter(fn($e)=>in_array(self::normal($fields['employee']),[self::normal($e->displayName()),self::normal($e->employee_code??'')],true))->values();
                if($employees->count()!==1) return array_replace($plan,['missing'=>['exact employee name or code'],
                    'message'=>'No unique matching employee is available in your authorized attendance scope. No report was run.']);
                // The non-manager's existing controller ignores employee filters and shows self only.
                if($manage) $query['employee_profile_id']=(string)$employees->first()->id;
                $filters['employee']=$employees->first()->displayName();
            }
        } else {
            $plan['submit_url']=route('finance.reports.trial_balance.show',[],false);
        }
        if($query) $plan['url'].=(str_contains($plan['url'],'?')?'&':'?').http_build_query($query,'','&',PHP_QUERY_RFC3986);
        return array_replace($plan,['navigate'=>true,'ready'=>true,'filters'=>$filters,'message'=>'Opening '.$label.' from '.$filters['from'].' to '.$filters['to'].'.']);
    }

    private static function normal(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u',' ',trim($text))??trim($text));
    }
}
