<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('leads','primary_owner_id'))
            Schema::table('leads',fn(Blueprint $table)=>$table->unsignedBigInteger('primary_owner_id')->nullable()->index());
        // Only a single distinct current, active, same-project assignment is unambiguous.
        DB::table('leads')->where('is_active',1)->whereNull('primary_owner_id')->orderBy('id')->chunkById(500,function($leads){
            foreach($leads as $lead){
                DB::transaction(function()use($lead){
                    $locked=DB::table('leads')->where('id',$lead->id)->where('is_active',1)->lockForUpdate()->first();
                    if(!$locked||$locked->primary_owner_id!==null)return;
                    $assignments=DB::table('lead_user')->where('lead_id',$lead->id);
                    if(Schema::hasColumn('lead_user','deleted_at'))$assignments->whereNull('deleted_at');
                    $ids=$assignments->distinct()->pluck('user_id');
                    if($ids->count()!==1)return;
                    $owner=DB::table('users')->where('id',$ids->first())->where('project_id',$locked->project_id)
                        ->where('status_id',1)->whereNull('deleted_at')->first();
                    if($owner)DB::table('leads')->where('id',$locked->id)->update(['primary_owner_id'=>$owner->id]);
                });
            }
        });
    }
    public function down(): void
    {
        throw new \RuntimeException('Primary ownership history must not be discarded automatically.');
    }
};
