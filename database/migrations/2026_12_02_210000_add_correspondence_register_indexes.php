<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('correspondence_letters',function(Blueprint $t){
   $t->index(['project_id','id'],'cor_register_project_id');
   $t->index(['project_id','issue_date','id'],'cor_register_date_id');
   $t->index(['project_id','category','id'],'cor_register_category_id');
  });
 }
 public function down():void {
  Schema::table('correspondence_letters',function(Blueprint $t){
   $t->dropIndex('cor_register_project_id');
   $t->dropIndex('cor_register_date_id');
   $t->dropIndex('cor_register_category_id');
  });
 }
};