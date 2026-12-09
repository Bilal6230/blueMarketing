<?php

namespace Tests\Unit;

use App\Http\Controllers\RoleController;
use App\Http\Controllers\PermissionController;
use Illuminate\Http\Request;
use Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SuperadminManagementAuthorizationTest extends TestCase
{
    public function test_non_superadmin_cannot_mutate_roles_or_permissions(): void
    {
        $request = Request::create('/', 'POST');
        $request->setUserResolver(fn () => new class {
            public function hasRole($role): bool { return false; }
        });
        foreach ([
            [new RoleController(), 'store'], [new RoleController(), 'update'],
            [new RoleController(), 'destroy'], [new PermissionController(), 'store'],
            [new PermissionController(), 'update'], [new PermissionController(), 'destroy'],
            [new PermissionController(), 'reloadPermission'],
        ] as [$controller, $method]) {
            try {
                $controller->$method($request);
                $this->fail('Non-superadmin mutation must be rejected.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }
}
