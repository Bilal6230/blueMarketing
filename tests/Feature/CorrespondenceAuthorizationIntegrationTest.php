<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\Correspondence\{PrintLayout,PrintSnapshot};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class CorrespondenceAuthorizationIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', function(Blueprint $t){$t->id();$t->boolean('is_active');});
        (require database_path('migrations/2026_12_02_120000_create_correspondence_letters.php'))->up();
        (require database_path('migrations/2026_12_02_160000_add_notice_identity_to_correspondence_letters.php'))->up();
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->unsignedInteger('status_id');$t->unsignedInteger('project_id');$t->timestamps();});
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('model_has_roles',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('model_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('role_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->unsignedBigInteger('role_id');});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1],['id'=>3,'is_active'=>0]]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::fake('local');
        $user=new User(['name'=>'Authorization fixture','status_id'=>1,'project_id'=>1]);
        $user->id=42;
        $user->exists=true;
        $this->actingAs($user);
        // Laravel JSON test requests omit cookies unless credentials are enabled.
        // Keep the real encrypted project-selection cookie and all middleware active.
        $this->withCredentials()->withCookie('selected_action','1');
    }

    private function grant(string ...$names):void
    {
        foreach($names as $name) Permission::findOrCreate($name,'web');
        auth()->user()->givePermissionTo(...$names);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function document(int $project, bool $notice=false, ?string $snapshot=null):int
    {
        return DB::table('correspondence_letters')->insertGetId([
            'project_id'=>$project,'category'=>'Job / Appointment Letter','recipient'=>'Private fixture',
            'subject'=>'Private subject','issue_date'=>'2026-12-02','body_html'=>'<p>Private content</p>',
            'layout'=>json_encode(PrintLayout::normalize(['top'=>25,'right'=>20,'bottom'=>25,'left'=>20])),
            'status'=>$notice?'Generated':'Issued','notice_booking_id'=>$notice?10:null,
            'notice_data'=>$notice?json_encode(['variables'=>['Plot_No'=>'TEST'],'financial'=>['plot_id'=>1]]):null,
            'snapshot'=>$snapshot,'events'=>json_encode($notice&&$snapshot?[['action'=>'PDF created','details'=>['snapshot'=>$snapshot]]]:[]),
            'created_by'=>42,'updated_by'=>42,
        ]);
    }

    public function test_authenticated_user_without_grants_cannot_access_correspondence():void
    {
        foreach([
            ['GET','letters/records'],['POST','letters/records'],['PUT','letters/records/1'],
            ['POST','letters/records/1/issue'],['POST','letters/records/1/status'],['GET','letters/records/1/pdf'],
            ['GET','notices/audience'],['POST','notices/selection'],['POST','notices/variables'],
            ['POST','notices/compose'],['GET','notices/records'],['POST','notices/records/1/dispatch'],
            ['POST','notices/print-batch'],['GET','notices/plot/1/history'],['GET','print/snapshots'],
            ['GET','templates'],['POST','templates'],['PUT','templates/1'],['DELETE','templates/1'],
            ['GET','profiles'],['POST','profiles'],['PUT','profiles/1'],['DELETE','profiles/1'],
        ] as [$method,$path]) $this->json($method,'/admin/correspondence/'.$path)->assertForbidden();
    }

    public function test_view_permission_cannot_be_bypassed_by_action_grants():void
    {
        $this->grant('read plot','view booking report','correspondence notice generate','correspondence letter edit');
        $this->postJson('/admin/correspondence/notices/compose',[])->assertForbidden();
        $this->putJson('/admin/correspondence/letters/records/1',[])->assertForbidden();
    }

    public function test_foreign_documents_and_selected_project_are_denied():void
    {
        $this->grant('read plot','view booking report','correspondence notice view','correspondence letter view');
        $own=$this->document(1);
        $foreign=$this->document(2);
        $foreignNotice=$this->document(2,true);
        $this->getJson("/admin/correspondence/letters/records/$own")->assertOk()->assertJsonPath('id',$own);
        $this->getJson("/admin/correspondence/letters/records/$foreign")->assertNotFound();
        $this->getJson("/admin/correspondence/notices/records/$foreignNotice")->assertNotFound();
        $this->withCookie('selected_action','2')->getJson('/admin/correspondence/letters/records')->assertForbidden();
        $this->withCookie('selected_action','3')->getJson('/admin/correspondence/letters/records')->assertForbidden();
    }

    public function test_sample_pdf_endpoint_never_exposes_linked_official_documents():void
    {
        $this->grant('correspondence letter print');
        $layout=PrintLayout::normalize(['top'=>25,'right'=>20,'bottom'=>25,'left'=>20]);
        $pdf="%PDF-1.4\nfixture\n%%EOF";
        $sample=PrintSnapshot::save(1,$pdf,$layout,'Sample','sample');
        $letter=PrintSnapshot::save(1,$pdf,$layout,'Letter');
        $notice=PrintSnapshot::save(1,$pdf,$layout,'Notice');
        $foreign=PrintSnapshot::save(2,$pdf,$layout,'Foreign','sample');
        $unlinked=PrintSnapshot::save(1,$pdf,$layout,'Unlinked private');
        $this->document(1,false,$letter);
        $this->document(1,true,$notice);
        $this->get('/admin/correspondence/print/snapshot/'.$sample)->assertOk()->assertHeader('Content-Type','application/pdf');
        foreach([$letter,$notice,$foreign,$unlinked,'invalid'] as $id)
            $this->get('/admin/correspondence/print/snapshot/'.$id)->assertNotFound();
        $this->getJson('/admin/correspondence/print/snapshots')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$sample);
    }

    public function test_dispatch_and_revoke_are_separate_permissions():void
    {
        $this->grant('correspondence letter view','correspondence letter dispatch');
        $id=$this->document(1);
        $this->postJson("/admin/correspondence/letters/records/$id/status",['status'=>'Revoked'])->assertForbidden();
        $this->postJson("/admin/correspondence/letters/records/$id/status",['status'=>'Printed'])->assertOk();
        $this->assertSame('Printed',DB::table('correspondence_letters')->find($id)->status);
    }

    protected function tearDown():void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        parent::tearDown();
    }
}
