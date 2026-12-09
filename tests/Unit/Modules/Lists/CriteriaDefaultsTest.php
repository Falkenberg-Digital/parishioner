<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Scheduling\Contracts\BookingKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The shipped criteria catalog and the operator sets of its types (FR-SRC-023, FR-SRC-003, ADR-0076). */
#[CoversClass(CriteriaDefaults::class)]
#[CoversClass(CriterionType::class)]
#[CoversClass(Criterion::class)]
final class CriteriaDefaultsTest extends TestCase
{
    /** The table of FR-SRC-023: attribute, type, applicable kinds (e event, r rental, b blocked period). */
    private const string TABLE = <<<'TABLE'
        booking_kind enum erb
        status enum e
        start datetime erb
        end datetime erb
        duration duration e
        weekday_of_start enum erb
        start_date_holiday enum erb
        title text erb
        short_title text e
        topic text e
        description text e
        internal_remarks text e
        print_channel_text text e
        full_text text erb
        organizer reference_list e
        internal_contact_only boolean e
        contributors reference_list e
        involved_persons reference_list e
        assigned_role enum e
        role_assignment reference_list e
        assigned_person_absent boolean e
        registration_person reference e
        registration_deadline date e
        registration_entry_count number e
        service_kind enum e
        service_team reference_list e
        service_responsible reference e
        collection boolean e
        collection_purpose text e
        duty_week reference e
        parishes reference_list erb
        buildings reference_list erb
        rooms reference_list erb
        room_groups reference_list erb
        room_approval_state enum er
        room_conflict enum erb
        equipment reference_list erb
        equipment_approval_state enum er
        equipment_conflict enum erb
        rental_status enum r
        renter reference r
        blocked_reason enum b
        baptism_possible boolean e
        organist_settled boolean e
        notice_board boolean e
        local_press boolean e
        has_image boolean e
        document_type enum e
        publication_areas reference_list e
        print_channel reference_list e
        advertising_channel reference_list e
        web_publication enum e
        series reference e
        occurrence_position enum e
        created_by reference erb
        created_at datetime erb
        last_changed_by reference erb
        last_changed_at datetime erb
        TABLE;

    #[Requirement('FR-SRC-001')]
    #[Requirement('FR-SRC-023')]
    public function test_the_shipped_catalog_is_the_table_of_the_requirement(): void
    {
        $lines = [];
        foreach (CriteriaDefaults::table(['registration', 'duty_rosters']) as $name => $attribute) {
            $kinds = implode('', array_map(static fn (string $kind): string => $kind[0], $attribute['kinds']));
            $lines[] = "{$name} {$attribute['type']} {$kinds}";
            self::assertNotNull(CriterionType::tryFrom($attribute['type']), $name);
            self::assertContains($attribute['section'], CriteriaDefaults::SECTIONS, $name);
            // A reference names the record it points to, and only a reference does.
            self::assertSame(str_starts_with($attribute['type'], 'reference'), $attribute['reference'] !== null, $name);
        }

        self::assertSame(self::TABLE, implode("\n", $lines));
    }

    #[Requirement('FR-SRC-023')]
    #[Requirement('FR-REG-005')]
    #[Requirement('FR-REG-006')]
    public function test_an_attribute_of_an_optional_module_ships_only_with_it(): void
    {
        $without = CriteriaDefaults::table();
        self::assertCount(54, $without);
        foreach (['registration_deadline', 'registration_person', 'registration_entry_count', 'duty_week'] as $name) {
            self::assertArrayNotHasKey($name, $without);
        }
        self::assertNull($without['title']['module']);
        self::assertNull($without['title']['reference']);
        self::assertSame('person', $without['renter']['reference']);

        // The deadline and the contact exist only with the registration module (FR-REG-005 and FR-REG-006 criterion 3).
        $registration = CriteriaDefaults::shipped(['registration']);
        self::assertSame(['registration', 'registration'], [$registration['registration_deadline']['module'], $registration['registration_person']['module']]);
        self::assertSame('person', $registration['registration_person']['reference']);
        self::assertSame('registration', CriteriaDefaults::table(['registration'])['registration_entry_count']['module']);
        self::assertArrayNotHasKey('registration_entry_count', $registration);
        self::assertArrayNotHasKey('duty_week', $registration);
        self::assertSame('duty_week', CriteriaDefaults::shipped(['duty_rosters'])['duty_week']['reference']);
        self::assertSame(['registration', null, 'person', null], [CriteriaDefaults::module('registration_deadline'), CriteriaDefaults::module('title'), CriteriaDefaults::reference('registration_person'), CriteriaDefaults::reference('nothing')]);
    }

    #[Requirement('FR-SRC-023')]
    #[Requirement('FR-PUB-058')]
    public function test_an_attribute_whose_values_nothing_stores_yet_waits(): void
    {
        $table = CriteriaDefaults::table(['registration']);
        $shipped = CriteriaDefaults::shipped(['registration']);

        self::assertCount(8, CriteriaDefaults::WAITING);
        self::assertSame([], array_diff(CriteriaDefaults::WAITING, array_keys($table)));
        self::assertSame(array_values(array_diff(array_keys($table), CriteriaDefaults::WAITING)), array_keys($shipped));
        self::assertCount(49, $shipped);
        self::assertCount(47, CriteriaDefaults::shipped());
        self::assertArrayHasKey('print_channel', $shipped);
        self::assertArrayHasKey('web_publication', $shipped);
        self::assertArrayNotHasKey('has_image', $shipped);
        self::assertArrayHasKey('assigned_person_absent', $shipped);
        self::assertSame($table['title'], $shipped['title']);
    }

    #[Requirement('FR-SRC-005')]
    public function test_the_full_text_takes_two_operators_and_the_others_those_of_their_type(): void
    {
        $shipped = CriteriaDefaults::shipped();

        self::assertSame(['contains', 'does_not_contain'], $shipped['full_text']['operators']);
        self::assertNull($shipped['title']['operators']);
    }

    #[Requirement('FR-SRC-015')]
    public function test_every_section_holds_an_attribute(): void
    {
        $used = array_values(array_unique(array_column(CriteriaDefaults::table(['registration']), 'section')));
        sort($used);
        $sections = CriteriaDefaults::SECTIONS;
        sort($sections);

        self::assertSame($sections, $used);
        self::assertSame('time_and_kind', CriteriaDefaults::SECTIONS[0]);
    }

    #[Requirement('FR-SRC-003')]
    #[Requirement('FR-SRC-020')]
    public function test_each_type_has_the_operators_of_the_requirement(): void
    {
        $sets = [];
        foreach (CriterionType::cases() as $type) {
            $sets[$type->value] = implode(' ', array_map(static fn (Operator $operator): string => $operator->value, $type->operators()));
        }

        self::assertSame([
            'text' => 'contains does_not_contain equals does_not_equal starts_with is_empty is_not_empty',
            'date' => 'on before after between is_empty is_not_empty',
            'datetime' => 'on before after between is_empty is_not_empty',
            'duration' => 'equals shorter_than longer_than between is_empty is_not_empty',
            'number' => 'equals greater_than less_than between is_empty is_not_empty',
            'enum' => 'is_one_of is_none_of is_empty is_not_empty',
            'boolean' => 'is_true is_false',
            'reference' => 'is_one_of is_none_of is_empty is_not_empty',
            'reference_list' => 'contains_any_of contains_all_of contains_none_of is_empty is_not_empty',
        ], $sets);
    }

    #[Requirement('FR-SRC-002')]
    #[Requirement('FR-SRC-007')]
    public function test_an_entry_applies_to_the_kinds_it_is_offered_for(): void
    {
        $entry = new Criterion(1, 'room_approval_state', CriterionType::Enumeration, CriterionType::Enumeration->operators(), CriterionType::Enumeration->operators(), [BookingKind::Rental], [BookingKind::Event, BookingKind::Rental], 'places', null, true);

        self::assertTrue($entry->appliesTo([BookingKind::Rental]));
        self::assertTrue($entry->appliesTo([BookingKind::BlockedPeriod, BookingKind::Rental]));
        self::assertFalse($entry->appliesTo([BookingKind::Event]));
        self::assertFalse($entry->appliesTo([BookingKind::Event, BookingKind::BlockedPeriod]));
        self::assertFalse($entry->appliesTo([]));
    }
}
