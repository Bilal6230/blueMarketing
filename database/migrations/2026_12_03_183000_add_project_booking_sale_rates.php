<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('projects',function(Blueprint $t){
            $t->json('booking_sale_rates')->nullable();
        });
    }
    public function down(): void {
        Schema::table('projects',fn(Blueprint $t)=>$t->dropColumn('booking_sale_rates'));
    }
};
