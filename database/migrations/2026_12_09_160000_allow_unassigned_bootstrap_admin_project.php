<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Global bootstrap administrator must exist before the first project.
        // Retain the foreign key: every non-null project still must exist.
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('project_id')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('project_id')->exists()) {
            throw new \RuntimeException('Assign a valid project to unassigned users before rolling back.');
        }
        if (!DB::table('projects')->where('id', 1)->exists()) {
            throw new \RuntimeException('Legacy default project 1 must exist before rolling back.');
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('project_id')->nullable(false)->default(1)->change();
        });
    }
};
