<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\People;

use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceReach;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\PersonGroups;
use App\Modules\People\Contracts\SetupEntry;
use App\Modules\People\Contracts\SetupKind;
use App\Modules\People\Contracts\SetupProblem;
use App\Modules\People\Domain\AbsenceDefaults;
use App\Modules\People\Domain\AbsenceRules;
use App\Modules\People\Domain\PersonRules;
use App\Modules\People\Infrastructure\AbsenceSetupTable;
use App\Modules\People\Infrastructure\AbsenceTable;
use App\Modules\People\Infrastructure\PersonGroupTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The staff groups with their members and keepers, and the absence types (ADR-0093 items 1 to 3 and 5). */
#[CoversClass(AbsenceSetupTable::class)]
#[CoversClass(SetupEntry::class)]
#[CoversClass(SetupProblem::class)]
#[UsesClass(AbsenceTable::class)]
#[UsesClass(AbsenceRules::class)]
#[UsesClass(AbsenceDraft::class)]
#[UsesClass(AbsenceReach::class)]
#[UsesClass(PersonRules::class)]
#[UsesClass(PersonGroupTable::class)]
final class AbsenceSetupTableTest extends TestCase
{
    use TenantDatabases;

    private AbsenceSetup $setup;

    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setup = $this->app->make(AbsenceSetup::class);
        $this->actor = AccountFactory::new()->create()->id;
    }

    /** @return list<string> */
    private function names(SetupKind $kind): array
    {
        return array_map(static fn (SetupEntry $entry): string => $entry->name ?? '#'.$entry->shipped, $this->setup->entries($kind));
    }

    /** @return list<string> */
    private function audited(): array
    {
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records;

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): string => $record->action, $records)));
    }

    #[Requirement('FR-ABS-003')]
    #[Requirement('FR-ABS-006')]
    #[Requirement('FR-ADM-022')]
    public function test_a_tenant_starts_with_the_seven_types_and_the_nine_empty_groups_once(): void
    {
        self::assertSame(array_map(static fn (string $key): string => '#'.$key, AbsenceDefaults::ABSENCE_TYPES), $this->names(SetupKind::AbsenceType));
        self::assertSame(array_map(static fn (string $key): string => '#'.$key, AbsenceDefaults::STAFF_GROUPS), $this->names(SetupKind::StaffGroup));
        foreach ($this->setup->entries(SetupKind::StaffGroup) as $group) {
            // Empty and granting nothing (FR-ABS-006 criterion 3).
            self::assertSame([0, 0, []], [$group->members, $group->absences, $group->keepers]);
        }
        $team = $this->setup->entries(SetupKind::StaffGroup)[8];
        self::assertNull($this->setup->remove(SetupKind::StaffGroup, $team->id, $this->actor));
        self::assertCount(8, $this->setup->entries(SetupKind::StaffGroup));
        self::assertNotContains('#team', $this->names(SetupKind::StaffGroup));
        // Shipping is not audited; removing is.
        self::assertSame(['staff_groups.removed'], $this->audited());
    }

    #[Requirement('FR-ABS-004')]
    #[Requirement('FR-ABS-005')]
    #[Requirement('FR-ADM-022')]
    #[Requirement('FR-ADM-023')]
    public function test_entries_are_added_renamed_reordered_deactivated_and_removed_only_while_unused(): void
    {
        $types = $this->setup->entries(SetupKind::AbsenceType);
        $added = $this->setup->add(SetupKind::AbsenceType, '  Sabbatical ', $this->actor);
        self::assertIsInt($added);
        self::assertSame('Sabbatical', $this->names(SetupKind::AbsenceType)[7]);
        self::assertSame(SetupProblem::NameTaken, $this->setup->add(SetupKind::AbsenceType, 'sabbatical', $this->actor));
        self::assertSame(SetupProblem::InvalidName, $this->setup->add(SetupKind::AbsenceType, ' ', $this->actor));
        self::assertSame(SetupProblem::InvalidName, $this->setup->rename(SetupKind::AbsenceType, $added, str_repeat('x', 101), $this->actor));
        self::assertNull($this->setup->rename(SetupKind::AbsenceType, $types[0]->id, 'Urlaub', $this->actor));
        self::assertSame('Urlaub', $this->names(SetupKind::AbsenceType)[0]);
        $this->setup->move(SetupKind::AbsenceType, $added, -1, $this->actor);
        self::assertSame('Sabbatical', $this->names(SetupKind::AbsenceType)[6]);
        $this->setup->setActive(SetupKind::AbsenceType, $added, false, $this->actor);
        self::assertFalse($this->setup->entries(SetupKind::AbsenceType)[6]->active);

        // A type or a group an absence names stays until the absence is withdrawn (FR-ABS-004, FR-ABS-005).
        $group = $this->setup->entries(SetupKind::StaffGroup)[0]->id;
        $person = PersonFactory::new()->create()->id;
        $this->setup->setMembers($group, [$person], $this->actor);
        $this->setup->setKeepers($group, [$this->actor], $this->actor);
        $absence = $this->app->make(AbsenceBook::class)->record(new AbsenceDraft($person, $group, $types[1]->id, [['2027-01-04', '2027-01-04']]), $this->actor);
        self::assertIsInt($absence);
        self::assertSame(SetupProblem::InUse, $this->setup->remove(SetupKind::AbsenceType, $types[1]->id, $this->actor));
        self::assertSame(SetupProblem::InUse, $this->setup->remove(SetupKind::StaffGroup, $group, $this->actor));
        self::assertSame(1, $this->setup->entries(SetupKind::StaffGroup)[0]->absences);
        self::assertTrue($this->app->make(AbsenceBook::class)->withdraw($absence, $this->actor));
        self::assertNull($this->setup->remove(SetupKind::AbsenceType, $types[1]->id, $this->actor));
        self::assertSame('staff_groups.problem.in_use', SetupProblem::InUse->message());

        $this->expectException(InvalidArgumentException::class);
        $this->setup->rename(SetupKind::StaffGroup, 999999, 'Nobody', $this->actor);
    }

    #[Requirement('FR-ABS-007')]
    #[Requirement('FR-ADM-023')]
    public function test_members_and_keepers_are_held_per_group_and_apart_from_person_groups(): void
    {
        [$clergy, $council] = array_slice($this->setup->entries(SetupKind::StaffGroup), 0, 2);
        $anna = PersonFactory::new()->create()->id;
        $bruno = PersonFactory::new()->create()->id;
        $this->setup->setMembers($clergy->id, [$bruno, $anna, $anna], $this->actor);
        $this->setup->setMembers($council->id, [$anna], $this->actor);
        self::assertSame([min($anna, $bruno), max($anna, $bruno)], $this->setup->members($clergy->id));
        // Leaving one group keeps the other and the directory (FR-ABS-007 criterion 2).
        $this->setup->setMembers($clergy->id, [$bruno], $this->actor);
        self::assertSame([$anna], $this->setup->members($council->id));
        self::assertSame([], $this->app->make(PersonGroups::class)->groupsOf($anna));
        $this->setup->setKeepers($clergy->id, [$this->actor], $this->actor);
        self::assertSame([$this->actor], $this->setup->entries(SetupKind::StaffGroup)[0]->keepers);
        self::assertSame(['staff_groups.members-changed', 'staff_groups.members-changed', 'staff_groups.members-changed', 'staff_groups.keepers-changed'], $this->audited());

        $this->expectException(InvalidArgumentException::class);
        $this->setup->setMembers($clergy->id, [999999], $this->actor);
    }
}
