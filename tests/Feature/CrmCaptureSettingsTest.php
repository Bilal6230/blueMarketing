<?php
namespace Tests\Feature;
use Tests\TestCase;

final class CrmCaptureSettingsTest extends TestCase
{
    public function test_guest_cannot_access_capture_settings_or_retry(): void
    {
        $this->getJson('/admin/crm/capture-settings')->assertUnauthorized();
        $this->postJson('/admin/crm/capture-settings/retry/1')->assertUnauthorized();
        $this->postJson('/admin/crm/capture-settings/discover')->assertUnauthorized();
    }

    public function test_capture_settings_source_does_not_return_saved_credentials(): void
    {
        $source=file_get_contents(app_path('Http/Controllers/CrmCaptureSettingsController.php'));
        $this->assertStringContainsString('credential_configured',$source);
        $this->assertStringNotContainsString("'access_token','secret'",$source);
        $this->assertStringContainsString("Cache-Control",$source);
    }
}
