<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

return new class extends Migration {
    public function up():void
    {
        Schema::create('booking_document_snapshots',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('kind',16);
            $t->unsignedBigInteger('source_id');$t->unsignedInteger('revision');
            $t->string('fingerprint',64);$t->json('payload');$t->unsignedBigInteger('created_by');$t->timestamp('created_at');
            $t->unique(['project_id','kind','source_id','revision'],'booking_doc_revision_unique');
            $t->unique(['project_id','kind','source_id','fingerprint'],'booking_doc_fingerprint_unique');
        });
        Schema::create('booking_print_settings',function(Blueprint $t){
            $t->unsignedBigInteger('project_id')->primary();$t->string('mode',16)->default('full');
            $t->decimal('offset_x',5,2)->default(0);$t->decimal('offset_y',5,2)->default(0);
            $t->unsignedBigInteger('updated_by');$t->timestamps();
        });
        foreach(['print booking','manage booking print settings'] as $name)Permission::findOrCreate($name,'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down():void
    {
        if(DB::table('booking_document_snapshots')->exists()||DB::table('booking_print_settings')->exists())
            throw new \RuntimeException('Booking print history/settings exist; rollback refused.');
        Schema::dropIfExists('booking_print_settings');Schema::dropIfExists('booking_document_snapshots');
    }
};
