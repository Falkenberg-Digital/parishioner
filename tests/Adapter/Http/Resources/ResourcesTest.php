<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Resources;

use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\ResourceNames;
use App\Adapters\Http\Resources\ResourceForms;
use App\Adapters\Http\Resources\ResourcesController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomGroupKind;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\RegionalPreferences;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The resource catalog page (FR-BKG-001 to FR-BKG-010, ADR-0047 item 12, ADR-0048). */
#[CoversClass(ResourcesController::class)]
#[CoversClass(ResourceForms::class)]
#[CoversClass(ResourceNames::class)]
#[CoversClass(AuditController::class)]
final class ResourcesTest extends TestCase
{
    use TenantDatabases;

    private int $parish;

    protected function setUp(): void
    {
        parent::setUp();
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
    }

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'facilities'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    private function catalog(): ResourceCatalog
    {
        return $this->app->make(ResourceCatalog::class);
    }

    private function equipmentGroup(): int
    {
        foreach ($this->catalog()->groups() as $group) {
            if ($group->kind === RoomGroupKind::Equipment) {
                return $group->id;
            }
        }
        self::fail('No equipment group.');
    }

    #[Requirement('FR-BKG-006')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_a_holder_of_maintain_resources_for_the_whole_tenant_opens_the_catalog(): void
    {
        $this->get(route('resources.index'))->assertRedirect(route('login'));

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)], 'admin'));
        $this->get(route('resources.index'))->assertForbidden();
        $this->post(route('resources.groups.store'), ['name' => 'Zentrum'])->assertForbidden();

        $this->actingAs($this->account([new Grant(Permission::MaintainResources, [$this->parish])], 'parish-only'));
        $this->get(route('resources.index'))->assertForbidden();

        $this->actingAs($this->account([new Grant(Permission::MaintainResources)]));
        $this->get(route('resources.index'))->assertOk();
        self::assertSame([], $this->catalog()->rooms());
    }

    #[Requirement('FR-BKG-001')]
    #[Requirement('FR-BKG-002')]
    #[Requirement('FR-BKG-003')]
    #[Requirement('FR-BKG-004')]
    #[Requirement('FR-BKG-005')]
    #[Requirement('FR-BKG-006')]
    #[Requirement('FR-BKG-007')]
    #[Requirement('FR-BKG-009')]
    #[Requirement('FR-BKG-010')]
    #[Requirement('FR-ADM-010')]
    #[Requirement('FR-ADM-011')]
    #[Requirement('FR-ADM-012')]
    #[Requirement('FR-ADM-013')]
    #[Requirement('FR-ADM-014')]
    #[Requirement('FR-ADM-015')]
    public function test_the_facilities_service_builds_the_catalog(): void
    {
        $this->actingAs($this->account([new Grant(Permission::MaintainResources)]));
        $index = route('resources.index');

        $this->post(route('resources.buildings.store'), ['parish' => $this->parish, 'name' => 'Pfarreizentrum', 'site' => 'Kirchplatz 1', 'colour' => '#36c'])->assertRedirect($index)->assertSessionHasNoErrors();
        $building = $this->catalog()->buildings()[0]->id;
        $this->patch(route('resources.buildings.update', $building), ['name' => 'Zentrum', 'site' => 'Kirchplatz 1', 'colour' => ''])->assertSessionHasNoErrors();
        $this->post(route('resources.groups.store'), ['name' => 'Zentrum'])->assertSessionHasNoErrors();
        $group = $this->catalog()->groups()[1]->id;
        $this->patch(route('resources.groups.update', $group), ['name' => 'Kirchenzentrum'])->assertSessionHasNoErrors();
        $room = ['building' => $building, 'group' => $group, 'name' => 'Saal', 'buffer_before' => 1, 'buffer_after' => 2, 'colour' => '#ffcc00', 'approval_required' => '1'];
        $this->post(route('resources.rooms.store'), ['short_code' => 'stm-saal'] + $room)->assertSessionHasNoErrors();
        $this->post(route('resources.rooms.store'), ['short_code' => 'STM-FOYER', 'name' => 'Foyer', 'buffer_before' => 0, 'buffer_after' => 0] + $room)->assertSessionHasNoErrors();
        [$hall, $foyer] = array_map(static fn ($summary): int => $summary->id, $this->catalog()->rooms());
        $this->patch(route('resources.rooms.update', $hall), ['short_code' => 'STM-GS', 'name' => 'Grosser Saal', 'buffer_before' => 1, 'buffer_after' => 2] + $room)->assertSessionHasNoErrors();
        $this->post(route('resources.equipment.store'), ['name' => 'Beamer', 'room' => $hall])->assertSessionHasNoErrors();
        $beamer = $this->catalog()->equipment()[0]->id;
        $this->patch(route('resources.equipment.update', $beamer), ['name' => 'Beamer', 'room' => '', 'colour' => '#000'])->assertSessionHasNoErrors();
        $this->post(route('resources.couplings.store'), ['blocking' => $hall, 'blocked' => $foyer, 'reason' => 'Eingang'])->assertSessionHasNoErrors();
        $coupling = $this->catalog()->couplings()[0]->id;
        $this->patch(route('resources.couplings.update', $coupling), ['reason' => 'Gemeinsamer Eingang'])->assertSessionHasNoErrors();
        $this->put(route('resources.rooms.activate', $foyer), ['active' => '0'])->assertSessionHasNoErrors();
        $this->post(route('resources.rooms.move', $foyer), ['step' => -1])->assertRedirect($index);

        $this->get($index)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('resources/Resources')
            ->where('parishes', [['id' => $this->parish, 'name' => 'St. Martin', 'shortCode' => 'STM', 'active' => true]])
            ->where('buildings', [['id' => $building, 'parish' => $this->parish, 'name' => 'Zentrum', 'original' => 'Zentrum', 'translations' => [], 'site' => 'Kirchplatz 1', 'colour' => null, 'active' => true]])
            ->where('groups', [
                ['id' => $this->equipmentGroup(), 'name' => null, 'original' => '', 'translations' => [], 'kind' => 'equipment', 'active' => true],
                ['id' => $group, 'name' => 'Kirchenzentrum', 'original' => 'Kirchenzentrum', 'translations' => [], 'kind' => 'standard', 'active' => true],
            ])
            ->where('rooms', [
                ['id' => $foyer, 'building' => $building, 'group' => $group, 'shortCode' => 'STM-FOYER', 'name' => 'Foyer', 'original' => 'Foyer', 'translations' => [], 'bufferBefore' => 0, 'bufferAfter' => 0, 'colour' => '#ffcc00', 'approvalRequired' => true, 'active' => false],
                ['id' => $hall, 'building' => $building, 'group' => $group, 'shortCode' => 'STM-GS', 'name' => 'Grosser Saal', 'original' => 'Grosser Saal', 'translations' => [], 'bufferBefore' => 1, 'bufferAfter' => 2, 'colour' => '#ffcc00', 'approvalRequired' => true, 'active' => true],
            ])
            ->where('equipment', [['id' => $beamer, 'room' => null, 'name' => 'Beamer', 'original' => 'Beamer', 'translations' => [], 'colour' => '#000000', 'approvalRequired' => false, 'active' => true]])
            ->where('couplings', [['id' => $coupling, 'blocking' => $hall, 'blocked' => $foyer, 'reason' => 'Gemeinsamer Eingang']])
            ->where('limits', ['name' => 100, 'shortCode' => 20, 'buffer' => 365, 'reason' => 200]));

        $this->delete(route('resources.couplings.destroy', $coupling))->assertRedirect($index);
        self::assertSame([], $this->catalog()->couplings());
    }

    #[Requirement('FR-BKG-006')]
    #[Requirement('NFR-I18N-003')]
    public function test_a_resource_may_carry_names_per_language_when_it_is_added_and_when_it_is_edited(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de,fr');
        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings)]));

        $this->post(route('resources.buildings.store'), ['parish' => $this->parish, 'name' => 'Pfarreizentrum', 'site' => 'Kirchplatz 1', 'translations' => ['fr' => 'Centre paroissial', 'de' => '']])->assertSessionHasNoErrors();
        $building = $this->catalog()->buildings()[0]->id;
        $this->post(route('resources.groups.store'), ['name' => 'Zentrum', 'translations' => ['fr' => 'Centre']])->assertSessionHasNoErrors();
        $group = $this->catalog()->groups()[1]->id;
        $room = ['building' => $building, 'group' => $group, 'short_code' => 'STM-SAAL', 'name' => 'Saal', 'buffer_before' => 0, 'buffer_after' => 0];
        $this->post(route('resources.rooms.store'), $room + ['translations' => ['fr' => 'Salle']])->assertSessionHasNoErrors();
        $hall = $this->catalog()->rooms()[0]->id;
        $this->post(route('resources.equipment.store'), ['name' => 'Beamer'])->assertSessionHasNoErrors();
        $beamer = $this->catalog()->equipment()[0]->id;

        $this->get(route('resources.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page
            ->where('locales', ['en', 'de', 'fr'])
            ->where('buildings.0.name', 'Centre paroissial')
            ->where('buildings.0.original', 'Pfarreizentrum')
            ->where('buildings.0.translations.fr', ['text' => 'Centre paroissial', 'current' => true, 'source' => 'person'])
            ->where('groups.1.name', 'Centre')
            ->where('rooms.0.name', 'Salle')
            ->where('equipment.0.name', 'Beamer')
            ->where('equipment.0.translations', []));
        // German has no entry: the first other language that has one is shown (ADR-0062 item 4).
        $this->get(route('resources.index'), ['Accept-Language' => 'de'])->assertInertia(fn (Assert $page) => $page->where('rooms.0.name', 'Salle'));

        // The same form edits: a name per language is added, and the Name field sent back as shown changes nothing.
        $this->patch(route('resources.equipment.update', $beamer), ['name' => 'Beamer', 'room' => '', 'translations' => ['fr' => 'Projecteur']])->assertSessionHasNoErrors();
        $this->withHeaders(['Accept-Language' => 'fr'])->patch(route('resources.rooms.update', $hall), ['name' => 'Salle', 'translations' => ['fr' => 'Salle']] + $room)->assertSessionHasNoErrors();
        self::assertSame('Saal', $this->catalog()->rooms()[0]->name, 'The entered name stays as it is.');
        // Changed while a translation is shown, the Name field is the translation into the editor's language.
        $this->withHeaders(['Accept-Language' => 'fr'])->patch(route('resources.rooms.update', $hall), ['name' => 'Grande salle', 'translations' => ['fr' => 'Salle']] + $room)->assertSessionHasNoErrors();
        self::assertSame('Saal', $this->catalog()->rooms()[0]->name);
        // Changed while the entered name is shown, it is the new entered name.
        $this->withHeaders(['Accept-Language' => 'fr'])->patch(route('resources.groups.update', $group), ['name' => 'Centre', 'translations' => ['fr' => '']])->assertSessionHasNoErrors();
        $this->withHeaders(['Accept-Language' => 'en'])->patch(route('resources.buildings.update', $building), ['name' => 'Centre paroissial', 'site' => 'Kirchplatz 2', 'translations' => ['fr' => '']])->assertSessionHasNoErrors();
        $this->withHeaders(['Accept-Language' => 'en'])->patch(route('resources.buildings.update', $building), ['name' => 'Zentrum', 'site' => 'Kirchplatz 2'])->assertSessionHasNoErrors();

        $this->withHeaders(['Accept-Language' => 'fr'])->get(route('resources.index'))->assertInertia(fn (Assert $page) => $page
            ->where('buildings.0.name', 'Zentrum')
            ->where('buildings.0.site', 'Kirchplatz 2')
            ->where('groups.1.name', 'Zentrum')
            ->where('rooms.0.name', 'Grande salle')
            ->where('rooms.0.original', 'Saal')
            ->where('equipment.0.name', 'Projecteur'));

        // A reader of the booking form sees the rooms and the equipment in their language.
        $this->withHeaders(['Accept-Language' => 'fr'])->get(route('bookings.create'))->assertInertia(fn (Assert $page) => $page
            ->where('rooms.0.name', 'STM-SAAL Grande salle')
            ->where('equipment.0.name', 'Projecteur'));
    }

    #[Requirement('FR-BKG-006')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_value_is_reported_on_its_field(): void
    {
        $this->actingAs($this->account([new Grant(Permission::MaintainResources)]));
        $this->post(route('resources.buildings.store'), ['parish' => $this->parish, 'name' => 'Zentrum', 'site' => 'Platz'])->assertSessionHasNoErrors();
        $building = $this->catalog()->buildings()[0]->id;
        $this->post(route('resources.groups.store'), ['name' => 'Zentrum']);
        $group = $this->catalog()->groups()[1]->id;
        $room = ['building' => $building, 'group' => $group, 'name' => 'Saal', 'buffer_before' => 0, 'buffer_after' => 0];

        $this->post(route('resources.buildings.store'), ['parish' => 999, 'name' => 'Haus', 'site' => 'Platz'])->assertSessionHasErrors(['parish' => __('resources.problem.unknown_parish')]);
        $this->post(route('resources.buildings.store'), ['parish' => $this->parish, 'name' => 'Haus', 'site' => 'Platz', 'colour' => 'blau'])->assertSessionHasErrors(['colour' => __('resources.problem.invalid_colour')]);
        $this->post(route('resources.rooms.store'), ['short_code' => 'BAD-SAAL'] + $room)->assertSessionHasErrors(['short_code' => __('resources.problem.invalid_short_code')]);
        $this->post(route('resources.rooms.store'), ['short_code' => 'STM-SAAL', 'buffer_before' => 400] + $room)->assertSessionHasErrors(['buffer_before' => __('resources.problem.invalid_buffer')]);
        $this->post(route('resources.rooms.store'), ['short_code' => 'STM-SAAL', 'group' => $this->equipmentGroup()] + $room)->assertSessionHasErrors(['group' => __('resources.problem.unknown_group')]);
        $this->post(route('resources.rooms.store'), ['short_code' => 'STM-SAAL'] + $room)->assertSessionHasNoErrors();
        $hall = $this->catalog()->rooms()[0]->id;
        $this->post(route('resources.couplings.store'), ['blocking' => $hall, 'blocked' => $hall])->assertSessionHasErrors(['blocked' => __('resources.problem.same_room')]);
        $this->post(route('resources.equipment.store'), ['name' => 'Beamer', 'room' => 999])->assertSessionHasErrors(['room' => __('resources.problem.unknown_room')]);
        $this->patch(route('resources.groups.update', $this->equipmentGroup()), ['name' => 'Geräte'])->assertSessionHasErrors(['name' => __('resources.problem.equipment_group_fixed')]);
        $this->put(route('resources.groups.activate', $this->equipmentGroup()), ['active' => '0'])->assertSessionHasErrors(['name' => __('resources.problem.equipment_group_fixed')]);
        $this->post(route('resources.rooms.store'), ['short_code' => 'STM-X'])->assertSessionHasErrors(['name', 'building', 'group', 'buffer_before', 'buffer_after']);
        $this->post(route('resources.buildings.move', $building), ['step' => 2])->assertSessionHasErrors('step');
    }

    #[Requirement('FR-BKG-006')]
    public function test_a_record_that_does_not_exist_is_not_found(): void
    {
        $this->actingAs($this->account([new Grant(Permission::MaintainResources)]));

        $this->patch(route('resources.buildings.update', 999), ['name' => 'A', 'site' => 'B'])->assertNotFound();
        $this->patch(route('resources.groups.update', 999), ['name' => 'A'])->assertNotFound();
        $this->patch(route('resources.rooms.update', 999), ['building' => 1, 'group' => 1, 'short_code' => 'STM-A', 'name' => 'A', 'buffer_before' => 0, 'buffer_after' => 0])->assertNotFound();
        $this->patch(route('resources.equipment.update', 999), ['name' => 'A'])->assertNotFound();
        $this->put(route('resources.buildings.activate', 999), ['active' => '0'])->assertNotFound();
        $this->put(route('resources.equipment.activate', 999), ['active' => '0'])->assertNotFound();
        $this->post(route('resources.groups.move', 999), ['step' => 1])->assertNotFound();
        $this->post(route('resources.rooms.move', 999), ['step' => 1])->assertNotFound();
        $this->post(route('resources.equipment.move', 999), ['step' => 1])->assertNotFound();
        $this->patch(route('resources.couplings.update', 999), ['reason' => ''])->assertNotFound();
        $this->delete(route('resources.couplings.destroy', 999))->assertNotFound();
    }

    #[Requirement('FR-BKG-006')]
    public function test_the_audit_trail_names_the_resources(): void
    {
        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::AdministerTenant)]));
        $this->post(route('resources.buildings.store'), ['parish' => $this->parish, 'name' => 'Zentrum', 'site' => 'Platz']);
        $building = $this->catalog()->buildings()[0]->id;
        $this->post(route('resources.groups.store'), ['name' => 'Saalgruppe']);
        $group = $this->catalog()->groups()[1]->id;
        $room = ['building' => $building, 'group' => $group, 'name' => 'Saal', 'buffer_before' => 0, 'buffer_after' => 0];
        $this->post(route('resources.rooms.store'), ['short_code' => 'STM-SAAL'] + $room);
        $this->post(route('resources.rooms.store'), ['short_code' => 'STM-FOYER'] + $room);
        [$hall, $foyer] = array_map(static fn ($summary): int => $summary->id, $this->catalog()->rooms());
        $this->post(route('resources.equipment.store'), ['name' => 'Beamer']);
        $this->post(route('resources.couplings.store'), ['blocking' => $hall, 'blocked' => $foyer]);
        $this->post(route('resources.groups.move', $this->equipmentGroup()), ['step' => 1]);

        $this->get(route('admin.audit.index'))->assertInertia(fn (Assert $page) => $page
            ->where('records.0.action', 'resources.group-moved')
            ->where('records.0.subject', __('resources.equipment_group'))
            ->where('records.1.subject', 'STM-SAAL → STM-FOYER')
            ->where('records.2.subject', 'Beamer')
            ->where('records.3.subject', 'STM-FOYER')
            ->where('records.5.subject', 'Saalgruppe')
            ->where('records.6.subject', 'Zentrum'));
    }
}
