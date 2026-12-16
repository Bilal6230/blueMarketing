<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('employee_tasks',function(Blueprint $table){
            $table->json('execution_history')->nullable();
            $table->timestamp('timer_started_at')->nullable();
            $table->unsignedBigInteger('timer_actor_id')->nullable();
            $table->unsignedBigInteger('tracked_seconds')->default(0);
        });
    }
    public function down(): void {
        Schema::table('employee_tasks',fn(Blueprint $table)=>$table->dropColumn(['execution_history','timer_started_at','timer_actor_id','tracked_seconds']));
    }
};
