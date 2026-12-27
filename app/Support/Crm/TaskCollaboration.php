<?php

namespace App\Support\Crm;

use App\Models\EmployeeTask;
use App\Models\User;
use App\Support\Mobile\EmployeeScope;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** An append-only task journal; no extra tables, user-controlled paths or mutable history. */
final class TaskCollaboration
{
    public const REMINDER_OPTIONS=[60, 1440];

    public static function canRead(User $actor, EmployeeTask $task): bool
    {
        return TaskTeamAccess::projectAllowed($actor,(int)$task->project_id)
            && $actor->can('read employee task')
            && (EmployeeScope::ownsTask($actor,$task)||EmployeeTask::canManageRecord($actor,$task));
    }

    public static function canManage(User $actor, EmployeeTask $task): bool
    {
        return self::canRead($actor,$task) && EmployeeTask::canManageRecord($actor,$task)
            && $actor->can('update employee task');
    }

    public static function canParticipate(User $actor, EmployeeTask $task): bool
    {
        return self::canRead($actor,$task) && (EmployeeScope::ownsTask($actor,$task)||self::canManage($actor,$task));
    }

    public static function reminders(EmployeeTask $task): array
    {
        $minutes=self::REMINDER_OPTIONS;
        foreach($task->execution_history??[] as $event) {
            if(($event['event']??null)==='reminder_settings') $minutes=$event['details']['minutes']??[];
        }
        return array_values(array_intersect(self::REMINDER_OPTIONS,$minutes));
    }

    public static function checklist(EmployeeTask $task): array
    {
        $items=[];
        foreach($task->execution_history??[] as $event){
            $d=$event['details']??[];
            $id=$d['item_id']??null;
            if(!is_string($id)||!Str::isUuid($id)) continue;
            if(($event['event']??null)==='checklist_added'){
                $items[$id]=['id'=>$id,'title'=>$d['title'],'done'=>false];
            }elseif(($event['event']??null)==='checklist_toggled' && isset($items[$id])){
                $items[$id]['done']=(bool)$d['done'];
            }elseif(($event['event']??null)==='checklist_removed'){
                unset($items[$id]);
            }
        }
        return array_values($items);
    }

    public static function evidencePath(EmployeeTask $task,string $id): string
    {
        abort_unless(Str::isUuid($id),404);
        return 'private/task-evidence/'.$task->project_id.'/'.$task->id.'/'.$id;
    }

    public static function attachment(EmployeeTask $task,string $id): ?array
    {
        foreach($task->execution_history??[] as $entry){
            $file=$entry['details']['evidence_file']??null;
            if(($entry['event']??null)==='status' && is_array($file) && ($file['id']??null)===$id) return $file;
        }
        return null;
    }

    public static function download(EmployeeTask $task,string $attachment)
    {
        $file=self::attachment($task,$attachment);
        $disk=Storage::disk('local');
        $path=self::evidencePath($task,$attachment);
        abort_unless($file && $disk->exists($path),404);
        return $disk->download($path,$file['name'],[
            'Content-Type'=>'application/octet-stream','X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'private, no-store',
        ]);
    }

    public static function snapshot(EmployeeTask $task,User $actor,?callable $evidenceUrl=null): array
    {
        $history=collect($task->execution_history??[]);
        $names=User::withTrashed()->whereIn('id',$history->pluck('actor_id')->filter()->unique())->pluck('name','id');
        $comments=[];$evidence=[];$changes=[];
        foreach($history as $entry){
            $details=$entry['details']??[];
            $name=$names[$entry['actor_id']??0]??'Unknown employee';
            $base=['actor'=>$name,'at'=>$entry['at']??null];
            switch($entry['event']??null){
                case 'comment':
                    $comments[]=$base+['text'=>$details['text']??'']; break;
                case 'status':
                    if(isset($details['evidence_file']['id'],$details['evidence_file']['name'])){
                        $file=$details['evidence_file'];
                        $evidence[]=$base+['id'=>$file['id'],'name'=>$file['name'],'size'=>$file['size']??null,
                            'url'=>$evidenceUrl?$evidenceUrl($file['id']):null];
                    }
                    break;
                case 'checklist_added': case 'checklist_toggled': case 'checklist_removed': case 'reminder_settings':
                    $changes[]=$base+['event'=>$entry['event'],'details'=>$details]; break;
            }
        }
        return ['id'=>(int)$task->id,'title'=>$task->title,'checklist'=>self::checklist($task),
            'reminder_minutes'=>self::reminders($task),'comments'=>$comments,'evidence'=>$evidence,'changes'=>$changes,
            'can_comment'=>self::canParticipate($actor,$task),'can_tick'=>self::canParticipate($actor,$task)&&!TaskEnforcement::finalized($task),
            'can_configure'=>self::canManage($actor,$task)&&!TaskEnforcement::finalized($task)];
    }

    /** Called inside a locked task transaction. */
    public static function mutate(EmployeeTask $task,User $actor,array $data): bool
    {
        abort_unless(self::canParticipate($actor,$task),403,'You may only work on your assigned task or authorized team.');
        $action=$data['action'];$details=[];
        if($action==='comment'){
            $text=trim((string)$data['text']);
            if($text==='') throw ValidationException::withMessages(['text'=>'Enter a comment.']);
            $event='comment';$details=['text'=>$text];
        }else{
            abort_if(TaskEnforcement::finalized($task),409,'Completed or cancelled tasks cannot change their checklist or reminders.');
            if($action!=='toggle') abort_unless(self::canManage($actor,$task),403,'Task Update permission is required.');
            $items=collect(self::checklist($task));
            if($action==='add'){
                if($items->count()>=100) throw ValidationException::withMessages(['title'=>'Maximum 100 checklist items per task.']);
                $title=trim((string)$data['title']);
                if($title==='') throw ValidationException::withMessages(['title'=>'Enter the checklist item.']);
                $event='checklist_added';$details=['item_id'=>(string)Str::uuid(),'title'=>$title];
            }elseif($action==='reminders'){
                $minutes=array_values(array_intersect(self::REMINDER_OPTIONS,array_map('intval',$data['minutes']??[])));
                if($minutes===self::reminders($task)) return false;
                $event='reminder_settings';$details=['minutes'=>$minutes];
            }else{
                $item=$items->firstWhere('id',$data['item_id']);
                if(!$item) throw ValidationException::withMessages(['item_id'=>'Checklist item no longer exists. Refresh and review.']);
                $details=['item_id'=>$item['id'],'title'=>$item['title']];
                if($action==='toggle'){
                    if($item['done']===(bool)$data['done']) return false;
                    $event='checklist_toggled';$details['done']=(bool)$data['done'];
                }else $event='checklist_removed';
            }
        }
        TaskEnforcement::append($task,(int)$actor->id,$event,$details);
        $task->save();
        return true;
    }
}
