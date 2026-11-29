<?php

namespace App\Http\Middleware;

use App\Support\Finance\FinanceActionPermission;
use Closure;
use Illuminate\Http\Request;

final class AuthorizeSharedFinanceAccountLookup
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && (int) getSelectedTown() > 0, 403);

        $allowed = $user->can('read accounting') || $user->can('create accounting')
            || $user->can('update accounting');
        if (!$allowed) {
            foreach (FinanceActionPermission::MODULES as $module) {
                foreach (['view','create','edit'] as $action) {
                    if ($user->can(FinanceActionPermission::name($module,$action))) {
                        $allowed = true;
                        break 2;
                    }
                }
            }
        }
        abort_unless($allowed, 403);
        return $next($request);
    }
}
