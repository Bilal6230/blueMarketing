<?php
namespace App\Support\Crm;

use App\Models\{CrmTicket,Lead,User};
use App\Services\Communication\{LeadApprovalNotifications,NotificationRealtime};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TicketNotifications
{
    public const TYPE='App\\Notifications\\CrmTicketChanged';

    public static function supervisor(User $user,int $project): bool
    {
        return app(Tickets::class)->manager($user,$project);
    }

    public static function mayRead(User $user,CrmTicket $ticket,Lead $lead): bool
    {
        $project=(int)$ticket->project_id;
        return (int)$lead->id===(int)$ticket->lead_id && (int)$lead->project_id===$project
            && (int)$lead->is_active===1 && $user->can('read lead')
            && LeadApprovalNotifications::projectAccess($user,$project)
            && LeadRecordAccess::allows($user,$lead,'view')
            && ((int)$ticket->assigned_to===(int)$user->id || self::supervisor($user,$project));
    }

    public function record(CrmTicket $ticket,Lead $lead,User $actor,string $action): void
    {
        abort_unless(DB::transactionLevel()>0,500);
        $project=(int)$ticket->project_id;
        $owners=[(int)$ticket->created_by,(int)$ticket->assigned_to,(int)$actor->id];
        $last=collect($ticket->history)->last();
        if($action==='assign' && isset($last['from']))$owners[]=(int)$last['from'];
        app(NotificationRealtime::class)->ticketChanged($project,array_values(array_unique($owners)));
        $title=match($action){
            'created'=>'New ticket assigned',
            'assign'=>'Ticket reassigned',
            'status'=>'Ticket status updated',
            'note'=>'Ticket note added',
            default=>throw new \InvalidArgumentException('Unknown ticket event'),
        };
        foreach(User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
            if((int)$user->id===(int)$actor->id||!self::mayRead($user,$ticket,$lead))continue;
            if(in_array($action,['created','assign'],true)&&(int)$user->id!==(int)$ticket->assigned_to&& !self::supervisor($user,$project))continue;
            $id=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-ticket:'.$ticket->public_id.':'.$ticket->version.':'.$user->id);
            $inserted=DB::table('notifications')->insertOrIgnore([
                'id'=>$id,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                'data'=>json_encode(['project_id'=>$project,'reference'=>$ticket->public_id,'version'=>(int)$ticket->version,
                    'event'=>$action,'title'=>$title,'message'=>$title.' — '.str_replace('_',' ',$ticket->status),
                    'activity_at'=>now()->utc()->format('Y-m-d\\TH:i:s.u\\Z')],JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            if($inserted) DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($user));
        }
    }
}
