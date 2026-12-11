<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Application;

use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Lists\Contracts\BuiltInList;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Metrics\Contracts\BookingFigure;
use App\Modules\Metrics\Contracts\Dashboard;
use App\Modules\Metrics\Contracts\DashboardFigures;
use App\Modules\Metrics\Contracts\Trends;
use App\Modules\Metrics\Contracts\UpcomingFigure;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\DirectoryQuery;
use App\Modules\People\Contracts\StaffGroup;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeZone;

/**
 * The key figures of the moment for one account (ADR-0108): what waits for them, what comes, what
 * they saved, what is published and who is there. Every figure counts only what the account may
 * already see.
 */
final readonly class Figures implements Dashboard
{
    /** The days the upcoming figures cover. */
    private const array DAYS = [7, 30];

    public function __construct(
        private Notices $notices,
        private Approvals $approvals,
        private ListEvaluation $evaluation,
        private SavedLists $lists,
        private Permissions $permissions,
        private NewsPosts $posts,
        private Directory $directory,
        private Absences $absences,
        private BookingTrends $trends,
        private Clock $clock,
        private Regional $regional,
    ) {}

    public function figures(ListReader $reader): DashboardFigures
    {
        $lists = $this->current($reader);
        $own = $this->own($lists);
        $posts = $this->permissions->allows($reader->account, Permission::ManageNews) ? $this->posts->all() : null;

        return new DashboardFigures(
            $this->notices->unread($reader->account),
            $this->approvals($reader),
            $this->today($reader),
            $this->upcoming($reader),
            $own,
            $own?->definition === null ? null : $this->evaluation->count($own->definition, new ListView($reader->person)),
            count($lists),
            $this->posts($posts, PostState::Published),
            $this->posts($posts, PostState::Draft),
            $this->directory->page(new DirectoryQuery(size: 1), $reader->account)->total,
            $this->absent($reader),
        );
    }

    public function trends(ListReader $reader): Trends
    {
        return $this->trends->trends($reader);
    }

    /**
     * The lists the account may see that are not filed away.
     *
     * @return list<SavedList>
     */
    private function current(ListReader $reader): array
    {
        return array_values(array_filter($this->lists->visible($reader), static fn (SavedList $list): bool => ! $list->archived));
    }

    /**
     * The built-in list of the account's own bookings, or null when the account does not see it.
     *
     * @param  list<SavedList>  $lists
     */
    private function own(array $lists): ?SavedList
    {
        foreach ($lists as $list) {
            if ($list->builtIn === BuiltInList::MyBookings && $list->definition !== null) {
                return $list;
            }
        }

        return null;
    }

    /** The bookings that wait for a decision of the account; null when it may decide on none. */
    private function approvals(ListReader $reader): ?int
    {
        if (! $this->approvals->mayApprove($reader->account)) {
            return null;
        }

        return count($this->approvals->queue($reader->account));
    }

    /** The bookings that take place today. */
    private function today(ListReader $reader): BookingFigure
    {
        $definition = new ListDefinition(BookingKind::cases(), [
            new ListCriterion('end', Operator::After, ['today-1']),
            new ListCriterion('start', Operator::Before, ['today+1']),
        ]);

        return $this->figure($definition, $reader);
    }

    /**
     * The bookings of every kind that start in the coming days, with the change against the days
     * of the same length before them.
     *
     * @return list<UpcomingFigure>
     */
    private function upcoming(ListReader $reader): array
    {
        $figures = [];
        foreach (self::DAYS as $days) {
            $starting = new ListDefinition(BookingKind::cases(), [
                new ListCriterion('start', Operator::After, ['today-1']),
                new ListCriterion('start', Operator::Before, ['today+'.$days]),
                // A cancelled event does not come (ADR-0108).
                new ListCriterion('status', Operator::IsNoneOf, [EventStatus::Cancelled->value]),
            ]);
            $before = new ListDefinition(BookingKind::cases(), [
                new ListCriterion('start', Operator::After, ['today-'.($days + 1)]),
                new ListCriterion('start', Operator::Before, ['today']),
                new ListCriterion('status', Operator::IsNoneOf, [EventStatus::Cancelled->value]),
            ]);
            $count = $this->evaluation->count($starting, new ListView($reader->person));
            $figures[] = new UpcomingFigure($days, new BookingFigure($starting, $count), $count - $this->evaluation->count($before, new ListView($reader->person)));
        }

        return $figures;
    }

    /** The bookings a definition finds for the account. */
    private function figure(ListDefinition $definition, ListReader $reader): BookingFigure
    {
        return new BookingFigure($definition, $this->evaluation->count($definition, new ListView($reader->person)));
    }

    /**
     * The number of the posts in a state; null for an account that may not manage the news.
     *
     * @param  ?list<NewsPost>  $posts
     */
    private function posts(?array $posts, PostState $state): ?int
    {
        return $posts === null ? null : count(array_filter($posts, static fn (NewsPost $post): bool => $post->state === $state));
    }

    /** The persons absent today of the groups the account may read; null without such a group. */
    private function absent(ListReader $reader): ?int
    {
        $groups = array_map(static fn (StaffGroup $group): int => $group->id, $this->absences->groups($reader->account));
        if ($groups === []) {
            return null;
        }
        $today = $this->day();
        $persons = [];
        foreach ($this->absences->during($groups, $today, $today, $reader->account) as $entry) {
            $persons[$entry->person] = true;
        }

        return count($persons);
    }

    /** The local day of the tenant now, YYYY-MM-DD. */
    private function day(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone($this->regional->current()->timeZone))->format('Y-m-d');
    }
}
