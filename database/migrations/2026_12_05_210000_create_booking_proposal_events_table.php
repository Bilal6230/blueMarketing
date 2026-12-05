<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::create('booking_proposal_events',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');
            $t->foreignId('proposal_id')->constrained('booking_proposals')->restrictOnDelete();
            $t->unsignedBigInteger('actor_id');$t->string('action',20);
            $t->string('old_status',20);$t->string('new_status',20);$t->text('reason');
            $t->unsignedBigInteger('related_proposal_id')->nullable();$t->timestamp('created_at');
            $t->index(['project_id','proposal_id']);
        });
    }
    public function down(): void {
        if(DB::table('booking_proposal_events')->exists())throw new \RuntimeException('Proposal audit history exists.');
        Schema::dropIfExists('booking_proposal_events');
    }
};
