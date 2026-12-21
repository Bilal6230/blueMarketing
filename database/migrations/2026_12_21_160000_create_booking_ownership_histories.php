<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('booking_ownership_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('next_customer_id');
            $table->date('transfer_date');
            $table->json('snapshot');
            $table->timestamp('created_at');
            $table->index(['project_id', 'booking_id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('booking_ownership_histories');
    }
};
