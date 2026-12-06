<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('commision_voucher_details',function(Blueprint $t){
            $t->foreignId('booking_dealer_agreement_id')->nullable()->constrained('booking_dealer_agreements')->restrictOnDelete();
        });
    }
    public function down():void {
        throw new \RuntimeException('Commission attribution history must be preserved.');
    }
};
