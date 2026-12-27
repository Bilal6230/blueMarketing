<?php
namespace Tests\Feature;

use App\Models\ServiceIntegration;
use App\Models\User;
use App\Services\Configuration\ServiceIntegrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

final class ServiceIntegrationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        (require database_path('migrations/2026_12_15_120000_create_service_integrations_table.php'))->up();
        config(['mail.default'=>'array','mail.mailers.smtp.host'=>'smtp.gmail.com','mail.mailers.smtp.port'=>587,
            'mail.mailers.smtp.username'=>'sender@example.test','mail.mailers.smtp.password'=>'env-fixture-secret',
            'mail.from.address'=>'sender@example.test','mail.from.name'=>'Fixture']);
    }

    public function test_encrypted_storage_redaction_and_database_precedence(): void
    {
        $row=ServiceIntegration::create(['service'=>'smtp','revision'=>1,'created_by'=>1,'updated_by'=>1,'audit'=>[],
            'configuration'=>['host'=>'smtp.gmail.com','port'=>587,'username'=>'sender@example.test','password'=>'db-fixture-secret',
                'from_address'=>'sender@example.test','from_name'=>'Fixture']]);
        $raw=DB::table('service_integrations')->where('id',$row->id)->value('configuration');
        $this->assertStringNotContainsString('db-fixture-secret',$raw);
        $this->assertArrayNotHasKey('configuration',$row->toArray());
        $service=app(ServiceIntegrations::class);
        $summary=$service->summary()['smtp'];
        $this->assertSame('database',$summary['source']);
        $this->assertArrayNotHasKey('password',$summary['values']);
        $this->assertArrayNotHasKey('username',$summary['values']);
        $this->assertTrue($summary['present']['password']);
        $service->apply();
        $this->assertSame('db-fixture-secret',config('mail.mailers.crm_gmail.password'));
        $this->assertSame('smtp',config('mail.default'));
        $this->assertTrue(config('mail.mailers.smtp.require_tls'));
        $this->assertSame('sender@example.test',config('mail.from.address'));
    }

    public function test_missing_record_retains_environment_and_secrets_are_not_returned(): void
    {
        $service=app(ServiceIntegrations::class);
        $summary=$service->summary()['smtp'];
        $this->assertSame('environment',$summary['source']);
        $this->assertStringNotContainsString('env-fixture-secret',json_encode($summary));
        $service->apply();
        $this->assertSame('array',config('mail.default'));
    }

    public function test_whatsapp_credentials_do_not_release_delivery_gates(): void
    {
        config(['communication.whatsapp.api_delivery_enabled'=>false,'communication.whatsapp.enabled'=>false]);
        ServiceIntegration::create(['service'=>'whatsapp','revision'=>1,'created_by'=>1,'updated_by'=>1,'audit'=>[],
            'configuration'=>['business_account_id'=>'123','phone_number_id'=>'456','graph_version'=>'v23.0',
                'access_token'=>'fake-token','app_secret'=>'fake-secret','webhook_verify_token'=>'fake-verify']]);
        app(ServiceIntegrations::class)->apply();
        $this->assertSame('fake-token',config('communication.whatsapp.api.access_token'));
        $this->assertFalse(config('communication.whatsapp.enabled'));
        $this->assertFalse(config('communication.whatsapp.api_delivery_enabled'));
    }

    public function test_smtp_profiles_validate_port_and_do_not_reuse_credentials_across_hosts(): void
    {
        $service=app(ServiceIntegrations::class);
        $validate=new \ReflectionMethod($service,'validated');
        $old=['host'=>'smtp.gmail.com','port'=>587,'username'=>'sender@example.test','password'=>'old-secret',
            'from_address'=>'sender@example.test','from_name'=>'Fixture'];
        $changed=['host'=>'smtp.office365.com','port'=>465,'username'=>'sender@example.test','password'=>'new-secret',
            'from_address'=>'sender@example.test','from_name'=>'Fixture'];
        try{$validate->invoke($service,'smtp',$changed,$old);$this->fail('Invalid port accepted.');}
        catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('port',$e->errors());}
        $changed['port']=587;$changed['password']='';
        try{$validate->invoke($service,'smtp',$changed,$old);$this->fail('Old secret reused across providers.');}
        catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('password',$e->errors());}
        $changed['password']='new-secret';
        $this->assertSame('new-secret',$validate->invoke($service,'smtp',$changed,$old)['password']);
        $changed['host']='smtp.sendgrid.net';
        $this->assertSame('apikey',$validate->invoke($service,'smtp',$changed,$old)['username']);
        $old['password']='old-secret';
        $this->assertSame('old-secret',$validate->invoke($service,'smtp',array_replace($old,['password'=>'','username'=>'']),$old)['password']);
    }

    public function test_service_integrations_directory_renders_seven_skeleton_cells_per_row(): void
    {
        $html=view('admin.service_integrations')->render();
        $this->assertStringContainsString('id="si-table"',$html);
        $this->assertStringNotContainsString('id="si-add"',$html);
        $this->assertStringNotContainsString('alert alert-info',$html);
        $this->assertSame(6,substr_count($html,'bm-cell-skeleton-row'));
        $this->assertSame(42,substr_count($html,'<td>'));
        $this->assertStringContainsString('id="erp-assistant-config"',$html);
        $this->assertStringNotContainsString('id="erp-assistant-settings"',$html);
        $setting=file_get_contents(resource_path('views/admin/setting.blade.php'));
        $this->assertStringNotContainsString('href="#erp-assistant-settings"',$setting);
        $this->assertStringContainsString("@include('admin.service_integrations')",$setting);
    }

    public function test_service_integration_routes_use_independent_named_rate_limits(): void
    {
        $routes=app('router')->getRoutes();
        $save=$routes->getByName('setting.service-integrations.save');
        $test=$routes->getByName('setting.service-integrations.test');
        $this->assertContains('throttle:service-integration-save',$save->gatherMiddleware());
        $this->assertContains('throttle:service-integration-test',$test->gatherMiddleware());
        $limiter=app(\Illuminate\Cache\RateLimiter::class);
        $request=\Illuminate\Http\Request::create('/admin/setting/service-integrations/smtp','POST');
        $saveLimit=($limiter->limiter('service-integration-save'))($request);
        $testLimit=($limiter->limiter('service-integration-test'))($request);
        $this->assertNotSame($saveLimit->key,$testLimit->key);
        $this->assertSame(12,$saveLimit->maxAttempts);
        $this->assertSame(8,$testLimit->maxAttempts);
    }

    public function test_non_superadmin_cannot_manage_credentials(): void
    {
        // Exercise the non-superadmin branch without querying uncreated role tables.
        $user=new User(['status_id'=>1]);
        $user->exists=true;
        $user->setRelation('roles',new \Illuminate\Database\Eloquent\Collection());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        ServiceIntegrations::authorize($user,true);
    }
}
