<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class MobileAuthenticationTest extends TestCase
{
    public function test_mobile_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/mobile/auth/me')
            ->assertStatus(401);
    }

    public function test_profile_and_employee_directory_require_authentication(): void
    {
        $this->getJson('/api/v1/mobile/employees')->assertUnauthorized();
        $this->getJson('/api/v1/mobile/profile/avatar')->assertUnauthorized();
        $this->postJson('/api/v1/mobile/profile',['name'=>'Anonymous'])->assertUnauthorized();
        $this->postJson('/api/v1/mobile/profile/password',[])->assertUnauthorized();
    }

    public function test_mobile_logout_requires_authentication(): void
    {
        $this->postJson('/api/v1/mobile/auth/logout')
            ->assertStatus(401);
    }
}
