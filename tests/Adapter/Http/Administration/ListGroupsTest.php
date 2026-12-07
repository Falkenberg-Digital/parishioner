<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\ListGroupsController;
use App\Adapters\Http\TranslatedNames;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Contracts\ListGroup;
use App\Modules\Lists\Contracts\ListGroups;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\RegionalPreferences;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The administration page of the list groups (FR-ADM-020, ADR-0076 item 10). */
#[CoversClass(ListGroupsController::class)]
#[CoversClass(TranslatedNames::class)]
final class ListGroupsTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'admin'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /** @return list<ListGroup> */
    private function listed(): array
    {
        return $this->app->make(ListGroups::class)->groups();
    }

    private function group(string $key): ListGroup
    {
        foreach ($this->listed() as $group) {
            if ($group->default?->value === $key) {
                return $group;
            }
        }
        self::fail("No {$key}.");
    }

    #[Requirement('FR-ADM-020')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_maintains_the_groups(): void
    {
        $this->get(route('admin.list-groups.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings)], 'facilities'));
        $this->get(route('admin.list-groups.index'))->assertForbidden();
        $this->post(route('admin.list-groups.store'), ['name' => 'Youth'])->assertForbidden();
        $this->patch(route('admin.list-groups.update', $this->group('meetings')->id), ['name' => 'Sessions'])->assertForbidden();
        self::assertCount(20, $this->listed());
        self::assertNull($this->group('meetings')->name);

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.list-groups.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/ListGroups')
            ->has('groups', 20)
            ->where('groups.0', ['id' => $this->group('all_entries')->id, 'name' => 'All entries', 'original' => 'All entries', 'translations' => [], 'active' => true, 'ungrouped' => false])
            ->where('groups.19.name', 'Other')
            ->where('groups.19.ungrouped', true)
            ->where('limits', ['name' => 100])
            ->where('locales', ['en', 'de', 'fr', 'it']));
    }

    #[Requirement('FR-ADM-020')]
    #[Requirement('FR-LST-025')]
    public function test_an_administrator_adds_renames_moves_and_deactivates_a_group(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));

        $this->post(route('admin.list-groups.store'), ['name' => ' Youth  work '])->assertRedirect(route('admin.list-groups.index'))->assertInertiaFlash('toast.message', __('list_groups.added'));
        $youth = $this->listed()[20];
        self::assertSame('Youth work', $youth->name);

        $this->patch(route('admin.list-groups.update', $youth->id), ['name' => 'Youth'])->assertRedirect(route('admin.list-groups.index'))->assertInertiaFlash('toast.message', __('list_groups.saved'));
        $this->post(route('admin.list-groups.move', $youth->id), ['step' => -1])->assertRedirect(route('admin.list-groups.index'));
        self::assertSame('Youth', $this->listed()[19]->name);
        self::assertSame('other', $this->listed()[20]->default?->value);

        $this->put(route('admin.list-groups.activate', $youth->id), ['active' => false])->assertRedirect(route('admin.list-groups.index'));
        $this->get(route('admin.list-groups.index'))->assertInertia(fn (Assert $page) => $page
            ->where('groups.19.name', 'Youth')
            ->where('groups.19.original', 'Youth')
            ->where('groups.19.active', false));
        $this->put(route('admin.list-groups.activate', $youth->id), ['active' => true])->assertSessionHasNoErrors();
        self::assertTrue($this->listed()[19]->active);
    }

    #[Requirement('FR-ADM-020')]
    #[Requirement('NFR-I18N-003')]
    public function test_a_shipped_group_shows_in_the_reader_language_until_it_is_renamed(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de,fr');
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $meetings = $this->group('meetings');

        // Sent back as shown, the name stays a default in each reader's language.
        $this->patch(route('admin.list-groups.update', $meetings->id), ['name' => 'Meetings'])->assertSessionHasNoErrors();
        self::assertNull($this->group('meetings')->name);
        $this->get(route('admin.list-groups.index'), ['Accept-Language' => 'de'])->assertInertia(fn (Assert $page) => $page
            ->where('groups.11.name', 'Sitzungen')
            ->where('groups.11.original', 'Sitzungen'));

        // A translation of a shipped group shows to readers of that language only.
        $this->patch(route('admin.list-groups.update', $meetings->id), ['name' => 'Meetings', 'translations' => ['fr' => 'Réunions']])->assertSessionHasNoErrors();
        $this->get(route('admin.list-groups.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page
            ->where('groups.11.name', 'Réunions')
            ->where('groups.11.translations.fr', ['text' => 'Réunions', 'current' => true, 'source' => 'person']));
        $this->get(route('admin.list-groups.index'))->assertInertia(fn (Assert $page) => $page->where('groups.11.name', 'Meetings'));

        // Changed, the name is entered and shows to everyone without a translation.
        $this->patch(route('admin.list-groups.update', $meetings->id), ['name' => 'Sessions', 'translations' => ['fr' => '']])->assertSessionHasNoErrors();
        self::assertSame('Sessions', $this->group('meetings')->name);
        $this->get(route('admin.list-groups.index'), ['Accept-Language' => 'de'])->assertInertia(fn (Assert $page) => $page->where('groups.11.name', 'Sessions'));
    }

    #[Requirement('FR-ADM-020')]
    #[Requirement('NFR-I18N-003')]
    public function test_a_group_may_carry_names_per_language_when_it_is_added_and_when_it_is_edited(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de,fr');
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));

        $this->post(route('admin.list-groups.store'), ['name' => 'Jugend', 'translations' => ['fr' => 'Jeunesse', 'de' => '']])->assertRedirect(route('admin.list-groups.index'));
        $youth = $this->listed()[20];
        $this->get(route('admin.list-groups.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page
            ->where('locales', ['en', 'de', 'fr'])
            ->where('groups.20.name', 'Jeunesse')
            ->where('groups.20.original', 'Jugend')
            ->where('groups.20.translations.fr', ['text' => 'Jeunesse', 'current' => true, 'source' => 'person']));
        // Without a translation into English, the first one in the order English, German, French shows.
        $this->get(route('admin.list-groups.index'))->assertInertia(fn (Assert $page) => $page->where('groups.20.name', 'Jeunesse'));

        // The Name field edits what the editor reads: here the French translation, not the entered name.
        $this->patch(route('admin.list-groups.update', $youth->id), ['name' => 'Jeunes', 'translations' => ['fr' => 'Jeunesse']], ['Accept-Language' => 'fr'])->assertSessionHasNoErrors();
        self::assertSame('Jugend', $this->listed()[20]->name);
        $this->get(route('admin.list-groups.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page->where('groups.20.name', 'Jeunes'));

        // An emptied field removes the translation, and a language that is not enabled is refused.
        $this->patch(route('admin.list-groups.update', $youth->id), ['name' => 'Jeunes', 'translations' => ['fr' => '']], ['Accept-Language' => 'fr'])->assertSessionHasNoErrors();
        $this->get(route('admin.list-groups.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page
            ->where('groups.20.name', 'Jugend')
            ->where('groups.20.translations', []));
        $this->patch(route('admin.list-groups.update', $youth->id), ['name' => 'Jugend', 'translations' => ['it' => 'Giovani']])->assertSessionHasErrors('translations.it');
    }

    #[Requirement('FR-ADM-020')]
    #[Requirement('FR-LST-025')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_change_names_its_field_and_an_unknown_group_is_not_found(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->post(route('admin.list-groups.store'), ['name' => 'Youth']);
        $youth = $this->listed()[20];

        $this->post(route('admin.list-groups.store'), ['name' => 'youth'])->assertSessionHasErrors(['name' => __('list_groups.problem.name_taken')]);
        $this->post(route('admin.list-groups.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->patch(route('admin.list-groups.update', $youth->id), ['name' => str_repeat('a', 101)])->assertSessionHasErrors(['name' => __('list_groups.problem.invalid_name')]);
        $this->put(route('admin.list-groups.activate', $this->group('other')->id), ['active' => false])->assertSessionHasErrors(['active' => __('list_groups.problem.needed')]);
        $this->put(route('admin.list-groups.activate', $youth->id), ['active' => 'perhaps'])->assertSessionHasErrors('active');
        $this->post(route('admin.list-groups.move', $youth->id), ['step' => 2])->assertSessionHasErrors('step');

        $this->patch(route('admin.list-groups.update', 9999), ['name' => 'Choir'])->assertNotFound();
        $this->put(route('admin.list-groups.activate', 9999), ['active' => false])->assertNotFound();
        $this->post(route('admin.list-groups.move', 9999), ['step' => 1])->assertNotFound();
        self::assertCount(21, $this->listed());
        self::assertTrue($this->group('other')->active);
    }
}
