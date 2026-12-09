<?php

declare(strict_types=1);

namespace App\Adapters\Interfaces\PublicWeb;

use App\Modules\Communication\Contracts\BlockFile;
use App\Modules\Communication\Contracts\BlockType;
use App\Modules\Communication\Contracts\ContentBlock;
use App\Modules\Communication\Contracts\GalleryImage;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\PublicChannel;
use App\Modules\People\Contracts\PublicPerson;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDocument;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Platform\Localisation\Regional;
use App\Platform\Publication\PublicIdentifiers;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The only code that builds the public representation of a record (INT-WEB-003, INT-WEB-010,
 * INT-WEB-011, INT-WEB-015, INT-WEB-016, ADR-0100 items 2, 3, 6 and 7). It writes the published
 * fields and nothing else, whatever the record holds: no internal identifier, remark, audit field,
 * contact data or person beyond an organizer the tenant shows on the website. Instants carry the
 * tenant's offset; addresses are absolute and name public identifiers only.
 */
final readonly class PublishedFields
{
    public const string BOOKING = PublicIdentifiers::BOOKING;

    public const string POST = PublicIdentifiers::POST;

    public const string AREA = PublicIdentifiers::AREA;

    public const string POST_FILE = PublicIdentifiers::POST_FILE;

    public const string DOCUMENT = PublicIdentifiers::DOCUMENT;

    public function __construct(
        private PublicIdentifiers $ids,
        private Regional $regional,
        private ResourceCatalog $resources,
        private BookingCatalogs $catalogs,
        private Directory $directory,
        private BookingDocuments $documents,
    ) {}

    /**
     * The active publication areas with their layer and parent (FR-PUB-045, FR-PUB-047).
     *
     * @return list<array<string, mixed>>
     */
    public function areas(): array
    {
        $entries = array_values(array_filter($this->catalogs->entries(CatalogKind::PublicationArea), static fn ($entry): bool => $entry->active));
        $ids = $this->ids->many(self::AREA, array_map(static fn ($entry): int => $entry->id, $entries));

        return array_map(static fn ($entry): array => [
            'id' => $ids[$entry->id],
            'name' => (string) $entry->name,
            'layer' => $entry->layer?->value,
            'parent' => $entry->parent === null ? null : ($ids[$entry->parent] ?? null),
        ], $entries);
    }

    /**
     * The published fields of bookings, in their order.
     *
     * @param  list<Booking>  $bookings
     * @return list<array<string, mixed>>
     */
    public function bookings(array $bookings): array
    {
        $ids = $this->ids->many(self::BOOKING, array_map(static fn (Booking $booking): int => $booking->id, $bookings));
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room;
        }
        $buildings = [];
        foreach ($this->resources->buildings() as $building) {
            $buildings[$building->id] = $building->name;
        }
        $people = [];
        foreach ($this->directory->published(PublicChannel::Website) as $person) {
            $people[$person->id] = $person;
        }

        // Every area once, not once per booking: a year of bookings is one query, not hundreds (NFR-PERF-007).
        $areas = $this->ids->many(self::AREA, array_merge([], ...array_map(static fn (Booking $booking): array => $booking->publicationAreas, $bookings)));

        $documents = $this->documents->ofEach(array_map(static fn (Booking $booking): int => $booking->id, $bookings));

        return array_map(function (Booking $booking) use ($ids, $rooms, $buildings, $people, $areas, $documents): array {
            $organizer = $booking->organizer === null || $booking->contactInternalOnly ? null : ($people[$booking->organizer] ?? null);

            return [
                'id' => $ids[$booking->id],
                'title' => $booking->title,
                'shortTitle' => self::optional($booking->shortTitle),
                'topic' => self::optional($booking->topic),
                'description' => self::optional($booking->description),
                'start' => $this->instant($booking->startsAt),
                'end' => $this->instant($booking->endsAt),
                'location' => array_values(array_map(static fn (int $room): array => [
                    'room' => $rooms[$room]->name,
                    'building' => $buildings[$rooms[$room]->buildingId] ?? null,
                ], array_filter($booking->rooms, static fn (int $room): bool => isset($rooms[$room])))),
                'areas' => array_map(static fn (int $area): string => $areas[$area], array_values(array_unique($booking->publicationAreas))),
                'organizer' => $organizer instanceof PublicPerson ? $organizer->toArray() : null,
                'documents' => $this->documentsOf($documents[$booking->id] ?? [], $ids[$booking->id]),
            ];
        }, $bookings);
    }

    /** @return array<string, mixed> */
    public function booking(Booking $booking): array
    {
        return $this->bookings([$booking])[0];
    }

    /**
     * The published fields of a post; `$booking` is the public identifier of its event's booking
     * while that booking is published.
     *
     * @return array<string, mixed>
     */
    public function post(NewsPost $post, ?string $booking = null): array
    {
        $id = $this->ids->of(self::POST, $post->id);
        $blocks = [];
        $untrusted = [];
        foreach ($post->blocks as $index => $block) {
            $position = $index + 1;
            $blocks[] = ['position' => $position, 'type' => $block->type->value] + $this->attributes($block, $id);
            if ($block->type === BlockType::RawHtml) {
                $untrusted[] = ['position' => $position, 'html' => (string) $block->text];
            }
        }

        return [
            'id' => $id,
            'title' => $post->title,
            'lead' => $post->lead,
            'author' => self::optional($post->author),
            'start' => $this->instant($post->startsAt),
            'end' => $this->instant($post->endsAt),
            'areas' => array_values($this->ids->many(self::AREA, $post->areas)),
            'image' => $post->image === null ? null : $this->image($id, $post->image->file, $post->image->width, $post->image->height) + ['credit' => $post->image->credit],
            'blocks' => $blocks,
            'untrustedHtml' => $untrusted,
            'event' => $booking === null ? null : ['booking' => $booking],
        ];
    }

    /** @return array<string, mixed> */
    private function attributes(ContentBlock $block, string $post): array
    {
        return match ($block->type) {
            BlockType::Paragraph => ['html' => (string) $block->text],
            BlockType::Image => $block->file === null ? [] : [
                'image' => $this->image($post, $block->file->id, (int) $block->file->width, (int) $block->file->height),
                'credit' => (string) $block->credit,
                'placement' => $block->placement?->value,
            ],
            BlockType::File => $block->file === null ? [] : $this->file($post, $block->file, $block->label),
            BlockType::Video => $block->video === null ? [] : ['platform' => $block->video->platform, 'video' => $block->video->id],
            BlockType::Map => $block->map === null ? [] : ['address' => $block->map->address, 'latitude' => $block->map->latitude, 'longitude' => $block->map->longitude],
            BlockType::Gallery => ['images' => array_map(fn (GalleryImage $image): array => $this->image($post, $image->file->id, (int) $image->file->width, (int) $image->file->height) + ['credit' => $image->credit], $block->gallery)],
            BlockType::RawHtml => [],
        };
    }

    /** @return array<string, mixed> */
    private function file(string $post, BlockFile $file, ?string $label): array
    {
        return [
            'label' => self::optional($label) ?? $file->name,
            'fileName' => $file->name,
            'mediaType' => $file->mimeType,
            'bytes' => $file->bytes,
            'url' => route('public.post-file', [$post, $this->ids->of(self::POST_FILE, $file->id)]),
        ];
    }

    /**
     * An image with its stored size and the addresses of the declared widths below it (ADR-0100 item 6).
     *
     * @return array<string, mixed>
     */
    private function image(string $post, int $file, int $width, int $height): array
    {
        $public = $this->ids->of(self::POST_FILE, $file);
        $sizes = [];
        foreach (NewsPosts::IMAGE_WIDTHS as $declared) {
            if ($declared < $width) {
                $sizes[] = ['width' => $declared, 'url' => route('public.post-image-'.$declared, [$post, $public])];
            }
        }
        $sizes[] = ['width' => $width, 'url' => route('public.post-file', [$post, $public])];

        return ['width' => $width, 'height' => $height, 'sizes' => $sizes];
    }

    /**
     * @param  list<BookingDocument>  $documents
     * @return list<array<string, mixed>>
     */
    private function documentsOf(array $documents, string $public): array
    {
        $external = array_values(array_filter($documents, static fn (BookingDocument $document): bool => $document->audience === DocumentAudience::External));
        $ids = $this->ids->many(self::DOCUMENT, array_map(static fn (BookingDocument $document): int => $document->id, $external));

        return array_map(static fn (BookingDocument $document): array => [
            'label' => $document->title(),
            'fileName' => $document->fileName,
            'mediaType' => $document->type->mediaType(),
            'bytes' => $document->bytes,
            'url' => route('public.document', [$public, $ids[$document->id]]),
        ], $external);
    }

    private function instant(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone($this->regional->current()->timeZone))->format(DATE_ATOM);
    }

    private static function optional(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : $text;
    }
}
