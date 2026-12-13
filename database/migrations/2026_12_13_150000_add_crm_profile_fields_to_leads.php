<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('crm_business_type',40)->nullable();
            $table->string('crm_source',40)->nullable();
            $table->string('crm_category',40)->nullable();
            $table->string('email',254)->nullable();
            $table->string('whatsapp_number',30)->nullable();
            $table->string('registration_number',100)->nullable();
            $table->string('city',100)->nullable();
            $table->text('customer_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn([
            'crm_business_type','crm_source','crm_category','email','whatsapp_number',
            'registration_number','city','customer_notes',
        ]));
    }
};
