<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\SessionDeadlines;
use App\Modules\Accounts\Contracts\Sessions;
use App\Modules\Accounts\Contracts\SessionSummary;
use App\Modules\Accounts\Domain\SessionLimits;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The sessions of the current tenant (ADR-0033): the limits from the tenant's settings, the instants
 * a session keeps for them, and the rows of the tenant's `sessions` table.
 */
final readonly class SessionTable implements Sessions
{
    /** The instant the user signed in to the session, in Unix seconds. */
    public const string SIGNED_IN_AT = 'accounts.signed_in_at';

    /** The instant of the session's last request, in Unix seconds. */
    public const string LAST_REQUEST_AT = 'accounts.last_request_at';

    public const string IDLE_SETTING = 'session.idle_minutes';

    public const string LIFETIME_SETTING = 'session.absolute_minutes';

    public function __construct(private DatabaseManager $databases, private TenantSettings $settings, private Clock $clock, private AuditTrail $audit) {}

    /** The tenant's limits; values that were never set, or are out of bounds, give way to the defaults. */
    public function limits(): SessionLimits
    {
        $idle = $this->settings->get(self::IDLE_SETTING);
        $lifetime = $this->settings->get(self::LIFETIME_SETTING);
        $defaults = SessionLimits::defaults();
        try {
            return new SessionLimits(
                $idle !== null && ctype_digit($idle) ? (int) $idle : $defaults->idleMinutes,
                $lifetime !== null && ctype_digit($lifetime) ? (int) $lifetime : $defaults->absoluteMinutes,
            );
        } catch (InvalidArgumentException) {
            return $defaults;
        }
    }

    /** Records that a user signed in to the session now. */
    public function signedIn(Session $session): void
    {
        $now = $this->clock->now()->getTimestamp();
        $session->put(self::SIGNED_IN_AT, $now);
        $session->put(self::LAST_REQUEST_AT, $now);
    }

    /**
     * Records a request of a signed-in session, or refuses it when the session is past its limits.
     *
     * @return bool whether the session may go on
     */
    public function touch(Session $session): bool
    {
        $now = $this->clock->now()->getTimestamp();
        $signedInAt = self::instant($session, self::SIGNED_IN_AT) ?? $now;
        $lastRequestAt = self::instant($session, self::LAST_REQUEST_AT) ?? $now;
        if (! $this->limits()->allows($signedInAt, $lastRequestAt, $now)) {
            return false;
        }
        $session->put(self::SIGNED_IN_AT, $signedInAt);
        $session->put(self::LAST_REQUEST_AT, $now);

        return true;
    }

    public function deadlines(array $session): ?SessionDeadlines
    {
        $instants = $session['accounts'] ?? null;
        $signedInAt = is_array($instants) ? $instants['signed_in_at'] ?? null : null;
        $lastRequestAt = is_array($instants) ? $instants['last_request_at'] ?? null : null;
        if (! is_int($signedInAt) || ! is_int($lastRequestAt)) {
            return null;
        }
        $limits = $this->limits();

        return new SessionDeadlines($limits->idleEndsAt($lastRequestAt), $limits->lifetimeEndsAt($signedInAt));
    }

    public function of(int $account, string $currentSessionId): array
    {
        $rows = $this->table()->where('user_id', $account)->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'started_at', 'last_activity']);
        $sessions = [];
        foreach ($rows as $row) {
            $id = self::text($row, 'id') ?? '';
            $started = get_object_vars($row)['started_at'] ?? null;
            $sessions[] = new SessionSummary(
                self::handle($id),
                self::text($row, 'ip_address'),
                self::text($row, 'user_agent'),
                is_numeric($started) ? (int) $started : null,
                (int) (is_numeric($last = get_object_vars($row)['last_activity'] ?? 0) ? $last : 0),
                hash_equals($id, $currentSessionId),
            );
        }

        return $sessions;
    }

    public function end(int $account, string $handle, string $currentSessionId): bool
    {
        foreach ($this->table()->where('user_id', $account)->where('id', '!=', $currentSessionId)->pluck('id') as $id) {
            if (is_string($id) && hash_equals(self::handle($id), $handle) && $this->table()->where('id', $id)->delete() === 1) {
                $this->audit->record('accounts.sessions-ended', 'account', $account, null, ['sessions' => 1]);

                return true;
            }
        }

        return false;
    }

    public function endAll(int $account): int
    {
        return $this->endOthers($account, '');
    }

    public function endOthers(int $account, string $currentSessionId): int
    {
        $ended = $this->table()->where('user_id', $account)->where('id', '!=', $currentSessionId)->delete();
        // A remember-me cookie made before ADR-0033 must not sign the other devices in again.
        $this->databases->connection()->table('accounts')->where('id', $account)->update(['remember_token' => Str::random(60)]);
        if ($ended > 0) {
            $this->audit->record('accounts.sessions-ended', 'account', $account, null, ['sessions' => $ended]);
        }

        return $ended;
    }

    /** The name of a session that the browser may see: not its identifier, which is a credential. */
    private static function handle(string $id): string
    {
        return substr(hash('sha256', 'session-handle|'.$id), 0, 32);
    }

    private function table(): Builder
    {
        return $this->databases->connection()->table('sessions');
    }

    private static function instant(Session $session, string $key): ?int
    {
        $value = $session->get($key);

        return is_int($value) ? $value : null;
    }

    private static function text(object $row, string $field): ?string
    {
        $value = get_object_vars($row)[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
