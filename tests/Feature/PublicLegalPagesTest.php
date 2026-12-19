<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicLegalPagesTest extends TestCase
{
    public function test_legal_pages_are_public_and_cross_linked(): void
    {
        foreach ([
            'legal.privacy' => 'Privacy Policy',
            'legal.terms' => 'Terms & Conditions',
            'legal.deletion' => 'User Data Deletion Instructions',
        ] as $name => $title) {
            $this->get(route($name))
                ->assertOk()
                ->assertSee($title)
                ->assertSee('planetarchitectsbuilders@gmail.com')
                ->assertSee(route('legal.privacy'))
                ->assertSee(route('legal.terms'))
                ->assertSee(route('legal.deletion'));
        }
    }
}
