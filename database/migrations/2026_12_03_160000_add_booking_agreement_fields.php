<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

return new class extends Migration {
    public function up(): void {
        Schema::table('bookings',function(Blueprint $t){
            $t->json('buyer_snapshot')->nullable();
            $t->json('agreement_details')->nullable();
        });
        Schema::table('leads',function(Blueprint $t){
            $t->string('email',255)->nullable();
            $t->string('whatsapp',40)->nullable();
        });
        Schema::create('booking_dealer_agreements',function(Blueprint $t){
            $t->id();$t->foreignId('booking_id')->constrained()->restrictOnDelete();
            $t->foreignId('dealer_id')->constrained()->restrictOnDelete();
            $t->string('dealer_name');$t->string('commission_type',16);
            $t->string('basis',24);$t->decimal('percentage',7,4)->nullable();
            $t->decimal('agreed_amount',14,2);$t->text('remarks')->nullable();
            $t->unsignedBigInteger('decided_by');$t->string('attachment')->nullable();
            $t->timestamps();$t->unique(['booking_id','dealer_id']);
        });
        foreach(['update booking buyer','update booking crm','update booking agreement'] as $name)
            Permission::findOrCreate($name,'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void {
        if(DB::table('booking_dealer_agreements')->exists()||DB::table('bookings')->whereNotNull('buyer_snapshot')->orWhereNotNull('agreement_details')->exists()||DB::table('leads')->whereNotNull('email')->orWhereNotNull('whatsapp')->exists())
            throw new \RuntimeException('Booking agreement history exists; rollback refused.');
        Schema::dropIfExists('booking_dealer_agreements');
        Schema::table('bookings',fn(Blueprint $t)=>$t->dropColumn(['buyer_snapshot','agreement_details']));
        Schema::table('leads',fn(Blueprint $t)=>$t->dropColumn(['email','whatsapp']));
    }
};
