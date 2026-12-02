<?php

namespace Tests\Feature;

use App\Services\Correspondence\{NoticeRequest, PrintLayout, PrintSnapshot, RegisterPage, NoticeDispatch};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class CorrespondenceMigrationSafetyTest extends TestCase
{
    private const TEMPLATE = '2026_12_01_230000_create_correspondence_templates.php';
    private const PROFILE = '2026_12_01_231000_create_letterhead_profiles.php';
    private const LETTER = '2026_12_02_120000_create_correspondence_letters.php';
    private const NOTICE = '2026_12_02_160000_add_notice_identity_to_correspondence_letters.php';
    private const INDEX = '2026_12_02_210000_add_correspondence_register_indexes.php';
    private const PERMISSION = '2026_12_02_230000_register_correspondence_permissions.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->boolean('is_active');
        });
        Schema::create('customer_ledger', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->decimal('amount_out',16,2);
        });
        DB::table('projects')->insert(['id'=>1,'name'=>'Existing project','is_active'=>1]);
        DB::table('customer_ledger')->insert(['id'=>1,'project_id'=>1,'amount_out'=>12345.67]);
        Storage::fake('local');
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    private function letter(array $overrides=[]): int
    {
        return DB::table('correspondence_letters')->insertGetId(array_replace([
            'project_id'=>1,'category'=>'General','recipient'=>'Existing recipient',
            'subject'=>'Original subject','issue_date'=>'2026-12-02',
            'body_html'=>'<p>Original text</p>',
            'layout'=>json_encode(PrintLayout::normalize(['top'=>25,'right'=>20,'bottom'=>25,'left'=>20])),
            'events'=>'[]','created_by'=>42,'updated_by'=>42,
        ],$overrides));
    }

    public function test_upgrade_preserves_existing_project_letter_templates_profiles_and_ledger(): void
    {
        $ledger = DB::table('customer_ledger')->get()->toJson();
        $this->migration(self::TEMPLATE)->up();
        $this->migration(self::PROFILE)->up();
        $this->migration(self::LETTER)->up();
        DB::table('projects')->where('id',1)->update(['correspondence_categories'=>'["Custom"]']);
        DB::table('correspondence_templates')->insert([
            'project_id'=>1,'name'=>'Existing template','category'=>'General',
            'language'=>'en','body_html'=>'<p>Original template</p>','default_key'=>'fixture',
        ]);
        DB::table('letterhead_profiles')->insert(['project_id'=>1,'name'=>'Original profile','layout'=>'{}']);
        $pdf="%PDF-1.4\noriginal fixture\n%%EOF";
        $snapshot=PrintSnapshot::save(1,$pdf,PrintLayout::normalize(['top'=>25,'right'=>20,'bottom'=>25,'left'=>20]),'Original text');
        $id=$this->letter(['serial'=>'SYS-2026-0001','serial_year'=>2026,'serial_sequence'=>1,
            'manual_no'=>'0007','status'=>'Issued','snapshot'=>$snapshot]);
        $old=(array)DB::table('correspondence_letters')->find($id);
        $templates=DB::table('correspondence_templates')->get()->toJson();
        $profiles=DB::table('letterhead_profiles')->get()->toJson();
        $this->migration(self::NOTICE)->up();
        $this->migration(self::INDEX)->up();
        $new=(array)DB::table('correspondence_letters')->find($id);
        $this->assertSame($old,array_intersect_key($new,$old));
        foreach(['notice_booking_id','notice_data','notice_request_key'] as $key)$this->assertNull($new[$key]);
        $this->assertSame($templates,DB::table('correspondence_templates')->get()->toJson());
        $this->assertSame($profiles,DB::table('letterhead_profiles')->get()->toJson());
        $this->assertSame($ledger,DB::table('customer_ledger')->get()->toJson());
        $this->assertSame('["Custom"]',DB::table('projects')->where('id',1)->value('correspondence_categories'));
        $this->assertSame($pdf,PrintSnapshot::read(1,$snapshot));
        $this->assertSame(1,NoticeRequest::lastSequence(2026));
        $this->assertSame(0,NoticeDispatch::query(1)->count());
        $page=RegisterPage::read(DB::table('correspondence_letters')->where('project_id',1)->whereNull('notice_booking_id'),Request::create('/','GET'),false);
        $this->assertSame($id,$page['data'][0]->id);
    }

    public function test_index_rollback_and_reapply_preserve_issued_notice_and_request_identity(): void
    {
        $this->migration(self::LETTER)->up();
        $this->migration(self::NOTICE)->up();
        $migration=$this->migration(self::INDEX);
        $migration->up();
        $pdf="%PDF-1.4\nnotice fixture\n%%EOF";
        $snapshot=PrintSnapshot::save(1,$pdf,PrintLayout::normalize(['top'=>25,'right'=>20,'bottom'=>25,'left'=>20]),'Notice');
        $id=$this->letter(['serial'=>'NTC-2026-0001','serial_year'=>2026,'serial_sequence'=>1,
            'status'=>'Printed','snapshot'=>$snapshot,'notice_booking_id'=>77,
            'notice_request_key'=>NoticeRequest::keys('fixture',[77])[0],
            'notice_data'=>json_encode(['request_uuid'=>'fixture','request_hash'=>'original','financial'=>['plot_id'=>10]]),
            'events'=>json_encode([['action'=>'PDF created','details'=>['snapshot'=>$snapshot]]])]);
        $before=(array)DB::table('correspondence_letters')->find($id);
        $migration->down();
        foreach(['cor_register_project_id','cor_register_date_id','cor_register_category_id'] as $index)
            $this->assertFalse(Schema::hasIndex('correspondence_letters',$index));
        $this->assertSame($before,(array)DB::table('correspondence_letters')->find($id));
        $migration->up();
        foreach(['cor_register_project_id','cor_register_date_id','cor_register_category_id'] as $index)
            $this->assertTrue(Schema::hasIndex('correspondence_letters',$index));
        $this->assertSame($before,(array)DB::table('correspondence_letters')->find($id));
        $this->assertSame($pdf,PrintSnapshot::read(1,$snapshot));
        $this->assertSame($id,NoticeRequest::replay(1,'fixture',[77],'original')[0]['id']);
    }

    public function test_notice_identity_rollback_is_safe_before_any_notice_exists(): void
    {
        $this->migration(self::LETTER)->up();
        $id=$this->letter(['manual_no'=>'0009']);
        $before=(array)DB::table('correspondence_letters')->find($id);
        $migration=$this->migration(self::NOTICE);
        $migration->up();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('correspondence_letters','notice_data'));
        $this->assertSame($before,(array)DB::table('correspondence_letters')->find($id));
        $migration->up();
        $this->assertNull(DB::table('correspondence_letters')->find($id)->notice_booking_id);
    }

    public function test_notice_identity_rollback_refuses_to_destroy_notice_history(): void
    {
        $this->migration(self::LETTER)->up();
        $migration=$this->migration(self::NOTICE);
        $migration->up();
        $id=$this->letter(['notice_booking_id'=>77,'notice_data'=>'{"financial":{"plot_id":10}}','status'=>'Generated']);
        $before=(array)DB::table('correspondence_letters')->find($id);
        try{$migration->down();$this->fail('Destructive rollback accepted');}
        catch(\RuntimeException $e){$this->assertStringContainsString('notice history exists',$e->getMessage());}
        $this->assertTrue(Schema::hasColumn('correspondence_letters','notice_data'));
        $this->assertSame($before,(array)DB::table('correspondence_letters')->find($id));
    }

    public function test_permission_registration_is_repeatable_and_preserves_existing_grants(): void
    {
        Schema::create('permissions',function(Blueprint $t){
            $t->id();$t->string('name');$t->string('guard_name');$t->timestamps();
            $t->unique(['name','guard_name']);
        });
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('role_has_permissions',function(Blueprint $t){$t->integer('role_id');$t->integer('permission_id');});
        $legacy=Permission::create(['name'=>'finance cr view','guard_name'=>'web']);
        DB::table('roles')->insert(['id'=>1,'name'=>'Existing operator','guard_name'=>'web']);
        DB::table('role_has_permissions')->insert(['role_id'=>1,'permission_id'=>$legacy->id]);
        $migration=$this->migration(self::PERMISSION);
        $migration->up();
        $notice=Permission::findByName('correspondence notice view','web');
        DB::table('role_has_permissions')->insert(['role_id'=>1,'permission_id'=>$notice->id]);
        $before=DB::table('role_has_permissions')->orderBy('permission_id')->get()->toJson();
        $migration->up();
        $this->assertSame(22,DB::table('permissions')->count());
        $this->assertSame($before,DB::table('role_has_permissions')->orderBy('permission_id')->get()->toJson());
        $migration->down();
        $this->assertSame(22,DB::table('permissions')->count());
        $this->assertSame($before,DB::table('role_has_permissions')->orderBy('permission_id')->get()->toJson());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
