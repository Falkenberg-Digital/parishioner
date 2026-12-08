<?php

declare(strict_types=1);

namespace App\Adapters\Interfaces\PublicWeb;

use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostFile;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Platform\Localisation\Regional;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Public web output, version 1 (INT-WEB-001 to INT-WEB-020, ADR-0100 items 1 to 7): read-only JSON
 * of the published records, by publication area, and their files. Whatever is not published, or does
 * not exist, is answered with the same 404. The checks of origin, rate, method and cache are those of
 * `PublicOutput`, in front of every route here.
 */
final readonly class PublicWebController
{
    /** Bookings are listed for at most this many days from the requested start. */
    public const int MAX_DAYS = 731;

    public function __construct(
        private PublishedRecords $records,
        private PublishedFields $fields,
        private PublicIdentifiers $ids,
        private NewsPosts $posts,
        private BookingDocuments $documents,
        private Regional $regional,
        private Clock $clock,
    ) {}

    public function areas(): JsonResponse
    {
        return self::json($this->fields->areas());
    }

    public function areaBookings(Request $request, string $area): JsonResponse
    {
        $areas = $this->areaTree($area);
        $from = $this->day($request->query('from')) ?? $this->clock->now();
        $until = $this->day($request->query('until')) ?? $from->modify('+1 year');
        if ($until <= $from || $until > $from->modify('+'.self::MAX_DAYS.' days')) {
            return response()->json(['error' => 'period_not_valid'], 400);
        }

        return self::json($this->fields->bookings($this->records->bookings($areas, $from, $until)));
    }

    public function areaPosts(string $area): JsonResponse
    {
        return self::json(array_map(fn (NewsPost $post): array => $this->postFields($post), $this->records->posts($this->areaTree($area))));
    }

    /** The home page as ADR-0099 arranges it, with the posts public output shows (FR-PUB-028 to FR-PUB-033). */
    public function home(): JsonResponse
    {
        $home = $this->posts->home();
        $slots = [];
        for ($slot = 1; $slot <= $home->count; $slot++) {
            $post = $home->slots[$slot] ?? null;
            $slots[] = ['position' => $slot, 'post' => $post !== null && PublishedRecords::shown($post) ? $this->postFields($post) : null];
        }

        return self::json([
            'slots' => $slots,
            'more' => array_values(array_map(fn (NewsPost $post): array => $this->postFields($post), array_filter($home->overview, PublishedRecords::shown(...)))),
        ]);
    }

    public function booking(string $booking): JsonResponse
    {
        $record = $this->records->booking($this->record(PublishedFields::BOOKING, $booking)) ?? throw new NotFoundHttpException;

        return self::json($this->fields->booking($record));
    }

    public function post(string $post): JsonResponse
    {
        return self::json($this->postFields($this->published($post)));
    }

    /** A file of a published post, under its own name (INT-WEB-015 criterion 3, INT-WEB-020 criterion 3). */
    public function postFile(string $post, string $file): Response
    {
        $record = $this->published($post);
        $found = $this->posts->file($record->id, $this->record(PublishedFields::POST_FILE, $file));
        if ($found === null && $record->image?->file === $this->record(PublishedFields::POST_FILE, $file)) {
            $found = $this->posts->image($record->id);
        }

        return self::file($found ?? throw new NotFoundHttpException);
    }

    /** An image of a published post in one of the declared widths (ADR-0100 item 6). */
    public function postImage(string $post, string $file, int $width): Response
    {
        $record = $this->published($post);

        return self::file($this->posts->scaled($record->id, $this->record(PublishedFields::POST_FILE, $file), $width) ?? throw new NotFoundHttpException);
    }

    /** An external document of a published booking (INT-WEB-003 criterion 1). */
    public function document(string $booking, string $document): Response
    {
        $record = $this->records->booking($this->record(PublishedFields::BOOKING, $booking)) ?? throw new NotFoundHttpException;
        $found = $this->documents->find($record->id, $this->record(PublishedFields::DOCUMENT, $document));
        if ($found === null || $found->audience !== DocumentAudience::External) {
            throw new NotFoundHttpException;
        }

        return self::download($this->documents->content($found), $found->type->mediaType(), $found->fileName);
    }

    /** @return array<string, mixed> */
    private function postFields(NewsPost $post): array
    {
        $booking = $this->records->eventBooking($post);

        return $this->fields->post($post, $booking === null ? null : $this->ids->of(PublishedFields::BOOKING, $booking->id));
    }

    private function published(string $post): NewsPost
    {
        return $this->records->post($this->record(PublishedFields::POST, $post)) ?? throw new NotFoundHttpException;
    }

    /** @return list<int> */
    private function areaTree(string $area): array
    {
        $areas = $this->records->subtree($this->record(PublishedFields::AREA, $area));

        return $areas === [] ? throw new NotFoundHttpException : $areas;
    }

    private function record(string $kind, string $public): int
    {
        return $this->ids->record($kind, $public) ?? throw new NotFoundHttpException;
    }

    /** The beginning of a day in the tenant's zone, from `YYYY-MM-DD`. */
    private function day(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone($this->regional->current()->timeZone));

        return $day === false || $day->format('Y-m-d') !== $value ? null : $day;
    }

    private static function json(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function file(PostFile $file): Response
    {
        return self::download($file->content, $file->mimeType, $file->name, str_starts_with($file->mimeType, 'image/'));
    }

    private static function download(string $content, string $type, string $name, bool $inline = false): Response
    {
        $name = str_replace(['/', '\\'], '_', $name === '' ? 'file' : $name);
        $fallback = str_replace('%', '_', Str::ascii($name));

        return new Response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback === '' ? 'file' : $fallback),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
