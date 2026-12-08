<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Modules\Scheduling\Contracts\ServiceCarries;
use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Domain\ResourceRules;
use App\Modules\Scheduling\Infrastructure\CatalogTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Database\DisplayOrder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The role and service catalogs of a tenant (FR-ADM-021, FR-EVT-043, FR-EVT-044, ADR-0049). */
#[CoversClass(CatalogTable::class)]
#[CoversClass(DisplayOrder::class)]
#[CoversClass(CatalogEntry::class)]
#[UsesClass(CatalogDefaults::class)]
#[UsesClass(ResourceRules::class)]
final class CatalogTableTest extends TestCase
{
    use TenantDatabases;

    private BookingCatalogs $catalogs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogs = $this->app->make(BookingCatalogs::class);
    }

    /** @return list<string> each entry by its name or, for an unnamed default, its key */
    private function names(CatalogKind $kind): array
    {
        return array_map(static fn (CatalogEntry $entry): string => $entry->name ?? '#'.$entry->key, $this->catalogs->entries($kind));
    }

    private function id(CatalogKind $kind, string $name): int
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            if (($entry->name ?? '#'.$entry->key) === $name) {
                return $entry->id;
            }
        }
        self::fail("No {$name}.");
    }

    /** @return list<array{string, ?string, mixed, mixed}> */
    private function audited(): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'catalogs.'));

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->subjectId, $record->before, $record->after], $records)));
    }

    #[Requirement('FR-ADM-021')]
    #[Requirement('FR-EVT-043')]
    #[Requirement('FR-EVT-044')]
    public function test_a_new_tenant_starts_with_the_shipped_roles_and_services_once(): void
    {
        self::assertSame(['#reader', '#sacristan', '#organist', '#altar_server', '#childcare_person', '#catering_contact', '#collection_responsible'], $this->names(CatalogKind::Role));
        self::assertSame(['#catering', '#childcare', '#collection'], $this->names(CatalogKind::Service));
        self::assertSame(
            [ServiceCarries::Person, ServiceCarries::Team, ServiceCarries::Person],
            array_map(static fn (CatalogEntry $entry): ?ServiceCarries => $entry->carries, $this->catalogs->entries(CatalogKind::Service)),
        );
        self::assertSame([null], array_values(array_unique(array_map(static fn (CatalogEntry $entry): ?ServiceCarries => $entry->carries, $this->catalogs->entries(CatalogKind::Role)), SORT_REGULAR)));
        $reader = $this->catalogs->entries(CatalogKind::Role)[0];
        self::assertSame('catalogs.default.role.reader', $reader->defaultLabel());
        self::assertTrue($reader->active);
        self::assertSame(CatalogKind::Role, $reader->kind);

        $this->catalogs->entries(CatalogKind::Role);
        self::assertSame(7, DB::table('roles')->count());
        self::assertSame(3, DB::table('services')->count());
        self::assertSame([], $this->audited(), 'Shipping the defaults is no change of an administrator.');
    }

    #[Requirement('FR-ADM-021')]
    public function test_a_missing_default_comes_back_and_a_renamed_one_keeps_its_name(): void
    {
        $this->catalogs->rename(CatalogKind::Role, $this->id(CatalogKind::Role, '#reader'), 'Lektorin');
        DB::table('roles')->where('default_key', 'organist')->delete();

        $names = $this->names(CatalogKind::Role);

        self::assertSame('Lektorin', $names[0]);
        self::assertContains('#organist', $names);
        self::assertCount(7, $names);
    }

    #[Requirement('FR-ADM-021')]
    #[Requirement('FR-EVT-043')]
    public function test_a_role_is_added_at_the_end_renamed_and_its_name_is_trimmed(): void
    {
        $id = $this->catalogs->addRole("  Kantor \n");
        self::assertIsInt($id);
        self::assertSame('Kantor', $this->names(CatalogKind::Role)[7]);

        self::assertNull($this->catalogs->rename(CatalogKind::Role, $id, 'Kantorin'));
        $entry = $this->catalogs->entries(CatalogKind::Role)[7];
        self::assertSame('Kantorin', $entry->name);
        self::assertNull($entry->key);
        self::assertNull($entry->defaultLabel());
        self::assertSame($id, $entry->id);
    }

    #[Requirement('FR-ADM-021')]
    #[Requirement('FR-EVT-044')]
    public function test_a_service_carries_a_team_a_person_or_a_free_text(): void
    {
        $id = $this->catalogs->addService('Apéro', ServiceCarries::Text);
        self::assertIsInt($id);
        self::assertSame(ServiceCarries::Text, $this->catalogs->entries(CatalogKind::Service)[3]->carries);

        $this->catalogs->setCarries($id, ServiceCarries::Team);

        self::assertSame(ServiceCarries::Team, $this->catalogs->entries(CatalogKind::Service)[3]->carries);
    }

    #[Requirement('FR-ADM-021')]
    public function test_a_name_is_one_to_100_characters_and_unique_ignoring_case_within_its_catalog(): void
    {
        self::assertSame(CatalogProblem::InvalidName, $this->catalogs->addRole('  '));
        self::assertSame(CatalogProblem::InvalidName, $this->catalogs->addRole(str_repeat('ä', 101)));
        self::assertIsInt($this->catalogs->addRole(str_repeat('ä', 100)));
        self::assertIsInt($this->catalogs->addRole('Kantor'));
        self::assertSame(CatalogProblem::NameTaken, $this->catalogs->addRole('KANTOR'));
        self::assertSame(CatalogProblem::InvalidName, $this->catalogs->addService('', ServiceCarries::Team));
        self::assertIsInt($this->catalogs->addService('Kantor', ServiceCarries::Person), 'The other catalog does not count.');
        self::assertSame(CatalogProblem::NameTaken, $this->catalogs->addService('kantor', ServiceCarries::Team));

        $reader = $this->id(CatalogKind::Role, '#reader');
        self::assertSame(CatalogProblem::NameTaken, $this->catalogs->rename(CatalogKind::Role, $reader, 'kantor'));
        self::assertSame(CatalogProblem::InvalidName, $this->catalogs->rename(CatalogKind::Role, $reader, ''));
        $kantor = $this->id(CatalogKind::Role, 'Kantor');
        self::assertNull($this->catalogs->rename(CatalogKind::Role, $kantor, 'KANTOR'), 'An entry may change the case of its own name.');
        self::assertContains('KANTOR', $this->names(CatalogKind::Role));
    }

    #[Requirement('FR-ADM-021')]
    #[Requirement('FR-EVT-043')]
    public function test_an_entry_is_deactivated_and_reactivated_never_deleted(): void
    {
        $organist = $this->id(CatalogKind::Role, '#organist');
        $this->catalogs->setActive(CatalogKind::Role, $organist, false);
        self::assertFalse($this->catalogs->entries(CatalogKind::Role)[2]->active);
        self::assertCount(7, $this->catalogs->entries(CatalogKind::Role));

        $this->catalogs->setActive(CatalogKind::Role, $organist, true);
        self::assertTrue($this->catalogs->entries(CatalogKind::Role)[2]->active);

        $collection = $this->id(CatalogKind::Service, '#collection');
        $this->catalogs->setActive(CatalogKind::Service, $collection, false);
        self::assertFalse($this->catalogs->entries(CatalogKind::Service)[2]->active);
    }

    #[Requirement('FR-ADM-021')]
    public function test_an_entry_moves_one_place_and_stops_at_either_end(): void
    {
        $organist = $this->id(CatalogKind::Role, '#organist');
        $this->catalogs->move(CatalogKind::Role, $organist, -1);
        self::assertSame(['#reader', '#organist', '#sacristan'], array_slice($this->names(CatalogKind::Role), 0, 3));

        $this->catalogs->move(CatalogKind::Role, $organist, -1);
        $this->catalogs->move(CatalogKind::Role, $organist, -1);
        self::assertSame('#organist', $this->names(CatalogKind::Role)[0]);

        $collection = $this->id(CatalogKind::Service, '#collection');
        $this->catalogs->move(CatalogKind::Service, $collection, 1);
        self::assertSame(['#catering', '#childcare', '#collection'], $this->names(CatalogKind::Service));
        $this->catalogs->move(CatalogKind::Service, $collection, -1);
        self::assertSame(['#catering', '#collection', '#childcare'], $this->names(CatalogKind::Service));
    }

    public function test_a_step_other_than_one_place_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->catalogs->move(CatalogKind::Role, $this->id(CatalogKind::Role, '#reader'), 2);
    }

    public function test_a_step_back_is_refused_when_larger_than_one_place(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->catalogs->move(CatalogKind::Role, $this->id(CatalogKind::Role, '#organist'), -2);
    }

    public function test_an_unknown_entry_is_refused_by_every_change(): void
    {
        $changes = [
            fn () => $this->catalogs->rename(CatalogKind::Role, 999, 'Kantor'),
            fn () => $this->catalogs->setCarries(999, ServiceCarries::Team),
            fn () => $this->catalogs->setActive(CatalogKind::Service, 999, false),
            fn () => $this->catalogs->move(CatalogKind::Role, 999, 1),
        ];
        foreach ($changes as $index => $change) {
            try {
                $change();
                self::fail("Change {$index} accepted an unknown entry.");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_the_display_order_refuses_a_row_it_does_not_hold(): void
    {
        $this->catalogs->entries(CatalogKind::Role);

        $this->expectException(InvalidArgumentException::class);

        DB::transaction(static fn (): ?array => new DisplayOrder('roles')->move(DB::connection(), 999, 1));
    }

    #[Requirement('FR-ADM-021')]
    public function test_every_change_is_audited_and_an_unchanged_value_is_not(): void
    {
        $role = $this->catalogs->addRole('Kantor');
        $service = $this->catalogs->addService('Apéro', ServiceCarries::Text);
        self::assertIsInt($role);
        self::assertIsInt($service);
        $reader = $this->id(CatalogKind::Role, '#reader');
        $this->catalogs->rename(CatalogKind::Role, $reader, 'Lektorin');
        $this->catalogs->rename(CatalogKind::Role, $reader, 'Lektorin');
        $this->catalogs->setCarries($service, ServiceCarries::Team);
        $this->catalogs->setCarries($service, ServiceCarries::Team);
        $this->catalogs->setActive(CatalogKind::Service, $service, false);
        $this->catalogs->setActive(CatalogKind::Service, $service, false);
        $this->catalogs->setActive(CatalogKind::Service, $service, true);
        $this->catalogs->move(CatalogKind::Role, $role, 1);
        $this->catalogs->move(CatalogKind::Role, $role, -1);

        self::assertSame([
            ['catalogs.role-added', (string) $role, null, ['name' => 'Kantor']],
            ['catalogs.service-added', (string) $service, null, ['name' => 'Apéro', 'carries' => 'text']],
            ['catalogs.role-renamed', (string) $reader, ['name' => null, 'key' => 'reader'], ['name' => 'Lektorin']],
            ['catalogs.service-changed', (string) $service, ['carries' => 'text'], ['carries' => 'team']],
            ['catalogs.service-deactivated', (string) $service, null, null],
            ['catalogs.service-reactivated', (string) $service, null, null],
            ['catalogs.role-moved', (string) $role, ['position' => 8], ['position' => 7]],
        ], $this->audited());
    }

    #[Requirement('FR-ADM-018')]
    #[Requirement('FR-EVT-021')]
    public function test_a_tenant_starts_without_publication_areas_and_adds_areas_and_sub_areas(): void
    {
        self::assertSame([], $this->catalogs->entries(CatalogKind::PublicationArea));

        $services = $this->catalogs->addArea(' Gottesdienste ', AreaLayer::Website, null);
        self::assertIsInt($services);
        $family = $this->catalogs->addArea('Familien', AreaLayer::Website, $services);
        self::assertIsInt($family);
        $letter = $this->catalogs->addArea('Gottesdienste', AreaLayer::Newsletter, null);
        self::assertIsInt($letter);

        $entries = $this->catalogs->entries(CatalogKind::PublicationArea);
        self::assertSame(
            [['Gottesdienste', AreaLayer::Website, null], ['Familien', AreaLayer::Website, $services], ['Gottesdienste', AreaLayer::Newsletter, null]],
            array_map(static fn (CatalogEntry $entry): array => [$entry->name, $entry->layer, $entry->parent], $entries),
        );
        self::assertNull($entries[0]->key);
        self::assertContains(['catalogs.publication_area-added', (string) $family, null, ['name' => 'Familien', 'layer' => 'website', 'parent_id' => $services]], $this->audited());
    }

    #[Requirement('FR-ADM-018')]
    public function test_an_area_sits_under_an_active_top_area_of_its_own_layer(): void
    {
        $services = $this->catalogs->addArea('Gottesdienste', AreaLayer::Website, null);
        self::assertIsInt($services);
        $family = $this->catalogs->addArea('Familien', AreaLayer::Website, $services);
        self::assertIsInt($family);

        self::assertSame(CatalogProblem::InvalidParent, $this->catalogs->addArea('Taufen', AreaLayer::Website, $family), 'One level only.');
        self::assertSame(CatalogProblem::InvalidParent, $this->catalogs->addArea('Taufen', AreaLayer::Newsletter, $services), 'Another layer.');
        self::assertSame(CatalogProblem::InvalidParent, $this->catalogs->addArea('Taufen', AreaLayer::Website, 9999));
        self::assertNull($this->catalogs->setActive(CatalogKind::PublicationArea, $services, false));
        self::assertSame(CatalogProblem::InvalidParent, $this->catalogs->addArea('Taufen', AreaLayer::Website, $services), 'A deactivated area.');
        self::assertSame('catalogs.problem.invalid_parent', CatalogProblem::InvalidParent->message());
    }

    #[Requirement('FR-ADM-018')]
    public function test_an_area_is_renamed_deactivated_and_moved_and_its_name_is_free_under_another_area(): void
    {
        $services = $this->catalogs->addArea('Gottesdienste', AreaLayer::Website, null);
        $events = $this->catalogs->addArea('Anlässe', AreaLayer::Website, null);
        self::assertIsInt($services);
        self::assertIsInt($events);
        self::assertIsInt($this->catalogs->addArea('Familien', AreaLayer::Website, $services));
        $other = $this->catalogs->addArea('Familien', AreaLayer::Website, $events);
        self::assertIsInt($other, 'The same name under another area.');

        self::assertSame(CatalogProblem::NameTaken, $this->catalogs->addArea('familien', AreaLayer::Website, $services));
        self::assertSame(CatalogProblem::NameTaken, $this->catalogs->rename(CatalogKind::PublicationArea, $events, 'Gottesdienste'));
        self::assertNull($this->catalogs->rename(CatalogKind::PublicationArea, $other, 'Jugend'));
        self::assertNull($this->catalogs->rename(CatalogKind::PublicationArea, $events, 'Veranstaltungen'));
        self::assertNull($this->catalogs->setActive(CatalogKind::PublicationArea, $other, false));
        $this->catalogs->move(CatalogKind::PublicationArea, $events, -1);

        self::assertSame(['Veranstaltungen', 'Gottesdienste', 'Familien', 'Jugend'], $this->names(CatalogKind::PublicationArea));
        self::assertFalse($this->catalogs->entries(CatalogKind::PublicationArea)[3]->active);
    }

    #[Requirement('FR-ADM-026')]
    #[Requirement('FR-PUB-052')]
    #[Requirement('FR-PUB-058')]
    public function test_a_tenant_starts_without_print_and_advertising_channels_and_maintains_them_like_the_other_catalogs(): void
    {
        foreach ([CatalogKind::PrintChannel, CatalogKind::AdvertisingChannel] as $kind) {
            self::assertSame([], $this->catalogs->entries($kind), $kind->value);
            $first = $this->catalogs->addEntry($kind, ' Pfarreiblatt ');
            $second = $this->catalogs->addEntry($kind, 'Wochenbrief');
            self::assertIsInt($first);
            self::assertIsInt($second);
            self::assertSame(CatalogProblem::NameTaken, $this->catalogs->addEntry($kind, 'PFARREIBLATT'));
            self::assertNull($this->catalogs->rename($kind, $first, 'Kirchenblatt'));
            $this->catalogs->move($kind, $second, -1);
            self::assertNull($this->catalogs->setActive($kind, $first, false));

            self::assertSame(['Wochenbrief', 'Kirchenblatt'], $this->names($kind));
            self::assertFalse($this->catalogs->entries($kind)[1]->active);
            self::assertContains(['catalogs.'.$kind->value.'-added', (string) $second, null, ['name' => 'Wochenbrief']], $this->audited());
        }
    }
}
