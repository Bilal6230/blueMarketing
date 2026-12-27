<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Models\Role;
use RealRashid\SweetAlert\Facades\Alert;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    // Every administrative user mutation acquires the same role row first.
    // This serializes concurrent attempts to remove the last active administrator.
    private function lockSuperadminRole(): Role
    {
        return Role::where('name', 'superadmin')->where('guard_name', 'web')
            ->lockForUpdate()->firstOrFail();
    }

    private function assertSuperadminChange(Role $systemRole, ?User $target, ?string $nextRole, bool $active): void
    {
        $currentlySuperadmin = $target && $target->hasRole($systemRole);
        $willBeSuperadmin = $nextRole === null ? $currentlySuperadmin : $nextRole === $systemRole->name;
        if ($currentlySuperadmin || $willBeSuperadmin) {
            abort_unless(auth()->user()->hasRole($systemRole), 403, 'Only Super Admin can manage Super Admin accounts.');
        }
        if ($currentlySuperadmin && (int) $target->status_id === 1 && (!$willBeSuperadmin || !$active)) {
            $another = User::role($systemRole)->where('status_id', 1)
                ->where('id', '!=', $target->id)->lockForUpdate()->first(['users.id']);
            abort_unless($another, 409, 'At least one active Super Admin must remain.');
        }
    }

    private function selectedRole(string $name): Role
    {
        return Role::where('name', $name)->where('guard_name', 'web')->firstOrFail();
    }

    private function rethrowSecurityFailure(\Throwable $exception): void
    {
        if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
            || $exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
            throw $exception;
        }
    }

    public function index()
    {
        $x['title']     = 'User';
        $x['data']      = User::query()->with('roles')->get();
        $x['role']      = Role::query()->get();
        $x['robinUserAccess'] = app(\App\Services\Assistant\AssistantAccess::class)->manageableUserStates(auth()->user(), $x['data']);
        $x['assistantName'] = app(\App\Services\Assistant\AssistantSettings::class)->displayName();
        $x['showAssistantAccessColumn'] = auth()->user()->hasRole('superadmin')
            && auth()->user()->can('read user') && auth()->user()->can('update user');

        $projects = Project::get();
        $x['projects'] = $projects;

        return view('admin.user', $x);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'          => ['required', 'string', 'max:255'],
            'email'         => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password'      => ['required', 'string'],
            'nic_number'    => ['required', 'regex:/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/'],
            'phone_number'  => ['required', 'numeric'],
            'avatar'        => ['nullable', 'image', 'mimes:jpg,png,jpeg,gif,webp', 'max:2048'],
            'project_id'    => ['required'],
            'status_id'     => ['required', 'boolean'],
            'gender'        => ['required', 'in:male,female,other'],
            'role'          => ['required', 'string', 'exists:roles,name'],
        ]);

        if ($validator->fails()) {
            return $request->expectsJson() ? response()->json(['message' => 'Please correct the form fields.', 'errors' => $validator->errors()], 422) : back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $systemRole = $this->lockSuperadminRole();
            $role = $this->selectedRole($request->role);
            $this->assertSuperadminChange($systemRole, null, $role->name, $request->boolean('status_id'));
            // Save avatar file
            $image_path = $request->hasFile('avatar') ? $request->file('avatar')->store('avatar', 'public') : null;
            if ($request->hasFile('avatar') && !$image_path) throw new \RuntimeException('Avatar upload failed.');

            // Create the user
            $user = User::create([
                'name'          => $request->name,
                'email'         => $request->email,
                'gender'        => $request->gender,
                'nic_number'    => $request->nic_number,
                'phone_number'  => $request->phone_number,
                'department'    => $request->department ?? 'N/A',
                'address'       => $request->address ?? 'N/A',
                'avatar'        => $image_path,
                'project_id'    => $request->project_id,
                'status_id'     => $request->status_id,
                'password'      => bcrypt($request->password),
            ]);

            // Assign role
            $user->assignRole($role);

            DB::commit();

            // Redirect with success message
            return $request->expectsJson() ? response()->json(['success' => true, 'message' => 'User created successfully.']) : redirect()->route('users.index')->with('success', 'User created successfully!');
        } catch (\Throwable $th) {
            DB::rollback();
            $this->rethrowSecurityFailure($th);
            //Log::error('User creation failed: ' . $th->getMessage(), ['trace' => $th->getTraceAsString()]);
            return $request->expectsJson() ? response()->json(['message' => 'Unable to create user.'], 422) : back()->with('error', 'Unable to create user.');
        }
    }


    public function avatar(int $id)
    {
        $path=User::whereKey($id)->value('avatar');
        if (!is_string($path) || !preg_match('~^avatar/[A-Za-z0-9._-]+$~D',$path) || !Storage::disk('public')->exists($path)) {
            return redirect(asset('images/default-avatar.svg'));
        }
        $mime=Storage::disk('public')->mimeType($path);
        if (!in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true)) return redirect(asset('images/default-avatar.svg'));
        return Storage::disk('public')->response($path,null,[
            'Cache-Control'=>'private, no-store, max-age=0',
            'X-Content-Type-Options'=>'nosniff',
            'Content-Security-Policy'=>"default-src 'none'; sandbox",
        ]);
    }

    public function show(Request $request)
    {
        $user = UserResource::collection(User::where(['id' => $request->id])->get());
        //return $user[0];
        return response()->json([
            'status'    => Response::HTTP_OK,
            'message'   => 'Data user by id',
            'data'      => $user[0]
        ], Response::HTTP_OK);
    }
    public function toggleStatus(Request $request)
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'status_id' => ['required', 'boolean']]);
        $user = DB::transaction(function () use ($data): User {
            $systemRole = $this->lockSuperadminRole();
            $user = User::whereKey($data['id'])->lockForUpdate()->firstOrFail();
            $this->assertSuperadminChange($systemRole, $user, null, (bool) $data['status_id']);
            $user->status_id = $data['status_id'];
            $user->save();
            return $user;
        });

        return response()->json([
            'success' => true,
            'updated_at' => (string) $user->updated_at,
            'message' => $user->status_id ? 'User Activated Successfully' : 'User Deactivated Successfully'
        ]);
    }

    public function toggleRobin(Request $request, \App\Services\Assistant\AssistantAccess $access)
    {
        $data = $request->validate(['id'=>['required','integer','min:1'],
            'enabled'=>['required','boolean'],'revision'=>['required','integer','min:0']]);
        $state = $access->saveUser($request->user(), (int)$data['id'], (bool)$data['enabled'], (int)$data['revision']);
        $name = app(\App\Services\Assistant\AssistantSettings::class)->displayName();
        return response()->json($state + ['success'=>true,'message'=>$state['enabled'] ?
            $name.' account access activated. Role permission and global activation are still required.' :
            $name.' account access deactivated.'])->header('Cache-Control','private, no-store');
    }

    public function update(Request $request)
    {
        $rules = [
            'name'      => ['required', 'string', 'max:255'],
            'password'  => ['nullable', 'string'],
            'role'      => ['required', 'string'],
            'project_id' => ['required'],
            'status_id'  => ['required', 'boolean'],
            'avatar'    => ['nullable', 'image', 'mimes:jpg,png,jpeg,gif,webp', 'max:2048'],
            'nic_number' => ['nullable', 'regex:/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/'],
        ];

        if ($request->email != $request->old_email) {
            $rules['email'] = ['required', 'string', 'email', 'max:255', 'unique:users'];
        } else {
            $rules['email'] = ['required', 'string', 'email', 'max:255'];
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return $request->expectsJson() ? response()->json(['message' => 'Please correct the form fields.', 'errors' => $validator->errors()], 422) : back()->withErrors($validator)->withInput();
        }

        $data = [
            'name'          => $request->name,
            'email'         => $request->email,
            'gender'        => $request->gender,
            'nic_number'    => $request->nic_number,
            'phone_number'  => $request->phone_number,
            'department'    => $request->department,
            'address'       => $request->address,
            'description'   => $request->description,
            'project_id'    => $request->project_id,
            'status_id'     => $request->status_id,
        ];

        if (!empty($request->password)) {
            $data['password'] = bcrypt($request->password);
        }

        DB::beginTransaction();
        try {
            $systemRole = $this->lockSuperadminRole();
            $user = User::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $role = $this->selectedRole($request->role);
            $this->assertSuperadminChange($systemRole, $user, $role->name, $request->boolean('status_id'));

            // Handle avatar upload
            if ($request->hasFile('avatar')) {
                //dd("asdasd");
                // Delete the old avatar if it exists
                // if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                //     Storage::disk('public')->delete($user->avatar);
                // }

                // Store the new avatar
                $data['avatar'] = $request->file('avatar')->store('avatar', 'public');
                if (!$data['avatar']) throw new \RuntimeException('Avatar upload failed.');
            }

            if (!$request->has('nic_number')) unset($data['nic_number']);
            $user->update($data);
            $user->syncRoles($role);
            // A role-only change must still advance the user directory's Updated time.
            $user->touch();

            DB::commit();
            if (!$request->expectsJson()) Alert::success('Notification', 'User updated.')->toToast();
        } catch (\Throwable $th) {
            DB::rollback();
            $this->rethrowSecurityFailure($th);
            if ($request->expectsJson()) return response()->json(['message' => 'Unable to update user.'], 422);
            Alert::error('Notification', 'Unable to update user.')->toToast();
        }

        return $request->expectsJson() ? response()->json(['success' => true, 'message' => 'User updated.']) : back();
    }


    public function destroy(Request $request)
    {
        try {
            $data = $request->validate(['id' => ['required', 'integer']]);
            DB::transaction(function () use ($data): void {
                $systemRole = $this->lockSuperadminRole();
                $user = User::whereKey($data['id'])->lockForUpdate()->firstOrFail();
                $this->assertSuperadminChange($systemRole, $user, null, false);
                $user->delete();
            });
            if (!$request->expectsJson()) Alert::success('Notification', 'User deleted.')->toToast();
        } catch (\Throwable $th) {
            $this->rethrowSecurityFailure($th);
            if ($th instanceof \Illuminate\Validation\ValidationException) throw $th;
            if ($request->expectsJson()) return response()->json(['message' => 'Unable to delete user.'], 422);
            Alert::error('Notification', 'Unable to delete user.')->toToast();
        }
        return $request->expectsJson() ? response()->json(['success' => true, 'message' => 'User deleted.']) : back();
    }
}
