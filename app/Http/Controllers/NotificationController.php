<?php

namespace App\Http\Controllers;

use App\Services\Communication\NotificationInbox;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    public function realtime(Request $request, NotificationRealtime $realtime)
    {
        return response()->json($realtime->bootstrap($request->user(), (int)getSelectedTown()))
            ->header('Cache-Control','private, no-store');
    }

    public function channelAuth(Request $request, NotificationRealtime $realtime)
    {
        $input = $request->validate(['socket_id'=>'required|string|max:65','channel_name'=>'required|string|max:100']);
        return response()->json($realtime->authorizeChannel($request->user(), (int)getSelectedTown(),
            $input['socket_id'],$input['channel_name']))->header('Cache-Control','private, no-store');
    }

    public function center(Request $request, NotificationInbox $inbox)
    {
        $inbox->authorize($request->user(), (int)getSelectedTown());
        return response()->view('admin.notifications.center', ['title'=>'Notification Center'])
            ->header('Cache-Control','private, no-store');
    }

    public function index(Request $request, NotificationInbox $inbox)
    {
        $input = $request->validate(['page'=>'nullable|integer|min:1|max:1000',
            'per_page'=>'nullable|integer|in:10,25,50,100','status'=>'nullable|in:all,read,unread',
            'modules'=>'sometimes|array|max:6','modules.*'=>'in:tasks,finance,attendance,crm,booking,payroll',
            'priorities'=>'sometimes|array|max:4','priorities.*'=>'in:low,medium,high,urgent',
            'statuses'=>'sometimes|array|max:2','statuses.*'=>'in:read,unread',
            'search'=>'nullable|string|max:150','from'=>'nullable|date_format:Y-m-d',
            'to'=>'nullable|date_format:Y-m-d']);
        return response()->json($inbox->listing($request->user(), (int) getSelectedTown(),
            (int) ($input['page'] ?? 1), (int) ($input['per_page'] ?? 25), $input['status'] ?? 'all', $input))
            ->header('Cache-Control','private, no-store');
    }

    public function count(Request $request, NotificationInbox $inbox)
    {
        return response()->json(['unread_count'=>$inbox->unreadCount($request->user(), (int) getSelectedTown())])
            ->header('Cache-Control','private, no-store');
    }

    public function update(Request $request, string $notification, NotificationInbox $inbox)
    {
        $request->validate(['read'=>'required|boolean']);
        $inbox->update($request->user(), (int) getSelectedTown(), $notification, $request->boolean('read'));
        app(NotificationRealtime::class)->changed($request->user(), false);
        return response()->json(['success'=>true])->header('Cache-Control','private, no-store');
    }

    public function readAll(Request $request, NotificationInbox $inbox)
    {
        $updated = $inbox->readAll($request->user(), (int) getSelectedTown());
        if ($updated > 0) app(NotificationRealtime::class)->changed($request->user(), false);
        return response()->json(['updated'=>$updated])
            ->header('Cache-Control','private, no-store');
    }
}
