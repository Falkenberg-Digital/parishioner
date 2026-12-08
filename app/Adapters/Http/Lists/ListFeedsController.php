<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Accounts\Contracts\ExportProfile;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Lists\Contracts\CalendarFeed;
use App\Modules\Lists\Contracts\CalendarFeeds;
use App\Modules\Lists\Contracts\SavedLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Subscribing to a saved list as a calendar feed (FR-LST-037, FR-LST-061, INT-CAL-003, INT-CAL-010,
 * INT-CAL-012, ADR-0102 item 3): the account's feeds of the list, a new one in the format of a
 * profile or a chosen format, its address shown once, and its end.
 */
final readonly class ListFeedsController
{
    public function __construct(
        private CalendarFeeds $feeds,
        private SavedLists $lists,
        private ListReaders $readers,
        private ListNames $names,
        private ExportProfiles $profiles,
    ) {}

    public function index(Request $request, int $list): Response
    {
        return $this->page($request, $list, null);
    }

    public function store(Request $request, int $list): Response
    {
        $reader = $this->readers->of($request);
        $input = Validator::make($request->all(), [
            'format' => ['required', Rule::enum(FeedFormat::class)],
        ])->validate();
        $format = FeedFormat::from(is_string($input['format']) ? $input['format'] : '');
        $saved = $this->lists->find($reader, $list) ?? throw new NotFoundHttpException;
        $issued = $this->feeds->subscribe($reader, $list, $format, $this->names->of($saved));
        if ($issued === null) {
            throw new NotFoundHttpException;
        }

        return $this->page($request, $list, $issued);
    }

    public function destroy(Request $request, int $list, int $accessToken): RedirectResponse
    {
        if ($this->feeds->end($this->readers->of($request), $accessToken)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('feeds.ended')]);
        }

        return to_route('lists.feeds.index', ['list' => $list]);
    }

    private function page(Request $request, int $list, ?IssuedToken $issued): Response
    {
        $reader = $this->readers->of($request);
        $saved = $this->lists->find($reader, $list);
        if ($saved === null || $saved->definition === null || $saved->archived) {
            throw new NotFoundHttpException;
        }
        $account = $reader->account;

        return Inertia::render('lists/Feeds', [
            'list' => ['id' => $saved->id, 'name' => $this->names->of($saved)],
            'feeds' => array_map(static fn (CalendarFeed $feed): array => [
                'id' => $feed->token,
                'format' => $feed->format->value,
                'createdAt' => $feed->createdAt,
                'expiresAt' => $feed->expiresAt,
                'lastUsedAt' => $feed->lastUsedAt,
                'uses' => $feed->uses,
                'state' => $feed->state->value,
            ], $this->feeds->feeds($reader, $list)),
            'profiles' => array_map(static fn (ExportProfile $profile): array => [
                'id' => $profile->id, 'name' => $profile->name, 'format' => $profile->feedFormat->value, 'isDefault' => $profile->isDefault,
            ], $this->profiles->of($account)),
            'formats' => array_map(static fn (FeedFormat $format): string => $format->value, FeedFormat::cases()),
            'defaultFormat' => $this->profiles->feedFormat($account)->value,
            'issued' => $issued === null ? null : ['url' => route('feeds.show', ['token' => $issued->value]), 'expiresAt' => $issued->expiresAt],
        ]);
    }
}
