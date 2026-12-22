<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public const DEFAULT_ROLES = [
        'superadmin', 'admin', 'operator', 'Account', 'Data Operator',
        'Partner', 'Sales Executive & Recovery', 'JPL', 'SALE Executive + Party Report',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::DEFAULT_ROLES as $name) {
                $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                if ($name === 'superadmin') {
                    $role->syncPermissions(Permission::where('guard_name', 'web')->get());
                }
                // New ordinary roles have no grants; preserve existing grants on rerun.
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
