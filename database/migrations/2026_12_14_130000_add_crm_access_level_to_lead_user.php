<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('lead_user','crm_access_level')) {
            Schema::table('lead_user',fn(Blueprint $table)=>$table->string('crm_access_level',24)->nullable());
        }
    }

    public function down(): void
    {
        // Dropping explicit restrictions would silently widen access.
        throw new \RuntimeException('CRM access levels require an explicit reviewed rollback.');
    }
};
