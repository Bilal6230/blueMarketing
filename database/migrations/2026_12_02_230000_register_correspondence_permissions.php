<?php
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
return new class extends Migration {
 public function up(): void {
  foreach (['correspondence notice view','correspondence notice generate','correspondence notice print','correspondence notice dispatch','correspondence notice history','correspondence letter view','correspondence letter create','correspondence letter edit','correspondence letter issue','correspondence letter print','correspondence letter dispatch','correspondence letter revoke','correspondence template view','correspondence template create','correspondence template edit','correspondence template delete','correspondence profile view','correspondence profile create','correspondence profile edit','correspondence profile delete','correspondence category manage'] as $name) Permission::firstOrCreate(['name'=>$name,'guard_name'=>'web']);
  app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
 }
 public function down(): void { /* Preserve assigned permissions. */ }
};
