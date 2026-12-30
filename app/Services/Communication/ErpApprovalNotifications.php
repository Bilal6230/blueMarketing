<?php

namespace App\Services\Communication;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** Allowlisted, source-backed ERP approval events. Never publish financial details. */
final class ErpApprovalNotifications
{
    public const TYPE='App\\Notifications\\ErpApprovalRecorded';

    public static function source(string $kind,int $project,int $id,?string $event=null): ?array
    {
        if ($kind==='legacy-finance') {
            $pending=DB::table('pending_updates')->where('id',$id)->first();
            if (!$pending || !in_array($event,['pending','approved','rejected'],true)) return null;
            if ($event!=='pending' && $pending->status!==$event) return null;
            $module=LegacyFinanceApprovalAccess::source($pending,$project);
            if (!$module) return null;
            return ['label'=>'Finance change','status'=>$event==='pending'?'submitted':$event,
                'owner'=>(int)$pending->submitted_by,'read'=>'finance directory approve','review'=>'finance directory approve',
                'request'=>$event==='pending','route'=>'approvals.finance.index','module'=>'finance','legacy_module'=>$module];
        }
        if ($kind==='draft' || $kind==='dealer') {
            $audit=\App\Models\BookingEditAudit::query()->where('project_id',$project)->find($id);
            if (!$audit || !DB::table('bookings')->where('project_id',$project)->where('id',$audit->booking_id)->whereNull('deleted_at')->exists()) return null;
            $data=$audit->new_values;
            if ($kind==='draft') {
                if ($audit->operation!=='lifecycle_transition') return null;
                $status=$data['lifecycle_status']??null;
                if (!in_array($status,['submitted','approved','returned','rejected','cancelled'],true)) return null;
                $owner=(int)$audit->user_id;
                if ($status!=='submitted') {
                    $owner=(int)\App\Models\BookingEditAudit::query()->where('project_id',$project)
                        ->where('booking_id',$audit->booking_id)->where('operation','lifecycle_transition')
                        ->where('id','<',$id)->where('new_values->lifecycle_status','submitted')->orderByDesc('id')->value('user_id');
                }
                return ['label'=>'Booking draft','status'=>$status,'owner'=>$owner,'read'=>'read booking',
                    'review'=>'approve booking draft','request'=>$status==='submitted','route'=>'booking.drafts','module'=>'booking'];
            }
            $status=match($audit->operation){
                'dealer_agreement_revision_request'=>'submitted',
                'dealer_agreement_revision_approve'=>'approved',
                'dealer_agreement_revision_reject'=>'rejected',default=>null};
            if (!$status) return null;
            $agreement=(int)($data['agreement_id']??0);
            if (!DB::table('booking_dealer_agreements')->where('id',$agreement)->where('booking_id',$audit->booking_id)->exists()) return null;
            $owner=(int)$audit->user_id;
            if ($status!=='submitted') {
                $request=\App\Models\BookingEditAudit::query()->where('project_id',$project)->where('booking_id',$audit->booking_id)
                    ->where('operation','dealer_agreement_revision_request')->find((int)($data['request_id']??0));
                if (!$request || (int)($request->new_values['agreement_id']??0)!==$agreement) return null;
                $owner=(int)$request->user_id;
            }
            return ['label'=>'Dealer agreement revision','status'=>$status,'owner'=>$owner,'read'=>'read dealer agreement revision',
                'review'=>'approve dealer agreement revision','independent'=>true,'request'=>$status==='submitted','route'=>'booking.dealer-revisions.index','module'=>'booking'];
        }
        if ($kind==='proposal') {
            $event=DB::table('booking_proposal_events')->where('project_id',$project)->where('id',$id)->first();
            if (!$event || !in_array($event->action,['issue','accept','reject','cancel','revise','convert'],true)) return null;
            $proposal=DB::table('booking_proposals')->where('project_id',$project)->where('id',$event->proposal_id)->first();
            if (!$proposal) return null;
            return ['label'=>'Booking proposal','status'=>$event->new_status,'owner'=>(int)$proposal->created_by,'read'=>'read booking proposal',
                'review'=>'accept booking proposal','request'=>$event->action==='issue','route'=>'booking.proposals.index','module'=>'booking'];
        }
        if ($kind==='leave') {
            if (!Schema::hasTable('pending_updates') || !in_array($event,['pending','approved','rejected'],true)) return null;
            $row=\App\Services\Attendance\LeaveRequests::query($project)->whereKey($id)->first();
            if (!$row || !\App\Services\Attendance\LeaveRequests::source($row,$project) || $row->status!==$event) return null;
            return ['label'=>'Employee leave request','status'=>$event==='pending'?'submitted':$event,
                'owner'=>(int)$row->submitted_by,'read'=>'read attendance','review'=>'update attendance','independent'=>true,
                'request'=>$event==='pending','route'=>'employee-leave.index','module'=>'attendance'];
        }
        if ($kind==='payroll') {
            $event=DB::table('employee_payroll_run_audits')->where('project_id',$project)->where('id',$id)->first();
            if (!$event || !in_array($event->action,['snapshot_created','approved'],true)) return null;
            $run=DB::table('employee_payroll_runs')->where('project_id',$project)->where('id',$event->payroll_run_id)->first();
            if (!$run) return null;
            if($event->action==='snapshot_created'&&isset($run->status)&&$run->status!=='pending_approval')return null;
            return ['label'=>'Salary sheet','status'=>$event->action==='snapshot_created'?'submitted':'approved',
                'owner'=>(int)$run->created_by,'read'=>'read payroll','review'=>'approve payroll',
                'request'=>$event->action==='snapshot_created','route'=>'employee-payroll.preview','module'=>'payroll','payroll_run'=>$run];
        }
        return null;
    }

    public static function canRead(User $user,int $project,array $source): bool
    {
        if(($source['route']??null)==='employee-leave.index')return \App\Services\Attendance\LeaveRequests::canRead($user,$project);
        return LeadApprovalNotifications::projectAccess($user,$project) && $user->can($source['read']);
    }

    public static function recipient(User $user,int $project,array $source): bool
    {
        if ($source['request'] && isset($source['payroll_run']->payroll_month)) {
            return self::canRead($user,$project,$source)
                && \App\Services\Attendance\PayrollSheet::canApprove($user,$project,$source['payroll_run']);
        }
        if (($source['route']??null)==='employee-leave.index' && $source['request'])return \App\Services\Attendance\LeaveRequests::canApprove($user,$project)&&(int)$user->id!==$source['owner'];
        if (isset($source['legacy_module'])) return $source['request']
            ? LegacyFinanceApprovalAccess::reviewer($user,$project,$source['legacy_module'])
            : LegacyFinanceApprovalAccess::resultReader($user,$project,$source['legacy_module'],$source['owner']);
        return self::canRead($user,$project,$source) && ($source['request']
            ? ($user->can($source['review']) && (empty($source['independent']) || (int)$user->id!==$source['owner'])) : (int)$user->id===$source['owner']);
    }

    public function recorded(string $kind,int $project,int $id,?string $event=null): void
    {
        $deliver=function() use ($kind,$project,$id,$event): void {
            try {
                $source=self::source($kind,$project,$id,$event);
                if (!$source) return;
                app(NotificationRealtime::class)->erpChanged($project,$source['read']);
                if (!Schema::hasTable('notifications')) return;
                $title=$source['label'].' '.$source['status'];
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    if (!self::recipient($user,$project,$source)) continue;
                    $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                        'erp-approval:'.$kind.':'.$project.':'.$id.':'.($event===null?'':$event.':').$user->id);
                    $inserted=DB::table('notifications')->insertOrIgnore([
                        'id'=>$uuid,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                        'data'=>json_encode(['project_id'=>$project,'kind'=>$kind,'source_id'=>$id,'source_event'=>$event,'title'=>$title,
                            'message'=>$title.'.'],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    if ($inserted) app(NotificationRealtime::class)->changed($user);
                }
            } catch (\Throwable) {
                Log::warning('ERP approval notification unavailable.');
            }
        };
        if (DB::transactionLevel()>0) DB::afterCommit($deliver);
        else $deliver();
    }
}
