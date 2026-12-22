<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            if (Schema::hasTable('facings') && !DB::table('facings')->where('name','Double Road')->exists()) {
                DB::table('facings')->where('name','Doubal Road')->update(['name'=>'Double Road']);
            }
            if (Schema::hasTable('roles')) {
                foreach (DB::table('roles')->where('name','Sale Exactive & Recovery')->get() as $role) {
                    // Preserve role IDs, memberships and permissions; never merge colliding roles.
                    if (!DB::table('roles')->where('guard_name',$role->guard_name)->where('name','Sales Executive & Recovery')->exists()) {
                        DB::table('roles')->where('id',$role->id)->update(['name'=>'Sales Executive & Recovery']);
                    }
                }
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // One-way spelling correction; reverting could rename a pre-existing canonical record.
    }
};
