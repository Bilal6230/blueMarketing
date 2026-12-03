<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

return new class extends Migration {
    public function up(): void {
        Schema::create('dealers',function(Blueprint $t){
            $t->id();
            $t->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $t->foreignId('project_head_subhead_id')->unique()->constrained('project_head_subheads')->restrictOnDelete();
            $t->foreignId('lead_id')->constrained('leads')->restrictOnDelete();
            $t->string('name',160);$t->string('agency_name',160)->nullable();
            $t->string('phone',40);$t->string('phone_key',40);
            $t->string('whatsapp',40)->nullable();$t->text('address')->nullable();
            $t->boolean('ntn_available')->default(false);$t->string('ntn_number',40)->nullable();
            $t->string('cnic',15)->nullable();$t->string('cnic_key',13)->nullable();
            $t->string('visiting_card')->nullable();$t->string('photograph')->nullable();
            $t->string('agreement')->nullable();$t->text('remarks')->nullable();
            $t->boolean('is_active')->default(true);$t->unsignedBigInteger('changed_by');$t->timestamps();
            $t->unique(['project_id','phone_key']);$t->unique(['project_id','cnic_key']);
            $t->unique(['project_id','lead_id']);$t->index(['project_id','is_active','name']);
        });
        foreach(['read dealer','create dealer','update dealer','dealer status','dealer link'] as $name)
            Permission::findOrCreate($name,'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void {
        if(DB::table('dealers')->exists())throw new \RuntimeException('Dealer history exists; refusing destructive rollback.');
        Schema::dropIfExists('dealers');
    }
};
