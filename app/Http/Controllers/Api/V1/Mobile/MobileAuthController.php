<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Api\V1\Mobile\Concerns\ResolvesMobileProjectAccess;
use App\Models\User;
use App\Http\Middleware\RecordAuthenticationAudit;
use App\Support\Mobile\EmployeeScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class MobileAuthController extends BaseMobileController
{
    use ResolvesMobileProjectAccess;

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required','string','max:1024'],
            'project_id' => ['nullable', 'integer'],
        ]);

        // Serialize credential check and token creation against the profile
        // password change's user lock so old credentials cannot race revocation.
        return DB::transaction(function () use ($request,$validated) {
            $user = User::where('email', $validated['email'])->lockForUpdate()->first();

            if (!$user || !Hash::check($validated['password'], $user->password)) {
                return $this->errorResponse('invalid_credentials', 'Invalid email or password.', 401);
            }

            if ((int) ($user->status_id ?? 0) !== 1) {
                return $this->errorResponse('forbidden', 'Your account is inactive.', 403);
            }

            $projects = $this->allowedProjects($user);
            $selectedProjectId = $this->resolveSelectedProjectId($request, $user);
            $token = $user->createToken('blue_marketing_android', ['mobile:employee'])->plainTextToken;
            $request->attributes->set(RecordAuthenticationAudit::VERIFIED_USER, $user);
            $request->attributes->set(RecordAuthenticationAudit::VERIFIED_PROJECT, $selectedProjectId);

            return $this->successResponse('Login successful.', [
                'token' => $token,
                'user' => $this->transformUser($user),
                'role_names' => $this->roleNames($user),
                'permissions' => $this->permissionNames($user),
                'projects' => $this->transformProjects($projects),
                'selected_project_id' => $selectedProjectId,
                'can_switch_project' => $user->hasRole('superadmin') && $projects->count() > 1,
                'supervision' => EmployeeScope::capabilities($user),
            ])->header('Cache-Control','private, no-store');
        },3);
    }

    public function me(Request $request)
    {
        $request->validate([
            'project_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $projects = $this->allowedProjects($user);
        $selectedProjectId = $this->resolveSelectedProjectId($request, $user);

        return $this->successResponse('Current user loaded.', [
            'user' => $this->transformUser($user),
            'role_names' => $this->roleNames($user),
            'permissions' => $this->permissionNames($user),
            'projects' => $this->transformProjects($projects),
            'selected_project_id' => $selectedProjectId,
            'can_switch_project' => $user->hasRole('superadmin') && $projects->count() > 1,
            'supervision' => EmployeeScope::capabilities($user),
        ])->header('Cache-Control','private, no-store');
    }

    public function logout(Request $request)
    {
        $token=$request->user()->currentAccessToken();
        if ($token instanceof \App\Models\PersonalAccessToken) {
            if (\Illuminate\Support\Facades\Schema::hasColumns('personal_access_tokens',['mobile_push_token','mobile_push_token_hash','mobile_push_state'])) {
                app(\App\Services\Communication\MobilePush::class)->remove($request->user());
            }
            $token->delete();
        }

        $request->attributes->set(RecordAuthenticationAudit::VERIFIED_USER, $request->user());
        return $this->successResponse('Logged out successfully.');
    }
}
