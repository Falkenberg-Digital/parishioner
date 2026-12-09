<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Domain\ChangeRules;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** What a booking change event says changed (FR-NTF-003, ADR-0059 item 4). */
#[CoversClass(ChangeRules::class)]
final class ChangeRulesTest extends TestCase
{
    /** @return iterable<string, array{string, mixed, mixed}> */
    public static function values(): iterable
    {
        yield 'an id as an integer' => ['organizer_person_id', '42', 42];
        yield 'a catalog entry as an integer' => ['rental_status_id', 7, 7];
        yield 'a flag from the database' => ['publish_website', 1, true];
        yield 'a flag that is off' => ['contact_internal_only', '0', false];
        yield 'a start in UTC' => ['starts_at', '2027-03-28 08:00:00', '2027-03-28T08:00:00Z'];
        yield 'an end in UTC' => ['ends_at', '2027-10-31 01:30:00', '2027-10-31T01:30:00Z'];
        yield 'a text as it is' => ['title', 'Chorprobe', 'Chorprobe'];
        yield 'nothing stays nothing' => ['renter_person_id', null, null];
        yield 'a registration deadline in UTC' => ['registration_deadline_at', '2027-03-20 17:00:00', '2027-03-20T17:00:00Z'];
        yield 'a registration contact as an integer' => ['registration_person_id', '5', 5];
    }

    #[DataProvider('values')]
    #[Requirement('FR-NTF-003')]
    public function test_a_value_is_carried_as_plain_json(string $column, mixed $stored, mixed $carried): void
    {
        self::assertSame($carried, ChangeRules::value($column, $stored));
    }

    public function test_an_unreadable_id_or_time_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ChangeRules::value('starts_at', '28.03.2027');
    }

    public function test_an_id_that_is_not_a_number_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ChangeRules::value('organizer_person_id', 'Anna');
    }

    #[Requirement('FR-NTF-003')]
    public function test_a_save_names_each_changed_column_and_link_by_its_draft_name(): void
    {
        self::assertSame([
            'shortTitle' => ['', 'Probe'],
            'publishNoticeBoard' => [false, true],
            'rooms' => [[3], [3, 5]],
            'contributors' => [[], [9]],
        ], ChangeRules::changes(
            ['short_title' => '', 'publish_notice_board' => 0, 'revision' => 1],
            ['short_title' => 'Probe', 'publish_notice_board' => true, 'revision' => 2],
            ['rooms' => [3], 'parishes' => [1]],
            ['rooms' => [3, 5], 'parishes' => [1], 'contributors' => [9]],
        ));
    }

    #[Requirement('FR-NTF-001')]
    public function test_a_column_written_with_its_own_value_is_no_change(): void
    {
        self::assertSame([], ChangeRules::changes(['organizer_person_id' => '4'], ['organizer_person_id' => 4], ['rooms' => [1]], ['rooms' => [1]]));
    }

    public function test_only_the_approval_groups_that_moved_are_named(): void
    {
        self::assertSame(
            ['equipmentApproval' => ['approved', 'not_approved']],
            ChangeRules::approvals(['rooms' => 'approved', 'equipment' => 'approved'], ['rooms' => 'approved', 'equipment' => 'not_approved']),
        );
        self::assertSame(['roomApproval' => ['not_approved', 'approved']], ChangeRules::approvals(['rooms' => 'not_approved'], ['rooms' => 'approved']));
    }

    /** @return iterable<string, array{string, string}> */
    public static function attributes(): iterable
    {
        yield 'title' => ['title', 'title'];
        yield 'short title' => ['short_title', 'shortTitle'];
        yield 'internal remarks' => ['internal_remarks', 'internalRemarks'];
        yield 'start' => ['starts_at', 'start'];
        yield 'end' => ['ends_at', 'end'];
        yield 'status' => ['status', 'status'];
        yield 'organizer' => ['organizer_person_id', 'organizer'];
        yield 'rental status' => ['rental_status_id', 'rentalStatus'];
        yield 'renter' => ['renter_person_id', 'renter'];
        yield 'block reason' => ['block_reason_id', 'blockReason'];
        yield 'registration deadline' => ['registration_deadline_at', 'registrationDeadline'];
        yield 'registration contact' => ['registration_person_id', 'registrationPerson'];
    }

    /** The names are part of the event's contract: renaming one needs a new decision (ADR-0059 item 6). */
    #[DataProvider('attributes')]
    public function test_a_column_keeps_its_name_in_the_event(string $column, string $attribute): void
    {
        self::assertSame($attribute, ChangeRules::ATTRIBUTES[$column] ?? null);
    }

    public function test_the_approval_groups_keep_their_names_in_the_event(): void
    {
        self::assertSame(['rooms' => 'roomApproval', 'equipment' => 'equipmentApproval'], ChangeRules::APPROVALS);
    }
}
