<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('name', 160)->nullable()->after('employee_code');
            $table->string('phone', 40)->nullable()->after('name');
            $table->string('email', 190)->nullable()->after('phone');
            $table->string('cnic', 20)->nullable()->after('email');
            $table->unique(['project_id','cnic'],'employee_profile_project_cnic_unique');
            $table->text('address')->nullable()->after('cnic');
            $table->string('emergency_contact', 40)->nullable()->after('address');
            $table->boolean('is_active')->default(true)->after('emergency_contact');
        });
        Schema::table('attendance_device_user_mappings', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->unsignedBigInteger('employee_profile_id')->nullable()->after('user_id');
            $table->unique(['attendance_device_id','employee_profile_id'],'attendance_map_profile_device_uq');
        });
        Schema::table('attendance_device_events', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_profile_id')->nullable()->after('user_id');
            $table->index(['project_id','employee_profile_id','event_at'],'attendance_events_profile_day_idx');
        });
        Schema::table('punches', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_profile_id')->nullable()->after('user_id');
            $table->index(['project_id','employee_profile_id','punch_in'],'punches_project_employee_day_idx');
        });
        Schema::table('employee_attendance_records', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Once independent staff has been registered, rollback would erase
        // personal information and make nullable legacy keys invalid.
        if (\Illuminate\Support\Facades\DB::table('employee_profiles')->whereNull('user_id')->exists()
            || \Illuminate\Support\Facades\DB::table('attendance_device_user_mappings')->whereNotNull('employee_profile_id')->exists()
            || \Illuminate\Support\Facades\DB::table('attendance_device_events')->whereNotNull('employee_profile_id')->exists()) {
            throw new \RuntimeException('Standalone staff/machine data exists; do not roll back this migration without a reviewed data migration.');
        }
        Schema::table('employee_attendance_records', fn (Blueprint $table) => $table->unsignedBigInteger('user_id')->nullable(false)->change());
        Schema::table('punches', function (Blueprint $table) {
            $table->dropIndex('punches_project_employee_day_idx');
            $table->dropColumn('employee_profile_id');
        });
        Schema::table('attendance_device_events', function (Blueprint $table) {
            $table->dropIndex('attendance_events_profile_day_idx');
            $table->dropColumn('employee_profile_id');
        });
        Schema::table('attendance_device_user_mappings', function (Blueprint $table) {
            $table->dropUnique('attendance_map_profile_device_uq');
            $table->dropColumn('employee_profile_id');
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropUnique('employee_profile_project_cnic_unique');
            $table->dropColumn(['name','phone','email','cnic','address','emergency_contact','is_active']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
