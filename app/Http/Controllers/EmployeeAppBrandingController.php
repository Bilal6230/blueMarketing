<?php

namespace App\Http\Controllers;

use App\Support\EmployeeAppBranding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class EmployeeAppBrandingController extends Controller
{
    /** Public, non-sensitive bootstrap metadata only. Never return other settings. */
    public function show(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => 'App branding loaded.',
            'data' => ['launcher_icon' => EmployeeAppBranding::current()],
            'meta' => (object) [],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function save(Request $request)
    {
        abort_unless($request->user()->hasRole('superadmin')
            && $request->user()->can('update setting'), 403);

        $validated = $request->validate([
            'launcher_icon' => ['required', 'string', Rule::in(array_keys(EmployeeAppBranding::ICONS))],
        ]);

        EmployeeAppBranding::select($validated['launcher_icon']);
        $message = 'Employee app icon saved. Installed apps will apply it at their next successful branding sync.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'launcher_icon' => $validated['launcher_icon'],
            ]);
        }

        return redirect()->route('setting.index', ['tab' => 'employee-app-icon'])->with('success', $message);
    }
}
