<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration {
    public function up(): void
    {
        foreach (['read employee','create employee','update employee'] as $name) {
            Permission::firstOrCreate(['name'=>$name,'guard_name'=>'web']);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Do not delete permission records which may already be in use by roles.
    }
};
