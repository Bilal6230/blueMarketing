<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('booking_custom_fields',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id')->index();$t->string('name',100);$t->string('type',30);$t->json('settings');$t->unsignedInteger('position')->default(0);$t->timestamps();$t->softDeletes();});
 Schema::create('booking_custom_field_values',function(Blueprint $t){$t->id();$t->unsignedBigInteger('booking_id');$t->foreignId('field_id')->constrained('booking_custom_fields');$t->text('value')->nullable();$t->unsignedBigInteger('updated_by')->nullable();$t->timestamps();$t->unique(['booking_id','field_id']);});
 }
 public function down(): void {Schema::dropIfExists('booking_custom_field_values');Schema::dropIfExists('booking_custom_fields');}
};
