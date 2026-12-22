<?php
namespace Tests\Feature;

use Tests\TestCase;

class AssetFallbackContractTest extends TestCase
{
    public function test_default_branding_assets_exist(): void
    {
        foreach (['images/default-avatar.svg', 'images/logo/project-placeholder.svg', 'favicon.png', 'images/logo/blue-marketing-logo.png'] as $path) {
            $this->assertFileExists(public_path($path));
        }
    }

    public function test_public_storage_uses_same_origin_path(): void
    {
        $this->assertSame('/storage', config('filesystems.disks.public.url'));
    }
}
