<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            // Null identifies historical sales; do not rewrite existing records.
            $table->string('lifecycle_status', 24)->nullable()->index();
            $table->string('draft_number', 64)->nullable()->unique();
            $table->string('final_booking_number', 64)->nullable()->unique();
        });
        Schema::table('hold_plots', function (Blueprint $table): void {
            // Existing manual holds remain unowned.
            $table->unsignedBigInteger('booking_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('hold_plots', function (Blueprint $table): void {
            $table->dropUnique(['booking_id']);
            $table->dropColumn('booking_id');
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['lifecycle_status']);
            $table->dropUnique(['draft_number']);
            $table->dropUnique(['final_booking_number']);
            $table->dropColumn(['lifecycle_status', 'draft_number', 'final_booking_number']);
        });
    }
};
