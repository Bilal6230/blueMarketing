<?php

namespace Tests\Feature;

use Database\Seeders\SettingSeeder;
use Database\Seeders\RoadSeeder;
use Database\Seeders\FacingSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RepeatSafeMasterSeedersTest extends TestCase
{
    public function test_settings_rerun_preserves_custom_values_and_archived_keys(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('name');
            $table->string('type');
            $table->string('ext')->nullable();
            $table->string('category')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        (new SettingSeeder())->run();
        DB::table('settings')->where('key', 'app_name')->update(['value' => 'Custom ERP']);
        DB::table('settings')->where('key', 'app_logo')->update(['deleted_at' => '2026-01-01 00:00:00']);
        $before = DB::table('settings')->orderBy('id')->get()->toArray();
        (new SettingSeeder())->run();
        $this->assertEquals($before, DB::table('settings')->orderBy('id')->get()->toArray());
        $this->assertCount(14, $before);
        $this->assertSame('0', DB::table('settings')->where('key', 'print_status')->value('value'));
        $this->assertSame('storage/loading.gif', DB::table('settings')->where('key', 'app_loading_gif')->value('value'));
        $this->assertSame('1', DB::table('settings')->where('key', 'CR_Receipt_Header')->value('value'));
        $this->assertSame('0', DB::table('settings')->where('key', 'SV_Receipt_Header')->value('value'));
    }

    public function test_road_and_facing_seeders_use_names_as_lookup_keys(): void
    {
        foreach ([RoadSeeder::class => 'Road', FacingSeeder::class => 'Facing'] as $class => $model) {
            $source = file_get_contents((new \ReflectionClass($class))->getFileName());
            $this->assertStringContainsString($model . "::withoutGlobalScopes()->firstOrCreate(['name' =>", $source);
            $this->assertStringNotContainsString($model . '::create(', $source);
        }
    }
}
