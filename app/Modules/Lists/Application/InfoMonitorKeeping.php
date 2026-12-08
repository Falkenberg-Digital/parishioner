<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\ScopedToken;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Lists\Contracts\InfoMonitorAddress;
use App\Modules\Lists\Contracts\InfoMonitors;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Time\Clock;
use SensitiveParameter;

/**
 * Info monitors on the access tokens of Accounts and the evaluation of saved lists (ADR-0101): the
 * token of a monitor has the scope `list:{id}`, and a list has one working token at a time. The
 * monitor reads the list as an administrator would, so that it shows what its issuer chose.
 */
final readonly class InfoMonitorKeeping implements InfoMonitors
{
    /** Bookings evaluated per step while looking for those that have not ended. */
    private const int STEP = 500;

    /** Steps at most, so that a list of many past bookings costs a bounded amount. */
    private const int STEPS = 10;

    public function __construct(
        private AccessTokens $tokens,
        private SavedLists $lists,
        private ListEvaluation $evaluation,
        private Bookings $bookings,
        private Clock $clock,
    ) {}

    public function issue(ListReader $actor, int $list): ?IssuedToken
    {
        $found = $actor->administers ? $this->lists->find($actor, $list) : null;
        if ($found === null || $found->definition === null) {
            return null;
        }

        return $this->tokens->issueOnly($actor->account, TokenKind::InfoMonitor, MonitorScope::of($list), mb_substr($found->name ?? 'list '.$list, 0, 100));
    }

    public function revoke(ListReader $actor, int $list): ?int
    {
        return $actor->administers ? $this->tokens->revokeScope(TokenKind::InfoMonitor, MonitorScope::of($list)) : null;
    }

    public function addresses(): array
    {
        $addresses = [];
        foreach ($this->tokens->working(TokenKind::InfoMonitor) as $token) {
            $list = MonitorScope::list($token->scope);
            if ($list !== null) {
                $addresses[] = self::addressOf($token, $list);
            }
        }

        return $addresses;
    }

    public function open(#[SensitiveParameter] string $token): ?array
    {
        $use = $this->tokens->identify($token, TokenKind::InfoMonitor);
        $id = $use === null ? null : MonitorScope::list($use->scope);
        $list = $use === null || $id === null ? null : $this->lists->find(new ListReader($use->account, 0, true), $id);
        if ($list === null || $list->definition === null || $list->archived) {
            return null;
        }
        $now = $this->clock->now();
        $shown = [];
        for ($step = 0; $step < self::STEPS && count($shown) < self::MAX_SHOWN; $step++) {
            $ids = $this->evaluation->page($list->definition, $step * self::STEP, self::STEP);
            $current = array_filter($this->bookings->some($ids), static fn (Booking $booking): bool => $booking->endsAt > $now);
            $order = array_flip($ids);
            usort($current, static fn (Booking $one, Booking $other): int => $order[$one->id] <=> $order[$other->id]);
            array_push($shown, ...array_map(static fn (Booking $booking): int => $booking->id, $current));
            if (count($ids) < self::STEP) {
                break;
            }
        }

        return array_slice($shown, 0, self::MAX_SHOWN);
    }

    private static function addressOf(ScopedToken $token, int $list): InfoMonitorAddress
    {
        return new InfoMonitorAddress($list, $token->account, $token->createdAt, $token->expiresAt, $token->lastUsedAt, $token->issuerActive);
    }
}
