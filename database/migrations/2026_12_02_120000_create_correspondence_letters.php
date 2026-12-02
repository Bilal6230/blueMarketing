<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{
 Schema::table('projects',function(Blueprint $t){$t->json('correspondence_categories')->nullable();});
 Schema::create('correspondence_letters',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->string('category',100);$t->string('recipient',200);$t->string('contact',100)->nullable();$t->text('address')->nullable();$t->string('subject',250);$t->date('issue_date');$t->longText('body_html');$t->json('layout');$t->json('events')->nullable();$t->string('manual_no',100)->nullable();$t->string('serial',40)->nullable()->unique();$t->unsignedInteger('serial_year')->nullable();$t->unsignedInteger('serial_sequence')->nullable();$t->string('status',24)->default('Draft');$t->string('snapshot',32)->nullable();$t->string('verification_hash',64)->nullable()->unique();$t->string('courier',100)->nullable();$t->string('tracking',100)->nullable();$t->unsignedBigInteger('created_by');$t->unsignedBigInteger('updated_by');$t->timestamps();$t->unique(['project_id','manual_no']);$t->unique(['serial_year','serial_sequence']);$t->index(['project_id','status','issue_date']);});
 }
 public function down():void{Schema::dropIfExists('correspondence_letters');Schema::table('projects',function(Blueprint $t){$t->dropColumn('correspondence_categories');});}
};
