<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Auth;

use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

// The starter kit shell has no Adapters layer yet (ADR-0016); these tests cover the HTTP routes end to end.
#[CoversNothing]
class TwoFactorChallengeTest extends TestCase
{
    use TenantDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireFortifyFeature(Features::twoFactorAuthentication());
    }

    public function test_two_factor_challenge_redirects_to_login_when_not_authenticated(): void
    {
        $response = $this->get(route('two-factor.login'));

        $response->assertRedirect(route('login'));
    }

    public function test_two_factor_challenge_can_be_rendered(): void
    {
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = AccountFactory::new()->withTwoFactor()->create();

        $this->post(route('login'), [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->get(route('two-factor.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/TwoFactorChallenge'),
            );
    }
}
