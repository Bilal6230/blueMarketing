<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
return new class extends Migration {
    public function up():void {
        Schema::table('projects',fn(Blueprint $t)=>$t->json('dealer_commission_policy')->nullable());
        foreach(['read dealer commission policy','update dealer commission policy'] as $name)Permission::findOrCreate($name,'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down():void {
        throw new \RuntimeException('Commission policy history must be preserved.');
    }
};
