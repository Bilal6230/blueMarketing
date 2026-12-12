<?php

namespace App\Http\Controllers;

use App\Services\Communication\NotificationInbox;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    public function index(Request $request, NotificationInbox $inbox)
    {
        $input = $request->validate(['page'=>'nullable|integer|min:1|max:1000',
            'per_page'=>'nullable|integer|in:10,25,50,100','status'=>'nullable|in:all,read,unread']);
        return response()->json($inbox->listing($request->user(), (int) getSelectedTown(),
            (int) ($input['page'] ?? 1), (int) ($input['per_page'] ?? 25), $input['status'] ?? 'all'))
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
        return response()->json(['success'=>true])->header('Cache-Control','private, no-store');
    }

    public function readAll(Request $request, NotificationInbox $inbox)
    {
        return response()->json(['updated'=>$inbox->readAll($request->user(), (int) getSelectedTown())])
            ->header('Cache-Control','private, no-store');
    }
}
