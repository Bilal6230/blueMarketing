<?php
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
return new class extends Migration {
 public function up():void {Permission::findOrCreate('read dealer commission eligibility','web');app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();}
 public function down():void {throw new \RuntimeException('Commission eligibility permission must be preserved.');}
};
