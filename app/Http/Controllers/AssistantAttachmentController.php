<?php

namespace App\Http\Controllers;

use App\Services\Assistant\{AssistantChatHistory,AssistantPrivateAssets,AssistantSettings,ErpModuleCatalog};
use Illuminate\Http\Request;

/** Private authenticated download; no public disk paths or arbitrary IDs. */
final class AssistantAttachmentController extends Controller
{
    public function download(Request $request,AssistantSettings $settings,ErpModuleCatalog $modules,AssistantChatHistory $history,AssistantPrivateAssets $assets)
    {
        abort_unless($settings->activeFor($request->user()),403,'Assistant is disabled or your access is inactive.');
        $project=$modules->project($request->user());
        $data=$request->validate(['project'=>['required','integer','in:'.$project],'chat_session_id'=>['required','uuid'],'id'=>['required','uuid']]);
        abort_unless($assets->ready(),404);
        $session=$history->current($request,$project,false);
        abort_unless($session&&$session->getKey()===$data['chat_session_id'],404,'Chat attachment unavailable.');
        return $assets->download($request,$project,$data['id']);
    }
}
