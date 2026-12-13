<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        foreach (['crm_stage','crm_probability','crm_closing_date','crm_pipeline_version'] as $column) {
            if (Schema::hasColumn('leads',$column)) continue;
            Schema::table('leads',function(Blueprint $table) use($column){
                match($column) {
                    'crm_stage'=>$table->string($column,40)->nullable(),
                    'crm_probability'=>$table->unsignedTinyInteger($column)->nullable(),
                    'crm_closing_date'=>$table->date($column)->nullable(),
                    default=>$table->unsignedInteger($column)->default(0),
                };
            });
        }
    }
    public function down(): void {
        throw new \RuntimeException('Pipeline history must not be removed automatically.');
    }
};
