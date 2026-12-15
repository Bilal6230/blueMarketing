<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_integrations',function(Blueprint $table){
            $table->id();
            $table->string('service',40)->unique();
            $table->longText('configuration');
            $table->unsignedBigInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamp('last_tested_at')->nullable();
            $table->json('audit');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_integrations');
    }
};
