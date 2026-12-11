<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Metrics;

use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\Lists\Contracts\BuiltInList;
use App\Modules\Lists\Contracts\CalendarWeeks;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Metrics\Application\BookingTrends;
use App\Modules\Metrics\Application\Figures;
use App\Modules\Metrics\Contracts\BookingFigure;
use App\Modules\Metrics\Contracts\BookingWeek;
use App\Modules\Metrics\Contracts\DashboardFigures;
use App\Modules\Metrics\Contracts\Trends;
use App\Modules\Metrics\Contracts\UpcomingFigure;
use App\Modules\Metrics\Domain\Buckets;
use App\Modules\People\Contracts\AbsenceEntry;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\DirectoryPage;
use App\Modules\People\Contracts\DirectoryQuery;
use App\Modules\People\Contracts\StaffGroup;
use App\Modules\Scheduling\Contracts\ApprovalQueueEntry;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Localisation\Regional;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The key figures of the moment for one account (ADR-0108): what waits for them, what comes, what
 * they saved, what is published and who is there. The tenant lives in Europe/Zurich.
 */
#[CoversClass(Figures::class)]
#[UsesClass(BookingTrends::class)]
#[UsesClass(BookingFigure::class)]
#[UsesClass(UpcomingFigure::class)]
#[UsesClass(ListDefinition::class)]
#[UsesClass(ListCriterion::class)]
#[UsesClass(ListView::class)]
#[UsesClass(SavedList::class)]
#[UsesClass(StaffGroup::class)]
#[UsesClass(AbsenceEntry::class)]
#[UsesClass(NewsPost::class)]
#[UsesClass(PostMoment::class)]
#[UsesClass(RegionalPreferences::class)]
#[UsesClass(FrozenClock::class)]
#[UsesClass(CalendarWeeks::class)]
#[UsesClass(ListColumn::class)]
#[UsesClass(ListReader::class)]
#[UsesClass(ListSort::class)]
#[UsesClass(BookingWeek::class)]
#[UsesClass(DashboardFigures::class)]
#[UsesClass(Trends::class)]
#[UsesClass(Buckets::class)]
#[UsesClass(DirectoryPage::class)]
#[UsesClass(DirectoryQuery::class)]
#[UsesClass(ApprovalQueueEntry::class)]
#[UsesClass(Booking::class)]
final class FiguresTest extends TestCase
{
    /** @var list<string> what the evaluation was asked */
    private array $asked = [];

    private int $notices = 3;

    private bool $mayApprove = true;

    /** @var list<SavedList> */
    private array $lists = [];

    private bool $mayManageNews = false;

    /** @var list<NewsPost> */
    private array $posts = [];

    /** @var list<StaffGroup> */
    private array $groups = [];

    /** @var list<AbsenceEntry> */
    private array $absences = [];

    private int $people = 4;

    /** @var array<string, int> the counts of the evaluation, by the call */
    private array $counts = [];

    public function test_the_figures_count_what_the_account_may_know(): void
    {
        $this->lists = [$this->list(1, BuiltInList::MyBookings), $this->list(2, BuiltInList::CurrentEvents)];
        $this->counts = [
            self::call($this->definition('end after today-1', 'start before today+1'), new ListView(21)) => 2,
            self::call($this->definition('start after today-1', 'start before today+7', 'status is_none_of cancelled'), new ListView(21)) => 5,
            self::call($this->definition('start after today-8', 'start before today', 'status is_none_of cancelled'), new ListView(21)) => 2,
            self::call($this->definition('start after today-1', 'start before today+30', 'status is_none_of cancelled'), new ListView(21)) => 6,
            self::call($this->definition('start after today-31', 'start before today', 'status is_none_of cancelled'), new ListView(21)) => 1,
            self::call(new ListDefinition([BookingKind::Event]), new ListView(21)) => 1,
        ];

        $figures = $this->figures()->figures(new ListReader(5, 21, false));

        self::assertSame(3, $figures->notices);
        self::assertSame(1, $figures->approvals);
        self::assertSame(2, $figures->today->count);
        self::assertSame(5, $figures->upcoming[0]->starting->count);
        // The change against the days of the same length before them.
        self::assertSame(3, $figures->upcoming[0]->change);
        self::assertSame(6, $figures->upcoming[1]->starting->count);
        self::assertSame(5, $figures->upcoming[1]->change);
        self::assertSame(1, $figures->ownBookings);
        self::assertSame(2, $figures->lists);
        self::assertSame(4, $figures->people);
    }

    public function test_the_figures_are_counted_with_the_criteria_of_the_lists(): void
    {
        $this->figures()->figures(new ListReader(5, 21, false));

        self::assertSame([
            self::call($this->definition('end after today-1', 'start before today+1'), new ListView(21)),
            self::call($this->definition('start after today-1', 'start before today+7', 'status is_none_of cancelled'), new ListView(21)),
            self::call($this->definition('start after today-8', 'start before today', 'status is_none_of cancelled'), new ListView(21)),
            self::call($this->definition('start after today-1', 'start before today+30', 'status is_none_of cancelled'), new ListView(21)),
            self::call($this->definition('start after today-31', 'start before today', 'status is_none_of cancelled'), new ListView(21)),
        ], $this->asked);
    }

    public function test_a_figure_the_account_may_not_see_is_left_out(): void
    {
        $this->mayApprove = false;
        $this->mayManageNews = false;
        $this->groups = [];

        $figures = $this->figures()->figures(new ListReader(5, 21, false));

        self::assertNull($figures->approvals);
        self::assertNull($figures->postsVisible);
        self::assertNull($figures->postsDrafts);
        self::assertNull($figures->absent);
    }

    public function test_the_figures_of_the_posts_count_the_posts_of_their_state(): void
    {
        $this->mayManageNews = true;
        $this->posts = [$this->post(1, PostState::Published), $this->post(2, PostState::Draft), $this->post(3, PostState::Published)];

        $figures = $this->figures()->figures(new ListReader(5, 21, false));

        self::assertSame(2, $figures->postsVisible);
        self::assertSame(1, $figures->postsDrafts);
    }

    public function test_the_lists_of_the_account_count_the_visible_ones_that_are_not_archived(): void
    {
        $this->lists = [$this->list(1, BuiltInList::CurrentEvents), $this->list(2, null, archived: true)];

        $figures = $this->figures()->figures(new ListReader(5, 21, false));

        self::assertSame(1, $figures->lists);
    }

    public function test_the_bookings_of_the_account_come_from_the_built_in_list_of_them(): void
    {
        $this->lists = [$this->list(1, BuiltInList::CurrentEvents)];

        $figures = $this->figures()->figures(new ListReader(5, 21, false));

        self::assertNull($figures->ownList);
        self::assertNull($figures->ownBookings);
    }

    public function test_the_absences_count_every_person_once(): void
    {
        $this->groups = [new StaffGroup(1, 'Musik')];
        $this->absences = [
            new AbsenceEntry(1, 1, 21, 'Anna', 'Urlaub', '2026-12-10', '2026-12-10'),
            new AbsenceEntry(2, 1, 21, 'Anna', 'Krankheit', '2026-12-10', '2026-12-11'),
            new AbsenceEntry(3, 1, 22, 'Beat', 'Urlaub', '2026-12-10', '2026-12-10'),
        ];

        $figures = $this->figures()->figures(new ListReader(5, 21, false));

        self::assertSame(2, $figures->absent);
    }

    public function test_the_trends_come_from_the_trends_of_the_bookings(): void
    {
        $trends = $this->figures()->trends(new ListReader(5, 21, false));

        // The weeks around the current one, the days of the week and the rooms of the month.
        self::assertCount(25, $trends->weeks);
        self::assertCount(7, $trends->weekdays);
        self::assertSame([], $trends->rooms);
    }

    /**
     * The figures of the moment, with the stubs of the modules they count in.
     */
    private function figures(): Figures
    {
        $notices = self::createStub(Notices::class);
        $notices->method('unread')->willReturn($this->notices);

        $approvals = self::createStub(Approvals::class);
        $approvals->method('mayApprove')->willReturn($this->mayApprove);
        $approvals->method('queue')->willReturn($this->mayApprove ? [new ApprovalQueueEntry($this->booking(), [], [])] : []);

        $evaluation = self::createStub(ListEvaluation::class);
        $evaluation->method('count')->willReturnCallback(function (ListDefinition $definition, ?ListView $view = null): int {
            $call = self::call($definition, $view);
            $this->asked[] = $call;

            return $this->counts[$call] ?? 0;
        });

        $lists = self::createStub(SavedLists::class);
        $lists->method('visible')->willReturn($this->lists);

        $permissions = self::createStub(Permissions::class);
        $permissions->method('allows')->willReturn($this->mayManageNews);

        $posts = self::createStub(NewsPosts::class);
        $posts->method('all')->willReturn($this->posts);

        $directory = self::createStub(Directory::class);
        $directory->method('page')->willReturn(new DirectoryPage([], $this->people, 1, 1));

        $absences = self::createStub(Absences::class);
        $absences->method('groups')->willReturn($this->groups);
        $absences->method('during')->willReturn($this->absences);

        $trends = new BookingTrends(self::createStub(ListEvaluation::class), new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')), self::regional());

        return new Figures(
            $notices,
            $approvals,
            $evaluation,
            $lists,
            $permissions,
            $posts,
            $directory,
            $absences,
            $trends,
            new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')),
            self::regional(),
        );
    }

    private static function regional(): Regional
    {
        return new class implements Regional
        {
            public function current(): RegionalPreferences
            {
                return new RegionalPreferences(['en'], 'CH', 'Europe/Zurich', 'dmy', 1);
            }
        };
    }

    /**
     * A definition of every kind with the criteria of a figure, as the figures write them.
     */
    private function definition(string ...$criteria): ListDefinition
    {
        $rows = [];
        foreach ($criteria as $criterion) {
            $parts = explode(' ', $criterion);
            $rows[] = new ListCriterion($parts[0], Operator::from($parts[1]), [$parts[2]]);
        }

        return new ListDefinition(BookingKind::cases(), $rows);
    }

    /**
     * The call the figures make, as it is written down.
     */
    private static function call(ListDefinition $definition, ?ListView $view): string
    {
        $kinds = implode(',', array_map(static fn (BookingKind $kind): string => $kind->value, $definition->kinds));
        $criteria = array_map(static fn (ListCriterion $criterion): string => $criterion->attribute.' '.$criterion->operator->value.' '.implode(',', $criterion->values), $definition->criteria);

        return $kinds.' | '.implode(' | ', $criteria).' | reader '.($view?->reader ?? 'none');
    }

    /**
     * A saved list of the account.
     */
    private function list(int $id, ?BuiltInList $builtIn, bool $archived = false): SavedList
    {
        return new SavedList(
            $id,
            $builtIn,
            null,
            null,
            null,
            null,
            ListVisibility::AllUsers,
            null,
            $builtIn === BuiltInList::MyBookings ? new ListDefinition([BookingKind::Event]) : null,
            false,
            $archived,
            new DateTimeImmutable('2026-11-01 08:00:00'),
            false,
        );
    }

    /**
     * A news post of the tenant in a state.
     */
    private function post(int $id, PostState $state): NewsPost
    {
        return new NewsPost(
            $id,
            'Pfarreifest',
            'Alle sind eingeladen.',
            null,
            null,
            new PostMoment('2026-12-01', null),
            null,
            new DateTimeImmutable('2026-12-01 00:00:00'),
            new DateTimeImmutable('2026-12-31 23:59:59'),
            PostStatus::Finished,
            $state,
            null,
            [],
            5,
            new DateTimeImmutable('2026-11-01 08:00:00'),
            5,
            new DateTimeImmutable('2026-11-01 08:00:00'),
        );
    }

    /**
     * A booking of the tenant.
     */
    private function booking(): Booking
    {
        return new Booking(
            id: 1,
            kind: BookingKind::Event,
            title: 'Gottesdienst',
            startsAt: new DateTimeImmutable('2026-12-10 08:00:00'),
            endsAt: new DateTimeImmutable('2026-12-10 10:00:00'),
            shortTitle: null,
            topic: null,
            description: null,
            internalRemarks: null,
            status: EventStatus::Confirmed,
            organizer: 21,
            contactInternalOnly: false,
            rentalStatus: null,
            externalPartyName: '',
            externalPartyContact: '',
            blockReason: null,
            blockNote: '',
            parishes: [],
            rooms: [],
            equipment: [],
            createdBy: 5,
            createdAt: new DateTimeImmutable('2026-11-01 08:00:00'),
            lastChangedBy: 5,
            lastChangedAt: new DateTimeImmutable('2026-11-01 08:00:00'),
        );
    }
}
