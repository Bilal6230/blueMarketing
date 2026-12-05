<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\User;

class FormTokenAuth
{
    public function handle(Request $request, Closure $next)
    {
        $app_user = $request->input('app_user', $request->input('user_id'));
        $token = $request->input('token');

        if (!is_scalar($app_user) || !ctype_digit((string)$app_user) || (int)$app_user<1 || !is_string($token) || $token==='') {
            return response()->json([
                'status' => false,
                'message' => 'App User ID and token are required.',
            ], 401);
        }

        $user = User::find((int)$app_user);
        // Sanctum returns id|secret; older clients send only the secret.
        $parts=explode('|',$token,2);
        $secret=count($parts)===2?$parts[1]:$parts[0];
        $tokenId=count($parts)===2?$parts[0]:null;
        if($secret==='' || ($tokenId!==null && !ctype_digit($tokenId)))return response()->json(['message'=>'Invalid token.'],401);

        if (!$user || (int)$user->status_id!==1 || !$user->tokens()
            ->where('token', hash('sha256', $secret))
            ->when($tokenId!==null,fn($q)=>$q->where('id',$tokenId))
            ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))
            ->whereNull('deleted_at')
            ->exists()) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired token.',
            ], 401);
        }

        // Attach user to request for future use
        $request->merge(['authenticated_user' => $user]);
        $request->attributes->set('verified_form_user',$user);

        return $next($request);
    }
}
