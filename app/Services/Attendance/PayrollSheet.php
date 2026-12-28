<?php
namespace App\Services\Attendance;

use App\Models\User;
use App\Services\Communication\ErpApprovalNotifications;
use App\Services\Communication\NotificationRealtime;
use App\Services\Finance\DailyVoucherApprovalWorkflow;
use App\Services\Finance\PayrollSalaryJournal;
use App\Services\Finance\VoucherApproverAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Each correction creates a new version; evidence in previous versions stays immutable. */
final class PayrollSheet
{
    public const DEDUCTIONS=['attendance_deductions'=>'Attendance deduction','late_fine'=>'Late fine',
        'early_departure_deduction'=>'Early-departure deduction','task_fine'=>'Task fine','other_deductions'=>'Other deductions'];
    public static function cents(mixed $value):int
    {
        if(!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',(string)$value))throw new \DomainException('Invalid salary amount.');
        [$whole,$fraction]=array_pad(explode('.',(string)$value,2),2,'');
        return (int)$whole*100+(int)str_pad($fraction,2,'0');
    }
    public static function money(int $amount):string
    {
        if($amount<0)throw new \DomainException('Negative salary amounts require review.');
        return intdiv($amount,100).'.'.str_pad((string)($amount%100),2,'0',STR_PAD_LEFT);
    }
    private static function encode(array $data):string
    {return json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    public static function calculationHash(array $row):string
    {
        unset($row['base_calculation_hash'],$row['deduction_review']);
        return hash('sha256',self::encode($row));
    }
    public static function verify(object $run):Collection
    {
        $items=DB::table('employee_payroll_run_items')->where('project_id',$run->project_id)
            ->where('payroll_run_id',$run->id)->orderBy('employee_profile_id')->lockForUpdate()->get();
        abort_if($items->isEmpty()||$items->count()!==(int)$run->employee_count,409,'Salary sheet evidence is incomplete.');
        $rows=collect();$gross=$net=0;
        foreach($items as $item){
            abort_unless(hash_equals((string)$item->source_hash,hash('sha256',(string)$item->snapshot_data)),409,'Salary sheet evidence changed.');
            $row=json_decode($item->snapshot_data,true,512,JSON_THROW_ON_ERROR);
            abort_unless((int)$row['employee_profile_id']===(int)$item->employee_profile_id
                &&(int)$row['gross']===self::cents($item->gross_amount)&&max(0,(int)$row['net'])===self::cents($item->net_amount),409,'Salary sheet values do not match evidence.');
            $gross+=(int)$row['gross'];$net+=max(0,(int)$row['net']);$rows->push($row);
        }
        abort_unless($gross===self::cents($run->gross_total)&&$net===self::cents($run->net_total)
            &&hash_equals((string)$run->snapshot_hash,hash('sha256',self::encode($rows->all()))),409,'Salary sheet integrity check failed.');
        return $rows;
    }
    /** Caller holds the project lock. */
    public static function active(int $project,string $month):?object
    {
        return DB::table('employee_payroll_runs')->where('project_id',$project)->where('payroll_month',$month)
            ->whereIn('status',['pending_approval','approved'])->orderByDesc('run_number')->lockForUpdate()->first();
    }
    public static function reviewable(int $project,int $runId,string $expected):object
    {
        $run=DB::table('employee_payroll_runs')->where('project_id',$project)->where('id',$runId)->lockForUpdate()->firstOrFail();
        abort_if($run->status!=='pending_approval'||!hash_equals((string)$run->snapshot_hash,$expected),409,'Salary sheet changed. Reopen the latest version.');
        $current=self::active($project,$run->payroll_month);
        abort_unless($current&&(int)$current->id===$runId,409,'Only the current salary sheet version may be reviewed.');
        abort_if(DB::table('employee_payroll_runs')->where('project_id',$project)->where('payroll_month',$run->payroll_month)->where('status','approved')->exists(),409,'This payroll month is already approved.');
        return $run;
    }
    /** Persist exact candidate evidence; unresolved rows can be reviewed, never approved. */
    public static function persist(int $project,string $month,Collection $rows,int $actor,string $origin,?object $previous=null,array $review=[]):int
    {
        abort_if($rows->isEmpty(),422,'No salary sheet rows are available.');
        $rows=$rows->map(function(array $row){
            if(!isset($row['base_calculation_hash']))$row['base_calculation_hash']=self::calculationHash($row);
            return $row;
        })->sortBy('employee_profile_id')->values();
        $hash=hash('sha256',self::encode($rows->all()));$time=now();
        $next=(int)DB::table('employee_payroll_runs')->where('project_id',$project)->where('payroll_month',$month)->max('run_number')+1;
        $id=DB::table('employee_payroll_runs')->insertGetId([
            'project_id'=>$project,'payroll_month'=>$month,'run_number'=>$next,'status'=>'pending_approval',
            'employee_count'=>$rows->count(),'gross_total'=>self::money((int)$rows->sum('gross')),
            'net_total'=>self::money((int)$rows->sum(fn($r)=>max(0,(int)$r['net']))),
            'snapshot_hash'=>$hash,'created_by'=>$actor,'created_at'=>$time,'updated_at'=>$time,
        ]);
        foreach($rows as $row){
            $json=self::encode($row);
            DB::table('employee_payroll_run_items')->insert([
                'project_id'=>$project,'payroll_run_id'=>$id,'employee_profile_id'=>$row['employee_profile_id'],
                'gross_amount'=>self::money((int)$row['gross']),'net_amount'=>self::money(max(0,(int)$row['net'])),
                'snapshot_data'=>$json,'source_hash'=>hash('sha256',$json),'created_at'=>$time,
            ]);
        }
        if($previous){
            DB::table('employee_payroll_runs')->where('project_id',$project)->where('payroll_month',$month)
                ->where('status','pending_approval')->where('id','<>',$id)->update(['status'=>'superseded','updated_at'=>$time]);
            DB::table('employee_payroll_run_audits')->insert(['project_id'=>$project,'payroll_run_id'=>$previous->id,
                'action'=>'superseded','details'=>self::encode(['new_run_id'=>$id,'origin'=>$origin]),'actor_id'=>$actor,'created_at'=>$time]);
        }
        $audit=DB::table('employee_payroll_run_audits')->insertGetId([
            'project_id'=>$project,'payroll_run_id'=>$id,'action'=>'snapshot_created',
            'details'=>self::encode(['month'=>$month,'run_number'=>$next,'snapshot_hash'=>$hash,'origin'=>$origin,'previous_run_id'=>$previous?->id,'review'=>$review]),
            'actor_id'=>$actor,'created_at'=>$time,
        ]);
        app(ErpApprovalNotifications::class)->recorded('payroll',$project,(int)$audit);
        return $id;
    }
    public static function rework(int $project,int $runId,int $profileId,string $expected,array $values,string $reason,int $actor):int
    {
        return DB::transaction(function()use($project,$runId,$profileId,$expected,$values,$reason,$actor){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $run=self::reviewable($project,$runId,$expected);$rows=self::verify($run);
            $row=$rows->firstWhere('employee_profile_id',$profileId);
            abort_unless($row,404,'Employee is not part of this salary sheet.');
            abort_unless(isset($row['base_calculation_hash']),409,'Rebuild the legacy pending sheet before deduction review.');
            $old=$new=[];
            foreach(self::DEDUCTIONS as $k=>$label){$old[$k]=(int)($row[$k]??0);$new[$k]=self::cents($values[$k]);}
            if(array_sum($new)>(int)$row['gross'])throw ValidationException::withMessages(['deductions'=>'Deductions exceed gross salary.']);
            if($old===$new)return $runId;
            $rows=$rows->map(function($r)use($profileId,$new,$old,$reason,$actor){
                if((int)$r['employee_profile_id']!==$profileId)return $r;
                foreach($new as $k=>$amount)$r[$k]=$amount;
                $r['net']=(int)$r['gross']-array_sum($new);
                $r['flags']=array_values(array_filter($r['flags'],fn($flag)=>$flag!=='Deductions exceed gross salary.'));
                $r['ready']=$r['flags']===[];
                $r['deduction_review']=['reason'=>$reason,'actor_id'=>$actor,'before'=>$old,'after'=>$new];
                return $r;
            });
            return self::persist($project,$run->payroll_month,$rows,$actor,'deduction_rework',$run,
                ['employee_profile_id'=>$profileId,'before'=>$old,'after'=>$new,'reason'=>$reason]);
        },3);
    }
    public static function canApprove(?User $actor,int $project,?object $run=null):bool
    {
        if(!$actor||(int)$actor->status_id!==1||$actor->deleted_at!==null
            ||(!$actor->hasRole('superadmin')&&(int)$actor->project_id!==$project)
            ||!$actor->can('read payroll')||!$actor->can('approve payroll')
            ||!$actor->can('finance jv view')||!$actor->can('finance jv create')||!$actor->can('finance jv approve'))return false;
        if($run){
            if((int)$run->created_by===(int)$actor->id)return false;
            if(DB::table('employee_payroll_run_audits as a')->join('employee_payroll_runs as r','r.id','=','a.payroll_run_id')
                ->where('a.project_id',$project)->where('r.project_id',$project)->where('r.payroll_month',$run->payroll_month)
                ->where('a.action','snapshot_created')->where('a.actor_id',$actor->id)->exists())return false;
            $policy=app(DailyVoucherApprovalWorkflow::class)->policy($project,'JV');
            if($policy&&!VoucherApproverAccess::mayDecide($actor,$project,(int)$policy->approver_user_id,(int)$run->created_by,'JV'))return false;
        }
        return true;
    }
    public static function approve(int $project,int $runId,string $expected,User $actor,callable $fresh):int
    {
        return DB::transaction(function()use($project,$runId,$expected,$actor,$fresh){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $run=DB::table('employee_payroll_runs')->where('project_id',$project)->where('id',$runId)->lockForUpdate()->firstOrFail();
            abort_unless(self::canApprove($actor,$project,$run),403,'An independent authorized payroll and journal approver is required.');
            if($run->status==='approved'){
                abort_unless(hash_equals((string)$run->snapshot_hash,$expected),409,'Approved salary sheet identity changed.');
                $journal=PayrollSalaryJournal::linkedId($project,$runId);
                abort_unless($journal,409,'This historical approved run has no salary JV. It will not be posted retroactively.');
                PayrollSalaryJournal::verify($project,$run,$journal);
                return $journal;
            }
            $run=self::reviewable($project,$runId,$expected);
            abort_if($run->payroll_month>=now()->format('Y-m'),409,'Only a closed payroll month may be approved.');
            $rows=self::verify($run);$calculated=$fresh($run->payroll_month)->keyBy('employee_profile_id');
            abort_unless($calculated->count()===$rows->count(),409,'Employees or source data changed. Rebuild and review the salary sheet.');
            foreach($rows as $row){
                $original=$calculated->get($row['employee_profile_id']);
                abort_unless($original&&isset($row['base_calculation_hash'])&&hash_equals($row['base_calculation_hash'],self::calculationHash($original)),409,'Attendance or employment terms changed. Rebuild and review the salary sheet.');
                abort_unless($row['ready']&&$row['flags']===[]&&$row['net']>=0,422,'Resolve all payroll review flags before approval.');
                $cuts=array_sum(array_map(fn($key)=>(int)($row[$key]??0),array_keys(self::DEDUCTIONS)));
                abort_unless((int)$row['gross']-(int)$row['net']===$cuts,409,'Salary deduction totals do not reconcile.');
            }
            $journal=PayrollSalaryJournal::post($project,$run,$actor);$time=now();
            DB::table('employee_payroll_runs')->where('project_id',$project)->where('id',$runId)
                ->update(['status'=>'approved','approved_by'=>$actor->id,'approved_at'=>$time,'updated_at'=>$time]);
            DB::table('employee_payroll_runs')->where('project_id',$project)->where('payroll_month',$run->payroll_month)
                ->where('status','pending_approval')->where('id','<>',$runId)->update(['status'=>'superseded','updated_at'=>$time]);
            $audit=DB::table('employee_payroll_run_audits')->insertGetId([
                'project_id'=>$project,'payroll_run_id'=>$runId,'action'=>'approved',
                'details'=>self::encode(['snapshot_hash'=>$run->snapshot_hash,'employee_count'=>$run->employee_count,'journal_voucher_id'=>$journal,'journal_lines_hash'=>PayrollSalaryJournal::linesHash($journal),
                    'gross_cents'=>self::cents($run->gross_total),'net_cents'=>self::cents($run->net_total),'deduction_cents'=>self::cents($run->gross_total)-self::cents($run->net_total)]),
                'actor_id'=>$actor->id,'created_at'=>$time,
            ]);
            app(ErpApprovalNotifications::class)->recorded('payroll',$project,(int)$audit);
            DB::afterCommit(fn()=>app(NotificationRealtime::class)->voucherChanged($project));
            return $journal;
        },3);
    }
}
