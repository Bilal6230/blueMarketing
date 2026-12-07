<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('plots') && !Schema::hasColumn('plots', 'amount')) {
            Schema::table('plots', function (Blueprint $table) {
                $table->decimal('amount', 18, 2)->default(0);
            });
        }
    }
    public function down(): void {
        // Preserve plot amounts, including values written after this repair.
    }
};
