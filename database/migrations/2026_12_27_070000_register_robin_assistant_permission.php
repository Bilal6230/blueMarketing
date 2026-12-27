<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\Assistant\AssistantAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $permission = Permission::firstOrCreate(['name'=>AssistantAccess::PERMISSION,'guard_name'=>'web']);
            // Bootstrap only the protected owner roles. All other roles opt in
            // through the existing permission editor; no existing grant is removed.
            foreach (Role::where('guard_name','web')->whereIn('name',['superadmin','super-admin'])->get() as $role) {
                $role->givePermissionTo($permission);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve explicitly administered grants on rollback.
    }
};
