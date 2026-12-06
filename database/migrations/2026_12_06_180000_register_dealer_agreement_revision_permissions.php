<?php
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
return new class extends Migration {
 public function up():void {foreach(['read dealer agreement revision','request dealer agreement revision','approve dealer agreement revision'] as $name)Permission::findOrCreate($name,'web');app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();}
 public function down():void {throw new \RuntimeException('Agreement revision permissions must be preserved.');}
};
