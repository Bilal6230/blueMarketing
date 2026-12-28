<?php

namespace App\Http\Middleware;

use Closure;
use App\Support\Audit\ActivityAuditCapture;
use App\Support\Audit\ActivityAuditContext;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

final class RecordActivityAudit
{
    /**
     * Log authenticated mutations after the response was produced. Never log
     * credentials, cookies, query strings, POST body or attachments.
     * Transactional row capture allows selected accounting amounts only.
     * Finance posting and authorization remain handled by their existing code.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Capture only authenticated admin mutations; avoid listeners on reads.
        $capture = null;
        $captureToken = null;
        $project = null;
        $actor = $request->user();
        if ($actor && in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            try {
                $project = ActivityAuditContext::project($request, $actor);
            } catch (\Throwable $exception) {
                // Never let scope metadata prevent business execution.
                Log::warning('Audit project context unavailable', ['exception' => get_class($exception)]);
            }
            $capture = new ActivityAuditCapture();
            $capture->start();
            // The same connection is used by transactional JV/ledger writes.
            // Database triggers store verified row snapshots only under this
            // server-generated token; the snapshots roll back with the write.
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                try {
                    $captureToken = (string) Str::uuid();
                    DB::statement('SET @activity_audit_token = ?', [$captureToken]);
                } catch (\Throwable $exception) {
                    $captureToken = null;
                    Log::error('Audit row capture token could not be activated', [
                        'exception' => get_class($exception),
                    ]);
                }
            }
        }
        $pendingException = null;
        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            // Preserve committed writes even if the controller terminates
            // by throwing rather than returning an HTTP response. Continue
            // auditing with the known status, then rethrow the original exception.
            $pendingException = $exception;
            $status = match (true) {
                $exception instanceof \Illuminate\Validation\ValidationException => $exception->status,
                $exception instanceof \Illuminate\Auth\Access\AuthorizationException => 403,
                $exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => 404,
                $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
            $response = new Response('', $status);
        } finally {
            if ($capture) $capture->stop();
            if ($captureToken) {
                try {
                    DB::statement('SET @activity_audit_token = NULL');
                } catch (\Throwable $exception) {
                    Log::error('Audit row capture token could not be cleared', [
                        'exception' => get_class($exception),
                    ]);
                }
            }
        }

        try {
            $method = strtoupper($request->method());
            $route = $request->route();
            $routeName = $route ? $route->getName() : null;
            if (!$actor || !in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
                || !$route || str_starts_with((string) $routeName, 'activity-audit.')) {
                return $response;
            }

            // A 4xx/5xx HTTP response is not proof that a database transaction
            // rolled back. If a write committed before a validation/error response,
            // preserve its actual response status and the observed changes.
            // Write-free failures of explicitly sensitive mutation endpoints
            // are separate rejected attempts, never claimed database changes.
            // An audit schema migration is required before recording can begin.
            try {
                if (!Schema::hasTable('activity_audits')) {
                    return $response;
                }
                // POST is commonly used for read-only AJAX lookups in this ERP.
                // Persist observed writes, trigger-backed rows and a small
                // allowlist of explicit administrative attempts/saves.
                $hasCapturedRows = $captureToken && Schema::hasTable('activity_audit_impacts')
                    && DB::table('activity_audit_impacts')
                        ->where('request_token', $captureToken)
                        ->whereNull('activity_audit_id')->exists();
                $action = $method;
                if (!$hasCapturedRows && (!$capture || !$capture->hasObservedWrites())) {
                    if ($this->sensitiveMutation((string) $routeName) && $this->rejected($request, $response)) {
                        $action = 'REJECTED';
                    } elseif ($routeName === 'setting.update' && !$this->rejected($request, $response)) {
                        // Information & Contact deliberately saves a valid
                        // unchanged form as well. Record that confirmation,
                        // but do not manufacture a row update or impact.
                        $action = 'SAVE';
                    } else {
                        return $response;
                    }
                }
                // A global or multi-project write is not safe for project-only
                // audit readers even when a single project was selected.
                $global = ActivityAuditContext::globalRoute($routeName)
                    || ($project !== null && $capture && $capture->hasOtherProject($project));
                if (!$global && $project !== null && $hasCapturedRows) {
                    $global = DB::table('activity_audit_impacts')->where('request_token', $captureToken)
                        ->whereNull('activity_audit_id')
                        ->where(fn ($query) => $query->where('before_values->project_id', '<>', (string) $project)
                            ->orWhere('after_values->project_id', '<>', (string) $project))->exists();
                }
                DB::transaction(function () use ($actor, $routeName, $request, $response, $capture, $captureToken, $action, $project, $global): void {
                $auditId = DB::table('activity_audits')->insertGetId([
                    'actor_id' => (int) $actor->getAuthIdentifier(),
                    'action' => $action,
                    'route_name' => $routeName ? mb_substr((string) $routeName, 0, 160) : null,
                    'request_path' => mb_substr($action === 'REJECTED' ? $request->route()->uri() : $request->path(), 0, 255),
                    'response_status' => $response->getStatusCode(),
                    'ip_address' => $request->ip(),
                    'request_id' => Str::isUuid((string) $request->header('X-Request-ID')) ? (string) $request->header('X-Request-ID') : null,
                    'created_at' => now(),
                ]);
                ActivityAuditContext::write($auditId, $project, $global);
                if ($capture && Schema::hasTable('activity_audit_impacts')) {
                    $capturedTables = [];
                    if ($captureToken) {
                        // The trigger rows already committed (or disappeared
                        // with the rolled-back source transaction).
                        $capturedTables = DB::table('activity_audit_impacts')
                            ->where('request_token', $captureToken)
                            ->whereNull('activity_audit_id')
                            ->distinct()->pluck('table_name')->all();
                        DB::table('activity_audit_impacts')
                            ->where('request_token', $captureToken)
                            ->whereNull('activity_audit_id')
                            ->update(['activity_audit_id' => $auditId, 'request_token' => null]);
                    }
                    $impacts = array_values(array_filter($capture->impacts(), function (array $impact) use ($capturedTables): bool {
                        return $impact['capture_type'] !== 'eloquent_row' ||
                            !in_array($impact['table_name'], $capturedTables, true);
                    }));
                    foreach (array_chunk($impacts, 75) as $items) {
                        DB::table('activity_audit_impacts')->insert(array_map(
                            fn (array $impact): array => $impact + [
                                'activity_audit_id' => $auditId,
                                'created_at' => now(),
                            ], $items
                        ));
                    }
                }
                });
            } catch (\Throwable $exception) {
                // Audit storage failures must not replay a successfully committed
                // financial transaction, but must be visible to operators.
                Log::error('Activity audit could not be written', [
                    'exception' => get_class($exception),
                    'route' => $routeName,
                    'actor_id' => (int) $actor->getAuthIdentifier(),
                ]);
            }
            return $response;
        } finally {
            if ($pendingException !== null) {
                throw $pendingException;
            }
        }
    }

    private function sensitiveMutation(string $route): bool
    {
        // Explicit write routes only: many POST routes elsewhere are data
        // lookups, previews, filter options or directory requests.
        if (preg_match('/^(?:user|role|permission|project|project\.zone|project\.plot|project\.plot\.blocks|area|dealers|employee-definitions|accounting\.types|correspondence\.templates)\.(?:store|update|destroy|status|status\.toggle)$/', $route)
            || preg_match('/^accounting\.(?:head|subhead|group|category)_(?:store|update|destroy|assign_head|merge_apply)$/', $route)
            || in_array($route, ['staff.save','correspondence.templates.defaults','employee-attendance.prepare',
                'employee-attendance.refresh-unreviewed','employee-attendance.review','employee-payroll.snapshot',
                'employee-payroll.payment.link','employee-payroll.rework','employee-payroll.project-policy.save','employee-leave.store','employee-leave.decide'], true)) {
            return true;
        }
        if (str_starts_with($route, 'setting.') || str_starts_with($route, 'finance.voucher-settings.')
            || str_starts_with($route, 'project.plot-settings.') || in_array($route, ['erp-assistant.save','erp-assistant.admin.user-limits','user.robin.toggle'],true)) {
            return !preg_match('/(?:\.show|\.test|\.detail|\.preview)$/', $route);
        }

        return (bool) preg_match('/(?:^|\.)(?:approvals?|approveadmin|rejectadmin|approve|reject|approval)(?:\.|$)/', $route)
            || $route === 'attendance.device.save';
    }

    private function rejected(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) return true;
        if ($response->isRedirection() && $request->hasSession()) {
            // HTML form validation returns a redirect. Check only errors
            // newly flashed by this request; never inspect their contents.
            $flashed = $request->session()->get('_flash.new', []);
            if (array_intersect(['errors', 'error'], $flashed)) return true;
            // Legacy controllers use SweetAlert's flashed icon instead of a
            // validation error. Inspect only the indicator, never its text.
            if (in_array('alert.config', $flashed, true)) {
                $alert = $request->session()->get('alert.config');
                if (is_string($alert) && (json_decode($alert, true)['icon'] ?? null) === 'error') return true;
            }
        }
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            // A few legacy endpoints return HTTP 200 with an explicit error.
            return is_array($data) && (($data['success'] ?? null) === false
                || ($data['status'] ?? null) === false
                || ($data['status'] ?? null) === 'error');
        }
        return false;
    }
}
