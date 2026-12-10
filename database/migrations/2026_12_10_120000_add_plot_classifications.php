<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('plot_sector_enabled')->default(false);
            $table->boolean('plot_block_enabled')->default(false);
        });
        Schema::create('blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('create_by');
            $table->timestamps();
            $table->unique(['project_id', 'name']);
            $table->unique(['id', 'project_id']);
        });
        Schema::table('plots', function (Blueprint $table) {
            $table->foreignId('sector_id')->nullable()->constrained('zones')->restrictOnDelete();
            $table->unsignedBigInteger('block_id')->nullable();
            $table->index(['block_id', 'project_id']);
            $table->foreign(['block_id', 'project_id'])
                ->references(['id', 'project_id'])->on('blocks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plots', function (Blueprint $table) {
            $table->dropForeign(['block_id', 'project_id']);
            $table->dropForeign(['sector_id']);
            $table->dropIndex(['block_id', 'project_id']);
            $table->dropColumn(['sector_id', 'block_id']);
        });
        Schema::dropIfExists('blocks');
        Schema::table('projects', fn (Blueprint $table) =>
            $table->dropColumn(['plot_sector_enabled', 'plot_block_enabled']));
    }
};
