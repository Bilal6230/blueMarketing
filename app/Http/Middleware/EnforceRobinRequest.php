<?php

namespace App\Http\Middleware;

use App\Models\AiChatMessage;
use App\Services\Assistant\AssistantChatHistory;
use App\Services\Assistant\AssistantSettings;
use App\Services\Assistant\ErpModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class EnforceRobinRequest
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->header('X-ERP-Assistant') !== '1' && $request->input('_erp_assistant') !== '1') return $next($request);
        $actor = $request->user();
        $v = $actor ? app(AssistantSettings::class)->activeFor($actor) : null;
        $stamp = $v['_access_stamp'] ?? null;
        if (!$stamp || $request->session()->get('erp.assistant.access_stamp') !== $stamp) {
            $request->session()->forget(['erp.assistant.draft','erp.assistant.handoff','erp.assistant.clarification','erp.assistant.access_stamp']);
            abort(403, 'Assistant is disabled or your access is inactive. Reopen '.app(AssistantSettings::class)->displayName().' before submitting.');
        }
        $project = app(ErpModuleCatalog::class)->project($actor);
        $chatId = $request->session()->get('erp.assistant.chat_session');
        $chatHeader = $request->header('X-ERP-Assistant-Chat');
        $chatField = $request->input('_erp_assistant_chat');
        abort_if($chatHeader !== null && $chatField !== null && $chatHeader !== $chatField,409,'The assistant chat changed. Review the current form again.');
        $markedChat = $chatHeader ?? $chatField;
        $chat = null;
        $permissions = null;
        if (is_string($chatId) && Str::isUuid($chatId)) {
            abort_unless(is_string($markedChat) && hash_equals($chatId,$markedChat),409,'The assistant chat changed. Reopen and review the current form before submitting.');
            $history=app(AssistantChatHistory::class);
            $priorPermissions=$request->session()->get('erp.assistant.chat_permission_stamp');
            $chat=$history->current($request,$project,false);
            abort_unless($chat && (string)$chat->id===$chatId,403,'This assistant chat is unavailable.');
            $permissions=$history->fingerprint($request,$project);
            abort_unless(is_string($priorPermissions)&&hash_equals($priorPermissions,$permissions),409,'ERP permissions changed. Reopen and review the current form before submitting.');
        } elseif ($markedChat!==null) abort(409,'The assistant chat changed. Reopen and review the current form before submitting.');
        try {$response=$next($request);}
        catch (\Throwable $exception) {
            if ($chat) $this->record($request,$chatId,$project,(int)$actor->id,$permissions,$exception instanceof HttpExceptionInterface?$exception->getStatusCode():500);
            throw $exception;
        }
        if($chat&&$response instanceof Response) $this->record($request,$chatId,$project,(int)$actor->id,$permissions,$response->getStatusCode());
        return $response;
    }

    private function record(Request $request,string $chatId,int $project,int $userId,string $permissions,int $code):void
    {
        if(!in_array($request->method(),['POST','PUT','PATCH','DELETE'],true)) return;
        $route=$request->route()?->getName();
        if(!is_string($route)||!preg_match('/^[a-zA-Z0-9_.-]{1,150}$/D',$route)||str_starts_with($route,'erp-assistant.'))return;
        try {
            AiChatMessage::create(['session_id'=>$chatId,'user_id'=>$userId,'project_id'=>$project,'type'=>'action','action'=>$route,'status'=>$code<400?'native_http_success':'native_http_failed','metadata'=>['source'=>'native_route_response','http_status'=>$code,'permissions'=>$permissions],'content'=>null]);
        } catch (\Throwable) {
            // Never alter a native mutation outcome or leak its request payload.
        }
    }
}
