<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->text('mobile_push_token')->nullable();
            $table->string('mobile_push_token_hash',64)->nullable()->unique('pat_mobile_push_token_unique');
            $table->json('mobile_push_state')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropUnique('pat_mobile_push_token_unique');
            $table->dropColumn(['mobile_push_token','mobile_push_token_hash','mobile_push_state']);
        });
    }
};
