<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\People;

use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceEntry;
use App\Modules\People\Contracts\AbsenceProblem;
use App\Modules\People\Contracts\AbsenceReach;
use App\Modules\People\Contracts\AbsenceRecord;
use App\Modules\People\Contracts\AbsenceRefusal;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\SetupEntry;
use App\Modules\People\Contracts\SetupKind;
use App\Modules\People\Contracts\StaffGroup;
use App\Modules\People\Domain\AbsenceRules;
use App\Modules\People\Domain\PersonRules;
use App\Modules\People\Infrastructure\AbsenceSetupTable;
use App\Modules\People\Infrastructure\AbsenceTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Localisation\PersonNames;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The absences: what an account may read and keep, and the rules of a record (ADR-0093 items 3, 4, 7, 8). */
#[CoversClass(AbsenceTable::class)]
#[CoversClass(AbsenceReach::class)]
#[CoversClass(AbsenceRecord::class)]
#[CoversClass(AbsenceDraft::class)]
#[CoversClass(AbsenceRefusal::class)]
#[CoversClass(AbsenceProblem::class)]
#[CoversClass(AbsenceEntry::class)]
#[CoversClass(StaffGroup::class)]
#[UsesClass(AbsenceSetupTable::class)]
#[UsesClass(SetupEntry::class)]
#[UsesClass(AbsenceRules::class)]
#[UsesClass(PersonRules::class)]
#[UsesClass(PersonName::class)]
final class AbsenceTableTest extends TestCase
{
    use TenantDatabases;

    private AbsenceBook $book;

    private AbsenceSetup $setup;

    private int $admin;

    private int $keeper;

    private int $anna;

    private int $annaAccount;

    private int $bruno;

    private int $brunoAccount;

    private int $clergy;

    private int $office;

    private int $leave;

    private int $illness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->book = $this->app->make(AbsenceBook::class);
        $this->setup = $this->app->make(AbsenceSetup::class);
        $this->admin = AccountFactory::new()->create()->id;
        $this->keeper = AccountFactory::new()->create()->id;
        $this->anna = PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Muster'])->id;
        $this->annaAccount = AccountFactory::new()->create(['person_id' => $this->anna])->id;
        $this->bruno = PersonFactory::new()->create(['first_name' => 'Bruno', 'last_name' => 'Beispiel'])->id;
        $this->brunoAccount = AccountFactory::new()->create(['person_id' => $this->bruno])->id;
        $groups = $this->setup->entries(SetupKind::StaffGroup);
        [$this->clergy, $this->office] = [$groups[0]->id, $groups[4]->id];
        $types = $this->setup->entries(SetupKind::AbsenceType);
        [$this->leave, $this->illness] = [$types[0]->id, $types[1]->id];
        $this->setup->setMembers($this->clergy, [$this->anna, $this->bruno], $this->admin);
        $this->setup->setMembers($this->office, [$this->anna], $this->admin);
        $this->setup->setKeepers($this->clergy, [$this->keeper], $this->admin);
    }

    /** @param list<array{0: string, 1: string}> $ranges */
    private function record(int $person, int $group, int $type, array $ranges, ?int $account = null): int
    {
        $id = $this->book->record(new AbsenceDraft($person, $group, $type, $ranges), $account ?? $this->keeper);
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $ranges
     * @return array<string, AbsenceProblem>
     */
    private function refused(int $person, int $group, int $type, array $ranges, ?int $account = null): array
    {
        $refusal = $this->book->record(new AbsenceDraft($person, $group, $type, $ranges), $account ?? $this->keeper);
        self::assertInstanceOf(AbsenceRefusal::class, $refusal);

        return $refusal->problems;
    }

    #[Requirement('FR-ABS-001')]
    #[Requirement('FR-ABS-008')]
    #[Requirement('FR-ABS-021')]
    #[Requirement('FR-ABS-030')]
    public function test_an_absence_is_stored_with_its_person_group_type_and_ranges_and_takes_effect_at_once(): void
    {
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-01-02 09:30:00 UTC')));
        $this->app->forgetInstance(AbsenceTable::class);
        $this->book = $this->app->make(AbsenceBook::class);
        $id = $this->record($this->anna, $this->clergy, $this->leave, [['2027-02-01', '2027-02-05'], ['2027-01-04', '2027-01-04']]);

        $stored = $this->book->find($id, $this->keeper);
        self::assertNotNull($stored);
        self::assertSame([$this->anna, PersonNames::display('Anna', 'Muster'), $this->clergy, $this->leave], [$stored->person, $stored->name, $stored->group, $stored->type]);
        self::assertSame([['2027-01-04', '2027-01-04'], ['2027-02-01', '2027-02-05']], $stored->ranges);
        self::assertSame([$this->keeper, '2027-01-02 09:30:00', $this->keeper, '2027-01-02 09:30:00'], [$stored->recordedBy, $stored->recordedAt, $stored->changedBy, $stored->changedAt]);
        // Recorded in one group only (FR-ABS-008 criterion 3).
        self::assertSame([], $this->book->between([$this->office], '2027-01-01', '2027-12-31', $this->annaAccount));
        // Only a member of the group can be absent in it (ADR-0093 item 4).
        $this->setup->setKeepers($this->office, [$this->keeper], $this->admin);
        self::assertSame(['person' => AbsenceProblem::NotMember], $this->refused($this->bruno, $this->office, $this->leave, [['2027-01-04', '2027-01-04']]));
    }

    #[Requirement('FR-ABS-022')]
    #[Requirement('FR-ABS-023')]
    #[Requirement('FR-ABS-003')]
    public function test_overlapping_absences_are_kept_and_an_exact_duplicate_or_a_bad_range_is_refused(): void
    {
        $this->record($this->anna, $this->clergy, $this->leave, [['2027-01-04', '2027-01-08']]);
        $this->record($this->anna, $this->clergy, $this->illness, [['2027-01-06', '2027-01-06']]);
        self::assertCount(2, $this->book->between([$this->clergy], '2027-01-06', '2027-01-06', $this->keeper));
        self::assertSame(['ranges' => AbsenceProblem::Duplicate], $this->refused($this->anna, $this->clergy, $this->leave, [['2027-01-04', '2027-01-08']]));
        self::assertSame(['ranges.1' => AbsenceProblem::RangesOverlap], $this->refused($this->anna, $this->clergy, $this->leave, [['2027-03-01', '2027-03-03'], ['2027-03-03', '2027-03-04']]));
        self::assertSame(['type' => AbsenceProblem::UnknownType, 'ranges.0' => AbsenceProblem::EndsBeforeStart], $this->refused($this->anna, $this->clergy, 999999, [['2027-03-03', '2027-03-01']]));
        // A group nobody keeps is not the keeper's to record in.
        self::assertSame(['person' => AbsenceProblem::NotAllowed], $this->refused($this->anna, 999999, $this->leave, [['2027-03-01', '2027-03-01']]));
        // A deactivated type is refused for a new absence and kept by one that has it (FR-ABS-004).
        $id = $this->record($this->anna, $this->clergy, $this->illness, [['2027-05-03', '2027-05-03']]);
        $this->setup->setActive(SetupKind::AbsenceType, $this->illness, false, $this->admin);
        self::assertSame(['type' => AbsenceProblem::InactiveType], $this->refused($this->anna, $this->clergy, $this->illness, [['2027-06-01', '2027-06-01']]));
        self::assertNull($this->book->change($id, new AbsenceDraft($this->anna, $this->clergy, $this->illness, [['2027-05-03', '2027-05-04']]), $this->keeper));
        self::assertSame([$this->illness, [['2027-05-03', '2027-05-04']]], [$this->book->find($id, $this->keeper)?->type, $this->book->find($id, $this->keeper)?->ranges]);
        self::assertSame(__('absence_types.shipped.illness_or_accident'), $this->book->find($id, $this->keeper)?->typeLabel);
    }

    #[Requirement('FR-ABS-019')]
    #[Requirement('FR-ABS-020')]
    #[Requirement('FR-ABS-024')]
    public function test_a_keeper_keeps_every_member_and_a_member_only_their_own(): void
    {
        $annas = $this->record($this->anna, $this->clergy, $this->illness, [['2027-01-04', '2027-01-05']], $this->annaAccount);
        $brunos = $this->record($this->bruno, $this->clergy, $this->leave, [['2027-01-05', '2027-01-06']]);
        $office = $this->record($this->anna, $this->office, $this->leave, [['2027-01-05', '2027-01-05']], $this->annaAccount);

        // The keeper reads the whole group with the type, and nothing of a group it does not keep.
        self::assertSame([$annas, $brunos], array_map(static fn (AbsenceRecord $record): int => $record->id, $this->book->between([$this->clergy, $this->office], '2027-01-01', '2027-01-31', $this->keeper)));
        // A member reads only their own, in each group they belong to.
        self::assertSame([$annas, $office], array_map(static fn (AbsenceRecord $record): int => $record->id, $this->book->between([$this->clergy, $this->office], '2027-01-01', '2027-01-31', $this->annaAccount)));
        self::assertNull($this->book->find($brunos, $this->annaAccount));
        self::assertNull($this->book->find($annas, $this->admin));
        self::assertSame(['person' => AbsenceProblem::NotAllowed], $this->refused($this->bruno, $this->clergy, $this->leave, [['2027-02-01', '2027-02-01']], $this->annaAccount));
        self::assertSame(['person' => AbsenceProblem::NotAllowed], $this->refused($this->anna, $this->clergy, $this->leave, [['2027-02-01', '2027-02-01']], $this->admin));
        self::assertSame(['person' => AbsenceProblem::NotAllowed], $this->book->change($brunos, new AbsenceDraft($this->bruno, $this->clergy, $this->leave, [['2027-01-05', '2027-01-07']]), $this->annaAccount)?->problems);
        self::assertFalse($this->book->withdraw($brunos, $this->annaAccount));

        // The keeper changes and withdraws for a member; a withdrawn absence is gone from every read.
        self::assertNull($this->book->change($brunos, new AbsenceDraft($this->bruno, $this->clergy, $this->illness, [['2027-01-05', '2027-01-07']]), $this->keeper));
        self::assertSame([['2027-01-05', '2027-01-07']], $this->book->find($brunos, $this->keeper)?->ranges);
        self::assertTrue($this->book->withdraw($annas, $this->annaAccount));
        self::assertTrue($this->book->withdraw($brunos, $this->keeper));
        self::assertSame([], $this->book->between([$this->clergy], '2027-01-01', '2027-01-31', $this->keeper));

        $audited = array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->after], $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records));
        $absences = array_values(array_filter($audited, static fn (array $entry): bool => str_starts_with($entry[0], 'absences.')));
        self::assertSame(['absences.recorded', 'absences.recorded', 'absences.recorded', 'absences.changed', 'absences.withdrawn', 'absences.withdrawn'], array_column($absences, 0));
        // Ids only, never the type or the days (ADR-0093 item 8).
        self::assertSame(['person' => $this->anna, 'group' => $this->clergy], $absences[0][1]);

        $this->expectException(InvalidArgumentException::class);
        $this->book->withdraw($brunos, $this->keeper);
    }

    #[Requirement('FR-ABS-011')]
    #[Requirement('FR-ABS-027')]
    public function test_the_members_of_a_group_are_listed_by_name_without_archived_persons_unless_asked(): void
    {
        $carla = PersonFactory::new()->create(['first_name' => 'Carla', 'last_name' => 'Alt', 'archived' => true])->id;
        $this->setup->setMembers($this->clergy, [$this->anna, $this->bruno, $carla], $this->admin);
        $this->record($carla, $this->clergy, $this->leave, [['2026-03-02', '2026-03-03']]);

        self::assertSame([$this->bruno, $this->anna], array_keys($this->book->members([$this->clergy], false, $this->keeper)[$this->clergy]));
        self::assertSame([$carla, $this->bruno, $this->anna], array_keys($this->book->members([$this->clergy], true, $this->keeper)[$this->clergy]));
        // The archived person's absence is still kept (FR-ABS-027 criterion 1).
        self::assertCount(1, $this->book->between([$this->clergy], '2026-01-01', '2026-12-31', $this->keeper));
        // A member who keeps nothing sees their own row only; a stranger sees no group.
        self::assertSame([$this->anna], array_keys($this->book->members([$this->clergy, $this->office], false, $this->annaAccount)[$this->clergy]));
        self::assertSame([], $this->book->members([$this->clergy], false, $this->admin));
    }

    #[Requirement('FR-ABS-013')]
    #[Requirement('FR-ABS-014')]
    #[Requirement('FR-ABS-024')]
    public function test_the_calendar_layer_offers_and_shows_only_what_the_reader_may_read(): void
    {
        $this->record($this->bruno, $this->clergy, $this->leave, [['2027-01-01', '2027-01-03'], ['2027-01-10', '2027-01-12']]);
        $this->record($this->anna, $this->clergy, $this->illness, [['2027-01-11', '2027-01-11']], $this->annaAccount);
        $absences = $this->app->make(Absences::class);

        self::assertSame([$this->clergy], array_map(static fn (StaffGroup $group): int => $group->id, $absences->groups($this->keeper)));
        self::assertSame([$this->clergy, $this->office], array_map(static fn (StaffGroup $group): int => $group->id, $absences->groups($this->annaAccount)));
        self::assertSame([], $absences->groups($this->admin));
        self::assertSame([$this->clergy, $this->office], $absences->groupsOf($this->anna));
        // One entry per range that touches the days, with the type as text.
        $week = $absences->during([$this->clergy], '2027-01-11', '2027-01-17', $this->keeper);
        self::assertSame([[$this->bruno, '2027-01-10', '2027-01-12'], [$this->anna, '2027-01-11', '2027-01-11']], array_map(static fn (AbsenceEntry $entry): array => [$entry->person, $entry->first, $entry->last], $week));
        self::assertSame([__('absence_types.shipped.leave'), __('absence_types.shipped.illness_or_accident')], array_map(static fn (AbsenceEntry $entry): string => $entry->type, $week));
        self::assertCount(1, $absences->during([$this->clergy], '2027-01-11', '2027-01-17', $this->annaAccount));
        // A deactivated group is no longer offered and its absences stay readable (FR-ADM-023).
        $this->setup->setActive(SetupKind::StaffGroup, $this->clergy, false, $this->admin);
        self::assertSame([], $absences->groups($this->keeper));
        self::assertCount(2, $this->book->between([$this->clergy], '2027-01-01', '2027-01-31', $this->keeper));
    }
}
