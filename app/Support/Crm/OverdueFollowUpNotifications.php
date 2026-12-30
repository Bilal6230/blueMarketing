<?php

namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Crm\FollowUpStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/** One internal notification per overdue follow-up and currently authorized recipient. */
final class OverdueFollowUpNotifications
{
    public const TYPE='App\\Notifications\\LeadFollowUpOverdue';

    private static function openDue(Lead $lead): ?string
    {
        if((int)$lead->is_active!==1 || !FollowUpStatus::isOpen((int)$lead->follow_status)
            || in_array($lead->crm_stage,[SalesPipeline::WON,SalesPipeline::LOST],true) || !$lead->follow_up) return null;
        $due=\Carbon\Carbon::parse($lead->follow_up,config('app.timezone'));
        return $due->lte(now())?$due->format('Y-m-d H:i:s'):null;
    }

    public static function mayRead(User $user,Lead $lead,string $due): bool
    {
        $project=(int)$lead->project_id;
        if(self::openDue($lead)!==$due || !LeadApprovalNotifications::projectAccess($user,$project)
            || !$user->can('read lead') || !LeadRecordAccess::allows($user,$lead,'view')) return false;
        return $user->hasRole('superadmin') || LeadRecordAccess::level($user,$lead)!==null
            || (int)$user->id===(int)$lead->follow_id
            || ManagerObservation::allows($user,$lead);
    }

    public function scan(): int
    {
        if(!Schema::hasTable('notifications') || !Schema::hasColumns('leads',['follow_up','follow_status','primary_owner_id','is_active'])
            || !Schema::hasTable('lead_user')) return 0;
        $sent=0;$batch=new ReminderDeliveryBatch();
        $adminIds=Schema::hasTable('roles') && Schema::hasTable('model_has_roles')
            ? User::whereHas('roles',fn($q)=>$q->where('name','superadmin')->where('guard_name','web'))->where('status_id',1)->pluck('id')->map(fn($id)=>(int)$id)->all() : [];
        $now=now();
        $cutoff=$now->copy()->subSeconds(ReminderDeliveryBatch::FRESH_SECONDS)->toDateTimeString();
        $base=Lead::query()->where('is_active',1)->whereIn('follow_status',FollowUpStatus::OPEN)
            ->whereNotNull('follow_up')->where('follow_up','<=',$now->toDateTimeString());
        $process=function($candidate)use($adminIds,$batch):int {
            return DB::transaction(function()use($candidate,$adminIds,$batch):int{
                $lead=Lead::whereKey($candidate->id)->lockForUpdate()->first();
                if(!$lead||!($due=self::openDue($lead)))return 0;
                $project=(int)$lead->project_id;
                $ids=$lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all();
                $ids[]=(int)$lead->primary_owner_id;$ids[]=(int)$lead->follow_id;
                $ids=array_merge($ids,$adminIds);
                if(Schema::hasTable('pending_updates')){
                    foreach(PendingUpdate::where('table_name',ManagerObservation::TYPE)->where('record_id',$project)
                        ->where('status','approved')->get() as $grant){
                        $ids[]=(int)($grant->new_values['employee_id']??0);
                    }
                }
                $count=0;
                $recipientIds=array_values(array_unique(array_filter($ids)));
                $notificationIds=[];
                foreach($recipientIds as $recipientId) {
                    $notificationIds[(int)$recipientId]=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,"crm-followup-overdue:{$project}:{$lead->id}:{$due}:{$recipientId}");
                }
                $existing=DB::table('notifications')->whereIn('id',array_values($notificationIds))->pluck('id')->all();
                $pending=array_keys(array_diff($notificationIds,$existing));
                foreach(User::whereIn('id',$pending)->get() as $user){
                    if(!self::mayRead($user,$lead,$due)) continue;
                    $id=$notificationIds[$user->id];
                    $fresh=ReminderDeliveryBatch::fresh(self::TYPE,['due_at'=>$due],now());
                    $created=DB::table('notifications')->insertOrIgnore([
                        'id'=>$id,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                        'data'=>json_encode(['project_id'=>$project,'lead_id'=>(int)$lead->id,'due_at'=>$due,
                            'silent_backfill'=>!$fresh,'title'=>'Lead follow-up overdue','message'=>'Lead #'.$lead->id.' follow-up is overdue. Review the scheduled activity.',
                            'priority'=>($lead->crm_priority==='urgent'?'urgent':'high')],JSON_THROW_ON_ERROR),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    if($created){$count++;$batch->record($user,$fresh);}
                }
                return $count;
            },3);
        };
        $window=new ReminderScanWindow();
        try {
            $sent += $window->run((clone $base)->where('follow_up','>=',$cutoff),'crm-fresh',ReminderScanWindow::FRESH_LIMIT,$process);
            $sent += $window->run((clone $base)->where('follow_up','<',$cutoff),'crm-history',ReminderScanWindow::HISTORY_LIMIT,$process);
        } finally {
            $batch->flush();
        }
        return $sent;
    }
}
