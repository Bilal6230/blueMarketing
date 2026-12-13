<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        foreach (['activity_type'=>24,'purpose'=>160,'response'=>1000,'next_action'=>500,'activity_at'=>null,'activity_attachment'=>255] as $column=>$size) {
            if (Schema::hasColumn('works',$column)) continue;
            Schema::table('works',function(Blueprint $table) use($column,$size){
                if ($column==='activity_at') $table->dateTime($column)->nullable();
                else $table->string($column,$size)->nullable();
            });
        }
    }
    public function down(): void
    {
        throw new \RuntimeException('Additive activity migration: automatic removal of recorded history is unsafe.');
    }
};
