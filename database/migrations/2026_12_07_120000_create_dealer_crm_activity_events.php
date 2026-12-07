<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void
    {
        Schema::create('dealer_crm_activity_events',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('dealer_id');
            $t->unsignedBigInteger('lead_id');$t->unsignedBigInteger('work_id')->unique();
            $t->string('event_key',160);$t->timestamps();
            $t->unique(['project_id','dealer_id','event_key'],'dealer_crm_event_unique');
        });
    }
    public function down():void
    {
        if(DB::table('dealer_crm_activity_events')->exists())throw new \RuntimeException('Preserve automatic CRM activity identities.');
        Schema::dropIfExists('dealer_crm_activity_events');
    }
};
