<?php
namespace App\Services\Attendance;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Effective-date versions in existing protected settings; never rewrite historical terms. */
final class ProjectPayrollPolicy
{
    public const TYPE='project_payroll_policy';
    public const PREFIX='employee.payroll.policy.';
    public static function versions(int $project): Collection
    {
        if($project<1||!Schema::hasTable('settings'))return collect();
        $prefix=self::PREFIX.$project.'.';
        return Setting::where('key','like',$prefix.'%')->orderBy('key')->get()->map(function($record)use($prefix,$project){
            $date=substr($record->key,strlen($prefix));$p=json_decode($record->value,true);
            if($record->type!==self::TYPE||!is_array($p)||($p['project_id']??null)!==$project||($p['effective_from']??null)!==$date
                ||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!is_bool($p['auto_prepare']??null)||!is_int($p['actor_id']??null)||$p['actor_id']<1
                ||!in_array($p['absence_method']??null,['employee','fixed','daily_salary'],true))
                throw new \DomainException('Project payroll policy requires administrative review.');
            foreach(['late'=>['none','fixed','per_minute'],'early'=>['none','fixed','per_minute'],'task'=>['none','fixed']] as $k=>$methods)
                if(!self::validFine($p[$k]??null,$methods))throw new \DomainException('Project payroll fine policy requires administrative review.');
            if(!self::validFine($p['absence']??null,['none','fixed']))throw new \DomainException('Project absence deduction requires administrative review.');
            return $p+['id'=>(int)$record->id];
        })->values();
    }
    private static function validFine(mixed $f,array $methods):bool
    {return is_array($f)&&in_array($f['method']??null,$methods,true)&&is_string($f['amount']??null)&&preg_match('/^\d{1,8}\.\d{2}$/D',$f['amount'])&&($f['method']==='none'?$f['amount']==='0.00':$f['amount']!=='0.00');}
    public static function effective(Collection $versions,string $date):?array
    {return $versions->last(fn($p)=>$p['effective_from']<=$date);}
    public static function create(int $project,int $actor,array $data):array
    {
        $date=$data['effective_from'];
        return DB::transaction(function()use($project,$actor,$data,$date){
            DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            $key=self::PREFIX.$project.'.'.$date;
            if(Setting::withTrashed()->where('key',$key)->exists()||(self::versions($project)->last()['effective_from']??'') >= $date)
                throw ValidationException::withMessages(['effective_from'=>'Choose a date after the latest policy version.']);
            abort_if($date<now()->toDateString(),422,'Payroll rules cannot be backdated.');
            $p=['project_id'=>$project,'effective_from'=>$date,'auto_prepare'=>(bool)$data['auto_prepare'],'actor_id'=>$actor,'reason'=>$data['reason'],
                'absence_method'=>$data['absence_method']];
            foreach(['late'=>['none','fixed','per_minute'],'early'=>['none','fixed','per_minute'],'task'=>['none','fixed'],'absence'=>['none','fixed']]as $k=>$methods){
                $m=$k==='absence'?($data['absence_method']==='fixed'?'fixed':'none'):$data[$k.'_method'];$a=(string)($data[$k.'_amount']??'0');
                if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$a))throw ValidationException::withMessages([$k.'_amount'=>'Enter a valid amount.']);
                [$whole,$fraction]=array_pad(explode('.',$a,2),2,'');
                $p[$k]=['method'=>$m,'amount'=>$m==='none'?'0.00':((int)$whole).'.'.str_pad($fraction,2,'0')];
                if(!self::validFine($p[$k],$methods))throw ValidationException::withMessages([$k.'_amount'=>'Choose a positive fine amount or another method.']);
            }
            $record=Setting::create(['key'=>$key,'name'=>'Project Payroll Policy','type'=>self::TYPE,'category'=>'information','value'=>json_encode($p,JSON_THROW_ON_ERROR)]);
            return $p+['id'=>(int)$record->id];
        },3);
    }
}
