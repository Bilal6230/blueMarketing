<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('correspondence_letters',function(Blueprint $t){
   $t->unsignedBigInteger('notice_booking_id')->nullable();
   $t->json('notice_data')->nullable();
   $t->string('notice_request_key',64)->nullable();
   $t->unique(['project_id','notice_request_key']);
   $t->index(['project_id','notice_booking_id']);
  });
 }
 public function down():void {
  Schema::table('correspondence_letters',function(Blueprint $t){
   $t->dropUnique(['project_id','notice_request_key']);
   $t->dropIndex(['project_id','notice_booking_id']);
   $t->dropColumn(['notice_booking_id','notice_data','notice_request_key']);
  });
 }
};
