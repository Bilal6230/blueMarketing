<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RestrictManagedMedia
{
    public function handle(Request $request, Closure $next)
    {
        // The package must never receive a caller-selected application disk.
        $check = function (array $values) use (&$check) {
            foreach ($values as $key => $value) {
                if (is_string($key) && preg_match('/disk$/i', $key)) {
                    abort_unless($value === 'managed-media', 403, 'Storage disk is not available.');
                }
                if (is_array($value)) {
                    $check($value);
                }
            }
        };
        $check($request->all());

        // Archive extraction and arbitrary text editing are not needed for managed media.
        abort_if(in_array($request->route()?->getName(), ['fm.unzip', 'fm.create-file', 'fm.update-file'], true), 403, 'This operation is disabled for managed media.');

        return $next($request);
    }
}
