<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Api\V1\Mobile\Concerns\ResolvesMobileProjectAccess;
use App\Services\Communication\MobilePush;
use App\Services\Communication\NotificationInbox;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Http\Request;

final class MobileNotificationController extends BaseMobileController
{
    use ResolvesMobileProjectAccess;

    private function project(Request $request): int
    {
        $request->validate(['project_id'=>'nullable|integer|min:1']);
        $project = $this->resolveSelectedProjectId($request, $request->user());
        if ($project === null) $request->validate(['project_id'=>'required|integer|min:1']);
        return (int)$project;
    }

    public function index(Request $request, NotificationInbox $inbox)
    {
        $project = $this->project($request);
        $input=$request->validate([
            'page'=>'nullable|integer|min:1|max:1000','per_page'=>'nullable|integer|min:1|max:100',
            'status'=>'nullable|in:all,read,unread',
            'modules'=>'sometimes|array|max:6','modules.*'=>'in:tasks,finance,attendance,crm,booking,payroll',
            'priorities'=>'sometimes|array|max:4','priorities.*'=>'in:low,medium,high,urgent',
            'search'=>'nullable|string|max:150',
        ]);
        $page=$inbox->listing($request->user(),$project,(int)($input['page']??1),(int)($input['per_page']??25),$input['status']??'all',$input);
        $rows=array_map(fn($row)=>$row+['project_id'=>$project],$page['data']);
        return $this->successResponse('Notifications loaded.',$rows,[
            'selected_project_id'=>$project,'current_page'=>$page['page'],'per_page'=>$page['per_page'],
            'total'=>$page['total'],'last_page'=>max(1,(int)ceil($page['total']/$page['per_page'])),
            'unread_count'=>$page['unread_count'],'highest_unread_priority'=>$page['highest_unread_priority'],
        ])->header('Cache-Control','private, no-store');
    }

    public function show(Request $request, string $notification, NotificationInbox $inbox)
    {
        $project=$this->project($request);
        return $this->successResponse('Notification loaded.',$inbox->find($request->user(),$project,$notification)+['project_id'=>$project])
            ->header('Cache-Control','private, no-store');
    }

    public function count(Request $request, NotificationInbox $inbox)
    {
        $project=$this->project($request);
        return $this->successResponse('Unread notifications loaded.',['unread_count'=>$inbox->unreadCount($request->user(),$project)])
            ->header('Cache-Control','private, no-store');
    }

    public function update(Request $request, string $notification, NotificationInbox $inbox, NotificationRealtime $realtime)
    {
        $project=$this->project($request);
        $request->validate(['read'=>'required|boolean']);
        $inbox->update($request->user(),$project,$notification,$request->boolean('read'));
        $realtime->changed($request->user(),false);
        return $this->successResponse('Notification updated.',['unread_count'=>$inbox->unreadCount($request->user(),$project)])
            ->header('Cache-Control','private, no-store');
    }

    public function readAll(Request $request, NotificationInbox $inbox, NotificationRealtime $realtime)
    {
        $project=$this->project($request);
        $updated=$inbox->readAll($request->user(),$project);
        if ($updated>0) $realtime->changed($request->user(),false);
        return $this->successResponse('Notifications marked read.',['updated'=>$updated,'unread_count'=>$inbox->unreadCount($request->user(),$project)])
            ->header('Cache-Control','private, no-store');
    }

    public function realtime(Request $request, NotificationRealtime $realtime)
    {
        return $this->successResponse('Notification connection loaded.',$realtime->bootstrap($request->user(),$this->project($request))+['module_event'=>'module.changed'])
            ->header('Cache-Control','private, no-store');
    }

    public function channelAuth(Request $request, NotificationRealtime $realtime)
    {
        $input=$request->validate(['socket_id'=>'required|string|max:65','channel_name'=>'required|string|max:100']);
        // Pusher expects a top-level auth signature, not our normal envelope.
        return response()->json($realtime->authorizeChannel($request->user(),$this->project($request),$input['socket_id'],$input['channel_name']))
            ->header('Cache-Control','private, no-store');
    }

    public function registerDevice(Request $request, MobilePush $push)
    {
        $input=$request->validate(['token'=>['required','string','max:4096','regex:/^[\x21-\x7E]+$/D'],'platform'=>'required|in:android','notification_channel_version'=>'nullable|integer|in:1,2',
            'sound_channels'=>'sometimes|array:high,medium,normal',
            'sound_channels.*'=>['required','string','max:100','regex:/^smart_developer_erp_priority_(high|medium|normal)_[a-f0-9]{12}$/D']]);
        $push->register($request->user(),$input['token'],(int)($input['notification_channel_version']??1),$input['sound_channels']??[]);
        return $this->successResponse('Device registered.',['push_enabled'=>$push->enabled()])
            ->header('Cache-Control','private, no-store');
    }

    public function removeDevice(Request $request, MobilePush $push)
    {
        $push->remove($request->user());
        return $this->successResponse('Device unregistered.')->header('Cache-Control','private, no-store');
    }
}
