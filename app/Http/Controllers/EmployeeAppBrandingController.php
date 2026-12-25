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
            'data' => EmployeeAppBranding::payload(),
            'meta' => (object) [],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function asset(string $slot,string $sha)
    {
        $asset=EmployeeAppBranding::asset($slot,$sha);
        abort_unless($asset,404);
        return response()->file($asset['path'],[
            'Content-Type'=>$asset['mime'],
            'Cache-Control'=>'public, max-age=31536000, immutable',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function media(Request $request,string $slot)
    {
        abort_unless($request->user()->hasRole('superadmin')
            && $request->user()->can('update setting'),403);
        $input=$request->validate([
            'operation'=>['required',Rule::in(['upload','reset'])],
            'media'=>['required_if:operation,upload','prohibited_if:operation,reset','file',
                'max:'.($slot==='logo'?2048:1024)],
        ]);
        if ($input['operation']==='upload') EmployeeAppBranding::upload($slot,$request->file('media'));
        else EmployeeAppBranding::reset($slot);
        $message=EmployeeAppBranding::MEDIA[$slot].' saved. Web and compatible apps pick up the changes at their next sync.';
        if ($request->expectsJson()) return response()->json(['success'=>true,'message'=>$message,
            'slot'=>$slot,'asset'=>EmployeeAppBranding::descriptor($slot)]);
        return redirect()->route('setting.index',['tab'=>'employee-app-icon'])->with('success',$message);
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
