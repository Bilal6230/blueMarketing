<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration {
    public function up(): void
    {
        // Register the permission used by existing attendance review routes.
        // Never automatically grant it to a role or user.
        Permission::findOrCreate('update attendance', 'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve assignments on rollback.
    }
};
