<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Settings;

use App\Adapters\Http\Settings\SecurityController;
use App\Adapters\Http\Settings\TwoFactorAuthenticationRequest;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The security page: password change with the current password, and the second factor. */
#[CoversClass(SecurityController::class)]
#[CoversClass(TwoFactorAuthenticationRequest::class)]
final class SecurityTest extends TestCase
{
    use TenantDatabases;

    #[Requirement('NFR-SEC-008')]
    public function test_the_security_page_shows_whether_a_second_factor_is_enrolled(): void
    {
        $this->actingAs(AccountFactory::new()->withTwoFactor()->create())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Security')
                ->where('canManageTwoFactor', true)
                ->where('twoFactorEnabled', true)
                ->where('requiresConfirmation', true));
    }

    public function test_the_security_page_asks_for_the_password_first(): void
    {
        $this->actingAs(AccountFactory::new()->create())->get(route('security.edit'))->assertRedirect(route('password.confirm'));
    }

    #[Requirement('FR-USR-009')]
    #[Requirement('NFR-SEC-044')]
    public function test_a_new_password_is_stored_with_the_current_one_and_the_old_one_stops_working(): void
    {
        $account = AccountFactory::new()->create();

        $this->actingAs($account)->from(route('security.edit'))->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'Kirchturm-Glocke-7',
            'password_confirmation' => 'Kirchturm-Glocke-7',
        ])->assertSessionHasNoErrors()->assertRedirect(route('security.edit'));

        self::assertTrue(Hash::check('Kirchturm-Glocke-7', $account->refresh()->password));
        self::assertFalse(Hash::check('password', $account->password));
    }

    #[Requirement('FR-USR-009')]
    public function test_a_wrong_or_missing_current_password_changes_nothing(): void
    {
        $account = AccountFactory::new()->create();

        foreach (['wrong-password', ''] as $current) {
            $this->actingAs($account)->from(route('security.edit'))->put(route('user-password.update'), [
                'current_password' => $current,
                'password' => 'Kirchturm-Glocke-7',
                'password_confirmation' => 'Kirchturm-Glocke-7',
            ])->assertSessionHasErrors('current_password');
        }

        self::assertTrue(Hash::check('password', $account->refresh()->password));
    }

    #[Requirement('NFR-SEC-007')]
    public function test_a_new_password_that_breaks_the_policy_is_refused_with_every_reason(): void
    {
        $account = AccountFactory::new()->create(['username' => 'sakristan']);

        $this->actingAs($account)->from(route('security.edit'))->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'sakristan',
            'password_confirmation' => 'sakristan',
        ])->assertSessionHasErrors(['password' => __('password.too_short')])->assertSessionHasErrors(['password' => __('password.matches_identity')]);

        self::assertTrue(Hash::check('password', $account->refresh()->password));
    }
}
