<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('agency_projects',function(Blueprint $table){
            $table->id();
            $table->unsignedBigInteger('project_id')->index();
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('approval_id')->unique();
            $table->string('service',40);
            $table->string('title',255);
            $table->string('status',30)->default('onboarding');
            $table->date('start_date');
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->json('template_snapshot');
            $table->timestamps();
            $table->unique(['project_id','lead_id']);
        });
        Schema::table('employee_tasks',function(Blueprint $table){
            $table->foreignId('agency_project_id')->nullable()->constrained('agency_projects')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::table('employee_tasks',fn(Blueprint $table)=>$table->dropConstrainedForeignId('agency_project_id'));
        Schema::dropIfExists('agency_projects');
    }
};
