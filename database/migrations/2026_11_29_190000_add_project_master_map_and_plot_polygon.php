<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('master_map_path', 512)->nullable();
        });
        Schema::table('plots', function (Blueprint $table) {
            // Normalized polygon points in a 1000 x 1000 map coordinate space.
            $table->json('map_polygon')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plots', fn (Blueprint $table) => $table->dropColumn('map_polygon'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('master_map_path'));
    }
};
