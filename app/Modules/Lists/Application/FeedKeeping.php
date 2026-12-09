<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Accounts\Contracts\TokenState;
use App\Modules\Accounts\Contracts\TokenSummary;
use App\Modules\Lists\Contracts\CalendarFeed;
use App\Modules\Lists\Contracts\CalendarFeeds;
use App\Modules\Lists\Contracts\FeedAccess;
use App\Modules\Lists\Contracts\FeedSelection;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\SavedLists;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateInterval;
use DateTimeZone;
use SensitiveParameter;

/**
 * Calendar feeds on the access tokens of Accounts (ADR-0102 items 3 to 6): a feed reads its list as
 * its account would at the moment of the request, from a month back, at most 2,000 bookings.
 */
final readonly class FeedKeeping implements CalendarFeeds
{
    public function __construct(
        private AccessTokens $tokens,
        private Accounts $accounts,
        private Permissions $permissions,
        private SavedLists $lists,
        private ListEvaluation $evaluation,
        private Regional $regional,
        private Clock $clock,
    ) {}

    public function subscribe(ListReader $reader, int $list, FeedFormat $format, string $label): ?IssuedToken
    {
        $found = $this->lists->find($reader, $list);
        if ($found === null || $found->definition === null || $found->archived) {
            return null;
        }

        return $this->tokens->issue($reader->account, TokenKind::Feed, FeedScope::of($list, $format), mb_substr($label === '' ? 'list '.$list : $label, 0, 100));
    }

    public function feeds(ListReader $reader, ?int $list = null): array
    {
        $feeds = [];
        foreach ($this->tokens->of($reader->account) as $token) {
            $scope = $token->kind === TokenKind::Feed && $token->state !== TokenState::Revoked ? FeedScope::read($token->scope) : null;
            if ($scope !== null && ($list === null || $scope[0] === $list)) {
                $feeds[] = self::feed($token, ...$scope);
            }
        }

        return $feeds;
    }

    public function end(ListReader $reader, int $token): bool
    {
        foreach ($this->feeds($reader) as $feed) {
            if ($feed->token === $token) {
                return $this->tokens->revoke($reader->account, $token);
            }
        }

        return false;
    }

    public function open(#[SensitiveParameter] string $token): ?FeedAccess
    {
        $use = $this->tokens->identify($token, TokenKind::Feed);
        $scope = $use === null ? null : FeedScope::read($use->scope);

        return $use === null || $scope === null ? null : new FeedAccess($use->id, $use->account, $scope[0], $scope[1], $use->scope);
    }

    public function select(FeedAccess $feed): FeedSelection
    {
        $account = $this->accounts->find($feed->account);
        $reader = $account === null ? null : new ListReader($account->id, $account->personId, $this->permissions->allows($account->id, Permission::AdministerTenant));
        $list = $reader === null ? null : $this->lists->find($reader, $feed->list);
        if ($list === null && $this->lists->find(new ListReader($feed->account, 0, true), $feed->list) === null) {
            // The list was deleted: an empty calendar this once, and the address ends (INT-CAL-019).
            $this->tokens->revokeScope(TokenKind::Feed, $feed->scope);
        }
        if ($reader === null || $list === null || $list->definition === null || $list->archived) {
            return new FeedSelection($feed->account, $feed->format, null, []);
        }
        $zone = new DateTimeZone($this->regional->current()->timeZone);
        $from = $this->clock->now()->setTimezone($zone)->sub(new DateInterval('P'.self::PAST_DAYS.'D'))->format('Y-m-d');

        return new FeedSelection($feed->account, $feed->format, $list->name, $this->evaluation->page($list->definition, 0, self::MAX_ENTRIES, new ListView($reader->person, from: $from)));
    }

    private static function feed(TokenSummary $token, int $list, FeedFormat $format): CalendarFeed
    {
        return new CalendarFeed($token->id, $list, $token->label, $format, $token->createdAt, $token->expiresAt, $token->lastUsedAt, $token->uses, $token->state);
    }
}
