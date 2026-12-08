<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\BlockDraft;
use App\Modules\Communication\Contracts\BlockFile;
use App\Modules\Communication\Contracts\BlockRefusal;
use App\Modules\Communication\Contracts\BlockType;
use App\Modules\Communication\Contracts\ContentBlock;
use App\Modules\Communication\Contracts\GalleryImage;
use App\Modules\Communication\Contracts\ImagePlacement;
use App\Modules\Communication\Contracts\MapLocation;
use App\Modules\Communication\Contracts\MapLookup;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Contracts\VideoLookup;
use App\Modules\Communication\Contracts\VideoReference;
use App\Modules\Communication\Domain\VideoAddresses;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The content blocks of news posts (FR-PUB-019 to FR-PUB-027, ADR-0099 items 9 to 11). Blocks are
 * saved with their post in one request: `prepare` checks every block, resolves videos and maps
 * through their ports and stores new uploads before anything is written; `write` then puts the
 * blocks in the given order inside the post's transaction, and the files no block holds any longer
 * are removed after it. A stored block keeps its id, its creator and its time.
 *
 * @phpstan-type Row array{id: int, type: string, text: ?string, file_id: ?int, map_address: ?string, map_latitude: ?float, map_longitude: ?float, video_platform: ?string, video_id: ?string, gallery: list<int>}
 * @phpstan-type Planned array{id: ?int, values: array<string, mixed>, gallery: list<array{file: int, credit: string}>}
 * @phpstan-type Plan array{blocks: list<Planned>, stored: list<int>, obsolete: list<int>}
 */
final readonly class PostBlocks
{
    public const string TABLE = 'news_post_blocks';

    public const string GALLERY = 'news_post_gallery_images';

    private const string FORMAT = 'Y-m-d H:i:s';

    /** Every column a block may hold; a block sets those of its type and clears the others. */
    private const array EMPTY = [
        'text' => null,
        'file_id' => null,
        'credit' => null,
        'placement' => null,
        'label' => null,
        'video_platform' => null,
        'video_id' => null,
        'map_address' => null,
        'map_latitude' => null,
        'map_longitude' => null,
    ];

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private PostImages $images,
        private PostHtml $html,
        private VideoLookup $videos,
        private MapLookup $maps,
    ) {}

    /**
     * Checks the blocks and stores their new uploads; the plan to write, or why not. Nothing is
     * stored when a block is refused.
     *
     * @param  list<BlockDraft>  $drafts
     * @return Plan|BlockRefusal|PostProblem
     */
    public function prepare(?int $post, array $drafts, bool $rawHtmlAllowed, int $account): array|BlockRefusal|PostProblem
    {
        $stored = $post === null ? [] : $this->stored($post);
        $kept = [];
        foreach ($drafts as $index => $draft) {
            if ($draft->id !== null && (! isset($stored[$draft->id]) || $stored[$draft->id]['type'] !== $draft->type->value || isset($kept[$draft->id]))) {
                return new BlockRefusal($index, PostProblem::UnknownBlock);
            }
            if ($draft->id !== null) {
                $kept[$draft->id] = true;
            }
        }
        if (! $rawHtmlAllowed) {
            foreach ($stored as $id => $row) {
                if ($row['type'] === BlockType::RawHtml->value && ! isset($kept[$id])) {
                    return PostProblem::RawHtmlNotAllowed;
                }
            }
        }
        $planned = [];
        foreach ($drafts as $index => $draft) {
            $values = $this->checked($draft, $draft->id === null ? null : $stored[$draft->id], $rawHtmlAllowed);
            if ($values instanceof PostProblem) {
                return new BlockRefusal($index, $values);
            }
            $planned[] = $values;
        }

        return $this->upload($drafts, $planned, $stored, $account);
    }

    /**
     * Writes the planned blocks of the post in their order; call inside the post's transaction.
     *
     * @param  Plan  $plan
     */
    public function write(int $post, array $plan, int $account): void
    {
        $kept = array_values(array_filter(array_map(static fn (array $block): ?int => $block['id'], $plan['blocks']), is_int(...)));
        $this->db()->table(self::TABLE)->where('news_post_id', $post)->when($kept !== [], static fn ($query) => $query->whereNotIn('id', $kept))->delete();
        foreach ($kept as $id) {
            $this->db()->table(self::TABLE)->where('id', $id)->update(['position' => -$id]);
        }
        $now = $this->clock->now();
        foreach ($plan['blocks'] as $index => $block) {
            $values = ['position' => $index + 1] + $block['values'];
            $id = $block['id'];
            if ($id === null) {
                $id = $this->db()->table(self::TABLE)->insertGetId($values + ['news_post_id' => $post, 'created_by' => $account, 'created_at' => $now]);
            } else {
                $this->db()->table(self::TABLE)->where('id', $id)->update($values);
                $this->db()->table(self::GALLERY)->where('block_id', $id)->delete();
            }
            $this->writeGallery($id, $block['gallery']);
        }
    }

    /**
     * Removes files that no block holds any longer, or the new uploads of a plan that was not written.
     *
     * @param  list<int>  $files
     */
    public function discard(array $files): void
    {
        foreach (array_unique($files) as $file) {
            $this->images->delete($file);
        }
    }

    /**
     * The blocks of the post in their order.
     *
     * @return list<ContentBlock>
     */
    public function of(int $post): array
    {
        $rows = $this->db()->table(self::TABLE)->where('news_post_id', $post)->orderBy('position')->get()->all();
        $ids = array_map(static fn (object $row): int => self::int($row->id ?? null), $rows);
        $gallery = [];
        $files = [];
        foreach ($ids === [] ? [] : $this->db()->table(self::GALLERY)->whereIn('block_id', $ids)->orderBy('position')->get() as $image) {
            $gallery[self::int($image->block_id ?? null)][] = ['file' => self::int($image->file_id ?? null), 'credit' => self::text($image->credit ?? null)];
            $files[] = self::int($image->file_id ?? null);
        }
        foreach ($rows as $row) {
            if (is_numeric($row->file_id ?? null)) {
                $files[] = (int) $row->file_id;
            }
        }
        $described = $this->images->describe($files);

        return array_values(array_map(fn (object $row): ContentBlock => self::block($row, $gallery[self::int($row->id ?? null)] ?? [], $described), $rows));
    }

    /**
     * The ids of every file the post's blocks hold.
     *
     * @return list<int>
     */
    public function files(int $post): array
    {
        $files = [];
        foreach ($this->db()->table(self::TABLE)->where('news_post_id', $post)->whereNotNull('file_id')->pluck('file_id') as $file) {
            $files[] = self::int($file);
        }
        foreach ($this->db()->table(self::GALLERY)->join(self::TABLE, self::TABLE.'.id', '=', self::GALLERY.'.block_id')->where(self::TABLE.'.news_post_id', $post)->pluck(self::GALLERY.'.file_id') as $file) {
            $files[] = self::int($file);
        }

        return $files;
    }

    /** Copies the blocks of one post to another, with copies of their files (FR-PUB-017). */
    public function copy(int $from, int $to, int $account): void
    {
        $now = $this->clock->now();
        foreach ($this->db()->table(self::TABLE)->where('news_post_id', $from)->orderBy('position')->get() as $row) {
            $values = array_intersect_key(get_object_vars($row), self::EMPTY + ['type' => null, 'position' => null]);
            if (is_numeric($values['file_id'] ?? null)) {
                $values['file_id'] = $this->images->copy((int) $values['file_id'], $account);
            }
            $id = $this->db()->table(self::TABLE)->insertGetId($values + ['news_post_id' => $to, 'created_by' => $account, 'created_at' => $now]);
            $gallery = [];
            foreach ($this->db()->table(self::GALLERY)->where('block_id', self::int($row->id ?? null))->orderBy('position')->get() as $image) {
                $file = $this->images->copy(self::int($image->file_id ?? null), $account);
                if ($file !== null) {
                    $gallery[] = ['file' => $file, 'credit' => self::text($image->credit ?? null)];
                }
            }
            $this->writeGallery($id, $gallery);
        }
    }

    /** @return list<string> the types of the post's blocks in their order, for the audit trail */
    public function types(int $post): array
    {
        $types = [];
        foreach ($this->db()->table(self::TABLE)->where('news_post_id', $post)->orderBy('position')->pluck('type') as $type) {
            $types[] = self::text($type);
        }

        return $types;
    }

    /**
     * The columns of one block, its gallery still to be uploaded, or the problem.
     *
     * @param  Row|null  $stored
     * @return Planned|PostProblem
     */
    private function checked(BlockDraft $draft, ?array $stored, bool $rawHtmlAllowed): array|PostProblem
    {
        $values = ['type' => $draft->type->value] + self::EMPTY;
        $text = trim($draft->text);

        return match ($draft->type) {
            BlockType::Paragraph => mb_strlen($text) > NewsPosts::PARAGRAPH_LENGTH ? PostProblem::BlockTooLong : self::planned($draft, ['text' => $this->html->paragraph($text)] + $values),
            BlockType::RawHtml => $this->rawHtml($draft, $stored, $text, $rawHtmlAllowed, $values),
            BlockType::Image => $this->image($draft, $stored, $values),
            BlockType::File => $this->file($draft, $stored, $values),
            BlockType::Video => $this->video($draft, $stored, $text, $values),
            BlockType::Map => $this->map($draft, $stored, $text, $values),
            BlockType::Gallery => $this->gallery($draft, $stored, $values),
        };
    }

    /**
     * @param  Row|null  $stored
     * @param  array<string, mixed>  $values
     * @return Planned|PostProblem
     */
    private function rawHtml(BlockDraft $draft, ?array $stored, string $text, bool $allowed, array $values): array|PostProblem
    {
        if (! $allowed) {
            // An editor without administer tenant keeps a stored raw HTML block as it is (FR-PUB-026).
            return $stored === null ? PostProblem::RawHtmlNotAllowed : self::planned($draft, ['text' => $stored['text']] + $values);
        }

        return mb_strlen($text) > NewsPosts::RAW_HTML_LENGTH ? PostProblem::BlockTooLong : self::planned($draft, ['text' => $this->html->raw($text)] + $values);
    }

    /**
     * @param  Row|null  $stored
     * @param  array<string, mixed>  $values
     * @return Planned|PostProblem
     */
    private function image(BlockDraft $draft, ?array $stored, array $values): array|PostProblem
    {
        $credit = trim((string) $draft->credit);
        if ($draft->image === null && ($stored['file_id'] ?? null) === null) {
            return PostProblem::ImageMissing;
        }
        if ($credit === '') {
            return PostProblem::CreditMissing;
        }
        if (mb_strlen($credit) > NewsPosts::CREDIT_LENGTH) {
            return PostProblem::CreditTooLong;
        }

        return self::planned($draft, ['file_id' => $draft->image === null ? $stored['file_id'] ?? null : null, 'credit' => $credit, 'placement' => ($draft->placement ?? ImagePlacement::Large)->value] + $values);
    }

    /**
     * @param  Row|null  $stored
     * @param  array<string, mixed>  $values
     * @return Planned|PostProblem
     */
    private function file(BlockDraft $draft, ?array $stored, array $values): array|PostProblem
    {
        $label = trim((string) $draft->label);
        if ($draft->file === null && ($stored['file_id'] ?? null) === null) {
            return PostProblem::FileMissing;
        }
        if (mb_strlen($label) > NewsPosts::LABEL_LENGTH) {
            return PostProblem::LabelTooLong;
        }

        return self::planned($draft, ['file_id' => $draft->file === null ? $stored['file_id'] ?? null : null, 'label' => $label === '' ? null : $label] + $values);
    }

    /**
     * A reference that names the stored video again is not looked up again.
     *
     * @param  Row|null  $stored
     * @param  array<string, mixed>  $values
     * @return Planned|PostProblem
     */
    private function video(BlockDraft $draft, ?array $stored, string $text, array $values): array|PostProblem
    {
        if (mb_strlen($text) > NewsPosts::REFERENCE_LENGTH) {
            return PostProblem::BlockTooLong;
        }
        $parsed = VideoAddresses::parse($text);
        $video = $parsed !== null && $stored !== null && $stored['video_platform'] === $parsed['platform'] && $stored['video_id'] === $parsed['id']
            ? new VideoReference($parsed['platform'], $parsed['id'])
            : ($text === '' ? null : $this->videos->resolve($text));

        return $video === null ? PostProblem::VideoNotFound : self::planned($draft, ['video_platform' => $video->platform, 'video_id' => $video->id] + $values);
    }

    /**
     * The address as typed is kept in the text, so that the same address is not looked up again.
     *
     * @param  Row|null  $stored
     * @param  array<string, mixed>  $values
     * @return Planned|PostProblem
     */
    private function map(BlockDraft $draft, ?array $stored, string $text, array $values): array|PostProblem
    {
        if (mb_strlen($text) > NewsPosts::REFERENCE_LENGTH) {
            return PostProblem::BlockTooLong;
        }
        if ($stored !== null && $stored['text'] === $text && $stored['map_address'] !== null) {
            return self::planned($draft, ['text' => $text, 'map_address' => $stored['map_address'], 'map_latitude' => $stored['map_latitude'], 'map_longitude' => $stored['map_longitude']] + $values);
        }
        $location = $text === '' ? null : $this->maps->resolve($text);

        return $location instanceof MapLocation
            ? self::planned($draft, ['text' => $text, 'map_address' => $location->address, 'map_latitude' => $location->latitude, 'map_longitude' => $location->longitude] + $values)
            : PostProblem::MapNotFound;
    }

    /**
     * @param  Row|null  $stored
     * @param  array<string, mixed>  $values
     * @return Planned|PostProblem
     */
    private function gallery(BlockDraft $draft, ?array $stored, array $values): array|PostProblem
    {
        if ($draft->gallery === []) {
            return PostProblem::GalleryEmpty;
        }
        if (count($draft->gallery) > NewsPosts::GALLERY_IMAGES) {
            return PostProblem::BlockTooLong;
        }
        $held = $stored['gallery'] ?? [];
        $images = [];
        foreach ($draft->gallery as $image) {
            $credit = trim($image->credit);
            if ($image->upload === null && ($image->file === null || ! in_array($image->file, $held, true))) {
                return PostProblem::ImageMissing;
            }
            if ($credit === '') {
                return PostProblem::CreditMissing;
            }
            if (mb_strlen($credit) > NewsPosts::CREDIT_LENGTH) {
                return PostProblem::CreditTooLong;
            }
            $images[] = ['file' => $image->upload === null ? $image->file ?? 0 : 0, 'credit' => $credit];
        }

        return ['id' => $draft->id, 'values' => $values, 'gallery' => $images];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return Planned
     */
    private static function planned(BlockDraft $draft, array $values): array
    {
        return ['id' => $draft->id, 'values' => $values, 'gallery' => []];
    }

    /**
     * Stores the new uploads of the checked blocks; the plan, or why not with every upload removed again.
     *
     * @param  list<BlockDraft>  $drafts
     * @param  list<Planned>  $planned
     * @param  array<int, Row>  $stored
     * @return Plan|BlockRefusal
     */
    private function upload(array $drafts, array $planned, array $stored, int $account): array|BlockRefusal
    {
        $new = [];
        $blocks = [];
        $held = [];
        foreach ($planned as $index => $block) {
            $draft = $drafts[$index];
            $upload = match (true) {
                $draft->type === BlockType::Image && $draft->image !== null => $this->images->store($draft->image, $account),
                $draft->type === BlockType::File && $draft->file !== null => $this->images->storeFile($draft->file, $account),
                default => null,
            };
            if ($upload instanceof PostProblem) {
                $this->discard($new);

                return new BlockRefusal($index, $upload);
            }
            $values = $block['values'];
            if (is_int($upload)) {
                $values['file_id'] = $new[] = $upload;
            }
            $gallery = [];
            foreach ($block['gallery'] as $position => $image) {
                $chosen = $draft->gallery[$position]->upload ?? null;
                $file = $chosen === null ? $image['file'] : $this->images->store($chosen, $account);
                if ($file instanceof PostProblem) {
                    $this->discard($new);

                    return new BlockRefusal($index, $file);
                }
                if ($chosen !== null) {
                    $new[] = $file;
                }
                $gallery[] = ['file' => $file, 'credit' => $image['credit']];
                $held[] = $file;
            }
            if (is_numeric($values['file_id'] ?? null)) {
                $held[] = (int) $values['file_id'];
            }
            $blocks[] = ['id' => $block['id'], 'values' => $values, 'gallery' => $gallery];
        }
        $before = [];
        foreach ($stored as $row) {
            if ($row['file_id'] !== null) {
                $before[] = $row['file_id'];
            }
            foreach ($row['gallery'] as $file) {
                $before[] = $file;
            }
        }

        return ['blocks' => $blocks, 'stored' => $new, 'obsolete' => array_values(array_diff($before, $held))];
    }

    /** @param list<array{file: int, credit: string}> $images */
    private function writeGallery(int $block, array $images): void
    {
        $rows = [];
        foreach ($images as $position => $image) {
            $rows[] = ['block_id' => $block, 'position' => $position + 1, 'file_id' => $image['file'], 'credit' => $image['credit']];
        }
        if ($rows !== []) {
            $this->db()->table(self::GALLERY)->insert($rows);
        }
    }

    /** @return array<int, Row> the stored blocks of the post, by id */
    private function stored(int $post): array
    {
        $blocks = [];
        foreach ($this->db()->table(self::TABLE)->where('news_post_id', $post)->get() as $row) {
            $id = self::int($row->id ?? null);
            $blocks[$id] = [
                'id' => $id,
                'type' => self::text($row->type ?? null),
                'text' => is_string($row->text ?? null) ? $row->text : null,
                'file_id' => is_numeric($row->file_id ?? null) ? (int) $row->file_id : null,
                'map_address' => is_string($row->map_address ?? null) ? $row->map_address : null,
                'map_latitude' => is_numeric($row->map_latitude ?? null) ? (float) $row->map_latitude : null,
                'map_longitude' => is_numeric($row->map_longitude ?? null) ? (float) $row->map_longitude : null,
                'video_platform' => is_string($row->video_platform ?? null) ? $row->video_platform : null,
                'video_id' => is_string($row->video_id ?? null) ? $row->video_id : null,
                'gallery' => [],
            ];
        }
        $galleries = [];
        foreach ($blocks === [] ? [] : $this->db()->table(self::GALLERY)->whereIn('block_id', array_keys($blocks))->orderBy('position')->get() as $image) {
            $galleries[self::int($image->block_id ?? null)][] = self::int($image->file_id ?? null);
        }
        foreach ($galleries as $block => $files) {
            if (isset($blocks[$block])) {
                $blocks[$block]['gallery'] = $files;
            }
        }

        return $blocks;
    }

    /**
     * @param  list<array{file: int, credit: string}>  $gallery
     * @param  array<int, BlockFile>  $files
     */
    private static function block(object $row, array $gallery, array $files): ContentBlock
    {
        $file = is_numeric($row->file_id ?? null) ? $files[(int) $row->file_id] ?? null : null;
        $created = DateTimeImmutable::createFromFormat(self::FORMAT, self::text($row->created_at ?? null), new DateTimeZone('UTC'));

        return new ContentBlock(
            self::int($row->id ?? null),
            self::int($row->position ?? null),
            BlockType::from(self::text($row->type ?? null)),
            is_string($row->text ?? null) ? $row->text : null,
            $file,
            is_string($row->credit ?? null) ? $row->credit : null,
            ImagePlacement::tryFrom(self::text($row->placement ?? null)),
            is_string($row->label ?? null) ? $row->label : null,
            is_string($row->video_platform ?? null) && is_string($row->video_id ?? null) ? new VideoReference($row->video_platform, $row->video_id) : null,
            is_string($row->map_address ?? null) && is_numeric($row->map_latitude ?? null) && is_numeric($row->map_longitude ?? null) ? new MapLocation($row->map_address, (float) $row->map_latitude, (float) $row->map_longitude) : null,
            array_values(array_filter(array_map(static fn (array $image): ?GalleryImage => isset($files[$image['file']]) ? new GalleryImage($files[$image['file']], $image['credit']) : null, $gallery))),
            self::int($row->created_by ?? null),
            $created === false ? new DateTimeImmutable('@0') : $created,
        );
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
