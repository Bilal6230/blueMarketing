<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictManagedMedia;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagedMediaBoundaryTest extends TestCase
{
    public function test_managed_media_disk_is_allowed(): void
    {
        $request = Request::create('/file-manager/content', 'GET', ['disk' => 'managed-media']);
        $response = (new RestrictManagedMedia)->handle($request, fn () => response('ok'));
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_other_disks_are_rejected_even_in_nested_payloads(): void
    {
        $request = Request::create('/file-manager/paste', 'POST', ['source' => ['disk' => 'local']]);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Storage disk is not available.');
        (new RestrictManagedMedia)->handle($request, fn () => response('unexpected'));
    }

    public function test_file_manager_is_configured_for_isolated_storage(): void
    {
        $this->assertSame(['managed-media'], config('file-manager.diskList'));
        $this->assertContains(RestrictManagedMedia::class, config('file-manager.middleware'));
        $this->assertSame(storage_path('app/managed-media'), config('filesystems.disks.managed-media.root'));
    }
}
