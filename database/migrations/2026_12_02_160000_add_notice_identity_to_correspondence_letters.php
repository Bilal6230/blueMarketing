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
  // Dropping notice identity would silently reclassify issued notices as letters.
  if(\Illuminate\Support\Facades\DB::table('correspondence_letters')->where(function($q){$q->whereNotNull('notice_booking_id')->orWhereNotNull('notice_data')->orWhereNotNull('notice_request_key');})->exists())throw new \RuntimeException('Cannot roll back notice identity while notice history exists. Restore a verified backup for a full rollback.');
  Schema::table('correspondence_letters',function(Blueprint $t){
   $t->dropUnique(['project_id','notice_request_key']);
   $t->dropIndex(['project_id','notice_booking_id']);
   $t->dropColumn(['notice_booking_id','notice_data','notice_request_key']);
  });
 }
};
