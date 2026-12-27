<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Audit\ActivityAuditContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Audit authentication outcomes, including a wrong-password or unknown login.
 * Never copy a supplied identity, password, token, CAPTCHA or request body.
 * actor_id 0 is an explicitly unauthenticated attempt, not a user account.
 */
final class RecordAuthenticationAudit
{
    public const VERIFIED_USER = 'audit.verified_authentication_user';
    public const VERIFIED_PROJECT = 'audit.verified_authentication_project';

    public function handle(Request $request, Closure $next, ?string $action = null): Response
    {
        if ($request->method() !== 'POST') return $next($request);

        // Laravel UI's web login route is unnamed; the controller action is
        // authoritative. API routes explicitly specify login/logout.
        $action ??= $request->route()?->getActionMethod();
        if (!in_array($action, ['login', 'logout'], true)) return $next($request);
        $before = !$request->is('api/*') ? $request->user() : null;
        // The guest middleware redirects a previously authenticated browser.
        // That is neither a new login nor a failed credential attempt.
        if ($action === 'login' && $before) return $next($request);
        $response = null;
        try {
            $response = $next($request);
            return $response;
        } finally {
            try {
                $status = $response?->getStatusCode() ?? 500;
                // Web session authentication uses the guard; API controllers
                // set this server-only attribute after credential/token proof.
                $verified = $request->attributes->get(self::VERIFIED_USER);
                if (!$request->is('api/*')) {
                    $verified = $action === 'login' ? $request->user() : $before;
                }
                $success = $status >= 200 && $status < 400 && $verified instanceof User;
                if (!$request->is('api/*')) {
                    if ($action === 'login' && $request->hasSession()
                        && in_array('errors', $request->session()->get('_flash.new', []), true)) {
                        $success = false;
                    }
                    if ($action === 'logout' && $request->user()) $success = false;
                }
                if (Schema::hasTable('activity_audits')) {
                    $project = null;
                    try {
                        if ($success) {
                            $project = ActivityAuditContext::project($request, $verified,
                                $request->attributes->get(self::VERIFIED_PROJECT)
                                ?? ($action === 'login' ? $request->input('projects_id') : null));
                        }
                    } catch (\Throwable $exception) {
                        Log::warning('Authentication audit project context unavailable', ['exception' => get_class($exception)]);
                    }
                    DB::transaction(function () use ($request, $action, $success, $verified, $status, $project): void {
                        $auditId = DB::table('activity_audits')->insertGetId([
                            'actor_id' => $success ? (int) $verified->getAuthIdentifier() : 0,
                            'action' => $success ? strtoupper($action) : ($action === 'login' ? 'LOGIN_FAILED' : 'LOGOUT_FAIL'),
                            'route_name' => $request->route()?->getName() ?: 'auth.'.$action,
                            'request_path' => $request->route()?->uri() ?? 'auth/'.$action,
                            'response_status' => $status,
                            'ip_address' => $request->ip(),
                            'request_id' => Str::isUuid((string) $request->header('X-Request-ID')) ? (string) $request->header('X-Request-ID') : null,
                            'created_at' => now(),
                        ]);
                        ActivityAuditContext::write($auditId, $project, !$success);
                    });
                }
            } catch (\Throwable $exception) {
                Log::error('Authentication activity audit could not be written', [
                    'exception' => get_class($exception),
                    'action' => $action,
                ]);
            }
        }
    }
}
