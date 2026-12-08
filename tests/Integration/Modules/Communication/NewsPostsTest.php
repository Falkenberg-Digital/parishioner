<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Communication;

use App\Modules\Communication\Contracts\CropRegion;
use App\Modules\Communication\Contracts\ImageUpload;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\Communication\Infrastructure\PostArchiving;
use App\Modules\Communication\Infrastructure\PostImages;
use App\Modules\Communication\Infrastructure\PostTable;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** News posts: the record, the period and status, archiving, images, duplicates and the home page (ADR-0099). */
#[CoversClass(PostTable::class)]
#[CoversClass(PostImages::class)]
#[CoversClass(PostArchiving::class)]
final class NewsPostsTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private NewsPosts $posts;

    private int $editor;

    private int $area;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->clock = new FrozenClock(new DateTimeImmutable('2027-05-03 08:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->posts = $this->app->make(NewsPosts::class);
        $this->editor = AccountFactory::new()->create()->id;
        $area = $this->app->make(BookingCatalogs::class)->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($area);
        $this->area = $area;
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        parent::tearDown();
    }

    private function draft(string $title = 'Pfarreifest', string $start = '2027-05-01', ?string $end = null, mixed ...$more): PostDraft
    {
        $values = ['title' => $title, 'lead' => 'Alle sind eingeladen.', 'author' => null, 'start' => new PostMoment($start, null), 'end' => $end === null ? null : new PostMoment($end, null)];

        return new PostDraft(...[...$values, ...$more]);
    }

    private function add(PostDraft $draft): int
    {
        $id = $this->posts->add($draft, $this->editor);
        self::assertIsInt($id);

        return $id;
    }

    private function stored(int $id): NewsPost
    {
        $post = $this->posts->find($id);
        self::assertNotNull($post);

        return $post;
    }

    private function finished(PostDraft $draft): int
    {
        $id = $this->add($draft);
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->editor));

        return $id;
    }

    /** Moves the clock forward to the instant. */
    private function moveTo(string $instant): void
    {
        $this->clock->advance($this->clock->now()->diff(new DateTimeImmutable($instant)));
    }

    /** @return list<array<string, mixed>> */
    private function audited(string $action): array
    {
        return array_map(static fn (object $row): array => (array) $row, DB::table('audit_records')->where('action', $action)->orderBy('id')->get()->all());
    }

    #[Requirement('FR-PUB-001')]
    #[Requirement('FR-PUB-008')]
    #[Requirement('FR-PUB-005')]
    public function test_a_post_is_saved_as_a_draft_with_its_values_and_who_created_it(): void
    {
        $id = $this->add($this->draft(end: '2027-05-31', areas: [$this->area], fixedPosition: 2));
        $post = $this->stored($id);

        self::assertSame(['Pfarreifest', 'Alle sind eingeladen.', null, PostStatus::Draft, PostState::Draft, 2, [$this->area]], [$post->title, $post->lead, $post->author, $post->status, $post->state, $post->fixedPosition, $post->areas]);
        self::assertEquals([new PostMoment('2027-05-01', null), new PostMoment('2027-05-31', null)], [$post->start, $post->end]);
        self::assertSame(['2027-04-30 22:00', '2027-05-31 22:00'], [$post->startsAt->format('Y-m-d H:i'), $post->endsAt->format('Y-m-d H:i')]);
        self::assertSame([$this->editor, $this->editor, '2027-05-03 08:00'], [$post->createdBy, $post->changedBy, $post->createdAt->format('Y-m-d H:i')]);
        self::assertCount(1, $this->audited('posts.added'));

        $this->clock->advance(new \DateInterval('PT1H'));
        $other = AccountFactory::new()->create()->id;
        self::assertNull($this->posts->change($id, $this->draft('Pfarreifest 2027', author: 'Pfarramt', start: '2027-05-02', end: null), $other));
        $post = $this->stored($id);
        self::assertSame(['Pfarreifest 2027', 'Pfarramt', null, [$this->editor, $other], '2027-05-03 09:00'], [$post->title, $post->author, $post->end, [$post->createdBy, $post->changedBy], $post->changedAt->format('Y-m-d H:i')]);
        self::assertSame('2028-05-01 22:00', $post->endsAt->format('Y-m-d H:i'), 'Twelve months after the start without an end (FR-PUB-007).');
        self::assertCount(1, $this->audited('posts.changed'));
    }

    #[Requirement('FR-PUB-001')]
    #[Requirement('FR-PUB-005')]
    #[Requirement('FR-PUB-028')]
    public function test_a_post_without_a_title_an_end_before_its_start_or_a_position_beyond_the_slots_is_refused(): void
    {
        self::assertSame(PostProblem::TitleMissing, $this->posts->add($this->draft(' '), $this->editor));
        self::assertSame(PostProblem::LeadMissing, $this->posts->add(new PostDraft('Titel', '', null, new PostMoment('2027-05-01', null), null), $this->editor));
        self::assertSame(PostProblem::TitleTooLong, $this->posts->add($this->draft(str_repeat('a', 201)), $this->editor));
        self::assertSame(PostProblem::EndBeforeStart, $this->posts->add($this->draft(start: '2027-05-02', end: '2027-05-01'), $this->editor));
        self::assertSame(PostProblem::PositionAboveSlots, $this->posts->add($this->draft(fixedPosition: NewsPosts::DEFAULT_SLOTS + 1), $this->editor));
        self::assertSame(PostProblem::PositionAboveSlots, $this->posts->add($this->draft(fixedPosition: 0), $this->editor));
        self::assertSame(PostProblem::UnknownArea, $this->posts->add($this->draft(areas: [999]), $this->editor));
        $retired = $this->app->make(BookingCatalogs::class)->addArea('Alt', AreaLayer::Website, null);
        self::assertIsInt($retired);
        self::assertNull($this->app->make(BookingCatalogs::class)->setActive(CatalogKind::PublicationArea, $retired, false));
        self::assertSame(PostProblem::InactiveArea, $this->posts->add($this->draft(areas: [$retired]), $this->editor));
        self::assertSame([], $this->posts->all());
    }

    #[Requirement('FR-PUB-009')]
    #[Requirement('FR-PUB-010')]
    #[Requirement('FR-PUB-012')]
    #[Requirement('FR-PUB-013')]
    #[Requirement('FR-PUB-014')]
    public function test_a_finished_post_is_published_inside_its_period_and_archived_after_it(): void
    {
        $id = $this->add($this->draft(start: '2027-05-04', end: '2027-05-10'));
        self::assertSame(PostState::Draft, $this->stored($id)->state);
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->editor));
        self::assertSame(PostState::Scheduled, $this->stored($id)->state, 'Not yet active (FR-PUB-012).');

        $this->moveTo('2027-05-04 08:00:00 UTC');
        self::assertSame(PostState::Published, $this->stored($id)->state);
        self::assertNull($this->posts->setStatus($id, PostStatus::Draft, $this->editor));
        self::assertSame(PostState::Draft, $this->stored($id)->state, 'Back to draft leaves public output (FR-PUB-009 criterion 4).');
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->editor));

        $this->moveTo('2027-05-10 22:00:00 UTC');
        self::assertSame([PostState::Archived, PostStatus::Finished], [$this->stored($id)->state, $this->stored($id)->status], 'Archived when the period ends, before the task ran.');
        $this->app->make(PostArchiving::class)->run();
        self::assertSame(PostStatus::Archived, $this->stored($id)->status);
        $archived = $this->audited('posts.archived');
        self::assertCount(1, $archived);
        self::assertNull($archived[0]['actor_account_id'] ?? null, 'The system archived it, no account.');
        self::assertSame(0, $this->posts->archiveEnded());

        // Re-promotion: the same post with a new period (FR-PUB-014).
        self::assertSame(PostProblem::PeriodEnded, $this->posts->setStatus($id, PostStatus::Finished, $this->editor));
        self::assertNull($this->posts->change($id, $this->draft(start: '2027-06-01', end: '2027-06-30'), $this->editor));
        self::assertSame(PostStatus::Archived, $this->stored($id)->status, 'Moving the period alone does not finish it.');
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->editor));
        self::assertSame([$id, PostState::Scheduled], [$this->stored($id)->id, $this->stored($id)->state]);
    }

    #[Requirement('FR-PUB-002')]
    #[Requirement('FR-PUB-003')]
    #[Requirement('FR-PUB-004')]
    public function test_an_image_needs_a_credit_and_only_its_cropped_region_is_kept(): void
    {
        $upload = new ImageUpload(SampleFiles::image('png', 400, 200), 'fest.png', new CropRegion(0.25, 0.0, 0.5, 1.0));
        self::assertSame(PostProblem::CreditMissing, $this->posts->add($this->draft(image: $upload), $this->editor));
        self::assertSame(PostProblem::ImageNotAccepted, $this->posts->add($this->draft(image: new ImageUpload(SampleFiles::pdf(), 'fest.png', CropRegion::whole()), imageCredit: 'Foto: Pfarrei'), $this->editor));

        $id = $this->add($this->draft(image: $upload, imageCredit: 'Foto: Pfarrei'));
        $image = $this->stored($id)->image;
        self::assertNotNull($image);
        self::assertSame(['Foto: Pfarrei', 200, 200], [$image->credit, $image->width, $image->height]);
        $file = $this->posts->image($id);
        self::assertNotNull($file);
        self::assertSame('image/png', $file->mimeType);
        $size = getimagesizefromstring($file->content);
        self::assertSame([200, 200], [$size[0] ?? null, $size[1] ?? null], 'The stored image is the crop, not the original.');

        // Kept with a new credit, then replaced: the earlier file is gone.
        self::assertNull($this->posts->change($id, $this->draft(keepImage: true, imageCredit: 'Bild: Pfarrei'), $this->editor));
        self::assertSame(['Bild: Pfarrei', $image->file], [$this->stored($id)->image?->credit, $this->stored($id)->image?->file]);
        self::assertSame(PostProblem::CreditMissing, $this->posts->change($id, $this->draft(keepImage: true, imageCredit: ''), $this->editor));
        self::assertNull($this->posts->change($id, $this->draft(image: new ImageUpload(SampleFiles::image('jpeg', 50, 40), 'neu.jpg', CropRegion::whole()), imageCredit: 'Neu'), $this->editor));
        self::assertNotSame($image->file, $this->stored($id)->image?->file);
        self::assertSame(1, DB::table('post_files')->count());
        self::assertCount(1, Storage::disk('local')->allFiles('posts'));

        // Without an image the post has none; removing the post removes its file.
        $plain = $this->add($this->draft('Ohne Bild'));
        self::assertNull($this->stored($plain)->image);
        self::assertTrue($this->posts->remove($id, $this->editor));
        self::assertNull($this->posts->find($id));
        self::assertSame([0, []], [DB::table('post_files')->count(), Storage::disk('local')->allFiles('posts')]);
        self::assertCount(1, $this->audited('posts.removed'));
    }

    #[Requirement('FR-PUB-017')]
    public function test_a_duplicate_is_an_independent_draft_with_a_copy_of_the_image(): void
    {
        $id = $this->finished($this->draft(start: '2027-05-01', end: '2027-05-20', areas: [$this->area], fixedPosition: 1, image: new ImageUpload(SampleFiles::image('jpeg', 20, 10), 'a.jpg', CropRegion::whole()), imageCredit: 'Foto'));
        $copy = $this->posts->duplicate($id, $this->editor);
        self::assertIsInt($copy);
        $original = $this->stored($id);
        $duplicate = $this->stored($copy);

        self::assertNotSame($id, $copy);
        self::assertSame([PostStatus::Draft, 'Pfarreifest', [$this->area], 1, 'Foto'], [$duplicate->status, $duplicate->title, $duplicate->areas, $duplicate->fixedPosition, $duplicate->image?->credit]);
        self::assertNotSame($original->image?->file, $duplicate->image?->file);
        self::assertNull($this->posts->change($copy, $this->draft('Neuer Titel'), $this->editor));
        self::assertSame('Pfarreifest', $this->stored($id)->title);
        self::assertNotNull($this->posts->image($id), 'The original keeps its image.');
        self::assertNull($this->posts->duplicate(999, $this->editor));
    }

    #[Requirement('FR-PUB-029')]
    #[Requirement('FR-PUB-030')]
    #[Requirement('FR-PUB-033')]
    #[Requirement('FR-ADM-027')]
    public function test_the_home_page_holds_the_published_posts_in_the_configured_slots(): void
    {
        $old = $this->finished($this->draft('Alt', '2027-04-01'));
        $new = $this->finished($this->draft('Neu', '2027-05-02'));
        $pinned = $this->finished($this->draft('Angeheftet', '2027-03-01', fixedPosition: 1));
        $this->add($this->draft('Entwurf', '2027-05-03'));
        $this->finished($this->draft('Bald', '2027-06-01'));

        $home = $this->posts->home();
        self::assertSame([NewsPosts::DEFAULT_SLOTS, [1 => $pinned, 2 => $new, 3 => $old], []], [$home->count, array_map(static fn (NewsPost $post): int => $post->id, $home->slots), $home->overview]);

        self::assertSame([], $this->posts->setSlotCount(2));
        self::assertSame(2, $this->posts->slotCount());
        $home = $this->posts->home();
        self::assertSame([[1 => $pinned, 2 => $new], [$old]], [array_map(static fn (NewsPost $post): int => $post->id, $home->slots), array_map(static fn (NewsPost $post): int => $post->id, $home->overview)]);
        self::assertSame(PostProblem::PositionAboveSlots, $this->posts->add($this->draft(fixedPosition: 3), $this->editor));
    }

    #[Requirement('FR-ADM-027')]
    public function test_lowering_the_slot_count_below_a_fixed_position_is_refused_and_names_the_posts(): void
    {
        $draft = $this->add($this->draft('Entwurf', fixedPosition: 5));
        $this->finished($this->draft('Fertig', fixedPosition: 4));
        $archived = $this->finished($this->draft('Vorbei', '2027-04-01', '2027-05-04', fixedPosition: 6));
        $this->moveTo('2027-05-05 08:00:00 UTC');
        self::assertSame(1, $this->posts->archiveEnded());

        $refused = $this->posts->setSlotCount(3);
        self::assertSame(['Fertig', 'Entwurf'], array_map(static fn (NewsPost $post): string => $post->title, $refused));
        self::assertSame(NewsPosts::DEFAULT_SLOTS, $this->posts->slotCount());
        self::assertSame([], $this->posts->setSlotCount(5), 'An archived post holds no position.');
        self::assertSame(PostStatus::Archived, $this->stored($archived)->status);
        self::assertSame(5, $this->stored($draft)->fixedPosition);
    }
}
