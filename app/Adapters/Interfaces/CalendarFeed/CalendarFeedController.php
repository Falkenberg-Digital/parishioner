<?php

declare(strict_types=1);

namespace App\Adapters\Interfaces\CalendarFeed;

use App\Modules\Lists\Contracts\CalendarFeeds;
use App\Platform\Export\FeedCache;
use App\Platform\Export\ICalendar;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SensitiveParameter;

/**
 * A calendar feed (FR-LST-037, INT-CAL-002, ADR-0102 items 5 and 10): the token is checked at every
 * request, so a revoked or expired address answers nothing at once; the calendar behind a working
 * one is computed at most once per refresh interval.
 */
final readonly class CalendarFeedController
{
    public function __construct(private CalendarFeeds $feeds, private FeedCalendar $calendar, private FeedCache $cache) {}

    public function show(Request $request, #[SensitiveParameter] string $token): Response
    {
        $feed = $this->feeds->open($token);
        if ($feed === null) {
            return new Response('', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $body = $this->cache->remember($feed->token, fn (): string => $this->calendar->of($this->feeds->select($feed), $request->getHost()));

        return new Response($body, 200, [
            'Content-Type' => ICalendar::MEDIA_TYPE,
            'Content-Disposition' => 'inline; filename="feed.ics"',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
