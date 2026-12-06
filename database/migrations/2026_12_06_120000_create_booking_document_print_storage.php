<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

return new class extends Migration {
    public function up():void
    {
        Schema::table('projects',function(Blueprint $t){
            $t->json('booking_print_settings')->nullable();
        });
        Schema::table('booking_proposal_events',function(Blueprint $t){
            $t->json('print_payload')->nullable();
        });
        foreach(['print booking','manage booking print settings'] as $name)Permission::findOrCreate($name,'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down():void
    {
        throw new \RuntimeException('Print history and settings must be retained.');
    }
};
