<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Settings;

use App\Adapters\Http\Settings\ProfileController;
use App\Modules\Accounts\Infrastructure\AccountStore;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\RegionalSettings;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Localisation\SetLocale;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** A user picks their own language among the enabled ones and sees the tenant's time zone (ADR-0038 items 2 to 4). */
#[CoversClass(ProfileController::class)]
#[CoversClass(AccountStore::class)]
#[CoversClass(SetLocale::class)]
#[CoversClass(RegionalSettings::class)]
#[Requirement('NFR-I18N-003')]
final class ProfileLanguageTest extends TestCase
{
    use TenantDatabases;

    #[Requirement('NFR-I18N-014')]
    public function test_the_profile_offers_the_enabled_languages_and_shows_the_time_zone(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de');
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ZONE, 'Europe/Vienna');
        $account = AccountFactory::new()->create();

        $this->actingAs($account)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
            ->component('settings/Profile')
            ->where('language', null)
            ->where('languages', ['en', 'de'])
            ->where('timeZone', 'Europe/Vienna'));
    }

    public function test_the_chosen_language_wins_over_the_browser_and_is_audited(): void
    {
        $account = AccountFactory::new()->create();

        $this->actingAs($account)->put(route('profile.language'), ['language' => 'fr'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->get(route('profile.edit'), ['Accept-Language' => 'de'])
            ->assertHeader('Content-Language', 'fr')
            ->assertInertia(fn (Assert $page) => $page->where('language', 'fr')->where('formatting.locale', 'fr-CH'));
        $record = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'accounts.language-changed'), 1, 10)->records[0];
        self::assertSame([['language' => null], ['language' => 'fr'], (string) $account->id], [$record->before, $record->after, $record->subjectId]);
    }

    public function test_an_empty_choice_lets_the_browser_decide_again(): void
    {
        $account = AccountFactory::new()->create(['locale' => 'it']);

        $this->actingAs($account)->put(route('profile.language'), ['language' => ''])->assertSessionHasNoErrors();

        self::assertNull($account->refresh()->locale);
        $this->get(route('profile.edit'), ['Accept-Language' => 'de'])->assertHeader('Content-Language', 'de');
    }

    #[Requirement('NFR-I18N-002')]
    public function test_a_language_the_tenant_turned_off_falls_back_to_english(): void
    {
        $account = AccountFactory::new()->create(['locale' => 'it']);
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de');

        $this->actingAs($account)->get(route('profile.edit'), ['Accept-Language' => 'de'])->assertHeader('Content-Language', 'en');
    }

    public function test_a_language_that_is_not_enabled_cannot_be_chosen(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de');
        $account = AccountFactory::new()->create();

        $this->actingAs($account)->put(route('profile.language'), ['language' => 'fr'])->assertSessionHasErrors('language');
        $this->actingAs($account)->put(route('profile.language'), ['language' => 'en_XA'])->assertSessionHasErrors('language');

        self::assertNull($account->refresh()->locale);
    }

    public function test_choosing_the_same_language_again_records_nothing(): void
    {
        $account = AccountFactory::new()->create(['locale' => 'de']);

        $this->actingAs($account)->put(route('profile.language'), ['language' => 'de']);

        self::assertSame([], $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'accounts.language-changed'), 1, 10)->records);
    }
}
