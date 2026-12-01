<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('correspondence_templates',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('project_id');$t->string('name',150);$t->string('category',100);$t->string('language',8);$t->longText('body_html');$t->string('default_key',32)->nullable();$t->unsignedBigInteger('updated_by')->nullable();$t->timestamps();$t->softDeletes();
   $t->unique(['project_id','default_key']);$t->index(['project_id','deleted_at','category']);$t->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
  });
 }
 public function down():void {Schema::dropIfExists('correspondence_templates');}
};
