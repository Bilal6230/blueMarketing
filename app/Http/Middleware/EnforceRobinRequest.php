<?php

namespace App\Http\Middleware;

use App\Services\Assistant\AssistantSettings;
use App\Services\Assistant\ErpModuleCatalog;
use Closure;
use Illuminate\Http\Request;

/** The ordinary ERP route retains its own permission and validation checks. */
final class EnforceRobinRequest
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->header('X-ERP-Assistant') === '1' || $request->input('_erp_assistant') === '1') {
            $actor = $request->user();
            $v = $actor ? app(AssistantSettings::class)->activeFor($actor) : null;
            $stamp = $v['_access_stamp'] ?? null;
            if (!$stamp || $request->session()->get('erp.assistant.access_stamp') !== $stamp) {
                $request->session()->forget(['erp.assistant.draft','erp.assistant.handoff','erp.assistant.clarification','erp.assistant.access_stamp']);
                abort(403, 'Assistant is disabled or your access is inactive. Reopen '.app(AssistantSettings::class)->displayName().' before submitting.');
            }
            app(ErpModuleCatalog::class)->project($actor);
        }
        return $next($request);
    }
}
