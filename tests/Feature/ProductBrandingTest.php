<?php

namespace Tests\Feature;

use App\Helpers\SettingHelper;
use App\Support\ProductBranding;
use Database\Seeders\SettingSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ProductBrandingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('name')->default('');
            $table->string('type')->default('text');
            $table->string('ext')->nullable();
            $table->string('category')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_login_and_global_product_labels_use_same_name_even_with_legacy_configuration(): void
    {
        self::assertSame('Smart Developer ERP', config('app.product_name'));
        config(['app.name' => 'Waqas ERP']);
        Schema::create('projects', fn (Blueprint $table) => [
            $table->id(), $table->string('project'), $table->boolean('is_active'), $table->softDeletes(),
        ]);
        DB::table('projects')->insert(['id'=>1,'project'=>'Example Gardens','is_active'=>1]);
        $this->get(route('login'))->assertOk()
            ->assertSee('<title>Login - Smart Developer ERP</title>', false)
            ->assertSee('Welcome to Smart Developer ERP')
            ->assertSee('Example Gardens')
            ->assertDontSee('Waqas ERP');

        self::assertSame('Smart Developer ERP', ProductBranding::displayName(' ERP '));
        self::assertSame('Smart Developer ERP', ProductBranding::displayName('Waqas ERP'));
        self::assertSame('Smart Developer ERP', ProductBranding::displayName('ERP System'));
        self::assertSame('Smart Developer ERP', ProductBranding::displayName(null));
        self::assertSame('Custom ERP', ProductBranding::displayName('Custom ERP'));
        self::assertSame('Blue Marketing', ProductBranding::displayName('Blue Marketing'));
        self::assertStringContainsString('Smart Developer ERP', view('admin.layouts.footer')->render());
        self::assertSame('Smart Developer ERP', SettingHelper::getValue('app_name'));
    }

    public function test_legacy_setting_migration_changes_only_active_exact_brand_aliases_and_is_idempotent(): void
    {
        DB::table('settings')->insert([
            ['id'=>1,'key'=>'app_name','value'=>'Waqas ERP','deleted_at'=>null],
            ['id'=>2,'key'=>'app_short_name','value'=>'ERP','deleted_at'=>null],
            ['id'=>3,'key'=>'other_name','value'=>'ERP','deleted_at'=>null],
            ['id'=>4,'key'=>'app_logo','value'=>'logo.png','deleted_at'=>null],
        ]);
        $before=Schema::getTables();
        $migration=require database_path('migrations/2026_12_24_140000_update_legacy_erp_display_names.php');
        $migration->up();
        self::assertSame($before, Schema::getTables());
        self::assertSame([1,2,3,4], DB::table('settings')->orderBy('id')->pluck('id')->all());
        self::assertSame('Smart Developer ERP', DB::table('settings')->where('id',1)->value('value'));
        self::assertSame('Smart Developer ERP', DB::table('settings')->where('id',2)->value('value'));
        self::assertSame('ERP', DB::table('settings')->where('id',3)->value('value'));
        self::assertSame('logo.png', DB::table('settings')->where('id',4)->value('value'));
        DB::table('settings')->where('id',1)->update(['value'=>'Custom ERP']);
        DB::table('settings')->where('id',2)->update(['value'=>'ERP','deleted_at'=>'2026-12-01 00:00:00']);
        $preserved=DB::table('settings')->orderBy('id')->get()->toArray();
        $migration->up();
        self::assertEquals($preserved, DB::table('settings')->orderBy('id')->get()->toArray());
        self::assertSame('Custom ERP', SettingHelper::getValue('app_name'));
        self::assertSame('Smart Developer ERP', SettingHelper::getValue('app_short_name'));
    }

    public function test_missing_legacy_loader_uses_bundled_image_and_custom_path_is_preserved(): void
    {
        $default = 'images/loading-indicator.svg';
        self::assertFileExists(public_path($default));
        self::assertSame($default, SettingHelper::loadingImagePath(null));
        self::assertSame($default, SettingHelper::loadingImagePath('storage/loading.gif'));
        self::assertSame($default, SettingHelper::loadingImagePath('../private.gif'));
        self::assertSame($default, SettingHelper::loadingImagePath('https://outside.test/loader.gif'));

        $modal = fn () => view('admin.layouts.modal')->render();
        self::assertStringContainsString(asset($default), $modal());
        DB::table('settings')->insert(['key'=>'app_loading_gif','value'=>'storage/loading.gif','name'=>'Loader']);
        self::assertStringContainsString(asset($default), $modal());
        self::assertStringNotContainsString(asset('storage/loading.gif'), $modal());

        $custom = 'images/logo/blue-marketing-logo.png';
        self::assertFileExists(public_path($custom));
        DB::table('settings')->where('key','app_loading_gif')->update(['value'=>$custom]);
        self::assertStringContainsString(asset($custom), $modal());
        self::assertSame($custom, DB::table('settings')->where('key','app_loading_gif')->value('value'));
    }

    public function test_fresh_defaults_use_brand_and_repeat_seeding_keeps_custom_name(): void
    {
        (new SettingSeeder())->run();
        self::assertSame('Smart Developer ERP', SettingHelper::getValue('app_name'));
        self::assertSame('Smart Developer ERP', SettingHelper::getValue('app_short_name'));
        DB::table('settings')->where('key','app_name')->update(['value'=>'Custom ERP']);
        (new SettingSeeder())->run();
        self::assertSame('Custom ERP', SettingHelper::getValue('app_name'));
    }
}
