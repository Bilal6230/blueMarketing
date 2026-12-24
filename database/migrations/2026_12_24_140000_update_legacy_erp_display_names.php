<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        DB::transaction(function () {
            $settings = DB::table('settings')->whereIn('key', ['app_name', 'app_short_name']);
            if (Schema::hasColumn('settings', 'deleted_at')) {
                $settings->whereNull('deleted_at');
            }
            foreach ($settings->lockForUpdate()->get(['id', 'value']) as $setting) {
                // Only obsolete generic product labels, not company or custom installation names.
                if (in_array(strtolower(trim((string) $setting->value)), ['erp', 'erp system', 'waqas erp', 'laravel'], true)) {
                    DB::table('settings')->where('id', $setting->id)->update([
                        'value' => 'Smart Developer ERP',
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // One-way display-name correction: restoring a legacy label could
        // overwrite a name an administrator has deliberately configured.
    }
};
