<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDayProblem;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Domain\CalendarDayRules;
use App\Modules\Accounts\Infrastructure\CalendarDayTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The tenant's public holidays and school holidays (FR-ADM-025, ADR-0067). */
#[CoversClass(CalendarDayTable::class)]
#[CoversClass(CalendarDay::class)]
#[UsesClass(CalendarDayRules::class)]
#[UsesClass(CalendarDayKind::class)]
#[UsesClass(CalendarDayProblem::class)]
final class CalendarDayTableTest extends TestCase
{
    use TenantDatabases;

    private CalendarDays $days;

    private int $martin;

    private int $baden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->days = $this->app->make(CalendarDays::class);
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        $this->martin = $martin;
        $this->baden = $baden;
    }

    /** @return list<array{string, string, string, ?string, ?int}> */
    private function entries(): array
    {
        return array_map(static fn (CalendarDay $day): array => [$day->day, $day->kind->value, $day->label, $day->colour, $day->parish], $this->days->all());
    }

    /** @return list<string> */
    private function audited(): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'holidays.'));

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): string => $record->action, $records)));
    }

    #[Requirement('FR-ADM-025')]
    public function test_a_holiday_is_added_for_one_date_or_one_entry_per_day_of_a_span(): void
    {
        self::assertSame(1, $this->days->add(CalendarDayKind::PublicHoliday, '2027-03-26', '2027-03-26', ' Karfreitag ', '#AA0000', null, 7));
        self::assertSame(3, $this->days->add(CalendarDayKind::SchoolHoliday, '2027-03-25', '2027-03-27', 'Frühlingsferien', null, $this->martin, 7));

        self::assertSame([
            ['2027-03-25', 'school_holiday', 'Frühlingsferien', null, $this->martin],
            ['2027-03-26', 'public_holiday', 'Karfreitag', '#aa0000', null],
            ['2027-03-26', 'school_holiday', 'Frühlingsferien', null, $this->martin],
            ['2027-03-27', 'school_holiday', 'Frühlingsferien', null, $this->martin],
        ], $this->entries());
        $row = DB::table('calendar_day_entries')->where('label', 'Karfreitag')->first();
        self::assertSame([7, 7], [(int) ($row->created_by ?? 0), (int) ($row->last_changed_by ?? 0)]);
        self::assertSame(['holidays.added', 'holidays.added', 'holidays.added', 'holidays.added'], $this->audited());
    }

    #[Requirement('FR-ADM-025')]
    public function test_a_refused_entry_names_its_problem_and_stores_nothing(): void
    {
        $add = fn (array $changes): int|CalendarDayProblem => $this->days->add(...array_replace([CalendarDayKind::PublicHoliday, '2027-03-26', '2027-03-26', 'Karfreitag', null, null, 7], $changes));

        // A print channel date needs its channel and no parish; a holiday takes no channel (ADR-0098 item 5).
        self::assertSame(CalendarDayProblem::InvalidChannel, $add([0 => CalendarDayKind::PrintIssueDate]));
        self::assertSame(CalendarDayProblem::InvalidChannel, $add([0 => CalendarDayKind::PrintIssueDate, 5 => $this->martin, 7 => 3]));
        self::assertSame(CalendarDayProblem::InvalidChannel, $add([7 => 3]));
        self::assertSame(CalendarDayProblem::InvalidDate, $add([1 => '2027-02-30']));
        self::assertSame(CalendarDayProblem::EndBeforeStart, $add([2 => '2027-03-25']));
        self::assertSame(CalendarDayProblem::TooManyDays, $add([2 => '2027-12-31']));
        self::assertSame(CalendarDayProblem::InvalidLabel, $add([3 => ' ']));
        self::assertSame(CalendarDayProblem::InvalidColour, $add([4 => 'red']));
        self::assertSame(CalendarDayProblem::UnknownParish, $add([5 => 9999]));
        self::assertSame([], $this->entries());
        self::assertSame([], $this->audited());
    }

    #[Requirement('FR-ADM-025')]
    public function test_a_holiday_is_changed_and_removed(): void
    {
        $this->days->add(CalendarDayKind::PublicHoliday, '2027-03-26', '2027-03-26', 'Karfreitag', null, null, 7);
        $id = $this->days->all()[0]->id;

        self::assertNull($this->days->change($id, 'Karfreitag', null, null, 8), 'Nothing changes.');
        self::assertNull($this->days->change($id, 'Stiller Freitag', '#112233', $this->baden, 8));
        self::assertSame([['2027-03-26', 'public_holiday', 'Stiller Freitag', '#112233', $this->baden]], $this->entries());
        self::assertSame(8, (int) DB::table('calendar_day_entries')->value('last_changed_by'));
        self::assertSame(CalendarDayProblem::InvalidLabel, $this->days->change($id, '', null, null, 8));
        self::assertSame(CalendarDayProblem::InvalidColour, $this->days->change($id, 'Karfreitag', '#12', null, 8));
        self::assertSame(CalendarDayProblem::UnknownParish, $this->days->change($id, 'Karfreitag', null, 9999, 8));

        $this->days->remove($id);
        self::assertSame([], $this->entries());
        self::assertSame(['holidays.added', 'holidays.changed', 'holidays.removed'], $this->audited());
    }

    public function test_an_entry_that_does_not_exist_cannot_be_changed_or_removed(): void
    {
        try {
            $this->days->change(9999, '', null, null, 8);
            self::fail('Changed.');
        } catch (InvalidArgumentException) {
        }
        try {
            $this->days->change(9999, 'Karfreitag', null, null, 8);
            self::fail('Changed.');
        } catch (InvalidArgumentException) {
        }
        $this->expectException(InvalidArgumentException::class);
        $this->days->remove(9999);
    }

    #[Requirement('FR-SER-007')]
    #[Requirement('FR-ADM-025')]
    public function test_the_labels_of_a_date_are_those_of_the_tenant_and_of_the_given_parishes_each_once(): void
    {
        $this->days->add(CalendarDayKind::PublicHoliday, '2027-03-26', '2027-03-26', 'Karfreitag', null, null, 7);
        $this->days->add(CalendarDayKind::SchoolHoliday, '2027-03-26', '2027-03-27', 'Frühlingsferien', null, $this->martin, 7);
        $this->days->add(CalendarDayKind::SchoolHoliday, '2027-03-26', '2027-03-26', 'Frühlingsferien', null, $this->baden, 7);
        $this->days->add(CalendarDayKind::SchoolHoliday, '2027-03-27', '2027-03-27', 'Sportferien', null, $this->baden, 7);
        $both = CalendarDayKind::holidays();

        self::assertSame(['2027-03-26' => ['Karfreitag', 'Frühlingsferien'], '2027-03-27' => ['Frühlingsferien']], $this->days->labels(['2027-03-25', '2027-03-26', '2027-03-27'], $both, [$this->martin]));
        self::assertSame(['2027-03-26' => ['Karfreitag', 'Frühlingsferien'], '2027-03-27' => ['Frühlingsferien', 'Sportferien']], $this->days->labels(['2027-03-26', '2027-03-27'], $both, [$this->martin, $this->baden]));
        self::assertSame(['2027-03-26' => ['Karfreitag']], $this->days->labels(['2027-03-26', '2027-03-27'], $both, []));
        self::assertSame(['2027-03-26' => ['Karfreitag']], $this->days->labels(['2027-03-26', '2027-03-27'], [CalendarDayKind::PublicHoliday], [$this->martin]));
        self::assertSame(['2027-03-27' => ['Sportferien']], $this->days->labels(['2027-03-27'], [CalendarDayKind::SchoolHoliday], [$this->baden]));
        self::assertSame([], $this->days->labels([], $both, [$this->martin]));
        self::assertSame([], $this->days->labels(['2027-03-26'], [], [$this->martin]));
    }

    #[Requirement('FR-PUB-055')]
    #[Requirement('FR-CAL-061')]
    public function test_a_print_channel_date_names_its_channel_and_is_audited_apart_from_the_holidays(): void
    {
        self::assertSame(2, $this->days->add(CalendarDayKind::PrintValidityDate, '2027-03-01', '2027-03-02', 'März', null, null, 7, 3));
        self::assertSame(1, $this->days->add(CalendarDayKind::PrintIssueDate, '2027-03-01', '2027-03-01', 'Woche 9', null, null, 7, 4));
        self::assertSame(1, $this->days->add(CalendarDayKind::PublicHoliday, '2027-03-01', '2027-03-01', 'Feiertag', null, null, 7));

        $all = $this->days->all();
        self::assertSame([4, 3, null, 3], array_map(static fn (CalendarDay $day): ?int => $day->printChannel, $all));
        $on = $this->days->on(['2027-03-01'], [CalendarDayKind::PrintValidityDate, CalendarDayKind::PrintIssueDate], []);
        self::assertSame([['print_issue_date', 'Woche 9', 4], ['print_validity_date', 'März', 3]], array_map(static fn (CalendarDay $day): array => [$day->kind->value, $day->label, $day->printChannel], $on));
        self::assertSame([], $this->days->on([], [CalendarDayKind::PrintIssueDate], []));
        self::assertSame([], $this->days->on(['2027-03-01'], [], []));
        self::assertSame(['holidays.added'], $this->audited());

        $issue = $all[0]->id;
        self::assertSame(CalendarDayProblem::InvalidChannel, $this->days->change($issue, 'Woche 9', null, $this->martin, 7));
        self::assertNull($this->days->change($issue, 'Ausgabe 9', '#00aa00', null, 7));
        $this->days->remove($issue);
        $actions = array_map(static fn (AuditRecord $record): string => $record->action, $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records);
        self::assertSame([3, 1, 1], [
            count(array_keys($actions, 'print_dates.added', true)),
            count(array_keys($actions, 'print_dates.changed', true)),
            count(array_keys($actions, 'print_dates.removed', true)),
        ]);
    }
}
