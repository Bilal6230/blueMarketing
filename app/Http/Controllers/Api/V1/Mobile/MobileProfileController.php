<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\MyProfileController;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class MobileProfileController extends BaseMobileController
{
    public function avatar(Request $request, MyProfileController $profile)
    {
        // Same self-only managed avatar response as the web profile, including
        // safe MIME checks, no arbitrary path/user parameter and private cache.
        $request->user()->refresh();
        return $profile->avatar($request);
    }

    public function update(Request $request)
    {
        $data=$request->validate([
            'name'=>['required','string','max:255','not_regex:/[<>\x00-\x1F\x7F]/u'],
            'gender'=>['sometimes','required','in:male,female,other'],
            'phone_number'=>['sometimes','required','string','max:30','regex:/^[0-9+\-() ]+$/D'],
            'avatar'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:5120','dimensions:max_width=4096,max_height=4096'],
        ]);
        $name=trim($data['name']);
        if ($name==='') throw ValidationException::withMessages(['name'=>'Enter your name.']);
        $actor=$request->user();
        $newAvatar=null;
        if ($request->hasFile('avatar')) {
            try {
                $newAvatar=$request->file('avatar')->store('avatar','public');
                if (!is_string($newAvatar) || !Storage::disk('public')->exists($newAvatar)) {
                    throw new \RuntimeException('Avatar upload did not persist.');
                }
            } catch (\Throwable $e) {
                if (is_string($newAvatar)) Storage::disk('public')->delete($newAvatar);
                report($e);
                return response()->json(['message'=>'Profile image could not be saved.',
                    'errors'=>['avatar'=>['Image upload failed on server storage.']]],500);
            }
        }
        try {
            [$user,$previous]=DB::transaction(function () use ($actor,$newAvatar,$name,$data) {
                $user=User::query()->where('status_id',1)->lockForUpdate()->findOrFail($actor->id);
                $previous=$user->avatar;
                $user->name=$name;
                // Preserve missing fields from installed legacy APKs.
                if (array_key_exists('gender',$data)) $user->gender=$data['gender'];
                if (array_key_exists('phone_number',$data)) $user->phone_number=trim($data['phone_number']);
                if ($newAvatar!==null) $user->avatar=$newAvatar;
                $user->save();
                return [$user,$previous];
            },3);
        } catch (\Throwable $e) {
            if ($newAvatar!==null) Storage::disk('public')->delete($newAvatar);
            throw $e;
        }
        // Never delete another user's shared image or a path outside the
        // managed avatar directory. A committed profile survives cleanup failure.
        if ($newAvatar!==null && is_string($previous) && preg_match('~^avatar/[A-Za-z0-9._-]+$~D',$previous)
            && $previous!==$newAvatar && !User::withTrashed()->where('avatar',$previous)->exists()) {
            try { Storage::disk('public')->delete($previous); } catch (\Throwable $e) { report($e); }
        }
        $actor->refresh();
        return $this->successResponse('Your profile has been updated successfully.',['user'=>$this->transformUser($user)])
            ->header('Cache-Control','private, no-store');
    }

    public function password(Request $request)
    {
        $data=$request->validate([
            'current_password'=>['required','string','max:1024'],
            'password'=>['required','string','confirmed','max:72',Password::min(8)],
            'password_confirmation'=>['required','string','max:72'],
        ]);
        if (strlen($data['password'])>72) throw ValidationException::withMessages(['password'=>'Password must be at most 72 bytes.']);
        $actor=$request->user();
        $current=$actor->currentAccessToken();
        abort_unless($current instanceof PersonalAccessToken
            && $current->tokenable_type===$actor->getMorphClass()
            && (int)$current->tokenable_id===(int)$actor->id,403,'A mobile access token is required.');
        DB::transaction(function () use ($actor,$current,$data) {
            $user=User::query()->where('status_id',1)->lockForUpdate()->findOrFail($actor->id);
            abort_unless($user->tokens()->whereKey($current->id)->lockForUpdate()->first(),403,'Current mobile session is no longer active.');
            if (!Hash::check($data['current_password'],$user->password)) {
                throw ValidationException::withMessages(['current_password'=>'Current password is incorrect.']);
            }
            $user->password=Hash::make($data['password']);
            if (Schema::hasColumn('users','remember_token')) $user->remember_token=Str::random(60);
            $user->save();
            // Keep the authenticated device logged in. Other employee sessions
            // cannot keep old credentials or notification registration; unrelated
            // explicit integration tokens retain their independent authority.
            $hasPush=Schema::hasColumns('personal_access_tokens',['mobile_push_token','mobile_push_token_hash','mobile_push_state']);
            foreach ($user->tokens()->where('id','!=',$current->id)->lockForUpdate()->get() as $token) {
                $abilities=(array)$token->abilities;
                $mobile=in_array('mobile:employee',$abilities,true)
                    || (in_array('*',$abilities,true) && (in_array($token->name,['blue_marketing_android','flutter_token'],true)
                        || ($hasPush && $token->mobile_push_token_hash!==null)));
                if (!$mobile) continue;
                if ($hasPush) $token->forceFill(['mobile_push_token'=>null,'mobile_push_token_hash'=>null,'mobile_push_state'=>null])->save();
                $token->delete();
            }
        },3);
        $actor->refresh();
        return $this->successResponse('Password changed successfully.',['password_changed'=>true])
            ->header('Cache-Control','private, no-store');
    }
}
