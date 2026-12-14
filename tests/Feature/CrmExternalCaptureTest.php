<?php
namespace Tests\Feature;

use Tests\TestCase;

final class CrmExternalCaptureTest extends TestCase
{
    public function test_capture_is_disabled_by_default(): void
    {
        config(['crm_capture.enabled'=>false]);
        $this->postJson('/api/v1/crm/capture/website/demo',[])->assertNotFound();
        $this->postJson('/api/v1/crm/capture/meta',[])->assertNotFound();
    }

    public function test_unsigned_website_and_meta_are_rejected_before_intake(): void
    {
        config(['crm_capture.enabled'=>true,'crm_capture.meta_app_secret'=>str_repeat('m',32),
            'crm_capture.connectors'=>['demo'=>['kind'=>'website','enabled'=>true,'secret'=>str_repeat('w',32)]]]);
        $this->postJson('/api/v1/crm/capture/website/demo',[])->assertForbidden();
        $this->postJson('/api/v1/crm/capture/meta',[])->assertForbidden();
    }

    public function test_meta_verification_requires_matching_token(): void
    {
        $token=str_repeat('t',32);
        config(['crm_capture.enabled'=>true,'crm_capture.meta_verify_token'=>$token]);
        $this->get('/api/v1/crm/capture/meta?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=123')->assertForbidden();
        $this->get('/api/v1/crm/capture/meta?hub_mode=subscribe&hub_verify_token='.$token.'&hub_challenge=123')->assertOk()->assertSeeText('123');
    }
}
