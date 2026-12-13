<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // MySQL may commit earlier ALTER statements before a later failure.
        foreach ([
            'crm_business_type'=>40,'crm_source'=>40,'crm_category'=>40,
            'email'=>254,'whatsapp_number'=>30,'registration_number'=>100,
            'city'=>100,'customer_notes'=>null,
        ] as $column=>$length) {
            if (Schema::hasColumn('leads',$column)) continue;
            Schema::table('leads', function (Blueprint $table) use ($column,$length) {
                if ($length===null) $table->text($column)->nullable();
                else $table->string($column,$length)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Existing columns have unknown provenance on upgraded installations.
        throw new \RuntimeException('Additive CRM migration: automatic column removal is unsafe.');
    }
};
