<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void
    {
        Schema::create('dealer_commission_payment_allocations',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('dealer_id');
            $t->unsignedBigInteger('customer_ledger_id');
            $t->unsignedBigInteger('commision_voucher_detail_id');
            $t->unsignedBigInteger('dealer_ledger_id');
            $t->string('series',3);
            $t->decimal('amount',16,2);
            $t->unsignedBigInteger('allocated_by');
            $t->timestamps();
            $t->unique(['customer_ledger_id','commision_voucher_detail_id'],'dcpa_payment_detail_unique');
            $t->index(['project_id','commision_voucher_detail_id'],'dcpa_project_detail_idx');
            $t->index(['project_id','dealer_id'],'dcpa_project_dealer_idx');
        });
    }
    public function down():void
    {
        if(\Illuminate\Support\Facades\DB::table('dealer_commission_payment_allocations')->exists())
            throw new \RuntimeException('Preserve existing commission allocation evidence.');
        Schema::dropIfExists('dealer_commission_payment_allocations');
    }
};
