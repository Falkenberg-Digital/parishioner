<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\PersonalPages;

use App\Adapters\Http\Administration\PersonalPagesController;
use App\Adapters\Http\PersonalPages\PersonalPageController;
use App\Adapters\Http\PersonalPages\PersonalPageViews;
use App\Adapters\Http\Settings\PersonalPageController as OwnPersonalPageController;
use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Application\PersonalPageKeeping;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Personal pages (ADR-0084). It is 10 December 2026, so a page shows December to March. Vera is a
 * volunteer without an account, Otto another person; Anna is a user, Ada administers the tenant.
 */
#[CoversClass(PersonalPageController::class)]
#[CoversClass(PersonalPageViews::class)]
#[CoversClass(OwnPersonalPageController::class)]
#[CoversClass(PersonalPagesController::class)]
#[CoversClass(PersonalPageKeeping::class)]
final class PersonalPagesTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private Account $anna;

    private Account $ada;

    private int $vera;

    private int $otto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $people = $this->app->make(People::class);
        $this->vera = $people->register('Vera', 'Frei', 'vera@example.ch');
        $this->otto = $people->register('Otto', 'Muster', 'otto@example.ch');
        $this->anna = AccountFactory::new()->withTwoFactor()->create();
        $this->ada = AccountFactory::new()->withTwoFactor()->create();
        $permissions = $this->app->make(Permissions::class);
        $permissions->replace($this->anna->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $permissions->replace($this->ada->id, [new Grant(Permission::AdministerTenant)]);

        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        $foyer = $catalog->addRoom(new RoomDetails($building, $group, 'STM-FOY', 'Foyer'));
        $catalogs = $this->app->make(BookingCatalogs::class);
        $key = static fn (CatalogKind $kind, string $key): int => array_values(array_filter($catalogs->entries($kind), static fn (CatalogEntry $entry): bool => $entry->key === $key))[0]->id;

        $this->actingAs($this->anna);
        $event = ['kind' => 'event', 'status' => 'planned', 'organizer' => $this->otto, 'parishes' => [$parish], 'internal_remarks' => 'Schlüssel beim Sakristan'];
        foreach ([
            // Vera contributes; the event is Otto's.
            [...$event, 'title' => 'Adventskonzert', 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30', 'contributors' => [$this->vera], 'rooms' => [$saal]],
            // Earlier in the current month: she reads and answers for the collection.
            [...$event, 'title' => 'Rorate', 'start' => '2026-12-05T06:00', 'end' => '2026-12-05T07:00', 'roles' => [['role' => $key(CatalogKind::Role, 'reader'), 'person' => $this->vera, 'note' => 'Erste Lesung'], ['role' => $key(CatalogKind::Role, 'reader'), 'person' => $this->otto]], 'services' => [['service' => $key(CatalogKind::Service, 'collection'), 'person' => $this->vera]]],
            // She organizes, in two rooms.
            [...$event, 'title' => 'Vesper', 'start' => '2027-01-15T18:00', 'end' => '2027-01-15T19:00', 'organizer' => $this->vera, 'rooms' => [$saal, $foyer]],
            // The last hour of the period, and the first after it.
            [...$event, 'title' => 'Letzter Abend', 'start' => '2027-03-31T23:00', 'end' => '2027-04-01T00:30', 'organizer' => $this->vera],
            [...$event, 'title' => 'Osternacht', 'start' => '2027-04-01T00:00', 'end' => '2027-04-01T02:00', 'organizer' => $this->vera],
            // Before the period, cancelled, and not hers.
            [...$event, 'title' => 'Christkönig', 'start' => '2026-11-30T22:00', 'end' => '2026-11-30T23:00', 'organizer' => $this->vera],
            [...$event, 'title' => 'Abgesagt', 'start' => '2026-12-22T17:00', 'end' => '2026-12-22T18:00', 'status' => 'cancelled', 'organizer' => $this->vera],
            [...$event, 'title' => 'Fremd', 'start' => '2026-12-23T17:00', 'end' => '2026-12-23T18:00'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    /** Issues the address of a person as the signed-in administrator and returns it. */
    private function issued(int $person): string
    {
        $url = '';
        $this->post(route('admin.personal-pages.store'), ['person' => $person])->assertOk()->assertInertia(function (Assert $page) use (&$url): void {
            $url = $page->toArray()['props']['issued']['url'] ?? '';
        });
        self::assertIsString($url);
        self::assertStringStartsWith(route('personal.show', ['token' => 'pt_']), $url);

        return $url;
    }

    /** @return TestResponse<Response> */
    private function unavailable(string $url): TestResponse
    {
        return $this->get($url)->assertNotFound()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertInertia(fn (Assert $page) => $page->component('personal/Unavailable')->missing('person')->missing('assignments'));
    }

    #[Requirement('FR-LST-076')]
    #[Requirement('FR-LST-077')]
    #[Requirement('FR-LST-079')]
    #[Requirement('FR-USR-025')]
    #[Requirement('NFR-SEC-020')]
    public function test_the_address_opens_the_assignments_of_its_person_without_a_session_and_nothing_else(): void
    {
        $this->actingAs($this->ada);
        $url = $this->issued($this->vera);
        auth()->logout();

        $response = $this->get($url)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'same-origin');
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $props = [];
        $response->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('personal/Page');
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);
        self::assertSame('Vera Frei', $props['person']);
        self::assertSame($this->clock->now()->modify('+90 days')->getTimestamp(), $props['expiresAt']);
        self::assertFalse($props['more']);
        // The period is the current month and the three after it, in the tenant's time.
        self::assertSame(['2026-12-01', '2027-03-31'], [gmdate('Y-m-d', $props['from']), gmdate('Y-m-d', $props['until'])]);
        self::assertSame([
            ['Rorate', [], ['Reader', 'Collection']],
            ['Adventskonzert', ['Saal'], [__('personal.part.contributor')]],
            ['Vesper', ['Saal', 'Foyer'], [__('bookings.field.organizer')]],
            ['Letzter Abend', [], [__('bookings.field.organizer')]],
        ], array_map(static fn (array $assignment): array => [$assignment['title'], $assignment['rooms'], $assignment['parts']], $props['assignments']));
        self::assertSame(['title', 'start', 'end', 'rooms', 'parts'], array_keys($props['assignments'][0]));
        self::assertSame((new DateTimeImmutable('2026-12-05 06:00', new \DateTimeZone('Europe/Zurich')))->getTimestamp(), $props['assignments'][0]['start']);
        // No remark, no note, no other person and no account reach the page.
        $sent = (string) json_encode([$props['assignments'], $props['person'], $props['tenant'], $props['auth']]);
        foreach (['Schlüssel', 'Lesung', 'Otto', 'example.ch'] as $kept) {
            self::assertStringNotContainsString($kept, $sent);
        }
        self::assertNull($props['auth']['user']);

        // The address only reads, and its token is no credential anywhere else.
        $this->post($url)->assertStatus(405);
        $this->delete($url)->assertStatus(405);
        $token = basename($url);
        $this->withHeader('Authorization', 'Bearer '.$token)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get('/lists/'.$token)->assertNotFound();
    }

    #[Requirement('FR-LST-076')]
    #[Requirement('FR-LST-078')]
    #[Requirement('FR-LST-079')]
    #[Requirement('FR-LST-080')]
    #[Requirement('FR-USR-027')]
    public function test_an_address_that_does_not_work_says_so_and_gives_nothing_away(): void
    {
        $this->actingAs($this->ada);
        $first = $this->issued($this->vera);
        $second = $this->issued($this->vera);
        $ottos = $this->issued($this->otto);
        $feed = $this->app->make(AccessTokens::class)->issue($this->ada->id, TokenKind::Feed, 'person:'.$this->vera, 'Feed');

        // The token is opaque: it names neither the person nor the tenant, and two share only the prefix.
        self::assertNotSame($first, $second);
        self::assertMatchesRegularExpression('/^pt_[A-Za-z0-9_-]{43}$/', basename($second));
        self::assertNotSame(substr(basename($second), 3, 8), substr(basename($ottos), 3, 8));

        // A new address ended the earlier one at once; an unknown one, one of another kind and a malformed one open nothing.
        $this->unavailable($first);
        $this->unavailable(route('personal.show', ['token' => 'pt_'.str_repeat('a', 43)]));
        $this->unavailable(route('personal.show', ['token' => $feed->value]));
        $this->unavailable(route('personal.show', ['token' => 'person-'.$this->vera]));
        $this->get($second)->assertOk();
        // Each address opens its own person only.
        $this->get($ottos)->assertOk()->assertInertia(fn (Assert $page) => $page->where('person', 'Otto Muster')->where('assignments.0.title', 'Rorate'));

        // Revoked by an administrator, it stops at the next request, and the audit trail has who and when.
        $this->delete(route('admin.personal-pages.destroy', ['person' => $this->vera]))->assertRedirect(route('admin.personal-pages.index'))->assertInertiaFlash('toast.message', __('personal.revoked'));
        $this->unavailable($second);
        $revoked = array_values(array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 50)->records, static fn ($record): bool => $record->action === 'tokens.revoked'));
        self::assertNotSame([], $revoked);
        self::assertSame($this->ada->id, $revoked[0]->actorAccount);
        self::assertEquals($this->clock->now(), $revoked[0]->occurredAt);

        // An address stops while its issuer is not active, and after its last day.
        $this->get($ottos)->assertOk();
        Account::query()->whereKey($this->ada->id)->update(['status' => AccountStatus::Deactivated]);
        $this->unavailable($ottos);
        Account::query()->whereKey($this->ada->id)->update(['status' => AccountStatus::Active]);
        auth()->logout();
        $this->get($ottos)->assertOk();
        $this->clock->advance(new DateInterval('P90D'));
        $this->unavailable($ottos);
    }

    #[Requirement('FR-USR-024')]
    #[Requirement('FR-USR-026')]
    #[Requirement('FR-LST-080')]
    public function test_a_user_creates_replaces_and_revokes_the_address_of_their_own_page(): void
    {
        $name = $this->app->make(People::class)->displayName($this->anna->person_id);
        $this->get(route('personal-page.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/PersonalPage')->where('address', null)->where('issued', null)->where('days', 90));

        $urls = [];
        foreach ([0, 1] as $round) {
            $this->post(route('personal-page.store'))->assertOk()->assertInertia(function (Assert $page) use (&$urls, $name): void {
                $page->component('settings/PersonalPage')
                    ->where('address.name', $name)
                    ->where('address.issuer', $name)
                    ->where('address.works', true)
                    ->where('address.expiresAt', $this->clock->now()->modify('+90 days')->getTimestamp())
                    ->where('issued.expiresAt', $this->clock->now()->modify('+90 days')->getTimestamp());
                $urls[] = $page->toArray()['props']['issued']['url'];
            });
        }
        // The address is shown when it is issued and never again.
        $this->get(route('personal-page.edit'))->assertInertia(fn (Assert $page) => $page->where('issued', null)->whereNot('address', null));
        self::assertNotSame($urls[0], $urls[1]);

        // Ending the session leaves the address; the earlier one stopped when it was replaced.
        auth()->logout();
        $this->get($urls[0])->assertNotFound();
        $this->get($urls[1])->assertOk()->assertInertia(fn (Assert $page) => $page->where('person', $name)->where('assignments', []));

        $this->actingAs($this->anna);
        $this->delete(route('personal-page.destroy'))->assertRedirect(route('personal-page.edit'))->assertInertiaFlash('toast.message', __('personal.revoked'));
        $this->get($urls[1])->assertNotFound();
        $this->get(route('personal-page.edit'))->assertInertia(fn (Assert $page) => $page->where('address', null));
        // Revoking the address ended no session, and there is nothing left to revoke.
        $this->delete(route('personal-page.destroy'))->assertRedirect(route('personal-page.edit'));
        $this->get(route('personal-page.edit'))->assertOk();

        // The addresses of other people are an administrator's.
        $this->get(route('admin.personal-pages.index'))->assertForbidden();
        $this->post(route('admin.personal-pages.store'), ['person' => $this->vera])->assertForbidden();
        $this->delete(route('admin.personal-pages.destroy', ['person' => $this->vera]))->assertForbidden();
        $this->put(route('admin.personal-pages.lifetime'), ['days' => 5])->assertForbidden();
        auth()->logout();
        $this->get(route('personal-page.edit'))->assertRedirect(route('login'));
        $this->post(route('personal-page.store'))->assertRedirect(route('login'));
    }

    #[Requirement('FR-LST-078')]
    #[Requirement('FR-LST-080')]
    #[Requirement('NFR-SEC-017')]
    public function test_an_administrator_sees_the_addresses_in_use_and_sets_how_long_a_new_one_works(): void
    {
        $people = $this->app->make(People::class);
        $this->actingAs($this->anna)->post(route('personal-page.store'))->assertOk();
        $this->actingAs($this->ada);
        $this->get(route('admin.personal-pages.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/PersonalPages')
            ->where('days', 90)
            ->where('maxDays', 365)
            ->where('issued', null)
            ->where('people', fn ($listed): bool => collect($listed)->contains(['id' => $this->vera, 'name' => 'Vera Frei']))
            ->has('addresses', 1)
            ->where('addresses.0.person', $this->anna->person_id)
            ->where('addresses.0.name', $people->displayName($this->anna->person_id))
            ->where('addresses.0.issuer', $people->displayName($this->anna->person_id))
            ->where('addresses.0.lastUsedAt', null)
            ->where('addresses.0.works', true));

        // A person outside the directory gets no address, and days outside the range are refused in words.
        $this->post(route('admin.personal-pages.store'), ['person' => 999_999])->assertSessionHasErrors(['person' => __('personal.admin.person_required')]);
        $this->post(route('admin.personal-pages.store'), [])->assertSessionHasErrors(['person']);
        foreach ([0, 366, 'many'] as $days) {
            $this->put(route('admin.personal-pages.lifetime'), ['days' => $days])->assertSessionHasErrors(['days' => __('personal.admin.days_invalid', ['max' => '365'])]);
        }

        $this->put(route('admin.personal-pages.lifetime'), ['days' => 10])->assertRedirect(route('admin.personal-pages.index'))->assertInertiaFlash('toast.message', __('admin.settings.saved'));
        $url = '';
        $this->post(route('admin.personal-pages.store'), ['person' => $this->vera])->assertOk()->assertInertia(function (Assert $page) use (&$url): void {
            $page->where('days', 10)
                ->where('issued.name', 'Vera Frei')
                ->where('issued.expiresAt', $this->clock->now()->modify('+10 days')->getTimestamp())
                ->has('addresses', 2)
                ->where('addresses.0.person', $this->vera)
                // The address in use keeps its end.
                ->where('addresses.1.expiresAt', $this->clock->now()->modify('+90 days')->getTimestamp());
            $url = $page->toArray()['props']['issued']['url'];
        });
        $this->clock->advance(new DateInterval('PT5M'));
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('expiresAt', $this->clock->now()->modify('+10 days -5 minutes')->getTimestamp()));
        $this->get(route('admin.personal-pages.index'))->assertInertia(fn (Assert $page) => $page->where('addresses.0.lastUsedAt', $this->clock->now()->getTimestamp()));

        // An administrator revokes the address a user made for themselves, and the user that of nobody else.
        $this->delete(route('admin.personal-pages.destroy', ['person' => $this->anna->person_id]))->assertInertiaFlash('toast.message', __('personal.revoked'));
        $this->get(route('admin.personal-pages.index'))->assertInertia(fn (Assert $page) => $page->has('addresses', 1)->where('addresses.0.person', $this->vera));

        // An address whose issuer is no longer active is listed as stopped.
        $other = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($other->id, [new Grant(Permission::AdministerTenant)]);
        Account::query()->whereKey($this->ada->id)->update(['status' => AccountStatus::Deactivated]);
        $this->actingAs($other)->get(route('admin.personal-pages.index'))->assertInertia(fn (Assert $page) => $page->where('addresses.0.works', false));
        $this->get($url)->assertNotFound();
    }
}
