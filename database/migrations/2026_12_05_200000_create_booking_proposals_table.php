<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

return new class extends Migration {
    public function up(): void {
        Schema::create('booking_proposals',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('plot_id');
            $t->unsignedBigInteger('root_id')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->string('status',20)->default('draft');
            $t->date('valid_until');
            $t->decimal('total_price',10,2);
            $t->json('snapshot');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('converted_booking_id')->nullable()->unique();
            $t->timestamps();
            $t->unique(['root_id','revision']);
            $t->index(['project_id','status','valid_until']);
        });
        foreach(['read booking proposal','create booking proposal','update booking proposal','accept booking proposal','convert booking proposal','print booking proposal'] as $name)
            Permission::findOrCreate($name,'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void {
        if(DB::table('booking_proposals')->exists()) throw new \RuntimeException('Proposal history exists; refusing destructive rollback.');
        Schema::dropIfExists('booking_proposals');
    }
};
