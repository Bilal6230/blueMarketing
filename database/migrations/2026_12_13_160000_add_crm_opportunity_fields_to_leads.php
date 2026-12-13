<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['crm_product','crm_campaign','crm_priority','crm_expected_value'] as $column) {
            if (Schema::hasColumn('leads',$column)) continue;
            Schema::table('leads',function(Blueprint $table) use($column){
                if ($column==='crm_expected_value') $table->decimal($column,20,4)->nullable();
                else $table->string($column,40)->nullable();
            });
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Additive CRM migration: automatic removal of existing opportunity data is unsafe.');
    }
};
