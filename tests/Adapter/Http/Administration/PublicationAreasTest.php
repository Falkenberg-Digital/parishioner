<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\CatalogForms;
use App\Adapters\Http\Administration\PublicationAreasController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\RegionalPreferences;
use Closure;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The administration page of the publication areas (FR-ADM-018, ADR-0063 item 3). */
#[CoversClass(PublicationAreasController::class)]
#[CoversClass(CatalogForms::class)]
final class PublicationAreasTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'admin'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    /**
     * Whether an area of the page carries these values, whatever else it carries.
     *
     * @param  array<string, mixed>  $expected
     * @return Closure(mixed): bool
     */
    private static function shows(array $expected): Closure
    {
        ksort($expected);

        return static fn (mixed $area): bool => collect($area)->only(array_keys($expected))->sortKeys()->all() === $expected;
    }

    /** @return list<CatalogEntry> */
    private function areas(): array
    {
        return $this->app->make(BookingCatalogs::class)->entries(CatalogKind::PublicationArea);
    }

    #[Requirement('FR-ADM-018')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_maintains_the_areas(): void
    {
        $this->get(route('admin.publication-areas.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings)], 'facilities'));
        $this->get(route('admin.publication-areas.index'))->assertForbidden();
        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website'])->assertForbidden();
        self::assertSame([], $this->areas());

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.publication-areas.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/PublicationAreas')
            ->where('areas', [])
            ->where('parents', [])
            ->where('layers', ['website', 'newsletter'])
            ->where('limits', ['name' => 100]));
    }

    #[Requirement('FR-PUB-046')]
    public function test_a_new_area_is_offered_for_bookings_and_posts_and_a_deactivated_one_stays_readable_where_it_is_used(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant), new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::ManageNews)]));
        $this->post(route('admin.publication-areas.store'), ['name' => 'Jugend', 'layer' => 'website', 'parent' => ''])->assertSessionHasNoErrors();
        $area = $this->areas()[0]->id;
        $offered = static fn (array $areas): array => array_map(static fn (array $entry): int => $entry['id'], $areas);

        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->where('publicationAreas', fn ($areas): bool => $offered($areas->all()) === [$area]));
        $this->get(route('posts.create'))->assertInertia(fn (Assert $page) => $page->where('areas', fn ($areas): bool => $offered($areas->all()) === [$area]));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $organizer = $this->app->make(People::class)->register('Eva', 'Muster', null);
        $booking = $this->app->make(Bookings::class)->create(new BookingDraft(kind: BookingKind::Event, title: 'Jugendgottesdienst', start: '2027-04-04 10:00', end: '2027-04-04 11:00', status: EventStatus::Confirmed, organizer: $organizer, parishes: [$parish], publicationAreas: [$area]), (int) auth()->id());
        self::assertIsInt($booking);
        $post = $this->app->make(NewsPosts::class)->add(new PostDraft('Lager', 'Anmeldung offen.', null, new PostMoment('2027-04-01', null), null, areas: [$area]), (int) auth()->id());
        self::assertIsInt($post);

        $this->put(route('admin.publication-areas.activate', $area), ['active' => false])->assertSessionHasNoErrors();

        $this->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page->where('publicationAreas', []));
        $this->get(route('posts.create'))->assertInertia(fn (Assert $page) => $page->where('areas', []));
        $this->get(route('bookings.show', $booking))->assertInertia(fn (Assert $page) => $page->where('booking.publicationAreas', fn ($names): bool => count($names) === 1 && str_ends_with((string) $names[0], 'Jugend')));
        $this->get(route('bookings.edit', $booking))->assertInertia(fn (Assert $page) => $page->where('publicationAreas', fn ($areas): bool => $offered($areas->all()) === [$area]));
        $this->get(route('posts.edit', $post))->assertInertia(fn (Assert $page) => $page->where('post.areas', [$area])->where('areas.0.active', false));
    }

    #[Requirement('FR-ADM-018')]
    public function test_an_administrator_adds_areas_and_sub_areas_renames_moves_and_deactivates_them(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));

        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website', 'parent' => ''])
            ->assertRedirect(route('admin.publication-areas.index'))->assertInertiaFlash('toast.message', __('catalogs.added'));
        $services = $this->areas()[0];
        $this->post(route('admin.publication-areas.store'), ['name' => 'Familien', 'layer' => 'website', 'parent' => $services->id])->assertSessionHasNoErrors();
        $this->post(route('admin.publication-areas.store'), ['name' => 'Wochenbrief', 'layer' => 'newsletter'])->assertSessionHasNoErrors();
        [, $family, $letter] = $this->areas();
        self::assertSame([AreaLayer::Website, $services->id], [$family->layer, $family->parent]);

        $this->patch(route('admin.publication-areas.update', $family->id), ['name' => 'Familie'])
            ->assertRedirect(route('admin.publication-areas.index'))->assertInertiaFlash('toast.message', __('catalogs.saved'));
        $this->post(route('admin.publication-areas.move', $letter->id), ['step' => -1])->assertRedirect(route('admin.publication-areas.index'));
        $this->put(route('admin.publication-areas.activate', $letter->id), ['active' => false])->assertRedirect(route('admin.publication-areas.index'));

        $this->get(route('admin.publication-areas.index'))->assertInertia(fn (Assert $page) => $page
            ->has('areas', 3)
            ->where('areas.0', self::shows(['id' => $services->id, 'name' => 'Gottesdienste', 'layer' => 'website', 'parent' => null, 'active' => true]))
            ->where('areas.1', self::shows(['id' => $letter->id, 'name' => 'Wochenbrief', 'layer' => 'newsletter', 'parent' => null, 'active' => false]))
            ->where('areas.2', self::shows(['id' => $family->id, 'name' => 'Familie', 'layer' => 'website', 'parent' => 'Gottesdienste', 'active' => true]))
            ->where('parents', [['id' => $services->id, 'name' => 'Gottesdienste', 'layer' => 'website']]));

        $this->put(route('admin.publication-areas.activate', $letter->id), ['active' => true]);
        self::assertTrue($this->areas()[1]->active);
    }

    #[Requirement('FR-ADM-018')]
    #[Requirement('NFR-I18N-003')]
    public function test_an_area_may_carry_names_per_language_when_it_is_added_and_when_it_is_edited(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de,fr');
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));

        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website', 'translations' => ['fr' => 'Cultes', 'de' => '']])
            ->assertRedirect(route('admin.publication-areas.index'));
        $services = $this->areas()[0];
        $this->post(route('admin.publication-areas.store'), ['name' => 'Familien', 'layer' => 'website', 'parent' => $services->id])->assertSessionHasNoErrors();
        $family = $this->areas()[1];

        $this->get(route('admin.publication-areas.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page
            ->where('locales', ['en', 'de', 'fr'])
            ->where('areas.0.name', 'Cultes')
            ->where('areas.0.original', 'Gottesdienste')
            ->where('areas.0.translations.fr', ['text' => 'Cultes', 'current' => true, 'source' => 'person'])
            ->where('areas.1.name', 'Familien')
            ->where('areas.1.parent', 'Cultes')
            ->where('parents.0.name', 'Cultes'));

        $this->patch(route('admin.publication-areas.update', $family->id), ['name' => 'Familien', 'translations' => ['fr' => 'Familles']])
            ->assertRedirect(route('admin.publication-areas.index'));
        $this->get(route('admin.publication-areas.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page
            ->where('areas.1.name', 'Familles'));
        self::assertSame('Familien', $this->areas()[1]->name, 'A translation leaves the entered name as it is.');
    }

    #[Requirement('FR-ADM-018')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_change_names_its_field_and_an_unknown_area_is_not_found(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website']);
        $this->post(route('admin.publication-areas.store'), ['name' => 'Wochenbrief', 'layer' => 'newsletter']);
        [$services, $letter] = $this->areas();

        $this->post(route('admin.publication-areas.store'), ['name' => 'Gottesdienste', 'layer' => 'website'])->assertSessionHasErrors(['name' => __('catalogs.problem.name_taken')]);
        $this->post(route('admin.publication-areas.store'), ['name' => 'Familien', 'layer' => 'website', 'parent' => $letter->id])->assertSessionHasErrors(['parent' => __('catalogs.problem.invalid_parent')]);
        $this->post(route('admin.publication-areas.store'), ['name' => 'Familien', 'layer' => 'print'])->assertSessionHasErrors('layer');
        $this->patch(route('admin.publication-areas.update', $services->id), ['name' => str_repeat('a', 101)])->assertSessionHasErrors(['name' => __('catalogs.problem.invalid_name')]);
        $this->post(route('admin.publication-areas.move', $services->id), ['step' => 2])->assertSessionHasErrors('step');

        $this->patch(route('admin.publication-areas.update', 9999), ['name' => 'Taufen'])->assertNotFound();
        $this->put(route('admin.publication-areas.activate', 9999), ['active' => false])->assertNotFound();
        $this->post(route('admin.publication-areas.move', 9999), ['step' => 1])->assertNotFound();
        self::assertCount(2, $this->areas());
    }
}
