<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\BlockRefusal;
use App\Modules\Communication\Contracts\EventLink;
use App\Modules\Communication\Contracts\EventTiming;
use App\Modules\Communication\Contracts\HomePage;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostFile;
use App\Modules\Communication\Contracts\PostImage;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\Communication\Domain\EventPeriods;
use App\Modules\Communication\Domain\HomeArrangement;
use App\Modules\Communication\Domain\PostPeriods;
use App\Modules\Communication\Domain\PostRules;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\Regional;
use App\Platform\Publication\PublicationVersion;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Publication\WebsiteNotices;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/**
 * The news posts of the tenant (ADR-0099 items 1 to 4, 7, 8, 12 and 14). A bound of the period is
 * stored as the editor gave it and as the instant it stands for in the tenant's zone; the state of
 * a post is answered from those instants and the clock whenever a post is read, so the scheduled
 * archiving only catches the stored status up. Every change is audited (`posts.*`). The content blocks
 * are saved with the post by PostBlocks (items 9 to 11).
 */
final readonly class PostTable implements NewsPosts
{
    public const string TABLE = 'news_posts';

    private const string AREAS = 'news_post_areas';

    public const string SLOTS = 'publishing.home_slots';

    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private TenantSettings $settings,
        private Regional $regional,
        private BookingCatalogs $catalogs,
        private PostImages $images,
        private PostArchiving $archiving,
        private PostBlocks $blocks,
        private EventPosts $events,
        private PublicationVersion $version,
        private WebsiteNotices $notices,
    ) {}

    public function all(): array
    {
        return $this->read($this->db()->table(self::TABLE)->orderByDesc('starts_at')->orderByDesc('id'));
    }

    public function find(int $post): ?NewsPost
    {
        $found = $this->read($this->db()->table(self::TABLE)->where('id', $post))[0] ?? null;

        return $found === null ? null : new NewsPost(
            $found->id, $found->title, $found->lead, $found->author, $found->image, $found->start, $found->end, $found->startsAt, $found->endsAt,
            $found->status, $found->state, $found->fixedPosition, $found->areas, $found->createdBy, $found->createdAt, $found->changedBy, $found->changedAt,
            $this->blocks->of($post),
            $found->event,
        );
    }

    public function add(PostDraft $draft, int $account): int|PostProblem|BlockRefusal
    {
        return $this->insert($draft, $account, null);
    }

    public function addEventPost(int $booking, PostDraft $draft, int $account): int|PostProblem|BlockRefusal
    {
        $found = $this->events->booking($booking);
        if ($found === null) {
            return PostProblem::BookingNotFound;
        }

        return $this->events->postOf($booking) !== null ? PostProblem::EventPostExists : $this->insert($draft, $account, $found);
    }

    public function eventPostOf(int $booking): ?int
    {
        return $this->events->postOf($booking);
    }

    public function eventStandIns(int $booking): ?array
    {
        $found = $this->events->booking($booking);

        return $found === null ? null : ['title' => $found->title, 'lead' => EventPeriods::lead($found->description)];
    }

    /** Moves the period of the booking's event post after the booking moved (FR-PUB-039); no editor, no notice. */
    public function followBooking(int $booking): void
    {
        $post = $this->events->postOf($booking);
        if ($post !== null) {
            $this->rederive($post);
            $this->version->raise();
            $this->announce($post, onlyFinished: true);
        }
    }

    private function insert(PostDraft $draft, int $account, ?Booking $booking): int|PostProblem|BlockRefusal
    {
        $values = $this->checked($draft, $draft->image !== null, $booking, null);
        if ($values instanceof PostProblem) {
            return $values;
        }
        $plan = $this->blocks->prepare(null, $draft->blocks ?? [], $draft->rawHtmlAllowed, $account);
        if (! is_array($plan)) {
            return $plan;
        }
        $image = null;
        if ($draft->image !== null) {
            $image = $this->images->store($draft->image, $account);
            if ($image instanceof PostProblem) {
                $this->blocks->discard($plan['stored']);

                return $image;
            }
        }
        $now = $this->clock->now();
        $id = $this->db()->transaction(function () use ($values, $draft, $image, $account, $now, $plan, $booking): int {
            $id = $this->db()->table(self::TABLE)->insertGetId($values + [
                'image_file_id' => $image,
                'status' => PostStatus::Draft->value,
                'created_by' => $account,
                'created_at' => $now,
                'last_changed_by' => $account,
                'last_changed_at' => $now,
            ]);
            $this->saveAreas($id, $draft->areas);
            $this->blocks->write($id, $plan, $account);
            if ($booking !== null && $draft->timing !== null) {
                $this->events->link($id, $booking->id, $draft->timing);
            }

            return $id;
        });
        $this->audit->record('posts.added', 'news_post', $id, null, self::summary($values + ['image_file_id' => $image, 'status' => PostStatus::Draft->value], $draft->areas) + ['blocks' => $this->blocks->types($id)] + ($booking === null ? [] : ['booking' => $booking->id]));
        $this->version->raise();

        return $id;
    }

    public function change(int $post, PostDraft $draft, int $account): PostProblem|BlockRefusal|null
    {
        $row = $this->row($post);
        if ($row === null) {
            return PostProblem::NotFound;
        }
        $stored = is_numeric($row['image_file_id'] ?? null) ? (int) $row['image_file_id'] : null;
        $keeps = $draft->image === null && $draft->keepImage && $stored !== null;
        $link = $this->events->of($post);
        $booking = $link === null ? null : $this->events->booking($link['booking']);
        if ($link !== null && $booking === null) {
            return PostProblem::BookingNotFound;
        }
        $timing = $link === null ? null : $draft->timing ?? $link['timing'];
        $values = $this->checked($timing === null ? $draft : self::timed($draft, $timing), $draft->image !== null || $keeps, $booking, $link['firstFinished'] ?? null);
        if ($values instanceof PostProblem) {
            return $values;
        }
        $plan = $draft->blocks === null ? null : $this->blocks->prepare($post, $draft->blocks, $draft->rawHtmlAllowed, $account);
        if ($plan !== null && ! is_array($plan)) {
            return $plan;
        }
        $image = $keeps ? $stored : null;
        if ($draft->image !== null) {
            $image = $this->images->store($draft->image, $account);
            if ($image instanceof PostProblem) {
                $this->blocks->discard($plan['stored'] ?? []);

                return $image;
            }
        }
        $before = self::summary($row, $this->areasOf($post)) + ['blocks' => $this->blocks->types($post)];
        $this->db()->transaction(function () use ($post, $values, $draft, $image, $account, $plan, $timing): void {
            $this->db()->table(self::TABLE)->where('id', $post)->update($values + [
                'image_file_id' => $image,
                'last_changed_by' => $account,
                'last_changed_at' => $this->clock->now(),
            ]);
            $this->db()->table(self::AREAS)->where('news_post_id', $post)->delete();
            $this->saveAreas($post, $draft->areas);
            if ($plan !== null) {
                $this->blocks->write($post, $plan, $account);
            }
            if ($timing !== null) {
                $this->events->retime($post, $timing);
            }
        });
        if ($stored !== null && $stored !== $image) {
            $this->images->delete($stored);
        }
        $this->blocks->discard($plan['obsolete'] ?? []);
        $this->audit->record('posts.changed', 'news_post', $post, $before, self::summary($values + ['image_file_id' => $image, 'status' => $row['status']], $draft->areas) + ['blocks' => $this->blocks->types($post)]);
        $this->version->raise();
        // Saving a draft sends nothing (FR-PUB-060 criterion 3).
        $this->announce($post, onlyFinished: true);

        return null;
    }

    public function setStatus(int $post, PostStatus $status, int $account): ?PostProblem
    {
        $current = $this->find($post);
        if ($current === null || $status === PostStatus::Archived) {
            return PostProblem::NotFound;
        }
        if ($status === PostStatus::Finished && $current->endsAt <= $this->clock->now()) {
            return PostProblem::PeriodEnded;
        }
        if ($current->status !== $status) {
            $this->db()->table(self::TABLE)->where('id', $post)->update(['status' => $status->value, 'last_changed_by' => $account, 'last_changed_at' => $this->clock->now()]);
            // An immediate event post starts the first time it is finished (FR-PUB-036 criterion 1).
            if ($status === PostStatus::Finished && $this->events->finished($post, $this->clock->now())) {
                $this->rederive($post);
            }
            $this->audit->record('posts.status', 'news_post', $post, ['status' => $current->status->value], ['status' => $status->value]);
            $this->version->raise();
            $this->announce($post, onlyFinished: false);
        }

        return null;
    }

    public function duplicate(int $post, int $account): ?int
    {
        $row = $this->row($post);
        if ($row === null) {
            return null;
        }
        // A duplicate of an event post is an ordinary post with the title and lead it showed (FR-PUB-040).
        $original = $this->find($post);
        $image = is_numeric($row['image_file_id'] ?? null) ? $this->images->copy((int) $row['image_file_id'], $account) : null;
        $now = $this->clock->now();
        $areas = $this->areasOf($post);
        $copy = $this->db()->transaction(function () use ($post, $row, $image, $account, $now, $areas, $original): int {
            $values = ['title' => $original->title ?? '', 'lead' => $original->lead ?? ''] + array_diff_key($row, array_flip(['id']));
            $id = $this->db()->table(self::TABLE)->insertGetId([
                'image_file_id' => $image,
                'status' => PostStatus::Draft->value,
                'created_by' => $account,
                'created_at' => $now,
                'last_changed_by' => $account,
                'last_changed_at' => $now,
            ] + $values);
            $this->saveAreas($id, $areas);
            $this->blocks->copy($post, $id, $account);

            return $id;
        });
        $this->audit->record('posts.duplicated', 'news_post', $copy, null, ['source' => $post]);

        return $copy;
    }

    public function remove(int $post, int $account): bool
    {
        $row = $this->row($post);
        if ($row === null) {
            return false;
        }
        $before = self::summary($row, $this->areasOf($post)) + ['blocks' => $this->blocks->types($post)];
        $files = $this->blocks->files($post);
        $this->db()->table(self::TABLE)->where('id', $post)->delete();
        if (is_numeric($row['image_file_id'] ?? null)) {
            $this->images->delete((int) $row['image_file_id']);
        }
        $this->blocks->discard($files);
        $this->audit->record('posts.removed', 'news_post', $post, $before);
        $this->version->raise();
        $this->notices->changed(PublicIdentifiers::POST, $post, false);

        return true;
    }

    public function image(int $post): ?PostFile
    {
        $file = $this->db()->table(self::TABLE)->where('id', $post)->value('image_file_id');

        return is_numeric($file) ? $this->images->read((int) $file) : null;
    }

    public function file(int $post, int $file): ?PostFile
    {
        return in_array($file, $this->blocks->files($post), true) ? $this->images->read($file) : null;
    }

    public function scaled(int $post, int $file, int $width): ?PostFile
    {
        $image = $this->db()->table(self::TABLE)->where('id', $post)->value('image_file_id');
        $own = (is_numeric($image) && (int) $image === $file) || in_array($file, $this->blocks->files($post), true);

        return $own && in_array($width, self::IMAGE_WIDTHS, true) ? $this->images->scaled($file, $width) : null;
    }

    public function archiveEnded(): int
    {
        return $this->archiving->archive();
    }

    public function home(): HomePage
    {
        $now = $this->clock->now()->format(self::FORMAT);
        $published = $this->read($this->db()->table(self::TABLE)->where('status', PostStatus::Finished->value)->where('starts_at', '<=', $now)->where('ends_at', '>', $now));
        $byId = [];
        foreach ($published as $post) {
            $byId[$post->id] = $post;
        }
        $count = $this->slotCount();
        $arranged = HomeArrangement::arrange(array_map(static fn (NewsPost $post): array => ['id' => $post->id, 'position' => $post->fixedPosition, 'start' => $post->startsAt->getTimestamp()], $published), $count);

        return new HomePage(
            array_map(static fn (int $id): NewsPost => $byId[$id], $arranged['slots']),
            array_map(static fn (int $id): NewsPost => $byId[$id], $arranged['overview']),
            $count,
        );
    }

    public function slotCount(): int
    {
        $stored = $this->settings->get(self::SLOTS);
        $count = is_numeric($stored) ? (int) $stored : self::DEFAULT_SLOTS;

        return $count >= self::MIN_SLOTS && $count <= self::MAX_SLOTS ? $count : self::DEFAULT_SLOTS;
    }

    public function setSlotCount(int $count): array
    {
        $holding = array_values(array_filter(
            $this->read($this->db()->table(self::TABLE)->where('fixed_position', '>', $count)->orderBy('fixed_position')->orderBy('id')),
            static fn (NewsPost $post): bool => $post->state !== PostState::Archived,
        ));
        if ($holding === [] && $count >= self::MIN_SLOTS && $count <= self::MAX_SLOTS) {
            $this->settings->put(self::SLOTS, (string) $count);
            $this->version->raise();
        }

        return $holding;
    }

    /**
     * The values of the post's own columns, or the first problem.
     *
     * @return array<string, mixed>|PostProblem
     */
    private function checked(PostDraft $draft, bool $hasImage, ?Booking $booking, ?DateTimeImmutable $firstFinished): array|PostProblem
    {
        $zone = $this->zone();
        $start = $draft->start;
        $end = $draft->end;
        $period = null;
        if ($booking !== null) {
            // The period of an event post comes from its modes and its booking (ADR-0099 item 13).
            $period = $draft->timing === null ? PostProblem::StartMissing : $this->events->period($draft->timing, $booking, $firstFinished, $zone);
            if ($period instanceof PostProblem) {
                return $period;
            }
        }
        $ordered = $period !== null || PostPeriods::ordered($start->date, $start->time, $end?->date, $end?->time, $zone);
        $clean = PostRules::clean($draft->title, $draft->lead, $draft->author, $draft->imageCredit, $hasImage, $ordered, $draft->fixedPosition, $this->slotCount(), $booking !== null);
        if (is_string($clean)) {
            return PostProblem::from($clean);
        }
        $areas = [];
        foreach ($this->catalogs->entries(CatalogKind::PublicationArea) as $entry) {
            $areas[$entry->id] = $entry->active;
        }
        foreach ($draft->areas as $area) {
            if (! isset($areas[$area])) {
                return PostProblem::UnknownArea;
            }
            if (! $areas[$area]) {
                return PostProblem::InactiveArea;
            }
        }

        return [
            'title' => $clean['title'],
            'lead' => $clean['lead'],
            'author' => $clean['author'],
            'image_credit' => $clean['credit'],
            'fixed_position' => $draft->fixedPosition,
        ] + ($period ?? [
            'start_date' => $start->date,
            'start_time' => $start->time,
            'end_date' => $end?->date,
            'end_time' => $end?->time,
            'starts_at' => PostPeriods::starts($start->date, $start->time, $zone)->format(self::FORMAT),
            'ends_at' => PostPeriods::ends($start->date, $start->time, $end?->date, $end?->time, $zone)->format(self::FORMAT),
        ]);
    }

    /** The draft with the timing of an event post. */
    private static function timed(PostDraft $draft, EventTiming $timing): PostDraft
    {
        return new PostDraft($draft->title, $draft->lead, $draft->author, $draft->start, $draft->end, $draft->fixedPosition, $draft->areas, $draft->image, $draft->keepImage, $draft->imageCredit, $draft->blocks, $draft->rawHtmlAllowed, $timing);
    }

    /** Derives the period of an event post again from its modes and its booking, as the system, not an editor. */
    /** A change notice to the website: for a finished post, or for one leaving publication that the website may know (ADR-0100 item 12). */
    private function announce(int $post, bool $onlyFinished): void
    {
        $finished = $this->db()->table(self::TABLE)->where('id', $post)->value('status') === PostStatus::Finished->value;
        if ($finished || ! $onlyFinished) {
            $this->notices->changed(PublicIdentifiers::POST, $post, $finished);
        }
    }

    private function rederive(int $post): void
    {
        $link = $this->events->of($post);
        $booking = $link === null ? null : $this->events->booking($link['booking']);
        if ($link === null || $booking === null) {
            return;
        }
        $period = $this->events->period($link['timing'], $booking, $link['firstFinished'], $this->zone(), true);
        if (is_array($period)) {
            $this->db()->table(self::TABLE)->where('id', $post)->update($period);
        }
    }

    /** @param list<int> $areas */
    private function saveAreas(int $post, array $areas): void
    {
        $rows = array_map(static fn (int $area): array => ['news_post_id' => $post, 'publication_area_id' => $area], array_values(array_unique($areas)));
        if ($rows !== []) {
            $this->db()->table(self::AREAS)->insert($rows);
        }
    }

    /** @return list<int> */
    private function areasOf(int $post): array
    {
        $areas = [];
        foreach ($this->db()->table(self::AREAS)->where('news_post_id', $post)->orderBy('publication_area_id')->pluck('publication_area_id') as $area) {
            $areas[] = self::int($area);
        }

        return $areas;
    }

    /**
     * What the audit trail keeps of a post: its values without the long text.
     *
     * @param  array<string, mixed>  $values
     * @param  list<int>  $areas
     * @return array<string, mixed>
     */
    private static function summary(array $values, array $areas): array
    {
        $kept = array_intersect_key($values, array_flip(['title', 'author', 'image_file_id', 'image_credit', 'start_date', 'start_time', 'end_date', 'end_time', 'status', 'fixed_position']));
        sort($areas);

        return $kept + ['areas' => array_values(array_unique($areas))];
    }

    /** @return array<string, mixed>|null */
    private function row(int $post): ?array
    {
        $row = $this->db()->table(self::TABLE)->where('id', $post)->first();

        return $row === null ? null : self::values($row);
    }

    /** @return list<NewsPost> */
    private function read(Builder $query): array
    {
        $rows = $query->get()->all();
        $ids = array_map(static fn (object $row): mixed => $row->id ?? null, $rows);
        $areas = [];
        foreach ($this->db()->table(self::AREAS)->whereIn('news_post_id', $ids)->orderBy('publication_area_id')->get() as $link) {
            $areas[self::int($link->news_post_id ?? null)][] = self::int($link->publication_area_id ?? null);
        }
        $now = $this->clock->now();
        $texts = [];
        foreach ($rows as $row) {
            $texts[self::int($row->id ?? null)] = ['title' => self::text($row->title ?? null), 'lead' => self::text($row->lead ?? null)];
        }
        $events = $this->events->resolve($texts);

        return array_values(array_map(fn (object $row): NewsPost => $this->hydrate(self::values($row), $areas, $now, $events[self::int($row->id ?? null)] ?? null), $rows));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, list<int>>  $areas
     * @param  array{link: EventLink, title: string, lead: string}|null  $event
     */
    private function hydrate(array $row, array $areas, DateTimeImmutable $now, ?array $event): NewsPost
    {
        $id = self::int($row['id']);
        $status = PostStatus::from(self::text($row['status']));
        $startsAt = self::instant($row['starts_at']);
        $endsAt = self::instant($row['ends_at']);
        $file = is_numeric($row['image_file_id'] ?? null) ? (int) $row['image_file_id'] : null;
        $size = $file === null ? null : $this->images->size($file);

        return new NewsPost(
            $id,
            $event['title'] ?? self::text($row['title']),
            $event['lead'] ?? self::text($row['lead']),
            is_string($row['author'] ?? null) ? $row['author'] : null,
            $file === null || $size === null ? null : new PostImage($file, self::text($row['image_credit'] ?? ''), $size['width'], $size['height']),
            new PostMoment(substr(self::text($row['start_date']), 0, 10), is_string($row['start_time'] ?? null) ? $row['start_time'] : null),
            is_string($row['end_date'] ?? null) ? new PostMoment(substr($row['end_date'], 0, 10), is_string($row['end_time'] ?? null) ? $row['end_time'] : null) : null,
            $startsAt,
            $endsAt,
            $status,
            PostState::from(PostPeriods::state($status->value, $startsAt, $endsAt, $now)),
            is_numeric($row['fixed_position'] ?? null) ? (int) $row['fixed_position'] : null,
            $areas[$id] ?? [],
            self::int($row['created_by']),
            self::instant($row['created_at']),
            self::int($row['last_changed_by']),
            self::instant($row['last_changed_at']),
            [],
            $event['link'] ?? null,
        );
    }

    private function zone(): string
    {
        return $this->regional->current()->timeZone;
    }

    private static function instant(mixed $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat(self::FORMAT, self::text($value), new DateTimeZone('UTC'));

        return $instant === false ? new DateTimeImmutable('@0') : $instant;
    }

    /** @return array<string, mixed> */
    private static function values(object $row): array
    {
        $values = [];
        foreach (get_object_vars($row) as $column => $value) {
            $values[(string) $column] = $value;
        }

        return $values;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
