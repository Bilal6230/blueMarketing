<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Finance\RolePermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class RoleController extends Controller
{
    /**
     * Role permissions are archival pivot rows. Archived assignments must not
     * be presented as active grants or silently restored when editing a role.
     */
    private function activePermissionNames(Role $role): array
    {
        return DB::table('role_has_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $role->id)
            ->where('p.guard_name', $role->guard_name)
            ->when(Schema::hasColumn('role_has_permissions', 'deleted_at'),
                fn ($query) => $query->whereNull('rp.deleted_at'))
            ->orderBy('p.name')
            ->pluck('p.name')->all();
    }

    private function rows(): array
    {
        $roles = Role::orderBy('id')->get();
        $actors = [];
        if (Schema::hasColumn('roles', 'updated_by')) {
            $ids = $roles->pluck('updated_by')->filter()->unique()->all();
            $actors = User::whereIn('id', $ids)->pluck('name', 'id')->all();
        }
        return $roles->map(function ($role) use ($actors): array {
            return [
                'id' => (int) $role->id,
                'name' => (string) $role->name,
                'guard' => (string) $role->guard_name,
                'updated' => optional($role->updated_at)->format('Y-m-d H:i:s'),
                'updated_by' => $actors[$role->updated_by ?? 0] ?? '—',
                'permissions' => $this->activePermissionNames($role),
                'locked' => in_array(strtolower($role->name), ['superadmin','super-admin'], true),
            ];
        })->all();
    }

    public function index(Request $request)
    {
        $rows = $this->rows();
        if ($request->wantsJson()) {
            return response()->json(['status'=>'success','data'=>$rows]);
        }
        $permissions = Permission::orderBy('name')->get(['id','name','guard_name']);
        return view('admin.role', [
            'title'=>'Roles & Permissions',
            'roleRows'=>$rows,
            'permissionRows'=>$permissions->map(fn ($p)=>[
                'name'=>(string)$p->name,
                'guard'=>(string)$p->guard_name,
                'category'=>RolePermissionCatalog::category((string)$p->name),
                'module'=>RolePermissionCatalog::generalModule((string)$p->name),
                'module_label'=>RolePermissionCatalog::generalModuleLabel(
                    RolePermissionCatalog::generalModule((string)$p->name)
                ),
            ])->values()->all(),
            'legacyCount'=>$permissions->filter(fn($p)=>RolePermissionCatalog::isLegacyVoucher((string)$p->name))->count(),
            'financeDefinitions'=>collect(\App\Support\Finance\FinanceActionPermission::MODULES)->map(fn($module)=>[
                'module'=>$module,
                'label'=>RolePermissionCatalog::moduleLabel($module),
                'actions'=>RolePermissionCatalog::moduleActions($module),
            ])->all(),
        ]);
    }

    private function validatePayload(Request $request, ?Role $role = null): array
    {
        $data = $request->validate([
            'name'=>['required','string','max:255'],
            'guard_name'=>['required',Rule::in(['web','api'])],
            'permissions'=>['sometimes','array'],
            'permissions.*'=>['string','distinct','max:255'],
        ]);
        $name = trim($data['name']);
        $guard = $data['guard_name'];
        abort_if(in_array(strtolower($name), ['superadmin', 'super-admin'], true), 403, 'Protected system role.');
        if ($role && $role->guard_name !== $guard) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'guard_name'=>'A role guard cannot be changed while editing. Create a new role for the other guard.',
            ]);
        }
        // Include soft-archived roles: the database retains a unique name+guard index.
        $duplicate = DB::table('roles')->where('name',$name)->where('guard_name',$guard)
            ->when($role,fn($q)=>$q->where('id','!=',$role->id))->exists();
        if ($duplicate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'name'=>'A role with this name and guard already exists.',
            ]);
        }
        $selected = array_values(array_unique($data['permissions'] ?? []));
        if (array_filter($selected, fn($name)=>RolePermissionCatalog::isLegacyVoucher($name) || RolePermissionCatalog::isUnusedModuleToggle($name))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'permissions'=>'Legacy or nonfunctional module permissions cannot be added through the modern role editor.',
            ]);
        }
        $available = Permission::where('guard_name',$guard)->whereIn('name',$selected)
            ->pluck('name')->all();
        if (count($available) !== count($selected)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'permissions'=>'One or more permissions are not available for this guard.',
            ]);
        }
        // Existing permissions excluded from the streamlined editor must not
        // vanish when an admin edits only visible role choices. Preserve the
        // unexposed finance actions and historical generic grants, but never
        // allow adding them through the new role form.
        if ($role) {
            $hidden = Permission::where('guard_name',$guard)
                ->whereIn('name',$this->activePermissionNames($role))->get()
                ->filter(function ($permission): bool {
                $name = (string)$permission->name;
                if (RolePermissionCatalog::isLegacyVoucher($name) || RolePermissionCatalog::isUnusedModuleToggle($name)) return true;
                if (!RolePermissionCatalog::isFinanceAction($name)) return false;
                foreach (\App\Support\Finance\FinanceActionPermission::MODULES as $module) {
                    $prefix = 'finance '.$module.' ';
                    if (str_starts_with($name,$prefix)) {
                        return !in_array(substr($name,strlen($prefix)),
                            RolePermissionCatalog::moduleActions($module),true);
                    }
                }
                return true;
            })->pluck('name')->all();
            $available = array_values(array_unique(array_merge($available,$hidden)));
        }
        return ['name'=>$name,'guard_name'=>$guard,'permissions'=>$available];
    }

    private function assertSavedPermissions(Role $role, array $expected): void
    {
        $actual = $this->activePermissionNames($role);
        sort($expected);
        sort($actual);
        if ($actual !== $expected) {
            // A successful HTTP response must mean the pivot assignments really
            // match the requested role grants. Roll back on a mismatch.
            throw \Illuminate\Validation\ValidationException::withMessages([
                'permissions' => 'Role permissions could not be saved consistently. No changes were applied.',
            ]);
        }
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasRole('superadmin'), 403, 'Only Super Admin can manage roles and grants.');
        $data = $this->validatePayload($request);
        $role = DB::transaction(function () use ($data) {
            $role = Role::create(['name'=>$data['name'],'guard_name'=>$data['guard_name']]);
            $role->syncPermissions($data['permissions']);
            $this->assertSavedPermissions($role, $data['permissions']);
            if (Schema::hasColumn('roles','updated_by')) {
                DB::table('roles')->where('id',$role->id)->update(['updated_by'=>auth()->id()]);
            }
            return $role;
        });
        return $request->wantsJson()
            ? response()->json(['status'=>'success','message'=>'Role created successfully.','id'=>$role->id],201)
            : redirect()->route('role.index')->with('success','Role created successfully.');
    }

    public function show(Request $request)
    {
        $data = $request->validate(['id'=>['required','integer','min:1']]);
        $role = Role::findOrFail($data['id']);
        // Always read directly from role_has_permissions when opening Edit.
        // Avoid reusing stale role listings or an already-loaded relation.
        $grants = $this->activePermissionNames($role);
        return response()->json([
            'status' => Response::HTTP_OK,
            'message' => 'Role loaded',
            'data' => [
                'id' => (int) $role->id,
                'name' => (string) $role->name,
                'guard' => (string) $role->guard_name,
                'permissions' => $grants,
                'updated' => optional($role->updated_at)->format('Y-m-d H:i:s'),
            ],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->hasRole('superadmin'), 403, 'Only Super Admin can manage roles and grants.');
        $id = $request->validate(['id'=>['required','integer','min:1']])['id'];
        $role = Role::with('permissions')->findOrFail($id);
        abort_if(in_array(strtolower($role->name),['superadmin','super-admin'],true),403,'Protected system role.');
        $data = $this->validatePayload($request,$role);
        DB::transaction(function () use ($role,$data) {
            $role->update(['name'=>$data['name'],'guard_name'=>$data['guard_name']]);
            $role->syncPermissions($data['permissions']);
            $this->assertSavedPermissions($role, $data['permissions']);
            if (Schema::hasColumn('roles','updated_by')) {
                DB::table('roles')->where('id',$role->id)->update(['updated_by'=>auth()->id()]);
            }
        });
        return $request->wantsJson()
            ? response()->json(['status'=>'success','message'=>'Role and permissions updated.'])
            : redirect()->route('role.index')->with('success','Role updated.');
    }

    public function destroy(Request $request)
    {
        abort_unless($request->user()->hasRole('superadmin'), 403, 'Only Super Admin can manage roles and grants.');
        $id = $request->validate(['id'=>['required','integer','min:1']])['id'];
        DB::transaction(function () use ($id) {
            $role = Role::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if(in_array(strtolower($role->name),['superadmin','super-admin'],true),403,'Protected system role.');
            $inUse = DB::table('model_has_roles')->where('role_id',$role->id)->exists();
            abort_if($inUse,409,'This role is assigned to users. Reassign them before archiving it.');
            // The Role model uses SoftDeletes. Never remove its grants or row physically.
            $role->delete();
        });
        return $request->wantsJson()
            ? response()->json(['status'=>'success','message'=>'Role archived successfully.'])
            : redirect()->route('role.index')->with('success','Role archived.');
    }
}
