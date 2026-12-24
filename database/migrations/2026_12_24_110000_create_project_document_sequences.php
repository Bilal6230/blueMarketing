<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('project_document_sequences')) Schema::create('project_document_sequences', function (Blueprint $table): void {
            $table->unsignedBigInteger('project_id');
            $table->string('kind', 32);
            $table->unsignedBigInteger('next_number');
            $table->primary(['project_id', 'kind']);
        });
        if (!Schema::hasColumn('dealers', 'dealer_code')) Schema::table('dealers', function (Blueprint $table): void {
            // NULL retains the existing historical ID-derived display code.
            $table->string('dealer_code', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        // Never discard already-issued dealer numbers during a rollback.
        if (\Illuminate\Support\Facades\DB::table('dealers')->whereNotNull('dealer_code')->exists()
            || \Illuminate\Support\Facades\DB::table('project_document_sequences')->exists()) {
            throw new \RuntimeException('Cannot drop document sequence history after issuing numbers.');
        }
        Schema::table('dealers', function (Blueprint $table): void {
            $table->dropUnique(['dealer_code']);
            $table->dropColumn('dealer_code');
        });
        Schema::dropIfExists('project_document_sequences');
    }
};
