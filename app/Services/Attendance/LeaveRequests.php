<?php
namespace App\Services\Attendance;
use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Services\Communication\ErpApprovalNotifications;
use App\Services\Communication\LeadApprovalNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Dedicated typed pending update, never a generic table mutation. */
final class LeaveRequests
{
    public const TYPE='employee_leave_request';
    public static function canRead(User $actor,int $project):bool
    {return LeadApprovalNotifications::projectAccess($actor,$project)&&($actor->can('read attendance')||($actor->can('request employee leave')&&self::ownProfile($actor,$project)!==null));}
    public static function canApprove(User $actor,int $project):bool
    {return LeadApprovalNotifications::projectAccess($actor,$project)&&$actor->can('read attendance')&&$actor->can('update attendance');}
    public static function ownProfile(User $actor,int $project):?EmployeeProfile
    {return EmployeeProfile::where('project_id',$project)->where('is_active',1)->where('user_id',$actor->id)->first();}
    public static function query(int $project)
    {return PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project);}
    /** Restrict typed requests to actual same-project employee identity. */
    public static function source(PendingUpdate $row,int $project):?array
    {
        $d=$row->new_values;
        if(!is_array($d)||($d['project_id']??null)!==$project||!isset($d['profile_id'],$d['from'],$d['to'],$d['kind']))return null;
        if(!in_array($d['kind'],['full_day','half_day','short_leave'],true))return null;
        $profile=EmployeeProfile::where('project_id',$project)->whereKey($d['profile_id'])->first();
        if(!$profile || (int)$profile->user_id!==(int)$row->submitted_by)return null;
        return $d;
    }
    public static function overlaps(int $project,string $from,string $to):Collection
    {
        if(!Schema::hasTable('pending_updates'))return collect();
        return self::query($project)->whereIn('status',['pending','approved'])
            ->where('new_values->from','<=',$to)->where('new_values->to','>=',$from)->get()
            ->filter(fn($row)=>self::source($row,$project)!==null)->values();
    }
    public static function approvedOn(Collection $rows,int $profile,string $date,?string $kind=null):?PendingUpdate
    {
        return $rows->first(fn($r)=>$r->status==='approved'&&(int)$r->new_values['profile_id']===$profile
            &&$r->new_values['from']<=$date&&$r->new_values['to']>=$date&&($kind===null||$r->new_values['kind']===$kind));
    }
    private static function assertMonthOpen(int $project,string $from,string $to):void
    {
        if(Schema::hasTable('employee_payroll_runs')&&DB::table('employee_payroll_runs')->where('project_id',$project)
            ->whereBetween('payroll_month',[substr($from,0,7),substr($to,0,7)])->where('status','approved')->exists())
            throw ValidationException::withMessages(['from'=>'This leave range includes an approved salary month. Historical payroll cannot be changed.']);
    }
    public static function submit(User $actor,int $project,array $data):int
    {
        abort_unless(self::canRead($actor,$project),403);
        return DB::transaction(function()use($actor,$project,$data){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $profile=self::ownProfile($actor,$project);abort_unless($profile,403,'An active linked employee profile is required.');
            $from=$data['from'];$to=$data['to'];
            $days=CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
            if($days<0||$days>30||($data['kind']!=='full_day'&&$days!==0))throw ValidationException::withMessages(['to'=>'Select up to 31 days; partial leave must be for one date.']);
            if($profile->joining_date&&$from<$profile->joining_date->toDateString())throw ValidationException::withMessages(['from'=>'Leave cannot precede joining date.']);
            self::assertMonthOpen($project,$from,$to);
            $overlap=self::query($project)->whereIn('status',['pending','approved'])->where('new_values->profile_id',(int)$profile->id)
                ->where('new_values->from','<=',$to)->where('new_values->to','>=',$from)->exists();
            if($overlap)throw ValidationException::withMessages(['from'=>'A pending or approved leave request overlaps these dates.']);
            $row=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'old_values'=>[],
                'new_values'=>['project_id'=>$project,'profile_id'=>(int)$profile->id,'from'=>$from,'to'=>$to,'kind'=>$data['kind'],'reason'=>$data['reason']],
                'status'=>'pending','submitted_by'=>$actor->id]);
            app(ErpApprovalNotifications::class)->recorded('leave',$project,(int)$row->id,'pending');
            return (int)$row->id;
        },3);
    }
    public static function decide(User $actor,int $project,int $id,string $decision,string $reason):void
    {
        abort_unless(self::canApprove($actor,$project),403);
        abort_unless(in_array($decision,['approved','rejected'],true),422);
        DB::transaction(function()use($actor,$project,$id,$decision,$reason){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $row=self::query($project)->whereKey($id)->lockForUpdate()->firstOrFail();
            $d=self::source($row,$project);abort_unless($d&&$row->status==='pending',409,'Leave request is no longer pending or has inconsistent evidence.');
            abort_if((int)$actor->id===(int)$row->submitted_by,403,'Your own leave requires a different approver.');
            if($decision==='approved'){
                self::assertMonthOpen($project,$d['from'],$d['to']);
                $profile=EmployeeProfile::where('project_id',$project)->whereKey($d['profile_id'])->where('is_active',1)->first();
                abort_unless($profile,409,'Employee is no longer active in this project.');
            }
            $row->status=$decision;$row->approved_by=$actor->id;$row->remarks=$reason;$row->save();
            // Full-day leave is approved evidence, but never overwrite reviewed
            // days or machine punches. Partial leave still needs actual attendance.
            if($decision==='approved'&&$d['kind']==='full_day'&&Schema::hasTable('employee_attendance_records')){
                $records=EmployeeAttendanceRecord::where('project_id',$project)->where('employee_profile_id',$d['profile_id'])
                    ->whereBetween('work_date',[$d['from'],$d['to']])->whereDate('work_date','<',now()->toDateString())
                    ->where('status','unreviewed')->whereNull('reviewed_at')->whereNull('punch_in')->whereNull('punch_out')
                    ->lockForUpdate()->get();
                foreach($records as $record){
                    // A machine punch might have been imported after preparation.
                    $day=$record->work_date->toDateString();
                    $punch=\App\Models\Punch::where('project_id',$project)->whereDate('punch_in',$day)->where(fn($q)=>$q
                        ->where('employee_profile_id',$d['profile_id'])->orWhere(fn($q)=>$q->whereNull('employee_profile_id')->where('user_id',$row->submitted_by)))->exists();
                    if($punch)continue;
                    $old=$record->only(['status','reviewed_by','reviewed_at']);
                    $record->fill(['status'=>'leave','reviewed_by'=>$actor->id,'reviewed_at'=>now(),'review_reason'=>'Approved leave request #'.$id])->save();
                    DB::table('employee_attendance_audits')->insert(['project_id'=>$project,'employee_attendance_record_id'=>$record->id,
                        'action'=>'leave_approved','old_values'=>json_encode($old,JSON_THROW_ON_ERROR),
                        'new_values'=>json_encode(['status'=>'leave','leave_request_id'=>$id,'reviewed_by'=>$actor->id],JSON_THROW_ON_ERROR),
                        'reason'=>'Approved leave request #'.$id,'actor_id'=>$actor->id,'created_at'=>now()]);
                }
            }
            app(ErpApprovalNotifications::class)->recorded('leave',$project,$id,$decision);
            DB::afterCommit(fn()=>app(\App\Services\Communication\NotificationRealtime::class)->erpChanged($project,'read payroll'));
        },3);
    }
}
