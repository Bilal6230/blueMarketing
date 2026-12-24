<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthorizeMobileEmployee
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && (int)$user->status_id === 1 && $user->deleted_at === null, 403);
        // Existing app tokens are wildcard Sanctum tokens. Explicit CRM integration
        // tokens must never acquire employee-app access through auth:sanctum alone.
        abort_unless($user->tokenCan('*') || $user->tokenCan('mobile:employee'), 403);
        return $next($request);
    }
}
