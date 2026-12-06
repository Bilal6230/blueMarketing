<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up():void
    {
        Schema::create('dealer_commission_payment_releases',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('customer_ledger_id')->unique();
            $t->string('series',3);
            $t->decimal('amount',16,2);
            $t->string('action',32);
            $t->string('reason',500);
            $t->unsignedBigInteger('released_by');
            $t->unsignedBigInteger('bank_release_id')->nullable();
            $t->timestamps();
            $t->index(['project_id','customer_ledger_id'],'dcpr_project_source_idx');
        });
    }
    public function down():void
    {
        if(DB::table('dealer_commission_payment_releases')->exists())
            throw new \RuntimeException('Preserve commission payment release evidence.');
        Schema::dropIfExists('dealer_commission_payment_releases');
    }
};
