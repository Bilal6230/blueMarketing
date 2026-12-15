<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->foreignId('booking_proposal_id')->nullable()->constrained('booking_proposals')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booking_proposal_id');
        });
    }
};
