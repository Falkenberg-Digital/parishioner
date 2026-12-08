<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Communication;

use App\Modules\Communication\Contracts\BlockDraft;
use App\Modules\Communication\Contracts\BlockRefusal;
use App\Modules\Communication\Contracts\BlockType;
use App\Modules\Communication\Contracts\ContentBlock;
use App\Modules\Communication\Contracts\CropRegion;
use App\Modules\Communication\Contracts\FileUpload;
use App\Modules\Communication\Contracts\GalleryImageDraft;
use App\Modules\Communication\Contracts\ImagePlacement;
use App\Modules\Communication\Contracts\ImageUpload;
use App\Modules\Communication\Contracts\MapLocation;
use App\Modules\Communication\Contracts\MapLookup;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Contracts\VideoLookup;
use App\Modules\Communication\Contracts\VideoReference;
use App\Modules\Communication\Domain\VideoAddresses;
use App\Modules\Communication\Infrastructure\PostBlocks;
use App\Modules\Communication\Infrastructure\PostHtml;
use App\Modules\Communication\Infrastructure\PostImages;
use App\Modules\Communication\Infrastructure\PostTable;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The content blocks of news posts, saved with the post in their order (FR-PUB-019 to FR-PUB-027, ADR-0099 items 9 to 11). */
#[CoversClass(PostBlocks::class)]
#[CoversClass(PostTable::class)]
#[CoversClass(PostImages::class)]
#[UsesClass(PostHtml::class)]
#[UsesClass(VideoAddresses::class)]
final class ContentBlocksTest extends TestCase
{
    use TenantDatabases;

    private NewsPosts $posts;

    private int $editor;

    /** @var list<string> */
    private array $lookedUp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-05-03 08:00:00 UTC')));
        $looked = &$this->lookedUp;
        $this->app->instance(VideoLookup::class, new class($looked) implements VideoLookup
        {
            /** @param list<string> $lookedUp */
            public function __construct(private array &$lookedUp) {}

            public function resolve(string $reference): ?VideoReference
            {
                $this->lookedUp[] = $reference;
                $video = VideoAddresses::parse($reference);

                return $video === null || $video['id'] === 'unbekannt01' ? null : new VideoReference($video['platform'], $video['id']);
            }
        });
        $this->app->instance(MapLookup::class, new class($looked) implements MapLookup
        {
            /** @param list<string> $lookedUp */
            public function __construct(private array &$lookedUp) {}

            public function resolve(string $address): ?MapLocation
            {
                $this->lookedUp[] = $address;

                return str_contains($address, 'Kirchweg') ? new MapLocation('Kirchweg 1, 5600 Lenzburg', 47.3877, 8.1802) : null;
            }
        });
        $this->posts = $this->app->make(NewsPosts::class);
        $this->editor = AccountFactory::new()->create()->id;
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        parent::tearDown();
    }

    /** @param list<BlockDraft>|null $blocks */
    private function draft(?array $blocks, bool $rawHtml = false): PostDraft
    {
        return new PostDraft('Pfarreifest', 'Alle sind eingeladen.', null, new PostMoment('2027-05-01', null), null, blocks: $blocks, rawHtmlAllowed: $rawHtml);
    }

    /** @param list<BlockDraft> $blocks */
    private function add(array $blocks, bool $rawHtml = false): int
    {
        $id = $this->posts->add($this->draft($blocks, $rawHtml), $this->editor);
        self::assertIsInt($id);

        return $id;
    }

    /** @return list<ContentBlock> */
    private function blocks(int $post): array
    {
        $found = $this->posts->find($post);
        self::assertInstanceOf(NewsPost::class, $found);

        return $found->blocks;
    }

    private static function image(int $width = 40, int $height = 20): ImageUpload
    {
        return new ImageUpload(SampleFiles::image('png', $width, $height), 'bild.png', CropRegion::whole());
    }

    #[Requirement('FR-PUB-019')]
    #[Requirement('FR-PUB-020')]
    #[Requirement('FR-PUB-021')]
    #[Requirement('FR-PUB-022')]
    #[Requirement('FR-PUB-023')]
    #[Requirement('FR-PUB-024')]
    #[Requirement('FR-PUB-025')]
    public function test_a_post_holds_any_combination_of_blocks_each_with_its_own_values_in_order(): void
    {
        $id = $this->add([
            new BlockDraft(BlockType::Paragraph, text: '<h2>Fest</h2><p><strong>Alle</strong> <a href="https://example.org">hier</a><script>x()</script></p>'),
            new BlockDraft(BlockType::Image, image: new ImageUpload(SampleFiles::image('png', 400, 200), 'fest.png', new CropRegion(0.5, 0.0, 0.5, 1.0)), credit: 'Foto: Pfarrei', placement: ImagePlacement::Inline),
            new BlockDraft(BlockType::File, file: new FileUpload(SampleFiles::pdf(), 'Programm.pdf')),
            new BlockDraft(BlockType::File, file: new FileUpload(SampleFiles::pdf(), 'Anmeldung.pdf'), label: 'Anmeldeformular'),
            new BlockDraft(BlockType::Video, text: 'https://youtu.be/dQw4w9WgXcQ'),
            new BlockDraft(BlockType::Map, text: 'Kirchweg 1, Lenzburg'),
            new BlockDraft(BlockType::Gallery, gallery: [new GalleryImageDraft('Foto A', self::image()), new GalleryImageDraft('Foto B', self::image(30, 30))]),
            new BlockDraft(BlockType::Paragraph),
        ]);
        $blocks = $this->blocks($id);

        self::assertSame(['paragraph', 'image', 'file', 'file', 'video', 'map', 'gallery', 'paragraph'], array_map(static fn (ContentBlock $block): string => $block->type->value, $blocks));
        self::assertSame(range(1, 8), array_map(static fn (ContentBlock $block): int => $block->position, $blocks));
        self::assertSame('<h2>Fest</h2><p><strong>Alle</strong> <a href="https://example.org" rel="noopener noreferrer">hier</a></p>', $blocks[0]->text);
        self::assertSame(['Foto: Pfarrei', ImagePlacement::Inline, 200, 200], [$blocks[1]->credit, $blocks[1]->placement, $blocks[1]->file?->width, $blocks[1]->file?->height]);
        self::assertSame(['Programm.pdf', null, 'application/pdf'], [$blocks[2]->file?->name, $blocks[2]->label, $blocks[2]->file?->mimeType]);
        self::assertSame(['Anmeldung.pdf', 'Anmeldeformular'], [$blocks[3]->file?->name, $blocks[3]->label]);
        self::assertEquals(new VideoReference('youtube', 'dQw4w9WgXcQ'), $blocks[4]->video);
        self::assertEquals(new MapLocation('Kirchweg 1, 5600 Lenzburg', 47.3877, 8.1802), $blocks[5]->map);
        self::assertSame(['Foto A', 'Foto B'], array_map(static fn ($image): string => $image->credit, $blocks[6]->gallery));
        self::assertSame('', $blocks[7]->text, 'An empty paragraph can be saved.');
        self::assertSame([$this->editor], array_values(array_unique(array_map(static fn (ContentBlock $block): int => $block->createdBy, $blocks))));

        $file = $blocks[2]->file;
        self::assertNotNull($file);
        self::assertSame(['application/pdf', 'Programm.pdf'], [$this->posts->file($id, $file->id)?->mimeType, $this->posts->file($id, $file->id)?->name]);
        self::assertNull($this->posts->file($this->add([]), $file->id), 'A file is served only with its own post.');
        self::assertSame([], $this->blocks($this->add([])), 'A post without blocks can be saved.');
    }

    #[Requirement('FR-PUB-021')]
    #[Requirement('FR-PUB-022')]
    #[Requirement('FR-PUB-023')]
    #[Requirement('FR-PUB-024')]
    #[Requirement('FR-PUB-025')]
    public function test_a_block_without_what_its_type_needs_is_refused_and_named(): void
    {
        $refused = fn (BlockDraft $block): BlockRefusal|PostProblem|int => $this->posts->add($this->draft([new BlockDraft(BlockType::Paragraph, text: 'Vorher'), $block]), $this->editor);

        self::assertEquals(new BlockRefusal(1, PostProblem::CreditMissing), $refused(new BlockDraft(BlockType::Image, image: self::image())));
        self::assertEquals(new BlockRefusal(1, PostProblem::ImageMissing), $refused(new BlockDraft(BlockType::Image, credit: 'Foto')));
        self::assertEquals(new BlockRefusal(1, PostProblem::FileMissing), $refused(new BlockDraft(BlockType::File)));
        self::assertEquals(new BlockRefusal(1, PostProblem::FileNotAccepted), $refused(new BlockDraft(BlockType::File, file: new FileUpload(SampleFiles::text('<script>'), 'a.html'))));
        self::assertEquals(new BlockRefusal(1, PostProblem::VideoNotFound), $refused(new BlockDraft(BlockType::Video, text: 'https://youtu.be/unbekannt01')));
        self::assertEquals(new BlockRefusal(1, PostProblem::VideoNotFound), $refused(new BlockDraft(BlockType::Video)));
        self::assertEquals(new BlockRefusal(1, PostProblem::MapNotFound), $refused(new BlockDraft(BlockType::Map, text: 'Nirgendwo 99')));
        self::assertEquals(new BlockRefusal(1, PostProblem::GalleryEmpty), $refused(new BlockDraft(BlockType::Gallery)));
        self::assertEquals(new BlockRefusal(1, PostProblem::CreditMissing), $refused(new BlockDraft(BlockType::Gallery, gallery: [new GalleryImageDraft('A', self::image()), new GalleryImageDraft(' ', self::image())])));
        self::assertEquals(new BlockRefusal(1, PostProblem::ImageNotAccepted), $refused(new BlockDraft(BlockType::Gallery, gallery: [new GalleryImageDraft('A', self::image()), new GalleryImageDraft('B', new ImageUpload(SampleFiles::pdf(), 'b.png', CropRegion::whole()))])));
        self::assertEquals(new BlockRefusal(1, PostProblem::LabelTooLong), $refused(new BlockDraft(BlockType::File, file: new FileUpload(SampleFiles::pdf(), 'a.pdf'), label: str_repeat('a', 201))));
        self::assertEquals(new BlockRefusal(1, PostProblem::BlockTooLong), $refused(new BlockDraft(BlockType::Paragraph, text: str_repeat('a', NewsPosts::PARAGRAPH_LENGTH + 1))));

        self::assertSame(0, DB::table('news_posts')->count(), 'A refused post is not saved.');
        self::assertSame([0, []], [DB::table('post_files')->count(), Storage::disk('local')->allFiles('posts')], 'Uploads of a refused post are not kept.');
    }

    #[Requirement('FR-PUB-027')]
    #[Requirement('FR-PUB-025')]
    #[Requirement('FR-PUB-023')]
    #[Requirement('FR-PUB-024')]
    public function test_blocks_are_reordered_changed_and_removed_and_their_files_go_with_them(): void
    {
        $id = $this->add([
            new BlockDraft(BlockType::Paragraph, text: '<p>Eins</p>'),
            new BlockDraft(BlockType::Image, image: self::image(), credit: 'Foto'),
            new BlockDraft(BlockType::Gallery, gallery: [new GalleryImageDraft('A', self::image()), new GalleryImageDraft('B', self::image()), new GalleryImageDraft('C', self::image())]),
            new BlockDraft(BlockType::Video, text: 'dQw4w9WgXcQ'),
            new BlockDraft(BlockType::Map, text: 'Kirchweg 1, Lenzburg'),
        ]);
        [$text, $image, $gallery, $video, $map] = $this->blocks($id);
        self::assertSame(4, DB::table('post_files')->count());
        $this->lookedUp = [];

        // The image block goes, the gallery loses its first image and turns its order, the rest moves.
        self::assertNull($this->posts->change($id, $this->draft([
            new BlockDraft(BlockType::Map, id: $map->id, text: 'Kirchweg 1, Lenzburg'),
            new BlockDraft(BlockType::Gallery, id: $gallery->id, gallery: [new GalleryImageDraft('C neu', file: $gallery->gallery[2]->file->id), new GalleryImageDraft('B', file: $gallery->gallery[1]->file->id)]),
            new BlockDraft(BlockType::Paragraph, id: $text->id, text: '<p>Zwei</p>'),
            new BlockDraft(BlockType::Video, id: $video->id, text: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'),
        ]), $this->editor));
        $blocks = $this->blocks($id);

        self::assertSame([$map->id, $gallery->id, $text->id, $video->id], array_map(static fn (ContentBlock $block): int => $block->id, $blocks));
        self::assertSame([1, 2, 3, 4], array_map(static fn (ContentBlock $block): int => $block->position, $blocks));
        self::assertSame(['C neu', 'B'], array_map(static fn ($image): string => $image->credit, $blocks[1]->gallery));
        self::assertSame('<p>Zwei</p>', $blocks[2]->text);
        self::assertSame([], $this->lookedUp, 'An unchanged video or address is not looked up again.');
        self::assertSame(2, DB::table('post_files')->count(), 'The files of the removed image block and gallery image are gone.');
        self::assertCount(2, Storage::disk('local')->allFiles('posts'));
        self::assertNull($this->posts->file($id, $image->file->id ?? 0));

        // A changed address is looked up again; a gallery cannot claim a file of another block.
        self::assertNull($this->posts->change($id, $this->draft([new BlockDraft(BlockType::Map, id: $map->id, text: 'Kirchweg 2, Lenzburg')]), $this->editor));
        self::assertSame(['Kirchweg 2, Lenzburg'], $this->lookedUp);
        $other = $this->add([new BlockDraft(BlockType::Image, image: self::image(), credit: 'X')]);
        $foreign = $this->blocks($other)[0]->file->id ?? 0;
        self::assertEquals(new BlockRefusal(0, PostProblem::ImageMissing), $this->posts->change($id, $this->draft([new BlockDraft(BlockType::Gallery, gallery: [new GalleryImageDraft('X', file: $foreign)])]), $this->editor));
        self::assertEquals(new BlockRefusal(0, PostProblem::UnknownBlock), $this->posts->change($id, $this->draft([new BlockDraft(BlockType::Paragraph, id: $this->blocks($other)[0]->id)]), $this->editor));
        self::assertEquals(new BlockRefusal(0, PostProblem::UnknownBlock), $this->posts->change($id, $this->draft([new BlockDraft(BlockType::Paragraph, id: $map->id)]), $this->editor), 'A block keeps its type.');

        // Without blocks in the draft the stored blocks stay; removing the post removes every file.
        self::assertNull($this->posts->change($id, $this->draft(null), $this->editor));
        self::assertCount(1, $this->blocks($id));
        self::assertTrue($this->posts->remove($id, $this->editor));
        self::assertSame(1, DB::table('post_files')->count(), 'Only the other post keeps its file.');
    }

    #[Requirement('FR-PUB-026')]
    public function test_only_an_administrator_adds_changes_or_removes_raw_html(): void
    {
        $refused = $this->posts->add($this->draft([new BlockDraft(BlockType::RawHtml, text: '<b>x</b>')]), $this->editor);
        self::assertEquals(new BlockRefusal(0, PostProblem::RawHtmlNotAllowed), $refused);

        $id = $this->add([new BlockDraft(BlockType::RawHtml, text: '<div><p onclick="x()">Hallo</p><script>alert(1)</script><iframe src="https://example.org"></iframe></div>'), new BlockDraft(BlockType::Paragraph, text: 'a')], rawHtml: true);
        $raw = $this->blocks($id)[0];
        self::assertSame('<div><p>Hallo</p></div>', $raw->text);
        self::assertSame([$this->editor, '2027-05-03 08:00:00'], [$raw->createdBy, $raw->createdAt->format('Y-m-d H:i:s')]);

        // An editor keeps the block as it is, whatever is sent, and cannot remove it.
        self::assertNull($this->posts->change($id, $this->draft([new BlockDraft(BlockType::Paragraph, id: $this->blocks($id)[1]->id, text: 'b'), new BlockDraft(BlockType::RawHtml, id: $raw->id, text: '<p>anders</p>')]), $this->editor));
        self::assertSame(['b', '<div><p>Hallo</p></div>'], array_map(static fn (ContentBlock $block): ?string => $block->text, $this->blocks($id)));
        self::assertSame(PostProblem::RawHtmlNotAllowed, $this->posts->change($id, $this->draft([]), $this->editor));
        self::assertNull($this->posts->change($id, $this->draft([new BlockDraft(BlockType::RawHtml, id: $raw->id, text: '<p>anders</p>')], rawHtml: true), $this->editor));
        self::assertSame('<p>anders</p>', $this->blocks($id)[0]->text);
        self::assertNull($this->posts->change($id, $this->draft([], rawHtml: true), $this->editor));
        self::assertSame([], $this->blocks($id));
    }

    #[Requirement('FR-PUB-017')]
    public function test_a_duplicate_copies_the_blocks_in_their_order_with_their_files(): void
    {
        $id = $this->add([
            new BlockDraft(BlockType::File, file: new FileUpload(SampleFiles::pdf(), 'Programm.pdf'), label: 'Programm'),
            new BlockDraft(BlockType::Gallery, gallery: [new GalleryImageDraft('A', self::image()), new GalleryImageDraft('B', self::image())]),
            new BlockDraft(BlockType::Paragraph, text: '<p>Text</p>'),
        ]);
        $copy = $this->posts->duplicate($id, $this->editor);
        self::assertIsInt($copy);
        $original = $this->blocks($id);
        $duplicate = $this->blocks($copy);

        self::assertSame(['file', 'gallery', 'paragraph'], array_map(static fn (ContentBlock $block): string => $block->type->value, $duplicate));
        self::assertSame(['Programm', 'Programm.pdf'], [$duplicate[0]->label, $duplicate[0]->file?->name]);
        self::assertNotSame($original[0]->file?->id, $duplicate[0]->file?->id);
        self::assertSame(['A', 'B'], array_map(static fn ($image): string => $image->credit, $duplicate[1]->gallery));
        self::assertSame(6, DB::table('post_files')->count());
        self::assertTrue($this->posts->remove($id, $this->editor));
        self::assertSame(3, DB::table('post_files')->count(), 'The copy keeps its own files.');
        self::assertNotNull($this->posts->file($copy, $duplicate[0]->file->id ?? 0));
    }
}
