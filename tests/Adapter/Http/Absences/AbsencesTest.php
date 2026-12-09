<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Absences;

use App\Adapters\Http\Absences\AbsenceExportsController;
use App\Adapters\Http\Absences\AbsencesController;
use App\Adapters\Http\Administration\StaffGroupsController;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\SetupKind;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\PdfText;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The absence view and the form of one absence (ADR-0093 items 3, 4 and 6). */
#[CoversClass(AbsencesController::class)]
#[CoversClass(AbsenceExportsController::class)]
#[CoversClass(StaffGroupsController::class)]
final class AbsencesTest extends TestCase
{
    use PdfText;
    use TenantDatabases;

    private Account $keeper;

    private Account $member;

    private Account $stranger;

    private int $anna;

    private int $bruno;

    private int $clergy;

    private int $office;

    private int $leave;

    private int $illness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-01-13 10:00:00 UTC')));
        $setup = $this->app->make(AbsenceSetup::class);
        $this->keeper = AccountFactory::new()->withTwoFactor()->create();
        $this->anna = PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Muster'])->id;
        $this->member = AccountFactory::new()->withTwoFactor()->create(['person_id' => $this->anna]);
        $this->bruno = PersonFactory::new()->create(['first_name' => 'Bruno', 'last_name' => 'Beispiel'])->id;
        $this->stranger = AccountFactory::new()->withTwoFactor()->create();
        $groups = $setup->entries(SetupKind::StaffGroup);
        [$this->clergy, $this->office] = [$groups[0]->id, $groups[4]->id];
        $types = $setup->entries(SetupKind::AbsenceType);
        [$this->leave, $this->illness] = [$types[0]->id, $types[1]->id];
        $setup->setMembers($this->clergy, [$this->anna, $this->bruno], $this->keeper->id);
        $setup->setMembers($this->office, [$this->anna], $this->keeper->id);
        $setup->setKeepers($this->clergy, [$this->keeper->id], $this->keeper->id);
    }

    /** @param list<array{0: string, 1: string}> $ranges */
    private function absence(int $person, int $group, int $type, array $ranges, Account $by): int
    {
        $id = $this->app->make(AbsenceBook::class)->record(new AbsenceDraft($person, $group, $type, $ranges), $by->id);
        self::assertIsInt($id);

        return $id;
    }

    #[Requirement('FR-ABS-009')]
    #[Requirement('FR-ABS-010')]
    #[Requirement('FR-ABS-017')]
    #[Requirement('FR-ABS-024')]
    #[Requirement('FR-ABS-029')]
    public function test_the_month_calendar_shows_the_chosen_groups_with_their_absences_and_day_entries(): void
    {
        $this->absence($this->bruno, $this->clergy, $this->leave, [['2027-01-11', '2027-01-15']], $this->keeper);
        $this->absence($this->anna, $this->clergy, $this->illness, [['2027-01-12', '2027-01-12']], $this->member);
        $this->app->make(CalendarDays::class)->add(CalendarDayKind::PublicHoliday, '2027-01-06', '2027-01-06', 'Dreikönig', null, null, $this->keeper->id);
        $this->actingAs($this->keeper);

        $this->get(route('absences.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('absences/Absences')
            ->where('state.view', 'month')
            ->where('state.month', '2027-01')
            ->where('today', '2027-01-13')
            ->where('offered', [['id' => $this->clergy, 'name' => __('staff_groups.shipped.clergy'), 'active' => true]])
            // Without a choice: the first group the reader may read.
            ->where('shown', [$this->clergy])
            ->where('absences.0.name', fn ($name): bool => str_contains((string) $name, 'Bruno'))
            ->where('absences.0.typeName', __('absence_types.shipped.leave'))
            ->where('absences.0.ranges', [['2027-01-11', '2027-01-15']])
            ->where('absences.1.typeName', __('absence_types.shipped.illness_or_accident'))
            ->where('absences.1.keeps', true)
            ->where('entries.2027-01-06', ['Dreikönig'])
            ->where('mayRecord', true));
        // Another month, kept in the address; a group the reader may not read is left out.
        $this->get(route('absences.index', ['month' => '2027-03', 'groups' => $this->clergy.','.$this->office]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state.month', '2027-03')
            ->where('state.groups', (string) $this->clergy)
            ->where('absences', []));
        $this->get(route('absences.index', ['groups' => 'none']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('shown', [])->where('state.groups', 'none'));
    }

    #[Requirement('FR-ABS-011')]
    #[Requirement('FR-ABS-012')]
    #[Requirement('FR-ABS-027')]
    public function test_the_yearly_list_has_a_row_for_every_member_and_archived_persons_on_request(): void
    {
        $carla = PersonFactory::new()->create(['first_name' => 'Carla', 'last_name' => 'Alt', 'archived' => true])->id;
        $this->app->make(AbsenceSetup::class)->setMembers($this->clergy, [$this->anna, $this->bruno, $carla], $this->keeper->id);
        $this->absence($this->bruno, $this->clergy, $this->leave, [['2026-12-28', '2027-01-03']], $this->keeper);
        $this->actingAs($this->keeper);

        $this->get(route('absences.index', ['view' => 'year', 'year' => '2027']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state.view', 'year')
            ->where('state.year', '2027')
            ->where('members.0.group', $this->clergy)
            ->where('members.0.people', fn ($people): bool => array_column(is_array($people) ? $people : iterator_to_array($people), 'id') === [$this->bruno, $this->anna])
            ->has('absences', 1)
            ->where('entries', []));
        $this->get(route('absences.index', ['view' => 'year', 'year' => '2027', 'archived' => '1']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state.archived', true)
            ->has('members.0.people', 3));
        $this->get(route('absences.index', ['view' => 'year', 'year' => '2025']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('absences', []));
    }

    #[Requirement('FR-ABS-019')]
    #[Requirement('FR-ABS-020')]
    #[Requirement('FR-ABS-021')]
    #[Requirement('FR-ABS-030')]
    public function test_a_member_records_changes_and_withdraws_their_own_absence(): void
    {
        $this->actingAs($this->member);
        $this->get(route('absences.create', ['group' => $this->office]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('absences/AbsenceForm')
            ->where('group', $this->office)
            ->where('person', $this->anna)
            ->where('groups', fn ($groups): bool => array_column(is_array($groups) ? $groups : iterator_to_array($groups), 'id') === [$this->clergy, $this->office])
            // In a group the member does not keep, only their own person is offered.
            ->where('members.0.people', fn ($people): bool => array_column(is_array($people) ? $people : iterator_to_array($people), 'id') === [$this->anna])
            ->has('types', 7)
            ->where('limits', ['ranges' => 20]));

        $from = '/absences?month=2027-01&groups='.$this->office;
        $this->post(route('absences.store'), ['group' => $this->office, 'person' => $this->anna, 'type' => $this->leave, 'ranges' => [['first' => '2027-01-18', 'last' => '2027-01-22']], 'from' => $from])
            ->assertRedirect($from)->assertInertiaFlash('toast.message', __('absences.recorded'));
        $this->post(route('absences.store'), ['group' => $this->office, 'person' => $this->anna, 'type' => $this->leave, 'ranges' => [['first' => '2027-01-22', 'last' => '2027-01-18']]])
            ->assertSessionHasErrors(['ranges.0' => __('absences.problem.ends_before_start')]);
        $this->post(route('absences.store'), ['group' => $this->clergy, 'person' => $this->bruno, 'type' => $this->leave, 'ranges' => [['first' => '2027-01-18', 'last' => '2027-01-18']]])->assertForbidden();
        $this->post(route('absences.store'), ['group' => $this->office, 'person' => $this->anna, 'type' => $this->leave, 'ranges' => []])->assertSessionHasErrors('ranges');

        $id = $this->app->make(AbsenceBook::class)->between([$this->office], '2027-01-01', '2027-01-31', $this->member->id)[0]->id;
        $this->get(route('absences.edit', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('absence.ranges', [['2027-01-18', '2027-01-22']])
            ->where('absence.recordedAt', '2027-01-13 10:00:00')
            ->where('absence.recordedBy', fn ($name): bool => str_contains((string) $name, 'Anna')));
        $this->put(route('absences.update', $id), ['group' => $this->office, 'person' => $this->anna, 'type' => $this->illness, 'ranges' => [['first' => '2027-01-18', 'last' => '2027-01-19']]])
            ->assertRedirect(route('absences.index', ['groups' => (string) $this->office, 'month' => '2027-01']))->assertInertiaFlash('toast.message', __('absences.saved'));
        $this->delete(route('absences.destroy', $id), ['from' => $from])->assertRedirect($from)->assertInertiaFlash('toast.message', __('absences.withdrawn'));
        $this->delete(route('absences.destroy', $id))->assertNotFound();
        $this->get(route('absences.edit', 999999))->assertNotFound();
    }

    #[Requirement('FR-ABS-019')]
    #[Requirement('FR-ABS-024')]
    public function test_an_account_without_access_reads_and_keeps_nothing_by_any_route(): void
    {
        $brunos = $this->absence($this->bruno, $this->clergy, $this->illness, [['2027-01-12', '2027-01-12']], $this->keeper);
        $this->actingAs($this->stranger);

        $this->get(route('absences.index', ['groups' => (string) $this->clergy]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('offered', [])
            ->where('absences', [])
            ->where('mayRecord', false));
        $this->get(route('absences.create'))->assertForbidden();
        $this->get(route('absences.edit', $brunos))->assertNotFound();
        $this->put(route('absences.update', $brunos), ['group' => $this->clergy, 'person' => $this->bruno, 'type' => $this->leave, 'ranges' => [['first' => '2027-01-12', 'last' => '2027-01-12']]])->assertForbidden();
        $this->delete(route('absences.destroy', $brunos))->assertForbidden();

        // A member reads their own absence in the group, never another's.
        $this->actingAs($this->member);
        $this->get(route('absences.index', ['groups' => (string) $this->clergy]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('shown', [$this->clergy])
            ->where('absences', []));
        $this->get(route('absences.edit', $brunos))->assertNotFound();
    }

    private static function file(mixed $response): string
    {
        self::assertInstanceOf(BinaryFileResponse::class, $response);

        return (string) file_get_contents($response->getFile()->getPathname());
    }

    #[Requirement('FR-ABS-025')]
    #[Requirement('INT-EXP-018')]
    #[Requirement('INT-EXP-026')]
    public function test_the_absences_of_a_group_are_exported_for_a_month_or_a_year(): void
    {
        $this->absence($this->bruno, $this->clergy, $this->leave, [['2026-12-28', '2027-01-03'], ['2027-02-01', '2027-02-05']], $this->keeper);
        $this->absence($this->anna, $this->clergy, $this->illness, [['2027-01-12', '2027-01-12']], $this->member);
        $this->absence($this->anna, $this->office, $this->leave, [['2027-01-20', '2027-01-21']], $this->member);
        $this->actingAs($this->keeper);

        $response = $this->get(route('absences.file', ['group' => $this->clergy, 'month' => '2027-01', 'format' => 'csv']));
        $response->assertOk();
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('_2027-01_20270113-1100.csv', (string) $response->headers->get('Content-Disposition'));
        $lines = explode("\r\n", trim(self::file($response->baseResponse)));
        self::assertStringContainsString('2027-01-01', $lines[0]);
        self::assertStringContainsString('2027-01-31', $lines[0]);
        self::assertSame('Person,Absence type,From,To', $lines[1]);
        // Only the month: Bruno's leave from the year before is cut to January, his February leave is not in it.
        self::assertCount(4, $lines);
        self::assertMatchesRegularExpression('/^Anna Muster,'.preg_quote(__('absence_types.shipped.illness_or_accident'), '/').',1\/12\/27,1\/12\/27$/', $lines[2]);
        self::assertMatchesRegularExpression('/^Bruno Beispiel,'.preg_quote(__('absence_types.shipped.leave'), '/').',1\/1\/27,1\/3\/27$/', $lines[3]);
        self::assertStringNotContainsString('1/20/27', implode("\n", $lines), 'Another group is another file.');

        $year = $this->get(route('absences.file', ['group' => $this->clergy, 'year' => '2027', 'format' => 'pdf']));
        $year->assertOk();
        $text = implode("\n", array_merge(...self::pdfPages(self::file($year->baseResponse))));
        self::assertStringContainsString('2/1/27', $text);
        self::assertStringContainsString('Bruno Beispiel', $text);

        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'exports.created'), 1, 10)->records;
        self::assertSame([['absences', (string) $this->clergy, 'pdf'], ['absences', (string) $this->clergy, 'csv']], array_map(static fn ($record): array => [$record->subjectType, $record->subjectId, $record->after['format'] ?? null], $records));
    }

    #[Requirement('FR-ABS-025')]
    #[Requirement('INT-EXP-018')]
    public function test_the_export_holds_only_what_the_account_may_read_and_is_refused_for_another_group(): void
    {
        $this->absence($this->anna, $this->office, $this->leave, [['2027-01-20', '2027-01-21']], $this->member);
        $this->absence($this->bruno, $this->clergy, $this->leave, [['2027-01-11', '2027-01-15']], $this->keeper);

        $this->actingAs($this->stranger);
        $this->get(route('absences.file', ['group' => $this->clergy, 'month' => '2027-01', 'format' => 'pdf']))->assertForbidden();
        $this->get(route('absences.file', ['group' => 999999, 'month' => '2027-01', 'format' => 'pdf']))->assertForbidden();

        $this->actingAs($this->member);
        $lines = explode("\r\n", trim(self::file($this->get(route('absences.file', ['group' => $this->office, 'month' => '2027-01', 'format' => 'csv']))->baseResponse)));
        self::assertCount(3, $lines);
        self::assertStringStartsWith('Anna Muster,', $lines[2]);
        $this->get(route('absences.file', ['group' => $this->office, 'format' => 'csv']))->assertSessionHasErrors(['month', 'year']);
        $this->get(route('absences.file', ['group' => $this->office, 'month' => '2027-01', 'format' => 'xlsx']))->assertSessionHasErrors('format');
    }
}
