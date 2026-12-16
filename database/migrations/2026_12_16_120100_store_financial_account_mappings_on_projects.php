<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('projects','financial_account_mappings')) {
            Schema::table('projects',function(Blueprint $table){
                $table->json('financial_account_mappings')->nullable();
            });
        }
        if (!Schema::hasTable('project_financial_account_mappings')) return;
        DB::transaction(function(){
            foreach(DB::table('project_financial_account_mappings')->orderBy('id')->get()->groupBy('project_id') as $project=>$rows){
                $record=DB::table('projects')->where('id',$project)->lockForUpdate()->first();
                if (!$record) throw new \RuntimeException('Financial mappings reference a missing project.');
                $values=$record->financial_account_mappings===null?[]:json_decode($record->financial_account_mappings,true,512,JSON_THROW_ON_ERROR);
                foreach($rows as $row){
                    if (isset($values[$row->account_key]) && (int)$values[$row->account_key] !== (int)$row->account_mapping_id)
                        throw new \RuntimeException('Conflicting financial mappings; resolve before migration.');
                    $values[$row->account_key]=(int)$row->account_mapping_id;
                }
                DB::table('projects')->where('id',$project)->update(['financial_account_mappings'=>json_encode($values,JSON_THROW_ON_ERROR)]);
            }
        });
        Schema::drop('project_financial_account_mappings');
    }

    public function down(): void
    {
        throw new \RuntimeException('Financial mapping storage migration is forward-only to preserve configured accounts.');
    }
};
