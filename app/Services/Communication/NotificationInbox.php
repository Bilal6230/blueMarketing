<?php

namespace App\Services\Communication;

use App\Models\User;
use App\Notifications\EmployeeTaskNotification;
use App\Services\Finance\VoucherApproverAccess;
use App\Support\Crm\ReminderDeliveryBatch;
use Illuminate\Support\Facades\DB;

/** Read model over the existing Laravel inbox. No new delivery or business writes. */
final class NotificationInbox
{
    public function authorize(User $user, int $project): void
    {
        abort_unless((int) $user->status_id === 1 && $user->deleted_at === null
            && $project > 0 && ((int) $user->project_id === $project || VoucherApproverAccess::isSuperAdmin($user))
            && DB::table('projects')->where('id', $project)->where('is_active', 1)->whereNull('deleted_at')->exists(), 403);
    }

    /**
     * Legacy data is TEXT, not a guaranteed valid JSON column. Decode safely,
     * and exclude unknown or revoked source access.
     */
    private function visible(User $user, int $project, ?string $id = null, bool $unreadOnly = false, bool $pushOnly = false): \Generator
    {
        $query = $user->notifications()->reorder()->orderBy('id');
        if ($id !== null) $query->whereKey($id);
        if ($unreadOnly) $query->whereNull('read_at');
        // A background push lookup never needs to authorize the thousands
        // of expired scheduler rows in a large historical inbox.
        if ($pushOnly) {
            $scheduled=[\App\Support\Crm\OverdueFollowUpNotifications::TYPE,\App\Notifications\TaskDeadlineNotification::class];
            $cutoff=now()->subSeconds(ReminderDeliveryBatch::FRESH_SECONDS);
            $query->where(fn($q)=>$q->whereNotIn('type',$scheduled)->orWhere('created_at','>=',$cutoff));
        }
        $readTask = $user->can('read employee task');

        foreach ($query->lazyById(200, 'id') as $item) {
            $data = $item->data;
            if (! is_array($data) || ! is_int($data['project_id'] ?? null) || $data['project_id'] !== $project) continue;
            if ($pushOnly && (!ReminderDeliveryBatch::fresh($item->type,$data,$item->created_at)
                || !ReminderDeliveryBatch::fresh($item->type,$data,now()))) continue;
            $module = null;
            $priority = 'medium';
            $event = null;
            $url = null;
            if (in_array($item->type,[EmployeeTaskNotification::class,\App\Notifications\TaskDeadlineNotification::class],true) && $readTask && is_int($data['task_id'] ?? null)) {
                $task = DB::table('employee_tasks')->where('id', $data['task_id'])->where('project_id', $project)
                    ->whereNull('deleted_at')->first();
                if (! $task) continue;
                $assigned = (int) $task->assigned_to === (int) $user->id;
                if (! $assigned && $task->employee_profile_id) {
                    $assigned = DB::table('employee_profiles')->where('id', $task->employee_profile_id)
                        ->where('project_id', $project)->where('user_id', $user->id)->exists();
                }
                if (! \App\Models\EmployeeTask::canManageRecord($user,$task) && ! $assigned) continue;
                $priority = $data['priority'] ?? ($task->priority ?? 'medium');
                if (!in_array($priority, ['low','medium','high','urgent'], true)) $priority = 'medium';
                $event = match ($data['type'] ?? null) {
                    'task.completed' => 'task.completed',
                    'task.rework' => 'task.rework',
                    'task.updated' => 'task.updated',
                    'task.reminder' => 'task.reminder',
                    'task.overdue' => 'task.overdue',
                    default => 'task.assigned',
                };
                $module = 'tasks';
                $url = route('employee-tasks.index', [], false).'?highlight_task='.(int)$task->id;
            } elseif ($item->type === 'App\\Notifications\\DailyVoucherApprovalRequested'
                && is_int($data['approval_id'] ?? null) && VoucherApproverAccess::mayApprove($user)) {
                $approval = DB::table('daily_voucher_approvals')->where('id', $data['approval_id'])
                    ->where('project_id', $project)->first();
                $voucherType = $approval->voucher_type ?? null;
                if (! $approval || ! is_string($voucherType) || ! in_array($voucherType, VoucherApproverAccess::TYPES, true)
                    || ! VoucherApproverAccess::mayDecide($user, $project,
                        (int) $approval->assigned_approver_id, (int) $approval->submitted_by, $voucherType)) continue;
                $event = 'voucher.request';
                $module = 'finance';
                $url = route('finance.daily-vouchers.approvals.index', [], false);
            } elseif ($item->type === 'App\\Notifications\\DailyVoucherApprovalDecided'
                && is_int($data['approval_id'] ?? null)
                && in_array($data['event'] ?? null,['voucher.approved','voucher.rejected'],true)) {
                $approval=DB::table('daily_voucher_approvals')->where('id',$data['approval_id'])
                    ->where('project_id',$project)->where('submitted_by',$user->id)->first();
                if (!$approval) continue;
                $event=$data['event'];
                $module='finance';
                $priority=$event==='voucher.rejected'?'high':'medium';
                // A submitter need not hold approver or voucher-directory access.
                // Only link to an allowed directory; otherwise keep history accessible.
                $url=$user->can('finance directory view')
                    ? route('finance.voucher.index',[],false)
                    : route('notifications.center',[],false);
            } elseif ($item->type === 'App\\Notifications\\AttendancePunchRecorded'
                && is_int($data['punch_id'] ?? null)
                && in_array($data['event'] ?? null,['attendance.in','attendance.out'],true)) {
                $punch=DB::table('punches')->where('id',$data['punch_id'])->where('project_id',$project)->first();
                if (!$punch || !AttendanceNotifications::mayRead($user,$project,$punch->user_id ? (int)$punch->user_id : null)) continue;
                if ($data['event']==='attendance.out' && !$punch->punch_out) continue;
                $event=$data['event'];
                $module='attendance';
                $priority='low';
                $url=route('attendance.index',[],false).'?'.http_build_query(['from'=>substr($punch->punch_in,0,10),'to'=>substr($punch->punch_in,0,10)]);
            } elseif ($item->type === 'App\\Notifications\\LeadApprovalRecorded'
                && is_int($data['pending_id'] ?? null)
                && in_array($data['event'] ?? null,['lead.request','lead.approved','lead.rejected'],true)) {
                $pending=DB::table('pending_updates')->where('id',$data['pending_id'])->where('table_name','leads')->first();
                if (!$pending || !DB::table('leads')->where('id',$pending->record_id)->where('project_id',$project)->where('is_active',1)->exists()) continue;
                $event=$data['event'];
                if ($event==='lead.request') {
                    if (!LeadApprovalNotifications::mayApprove($user,$project)) continue;
                    $url=route('approvals.leads.index',[],false);
                } else {
                    if ((int)$pending->submitted_by!==(int)$user->id || !$user->can('lead search')
                        || !LeadApprovalNotifications::projectAccess($user,$project)
                        || $pending->status!==substr($event,5)) continue;
                    $url=$event==='lead.approved' && $user->can('read lead')
                        ? route('crm.lead.index',[],false) : route('notifications.center',[],false);
                }
                $module='crm';
                $priority=$event==='lead.rejected'?'high':'medium';
            } elseif ($item->type === 'App\\Notifications\\LeadCreationAssigned'
                && is_int($data['lead_id']??null) && is_array($data['roles']??null)) {
                $lead=\App\Models\Lead::query()->whereKey($data['lead_id'])->where('project_id',$project)->where('is_active',1)->first();
                if(!$lead)continue;
                $roles=LeadApprovalNotifications::creationRoles($user,$lead,in_array('monitor',$data['roles'],true));
                // Hide stale role-specific messages rather than exposing previous assignments.
                if(!array_intersect($roles,$data['roles']) || array_diff($data['roles'],$roles))continue;
                $module='crm';$event='lead.approved';$priority='medium';
                $url=\App\Support\Crm\LeadRecordAccess::allows($user,$lead,'view')
                    ?route('lead.work',['id'=>$lead->id,'status'=>1],false):route('notifications.center',[],false);
            } elseif ($item->type === 'App\\Notifications\\PrimaryOwnerTransferred'
                && is_int($data['lead_id']??null)&&is_int($data['work_id']??null)) {
                $lead=\App\Models\Lead::query()->whereKey($data['lead_id'])->where('project_id',$project)->where('is_active',1)->first();
                if(!$lead||(int)$lead->primary_owner_id!==(int)$user->id||!$user->can('read lead')
                    ||!\App\Support\Crm\LeadRecordAccess::allows($user,$lead,'view')
                    ||!DB::table('works')->where('id',$data['work_id'])->where('lead_id',$lead->id)
                        ->where('comment','like','Primary owner transferred:%')->exists())continue;
                $module='crm';$event='lead.approved';$priority='medium';
                $url=route('lead.work',['id'=>$lead->id,'status'=>1],false);
            } elseif ($item->type === 'App\\Notifications\\PrimaryOwnerRecorded'
                && is_int($data['lead_id']??null)&&is_int($data['work_id']??null)) {
                $lead=\App\Models\Lead::query()->whereKey($data['lead_id'])->where('project_id',$project)->where('is_active',1)->first();
                if(!$lead||(int)$lead->primary_owner_id!==(int)$user->id||!$user->can('read lead')
                    ||!LeadApprovalNotifications::projectAccess($user,$project)
                    ||!$lead->users()->where('users.id',$user->id)->exists()
                    ||!DB::table('works')->where('id',$data['work_id'])->where('lead_id',$lead->id)->where(fn($q)=>$q->where('comment','Primary owner established: employee #'.$user->id)
                        ->orWhere('comment','like','Primary owner established: employee #'.$user->id.' (%)'))->exists())continue;
                $module='crm';$event='lead.approved';$priority='medium';
                $url=route('lead.work',['id'=>$lead->id,'status'=>1],false);
            } elseif ($item->type === 'App\\Notifications\\PipelineApprovalRecorded'
                && is_int($data['pending_id']??null) && in_array($data['event']??null,['request','approved','rejected'],true)) {
                $pending=\App\Models\PendingUpdate::query()->whereKey($data['pending_id'])
                    ->where('table_name',\App\Support\Crm\SalesPipeline::REQUEST)->first();
                $lead=$pending?\App\Models\Lead::query()->whereKey($pending->record_id)->where('project_id',$project)->first():null;
                if (!$lead || !LeadApprovalNotifications::pipelineRecipient($user,$pending,$lead,$project,$data['event'])) continue;
                $module='crm';
                $event='lead.'.$data['event'];
                $priority=$data['event']==='rejected'?'high':'medium';
                $url=route('crm.pipeline',[],false);
            } elseif ($item->type === \App\Support\Crm\ManagementQuestions::NOTICE && is_int($data['pending_id']??null)) {
                $row=\App\Models\PendingUpdate::whereKey($data['pending_id'])->first();
                if(!$row || !\App\Support\Crm\ManagementQuestions::mayReadNote($user,$project,$row))continue;
                if(!in_array((int)$user->id,$row->new_values['mentions']??[],true))continue;
                $module='crm';$event='lead.approved';$priority='medium';
                $url=route('crm.management.index',[],false);
            } elseif ($item->type === ObservationNotifications::TYPE
                && is_int($data['pending_id']??null) && is_string($data['event']??null)) {
                $row=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('table_name',\App\Support\Crm\ManagerObservation::TYPE)->where('record_id',$project)->first();
                if(!$row || !ObservationNotifications::mayRead($user,$row,$data['event']))continue;
                $module='crm';$event='lead.'.($data['event']==='granted'?'approved':'rejected');$priority='medium';
                $url=route('crm.lead.index',[],false);
            } elseif ($item->type === CrmEmail::NOTICE && is_int($data['pending_id']??null)) {
                $receipt=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('record_id',$project)->first();
                if(!$receipt||!app(CrmEmail::class)->mayReadReceipt($user,$receipt,$project))continue;
                $module='crm';$event='lead.approved';$priority='medium';
                $leadId=$receipt->new_values['lead_id']??null;
                $url=$leadId?route('lead.work',['id'=>$leadId,'status'=>true],false):route('crm.email.review',[],false);
            } elseif ($item->type === CrmWhatsAppInbox::NOTICE && is_int($data['pending_id']??null)) {
                $receipt=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('record_id',$project)->first();
                if(!$receipt||!app(CrmWhatsAppInbox::class)->mayReadReceipt($user,$receipt,$project))continue;
                $module='crm';$event='lead.approved';$priority='medium';
                $leadId=$receipt->new_values['lead_id']??null;
                $url=$leadId?route('lead.work',['id'=>$leadId,'status'=>true],false):route('crm.whatsapp.review',[],false);
            } elseif ($item->type === \App\Support\Crm\TicketNotifications::TYPE
                && is_string($data['reference']??null) && is_int($data['version']??null)
                && in_array($data['event']??null,['created','assign','status','note'],true)) {
                $ticket=\App\Models\CrmTicket::where('project_id',$project)->where('public_id',$data['reference'])->first();
                $lead=$ticket?\App\Models\Lead::where('project_id',$project)->find($ticket->lead_id):null;
                if(!$ticket||!$lead||$data['version']<0||$data['version']>$ticket->version
                    ||!\App\Support\Crm\TicketNotifications::mayRead($user,$ticket,$lead))continue;
                $module='crm';$event='lead.approved';$priority=in_array($ticket->priority,['low','medium','high','urgent'],true)?$ticket->priority:'medium';
                $url=route('crm.tickets.index',[],false).'?ticket='.$ticket->public_id;
            } elseif ($item->type === \App\Support\Crm\OverdueFollowUpNotifications::TYPE
                && is_int($data['lead_id']??null) && is_string($data['due_at']??null)) {
                $lead=\App\Models\Lead::whereKey($data['lead_id'])->where('project_id',$project)->first();
                if(!$lead || !\App\Support\Crm\OverdueFollowUpNotifications::mayRead($user,$lead,$data['due_at'])) continue;
                $module='crm';$event='lead.overdue';$priority=$lead->crm_priority==='urgent'?'urgent':'high';
                $url=route('lead.work',['id'=>$lead->id,'status'=>1],false);
            } elseif ($item->type === \App\Support\Crm\Automation::NOTICE && is_int($data['pending_id']??null)) {
                $run=\App\Models\PendingUpdate::find($data['pending_id']);
                if(!$run||!\App\Support\Crm\Automation::mayRead($user,$run,$project))continue;
                $module='crm';$event='lead.approved';$priority='medium';
                $url=route('lead.work',['id'=>$run->record_id,'status'=>1],false);
            } elseif ($item->type === \App\Support\Crm\Commitments::NOTICE
                && is_int($data['pending_id']??null)&&is_int($data['lead_id']??null)
                && in_array($data['event']??null,['reminder','missed'],true)) {
                $row=\App\Models\PendingUpdate::whereKey($data['pending_id'])->first();
                $lead=\App\Models\Lead::whereKey($data['lead_id'])->where('project_id',$project)->first();
                if(!$row||!$lead||!\App\Support\Crm\Commitments::mayRead($user,$row,$lead,$data['event']))continue;
                $module='crm';$event='commitment.'.$data['event'];$priority=$data['event']==='missed'?'high':'medium';
                $url=route('lead.work',['id'=>$lead->id,'status'=>1],false);
            } elseif ($item->type === \App\Support\Crm\LeadSla::NOTICE
                && is_int($data['pending_id']??null)&&is_int($data['lead_id']??null)
                && in_array($data['event']??null,['warning','breach'],true)) {
                $row=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('table_name',\App\Support\Crm\LeadSla::TYPE)->first();
                $lead=\App\Models\Lead::whereKey($data['lead_id'])->where('project_id',$project)->first();
                if(!$row||!$lead||!\App\Support\Crm\LeadSla::mayRead($user,$row,$lead,$data['event']))continue;
                $module='crm';$event='sla.'.$data['event'];$priority=$data['event']==='breach'?'urgent':'high';
                $url=route('crm.lead.index',[],false);
            } elseif ($item->type === ExternalCaptureNotifications::TYPE && is_int($data['pending_id']??null)) {
                $receipt=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('record_id',$project)->first();
                if(!$receipt||!ExternalCaptureNotifications::mayRead($user,$receipt))continue;
                $module='crm';$event='lead.approved';$priority='medium';$url=route('crm.lead.index',[],false);
            } elseif ($item->type === LeadDiscontinueNotifications::TYPE
                && is_int($data['pending_id']??null) && is_string($data['event']??null)) {
                $pending=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('table_name',\App\Support\Crm\LeadDiscontinue::TYPE)->first();
                $lead=$pending?\App\Models\Lead::where('project_id',$project)->find($pending->record_id):null;
                if(!$lead||!LeadDiscontinueNotifications::mayRead($user,$pending,$lead,$data['event']))continue;
                $module='crm';$event='lead.'.($data['event']==='reopened'?'approved':$data['event']);$priority='medium';
                $url=$data['event']==='request'?route('approvals.leads.index',[],false):route('crm.lead.index',[],false);
            } elseif ($item->type === LeadDelegationNotifications::TYPE
                && is_int($data['pending_id']??null) && is_string($data['event']??null)) {
                $pending=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('table_name',\App\Support\Crm\LeadDelegation::TYPE)->first();
                $lead=$pending?\App\Models\Lead::where('project_id',$project)->find($pending->record_id):null;
                if(!$lead || !LeadDelegationNotifications::mayRead($user,$pending,$lead,$data['event']))continue;
                $module='crm';$event='lead.'.($data['event']==='granted'?'approved':'rejected');$priority='medium';
                $url=route('crm.lead.index',[],false);
            } elseif ($item->type === LeadAccessRequestNotifications::TYPE
                && is_int($data['pending_id']??null) && is_string($data['event']??null)) {
                $pending=\App\Models\PendingUpdate::whereKey($data['pending_id'])->where('table_name',\App\Support\Crm\LeadAccessRequest::TYPE)->first();
                $lead=$pending?\App\Models\Lead::where('project_id',$project)->find($pending->record_id):null;
                if(!$lead || !LeadAccessRequestNotifications::mayRead($user,$pending,$lead,$data['event']))continue;
                $module='crm';$event='lead.'.$data['event'];$priority=$data['event']==='rejected'?'high':'medium';
                $url=$data['event']==='request'?route('approvals.leads.index',[],false)
                    :route('notifications.center',[],false);
            } elseif ($item->type === IdentityReviewNotifications::TYPE
                && is_int($data['review_id']??null) && is_string($data['event']??null)) {
                $review=\App\Models\PendingUpdate::query()->whereKey($data['review_id'])
                    ->where('table_name',\App\Support\Crm\IntakeWorkflow::REVIEW)->where('record_id',$project)->first();
                if (!$review || !IdentityReviewNotifications::mayRead($user,$review,$data['event'])) continue;
                $event='identity.'.$data['event']; $module='crm';
                $url=$data['event']==='request' ? route('crm.lead.index',[],false).'?identity_reviews=1' : route('notifications.center',[],false);
            } elseif ($item->type === RepeatInquiryNotifications::TYPE
                && is_int($data['lead_id']??null) && is_int($data['work_id']??null)) {
                $lead=\App\Models\Lead::query()->whereKey($data['lead_id'])->where('project_id',$project)->first();
                if (!$lead || !RepeatInquiryNotifications::mayRead($user,$lead)
                    || !DB::table('works')->where('id',$data['work_id'])->where('lead_id',$lead->id)->exists()) continue;
                $module='crm'; $event='lead.repeat';
                $url=route('lead.work',['id'=>$lead->id,'status'=>1],false);
            } elseif ($item->type === ErpApprovalNotifications::TYPE
                && is_string($data['kind']??null) && is_int($data['source_id']??null)) {
                $source=ErpApprovalNotifications::source($data['kind'],$project,$data['source_id'],is_string($data['source_event']??null)?$data['source_event']:null);
                if (!$source || !ErpApprovalNotifications::recipient($user,$project,$source)) continue;
                $module=$source['module'];
                $event='erp.'.($source['request']?'request':(in_array($source['status'],['rejected','returned','cancelled'],true)?'rejected':'approved'));
                $priority=$event==='erp.rejected'?'high':'medium';
                $url=isset($source['legacy_module']) && !$source['request']
                    ? route('notifications.center',[],false) : route($source['route'],[],false);
            }
            if ($module === null) continue;
            $alertEligible=ReminderDeliveryBatch::fresh($item->type,$data,$item->created_at);
            // Older mobile clients use activity_at as a chronological alert
            // watermark. Preserve the actual historical obligation time rather
            // than making each silent catch-up look like a new activity.
            $activityAt = !$alertEligible
                ? ReminderDeliveryBatch::boundary($item->type,$data)?->toISOString()
                : null;
            yield [$item, [
                'id' => $item->id, 'module' => $module, 'priority' => $priority, 'event' => $event,
                'title' => is_string($data['title'] ?? null) ? mb_substr($data['title'], 0, 255) : 'Notification',
                'message' => is_string($data['message'] ?? null) ? mb_substr($data['message'], 0, 1000) : '',
                'url' => $url, 'target' => match ($module) {
                    'tasks' => ['screen'=>'task','id'=>$data['task_id']],
                    'attendance' => ['screen'=>'attendance'],
                    'crm' => ['screen'=>'crm','id'=>is_int($data['lead_id']??null) && $url===route('lead.work',['id'=>$data['lead_id'],'status'=>1],false) ? $data['lead_id'] : null],
                    default => ['screen'=>'notifications'],
                }, 'read_at' => $item->read_at?->toISOString(),
                'created_at' => $item->created_at?->toISOString(),
                'activity_at' => $activityAt ?? (is_string($data['activity_at'] ?? null) ? $data['activity_at'] : $item->created_at?->toISOString()),
                'alert_eligible' => $alertEligible,
                'revision' => is_string($data['revision'] ?? null) ? $data['revision'] : 'initial',
            ]];
        }
    }

    public function listing(User $user, int $project, int $page, int $size, string $status, array $filters = []): array
    {
        $this->authorize($user, $project);
        $unread = 0;
        $highest = null;
        $recent = [];
        $total = 0;
        $rows = [];
        // Retain only the requested prefix; stable order by timestamp then UUID.
        $limit = $page * $size;
        foreach ($this->visible($user, $project) as [$item, $row]) {
            if ($item->read_at === null) {
                $unread++;
                $highest = $this->higher($highest, $row['priority']);
            }
            // Historical scheduler catch-up remains unread in the inbox, but
            // must never create a toast or sound, including legacy backlog rows.
            if ($row['alert_eligible']) {
                $recent[] = $row;
                if (count($recent) >= 300) $recent = $this->top($recent, 100);
            }
            if (($status === 'read' && $item->read_at === null) || ($status === 'unread' && $item->read_at !== null)) continue;
            if (isset($filters['modules']) && !in_array($row['module'], $filters['modules'], true)) continue;
            if (isset($filters['priorities']) && !in_array($row['priority'], $filters['priorities'], true)) continue;
            if (isset($filters['statuses']) && !in_array($item->read_at === null ? 'unread' : 'read', $filters['statuses'], true)) continue;
            if (!empty($filters['search']) && !str_contains(mb_strtolower($row['title'].' '.$row['message']), mb_strtolower($filters['search']))) continue;
            $date = substr($row['activity_at'] ?? '', 0, 10);
            if (!empty($filters['from']) && $date < $filters['from']) continue;
            if (!empty($filters['to']) && $date > $filters['to']) continue;
            $total++;
            $rows[] = $row;
            if (count($rows) >= $limit + 200) $rows = $this->top($rows, $limit);
        }
        $rows = $this->top($rows, $limit);
        return ['data' => array_slice($rows, ($page - 1) * $size, $size),
            'total' => $total, 'unread_count' => $unread, 'page' => $page, 'per_page' => $size,
            'highest_unread_priority' => $highest, 'recent_alerts' => $this->top($recent, 100)];
    }

    /** The newest authorized unread row eligible for a device alert.
     * Old scheduler rows cannot be replayed by unrelated inbox invalidations.
     */
    public function latestPushCandidate(User $user, int $project): ?array
    {
        $this->authorize($user, $project);
        $latest = [];
        foreach ($this->visible($user, $project, null, true, true) as [$item, $row]) {
            $latest = $this->top([...$latest, $row], 1);
        }
        return $latest[0] ?? null;
    }

    private function higher(?string $a, string $b): string
    {
        $rank = ['low'=>1,'medium'=>2,'high'=>3,'urgent'=>4];
        return ($rank[$a ?? ''] ?? 0) >= $rank[$b] ? $a : $b;
    }

    private function top(array $rows, int $limit): array
    {
        usort($rows, fn ($a, $b) => strcmp($b['activity_at'] ?? '', $a['activity_at'] ?? '') ?: strcmp($b['id'], $a['id']));
        return array_slice($rows, 0, $limit);
    }

    public function find(User $user, int $project, string $id): array
    {
        $this->authorize($user,$project);
        foreach ($this->visible($user,$project,$id) as [$item,$row]) return $row;
        abort(404);
    }

    public function unreadCount(User $user, int $project): int
    {
        $this->authorize($user, $project);
        $count = 0;
        foreach ($this->visible($user, $project, null, true) as [$item]) $count++;
        return $count;
    }

    public function update(User $user, int $project, string $id, bool $read): void
    {
        $this->authorize($user, $project);
        foreach ($this->visible($user, $project, $id) as [$item]) {
            if ($read) {
                $user->notifications()->whereKey($item->id)->whereNull('read_at')->update(['read_at'=>now()]);
            } else {
                $user->notifications()->whereKey($item->id)->whereNotNull('read_at')->update(['read_at'=>null]);
            }
            return;
        }
        abort(404);
    }

    public function readAll(User $user, int $project): int
    {
        $this->authorize($user, $project);
        $count = 0;
        foreach ($this->visible($user, $project, null, true) as [$item]) {
            if ($item->read_at === null) $count += $user->notifications()->whereKey($item->id)
                ->whereNull('read_at')->update(['read_at'=>now()]);
        }
        return $count;
    }
}
