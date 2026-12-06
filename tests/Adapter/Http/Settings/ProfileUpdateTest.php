<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Settings;

use App\Adapters\Http\Settings\ProfileController;
use App\Adapters\Http\SignedIn;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The profile page: the person's name and the username, which the user may change (FR-USR-034). */
#[CoversClass(ProfileController::class)]
#[CoversClass(SignedIn::class)]
#[Requirement('FR-USR-034')]
final class ProfileUpdateTest extends TestCase
{
    use TenantDatabases;

    public function test_the_profile_shows_the_name_of_the_person_and_the_username(): void
    {
        $person = PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Muster']);
        $account = AccountFactory::new()->create(['person_id' => $person->id, 'username' => 'anna']);

        $this->actingAs($account)->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/Profile')->where('username', 'anna')->where('name', 'Anna Muster'));
    }

    public function test_a_free_username_is_stored_and_signs_in(): void
    {
        $account = AccountFactory::new()->create(['username' => 'anna']);

        $this->actingAs($account)->patch(route('profile.update'), ['username' => 'Anna.Muster'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        self::assertSame('anna.muster', $account->refresh()->username);
        $this->post(route('logout'));
        $this->post(route('login.store'), ['username' => 'anna.muster', 'password' => 'password']);
        $this->assertAuthenticatedAs($account);
    }

    public function test_a_username_that_is_taken_or_invalid_is_refused(): void
    {
        AccountFactory::new()->create(['username' => 'bruno']);
        $account = AccountFactory::new()->create(['username' => 'anna']);

        $this->actingAs($account)->patch(route('profile.update'), ['username' => 'Bruno'])
            ->assertSessionHasErrors(['username' => __('username.taken')]);
        $this->actingAs($account)->patch(route('profile.update'), ['username' => 'a b'])
            ->assertSessionHasErrors(['username' => __('username.invalid')]);
        $this->actingAs($account)->patch(route('profile.update'), ['username' => ''])
            ->assertSessionHasErrors('username');

        self::assertSame('anna', $account->refresh()->username);
    }

    public function test_the_profile_needs_a_sign_in(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }
}
