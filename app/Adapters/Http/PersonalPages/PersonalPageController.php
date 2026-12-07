<?php

declare(strict_types=1);

namespace App\Adapters\Http\PersonalPages;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\ResourceNames;
use App\Modules\Lists\Contracts\PersonalAssignment;
use App\Modules\Lists\Contracts\PersonalPages;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Infrastructure\Settings\TenantName;
use App\Platform\Localisation\Regional;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Inertia\Inertia;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The personal page a token opens without a sign-in (FR-LST-076, FR-LST-077, ADR-0084 items 1 and 7
 * to 12): one person's assignments, read-only. Every token that opens no page gets the same answer.
 */
final readonly class PersonalPageController
{
    public function __construct(
        private PersonalPages $pages,
        private People $people,
        private ResourceNames $resources,
        private BookingCatalogs $catalogs,
        private CatalogNames $names,
        private TenantName $tenant,
        private Regional $regional,
    ) {}

    public function show(Request $request, #[SensitiveParameter] string $token): Response
    {
        $page = $this->pages->open($token);
        if ($page === null) {
            return self::guarded(Inertia::render('personal/Unavailable')->toResponse($request)->setStatusCode(404));
        }
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->name;
        }
        $roles = $this->entries(CatalogKind::Role);
        $services = $this->entries(CatalogKind::Service);
        $word = static function (string $key): string {
            $text = __($key);

            return is_string($text) ? $text : $key;
        };

        return self::guarded(Inertia::render('personal/Page', [
            'person' => $this->people->displayName($page->person),
            'tenant' => $this->tenant->current(),
            'from' => $this->noon($page->from),
            'until' => $this->noon($page->until),
            'expiresAt' => $page->expiresAt,
            'more' => $page->more,
            'max' => PersonalPages::MAX_SHOWN,
            'assignments' => array_map(static fn (PersonalAssignment $assignment): array => [
                'title' => $assignment->title,
                'start' => $assignment->startsAt->getTimestamp(),
                'end' => $assignment->endsAt->getTimestamp(),
                'rooms' => self::named($assignment->rooms, $rooms),
                'parts' => [
                    ...($assignment->organizer ? [$word('bookings.field.organizer')] : []),
                    ...($assignment->contributor ? [$word('personal.part.contributor')] : []),
                    ...self::named($assignment->roles, $roles),
                    ...self::named($assignment->services, $services),
                ],
            ], $page->assignments),
        ])->toResponse($request));
    }

    /**
     * The names of the records that still exist, in the given order.
     *
     * @param  list<int>  $ids
     * @param  array<int, string>  $names
     * @return list<string>
     */
    private static function named(array $ids, array $names): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($names[$id])) {
                $found[] = $names[$id];
            }
        }

        return $found;
    }

    /** @return array<int, string> the names of a catalog as the reader sees them, by entry */
    private function entries(CatalogKind $kind): array
    {
        $names = [];
        foreach ($this->catalogs->entries($kind) as $entry) {
            $names[$entry->id] = $this->names->of($entry);
        }

        return $names;
    }

    /** The Unix second of noon on a local day, which the browser formats as that day. */
    private function noon(string $day): int
    {
        return (new DateTimeImmutable($day.' 12:00', new DateTimeZone($this->regional->current()->timeZone)))->getTimestamp();
    }

    /** Nothing keeps the page or lists it (ADR-0084 item 12); other sites learn no address from it (ADR-0040). */
    private static function guarded(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
