<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PrimaryLeadOwner
{
    public static function available(): bool
    {
        return Schema::hasColumn('leads','primary_owner_id');
    }

    public static function describe(Lead $lead): array
    {
        $id=$lead->primary_owner_id;
        $owner=$id===null?null:$lead->users()->where('users.id',$id)->where('users.status_id',1)
            ->where('users.project_id',$lead->project_id)->first();
        return ['id'=>$owner?(int)$owner->id:null,'name'=>$owner?->name,'review_required'=>!$owner];
    }

    public static function choose(User $actor,int $project,array $ids,?int $requested): int
    {
        $ids=array_values(array_unique(array_map('intval',$ids)));
        if($requested===null&&count($ids)===1)$requested=$ids[0];
        $owner=$requested?User::find($requested):null;
        if(!$owner||!in_array($requested,$ids,true)||!LeadApprovalNotifications::projectAccess($owner,$project)
            ||(int)$owner->project_id!==$project||!$owner->can('read lead'))
            throw ValidationException::withMessages(['primary_owner_id'=>'Select one active assigned employee with lead access in this project.']);
        if($requested!==(int)$actor->id&&!LeadApprovalNotifications::mayApprove($actor,$project))abort(403);
        return $requested;
    }

    public static function preserve(Lead $lead,array $ids): void
    {
        if($lead->primary_owner_id!==null&&!in_array((int)$lead->primary_owner_id,array_map('intval',$ids),true))
            throw ValidationException::withMessages(['assign_id'=>'The primary owner must remain assigned. Use the ownership transfer workflow when available.']);
    }

    public static function mayTransfer(User $actor, Lead $lead): bool
    {
        return $actor->hasAnyRole(['admin','superadmin','super-admin'])
            && $actor->can('update lead') && LeadApprovalNotifications::mayApprove($actor,(int)$lead->project_id)
            && LeadRecordAccess::allows($actor,$lead,'share') && (int)$lead->is_active===1;
    }

    public static function transfer(User $actor,int $project,int $id,array $data): void
    {
        abort_unless(self::available() && Schema::hasColumns('lead_user',['crm_access_level','deleted_at']),503);
        $data=validator($data,[
            'target_id'=>'required|integer|min:1','expected_owner_id'=>'required|integer|min:1',
            'reason'=>'required|string|min:3|max:1000',
        ])->validate();
        DB::transaction(function()use($actor,$project,$id,$data){
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($id);
            abort_unless(self::mayTransfer($actor,$lead),403);
            $old=(int)$lead->primary_owner_id;
            $target=User::find($data['target_id']);
            abort_unless($old===(int)$data['expected_owner_id'],409,'Owner changed. Refresh before transferring.');
            abort_unless($target && $old!==(int)$target->id && (int)$target->project_id===$project
                && $target->can('read lead') && $target->can('create lead')
                && LeadApprovalNotifications::projectAccess($target,$project),422,'Select a different eligible employee.');
            $reason=trim($data['reason']);
            validator(['reason'=>$reason],['reason'=>'required|string|min:3|max:1000'])->validate();
            $lead->users()->syncWithoutDetaching([(int)$target->id=>['crm_access_level'=>'full']]);
            if($lead->users()->where('users.id',$old)->exists())$lead->users()->updateExistingPivot($old,['crm_access_level'=>'observer']);
            app(LeadSla::class)->end($lead,'transferred');
            $lead->forceFill(['primary_owner_id'=>$target->id])->save();
            app(LeadSla::class)->start($lead,$actor);
            $oldName=User::withTrashed()->find($old)?->name ?? 'Archived employee';
            $work=Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,
                'comment'=>"Primary owner transferred: $oldName (#$old) -> {$target->name} (#{$target->id}). Reason: ".$reason]);
            if(Schema::hasTable('notifications') && (int)$target->id!==(int)$actor->id){
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'primary-transfer:'.$work->id.':'.$target->id);
                $inserted=DB::table('notifications')->insertOrIgnore([
                    'id'=>$uuid,'type'=>'App\\Notifications\\PrimaryOwnerTransferred',
                    'notifiable_type'=>$target->getMorphClass(),'notifiable_id'=>$target->id,
                    'data'=>json_encode(['project_id'=>$project,'lead_id'=>(int)$lead->id,'work_id'=>(int)$work->id,
                        'title'=>'Lead ownership transferred','message'=>'Lead #'.$lead->id.' was transferred to you.','priority'=>'medium'],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                if($inserted)DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($target));
            }
            app(NotificationRealtime::class)->leadChanged($project,array_values(array_unique(array_merge(
                $lead->users()->pluck('users.id')->map(fn($v)=>(int)$v)->all(),[$old,(int)$target->id,(int)$actor->id,(int)$lead->follow_id]))));
        },3);
    }

    // Caller holds the lead lock and existing transaction.
    public static function establish(Lead $lead,User $actor,int $owner,bool $notify=true): void
    {
        if(!self::available())abort(503,'Primary owner migration required.');
        if($lead->primary_owner_id!==null){
            if((int)$lead->primary_owner_id!==$owner)
                throw ValidationException::withMessages(['primary_owner_id'=>'Existing primary ownership cannot be changed here.']);
            return;
        }
        $ids=$lead->users()->pluck('users.id')->all();
        self::choose($actor,(int)$lead->project_id,$ids,$owner);
        $lead->forceFill(['primary_owner_id'=>$owner])->save();
        $work=Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,
            'comment'=>'Primary owner established: employee #'.$owner.' ('.(User::find($owner)?->name ?? 'Unknown employee').')']);
        app(LeadSla::class)->start($lead,$actor);
        if(!$notify)return;
        $project=(int)$lead->project_id;$leadId=(int)$lead->id;$workId=(int)$work->id;
        app(NotificationRealtime::class)->leadChanged($project,array_map('intval',$ids));
        if($owner===(int)$actor->id)return;
        // Durable receipt uses the actual history record as its source.
        if(Schema::hasTable('notifications')){
            $recipient=User::find($owner);
            if($recipient){
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'primary-owner:'.$workId.':'.$owner);
                $inserted=DB::table('notifications')->insertOrIgnore([
                    'id'=>$uuid,'type'=>'App\\Notifications\\PrimaryOwnerRecorded','notifiable_type'=>$recipient->getMorphClass(),'notifiable_id'=>$owner,
                    'data'=>json_encode(['project_id'=>$project,'lead_id'=>$leadId,'work_id'=>$workId,
                        'title'=>'Primary lead ownership assigned','message'=>'You are the primary owner of Lead #'.$leadId.'.','priority'=>'medium'],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                if($inserted)app(NotificationRealtime::class)->changed($recipient);
            }
        }
    }
}
