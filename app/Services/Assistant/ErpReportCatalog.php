<?php

namespace App\Services\Assistant;

use App\Models\ProjectHeadSubhead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Read-only report actions. The model describes filters by name; only the
 * ERP resolves identities and the existing authorized form runs the report.
 */
final class ErpReportCatalog
{
    public const PARTY_LEDGER = 'show-party-ledger';

    public function __construct(private ErpModuleCatalog $modules) {}

    public function modelLabels(): array
    {
        return [self::PARTY_LEDGER => [
            'label'=>'Show filtered Party Ledger report (read only)',
            'fields'=>[
                'subaccount'=>['label'=>'Exact subaccount name spoken by user','type'=>'text','required'=>true],
                'head'=>['label'=>'Exact head account name, only if specified','type'=>'text'],
                'period'=>['label'=>'current_month, month_to_date, previous_month, today, or custom','type'=>'text'],
                'start_date'=>['label'=>'Explicit From Date YYYY-MM-DD','type'=>'date'],
                'end_date'=>['label'=>'Explicit To Date YYYY-MM-DD','type'=>'date'],
            ],
        ]];
    }

    public function accepts(string $key): bool
    {
        return $key === self::PARTY_LEDGER;
    }

    public function validateFields(array $fields): array
    {
        $validated = validator(['fields'=>$fields],[
            'fields'=>['array:subaccount,head,period,start_date,end_date'],
            'fields.subaccount'=>['nullable','string','max:255'],
            'fields.head'=>['nullable','string','max:255'],
            'fields.period'=>['nullable','in:current_month,month_to_date,previous_month,today,custom'],
            'fields.start_date'=>['nullable','date_format:Y-m-d'],
            'fields.end_date'=>['nullable','date_format:Y-m-d'],
        ])->validate()['fields']??[];
        $validated=array_filter($validated,fn($v)=>$v!==null && trim($v)!=='');
        return array_map('trim',$validated);
    }

    public function pendingFields(array $fields): array
    {
        $missing=[];
        if (!isset($fields['subaccount'])) $missing[]='subaccount name';
        if ((!isset($fields['period'])||$fields['period']==='custom')
            && (!isset($fields['start_date'])||!isset($fields['end_date']))) $missing[]='report date range';
        return $missing;
    }

    public function merge(array $previous,array $fields): array
    {
        $fields=$this->validateFields($fields);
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
        if (!$from||!$to) $plan['missing'][]='report date range';
        if (!isset($fields['subaccount'])) $plan['missing'][]='subaccount name';
        if ($plan['missing']) {
            $plan['message']='Please provide the '.implode(' and ',$plan['missing']).' for the Party Ledger. No report was run.';
            return $plan;
        }
        if ($from->gt($to)) throw ValidationException::withMessages(['fields.end_date'=>'To Date must not be before From Date.']);
        if (($fields['period']??'custom')!=='custom'
            && ((isset($fields['start_date'])&&$fields['start_date']!==$from->toDateString())
                || (isset($fields['end_date'])&&$fields['end_date']!==$to->toDateString()))) {
            throw ValidationException::withMessages(['fields.period'=>'The supplied dates conflict with the requested period. Please clarify the report date range.']);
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

    private static function normal(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u',' ',trim($text))??trim($text));
    }
}
