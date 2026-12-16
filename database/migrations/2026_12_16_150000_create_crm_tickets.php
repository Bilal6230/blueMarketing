<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(Schema::hasTable('crm_tickets'))throw new \RuntimeException('Existing CRM tickets require schema review.');
  Schema::create('crm_tickets',function(Blueprint $t){
   $t->id();$t->ulid('public_id')->unique();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('lead_id');
   $t->unsignedBigInteger('created_by');$t->unsignedBigInteger('assigned_to');
   $t->string('department',120)->nullable();$t->string('category',40);$t->string('priority',20);
   $t->string('subject',255);$t->text('description');$t->string('status',20)->default('open');
   $t->date('due_date')->nullable();$t->text('resolution')->nullable();$t->json('history');
   $t->unsignedInteger('version')->default(0);$t->uuid('request_key');$t->timestamps();
   $t->unique(['project_id','created_by','request_key']);$t->index(['project_id','status','due_date']);$t->index(['project_id','lead_id']);$t->index(['project_id','assigned_to']);
  });
 }
 public function down(): void { Schema::dropIfExists('crm_tickets'); }
};
