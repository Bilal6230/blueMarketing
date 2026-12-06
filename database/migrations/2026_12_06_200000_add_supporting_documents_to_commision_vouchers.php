<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('commision_vouchers',fn(Blueprint $table)=>$table->json('supporting_documents')->nullable());
    }
    public function down():void {
        throw new \RuntimeException('Supporting document history must be preserved.');
    }
};
