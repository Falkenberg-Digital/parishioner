<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\CriteriaProblem;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\CriteriaRules;
use App\Modules\Lists\Infrastructure\CriteriaTable;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Localisation\TranslatableFields;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The criteria catalog of a tenant and what its administrator changes of it (FR-ADM-019, ADR-0076). */
#[CoversClass(CriteriaTable::class)]
#[CoversClass(ListsServiceProvider::class)]
#[UsesClass(CriteriaDefaults::class)]
#[UsesClass(CriteriaRules::class)]
#[UsesClass(Criterion::class)]
#[UsesClass(CriterionType::class)]
final class CriteriaTableTest extends TestCase
{
    use TenantDatabases;

    private CriteriaCatalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = $this->app->make(CriteriaCatalog::class);
    }

    private function entry(string $name): Criterion
    {
        foreach ($this->catalog->entries() as $entry) {
            if ($entry->name === $name) {
                return $entry;
            }
        }
        self::fail("No {$name}.");
    }

    /**
     * @param  list<Criterion>  $entries
     * @return list<string>
     */
    private static function names(array $entries): array
    {
        return array_map(static fn (Criterion $entry): string => $entry->name, $entries);
    }

    /** @return list<array{string, ?string, mixed, mixed}> */
    private function audited(): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'criteria.'));

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->subjectId, $record->before, $record->after], $records)));
    }

    #[Requirement('FR-SRC-001')]
    #[Requirement('FR-SRC-002')]
    #[Requirement('FR-SRC-023')]
    public function test_a_new_tenant_has_the_shipped_catalog_once(): void
    {
        $entries = $this->catalog->entries();

        self::assertSame(array_keys(CriteriaDefaults::shipped()), self::names($entries));
        self::assertNotContains('duty_week', self::names($entries));
        $status = $this->entry('status');
        self::assertGreaterThan(0, $status->id);
        self::assertSame(CriterionType::Enumeration, $status->type);
        self::assertSame(CriterionType::Enumeration->operators(), $status->operators);
        self::assertSame([BookingKind::Event], $status->kinds);
        self::assertSame([BookingKind::Event], $status->shippedKinds);
        self::assertSame('time_and_kind', $status->section);
        self::assertNull($status->reference);
        self::assertTrue($status->active);
        self::assertSame(['planned', 'confirmed', 'cancelled'], $status->values);
        self::assertSame([Operator::Contains, Operator::DoesNotContain], $this->entry('full_text')->shippedOperators);
        self::assertNull($this->entry('rental_status')->values);
        self::assertNull($this->entry('rooms')->values);
        self::assertSame('room', $this->entry('rooms')->reference);
        self::assertSame(BookingKind::cases(), $this->entry('rooms')->kinds);

        $this->catalog->entries();
        self::assertSame(47, DB::table('list_criteria')->count());
        self::assertSame([], $this->audited(), 'Shipping the catalog is no change of an administrator.');
    }

    #[Requirement('FR-SRC-023')]
    public function test_a_row_that_is_missing_is_written_and_one_no_longer_shipped_is_ignored(): void
    {
        $this->catalog->entries();
        DB::table('list_criteria')->where('name', 'title')->delete();
        DB::table('list_criteria')->insert(['name' => 'retired', 'active' => true, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);

        self::assertSame(array_keys(CriteriaDefaults::shipped()), self::names($this->catalog->entries()));
        self::assertGreaterThan(0, $this->entry('title')->id);
        self::assertNull($this->catalog->meaning('retired'));
    }

    #[Requirement('FR-SRC-023')]
    #[Requirement('FR-REG-001')]
    #[Requirement('FR-REG-005')]
    #[Requirement('FR-REG-006')]
    public function test_an_attribute_of_an_optional_module_is_part_of_the_catalog_with_it(): void
    {
        self::assertNotContains('registration_deadline', self::names($this->catalog->entries()));
        self::assertNotContains('registration_person', self::names($this->catalog->entries()));
        self::assertNull($this->catalog->meaning('registration_deadline'));
        self::assertSame([], $this->catalog->modules());

        $this->app->make(OptionalModules::class)->set(OptionalModules::REGISTRATION, true);

        self::assertSame([OptionalModules::REGISTRATION], $this->catalog->modules());
        self::assertContains('registration_deadline', self::names($this->catalog->entries()));
        self::assertNotContains('registration_entry_count', self::names($this->catalog->entries()));
        self::assertSame('person', $this->catalog->meaning('registration_person')?->reference);
        self::assertNotContains('duty_week', self::names($this->catalog->entries()));
    }

    #[Requirement('FR-SRC-012')]
    #[Requirement('FR-ADM-019')]
    #[Requirement('NFR-SEC-031')]
    public function test_an_entry_is_narrowed_to_some_operators_and_kinds(): void
    {
        $rooms = $this->entry('rooms');

        self::assertNull($this->catalog->change($rooms->id, ['is_empty', 'contains_any_of'], ['rental', 'event']));

        $changed = $this->entry('rooms');
        self::assertSame([Operator::ContainsAnyOf, Operator::IsEmpty], $changed->operators);
        self::assertSame([BookingKind::Event, BookingKind::Rental], $changed->kinds);
        self::assertSame(BookingKind::cases(), $changed->shippedKinds);
        self::assertSame([[
            'criteria.changed',
            (string) $rooms->id,
            ['name' => 'rooms', 'operators' => ['contains_any_of', 'contains_all_of', 'contains_none_of', 'is_empty', 'is_not_empty'], 'kinds' => ['event', 'rental', 'blocked_period']],
            ['operators' => ['contains_any_of', 'is_empty'], 'kinds' => ['event', 'rental']],
        ]], $this->audited());

        // The same choice again changes nothing and records nothing.
        self::assertNull($this->catalog->change($rooms->id, ['contains_any_of', 'is_empty'], ['event', 'rental']));
        self::assertCount(1, $this->audited());

        // Everything chosen again is stored as "as shipped".
        self::assertNull($this->catalog->change($rooms->id, ['contains_any_of', 'contains_all_of', 'contains_none_of', 'is_empty', 'is_not_empty'], ['event', 'rental', 'blocked_period']));
        $row = DB::table('list_criteria')->where('id', $rooms->id)->first();
        self::assertNull($row->operators ?? null);
        self::assertNull($row->kinds ?? null);
        self::assertCount(2, $this->audited());
    }

    #[Requirement('FR-SRC-003')]
    #[Requirement('FR-SRC-012')]
    public function test_a_choice_outside_the_type_or_the_shipped_kinds_is_refused_and_changes_nothing(): void
    {
        $status = $this->entry('status');

        self::assertSame(CriteriaProblem::UnknownOperator, $this->catalog->change($status->id, ['contains'], ['event']));
        self::assertSame(CriteriaProblem::UnknownKind, $this->catalog->change($status->id, ['is_one_of'], ['rental']));
        self::assertSame(CriteriaProblem::NoOperator, $this->catalog->change($status->id, [], ['event']));
        self::assertSame(CriteriaProblem::NoKind, $this->catalog->change($status->id, ['is_one_of'], []));

        self::assertEquals($status, $this->entry('status'));
        self::assertSame([], $this->audited());
    }

    #[Requirement('FR-SRC-012')]
    #[Requirement('FR-SRC-013')]
    #[Requirement('FR-ADM-019')]
    public function test_a_deactivated_entry_is_no_longer_offered_and_keeps_its_meaning(): void
    {
        $topic = $this->entry('topic');
        $this->catalog->change($topic->id, ['contains'], ['event']);

        $this->catalog->setActive($topic->id, false);
        $this->catalog->setActive($topic->id, false);

        self::assertFalse($this->entry('topic')->active);
        self::assertNotContains('topic', self::names($this->catalog->offered(BookingKind::cases())));
        self::assertContains('title', self::names($this->catalog->offered(BookingKind::cases())));
        // A stored criterion on it still means what it meant, with every operator of its type.
        $meaning = $this->catalog->meaning('topic');
        self::assertSame($topic->id, $meaning?->id);
        self::assertSame(CriterionType::Text->operators(), $meaning->operators);
        self::assertSame([BookingKind::Event], $meaning->kinds);
        self::assertFalse($meaning->active);

        $this->catalog->setActive($topic->id, true);
        self::assertContains('topic', self::names($this->catalog->offered([BookingKind::Event])));
        self::assertSame(['criteria.changed', 'criteria.deactivated', 'criteria.reactivated'], array_column($this->audited(), 0));
        self::assertSame(['name' => 'topic'], $this->audited()[1][2]);
    }

    #[Requirement('FR-SRC-007')]
    #[Requirement('FR-SRC-012')]
    public function test_only_entries_that_apply_to_a_kind_asked_for_are_offered(): void
    {
        $rentals = self::names($this->catalog->offered([BookingKind::Rental]));
        self::assertContains('rental_status', $rentals);
        self::assertContains('rooms', $rentals);
        self::assertNotContains('status', $rentals);
        self::assertNotContains('blocked_reason', $rentals);

        // Narrowed to events, the rooms are no longer offered for a search over rentals.
        $this->catalog->change($this->entry('rooms')->id, ['contains_any_of'], ['event']);
        self::assertNotContains('rooms', self::names($this->catalog->offered([BookingKind::Rental])));
        self::assertContains('rooms', self::names($this->catalog->offered([BookingKind::Rental, BookingKind::Event])));
        self::assertSame([], $this->catalog->offered([]));
    }

    #[Requirement('FR-ADM-019')]
    public function test_an_entry_that_does_not_exist_cannot_be_changed(): void
    {
        $this->catalog->entries();
        DB::table('list_criteria')->insert(['id' => 900, 'name' => 'retired', 'active' => true, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);

        foreach ([901, 900] as $id) {
            try {
                $this->catalog->change($id, ['contains'], ['event']);
                self::fail('Changed.');
            } catch (InvalidArgumentException $refused) {
                self::assertSame("No criterion {$id}.", $refused->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->catalog->setActive(901, false);
    }

    #[Requirement('NFR-I18N-003')]
    public function test_the_labels_of_the_entries_may_be_translated(): void
    {
        $fields = $this->app->make(TranslatableFields::class);
        $field = $fields->find('criterion', 'label');

        self::assertSame(CriteriaCatalog::LABEL_LENGTH, $field?->length);
        self::assertSame(array_fill_keys(array_map(static fn (Criterion $entry): int => $entry->id, $this->catalog->entries()), null), $field->originals());
    }
}
