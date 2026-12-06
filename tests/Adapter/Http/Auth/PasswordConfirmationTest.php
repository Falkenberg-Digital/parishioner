<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Auth;

use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

// The starter kit shell has no Adapters layer yet (ADR-0016); these tests cover the HTTP routes end to end.
#[CoversNothing]
class PasswordConfirmationTest extends TestCase
{
    use TenantDatabases;

    public function test_confirm_password_screen_can_be_rendered()
    {
        $user = AccountFactory::new()->create();

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('auth/ConfirmPassword'),
        );
    }

    public function test_password_confirmation_requires_authentication()
    {
        $response = $this->get(route('password.confirm'));

        $response->assertRedirect(route('login'));
    }
}
