<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\ScopedToken;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Accounts\Contracts\TokenState;
use App\Modules\Accounts\Contracts\TokenSummary;
use App\Modules\Accounts\Contracts\TokenUse;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * The tenant's `access_tokens` (ADR-0045): a token is `pt_` and 32 random bytes in base64url, stored
 * only as its SHA-256 hash, bound to its account, kind and scope.
 */
final readonly class AccessTokenTable implements AccessTokens
{
    public const string TABLE = 'access_tokens';

    public const string PREFIX = 'pt_';

    public const int TEXT_LENGTH = 100;

    /** ADR-0046: the lifetime of a personal page token while the tenant set none. */
    public const int DEFAULT_PERSONAL_PAGE_DAYS = 90;

    /** The tenant's setting of the days a personal page token lives (ADR-0084 item 5). */
    public const string PERSONAL_PAGE_DAYS = 'tokens.personal_page_days';

    public function __construct(private AuditTrail $audit, private Clock $clock, private TenantSettings $settings) {}

    public function issue(int $account, TokenKind $kind, string $scope, string $label): IssuedToken
    {
        foreach (['scope' => $scope, 'label' => $label] as $name => $text) {
            if ($text === '' || mb_strlen($text) > self::TEXT_LENGTH) {
                throw new InvalidArgumentException("The {$name} of a token must have 1 to ".self::TEXT_LENGTH.' characters.');
            }
        }

        return DB::transaction(function () use ($account, $kind, $scope, $label): IssuedToken {
            $issued = $this->insert($account, $kind, $scope, $label);
            $this->audit->record('tokens.issued', 'access_token', $issued->id, null, ['kind' => $kind->value]);

            return $issued;
        });
    }

    public function authenticate(#[SensitiveParameter] string $token, TokenKind $kind, string $scope): ?int
    {
        $use = $this->identify($token, $kind);

        return $use !== null && $use->scope === $scope ? $use->account : null;
    }

    public function identify(#[SensitiveParameter] string $token, TokenKind $kind): ?TokenUse
    {
        if (! str_starts_with($token, self::PREFIX)) {
            return null;
        }
        $row = $this->stillWorking()
            ->join('accounts', 'accounts.id', '=', self::TABLE.'.account_id')
            ->where(self::TABLE.'.token_hash', self::hash($token))
            ->where(self::TABLE.'.kind', $kind->value)
            ->where('accounts.status', AccountStatus::Active->value)
            ->first([self::TABLE.'.id', self::TABLE.'.account_id', self::TABLE.'.scope', self::TABLE.'.expires_at']);
        if ($row === null) {
            return null;
        }
        $fields = get_object_vars($row);
        DB::table(self::TABLE)->where('id', $fields['id'])->update(['last_used_at' => $this->clock->now(), 'use_count' => DB::raw('use_count + 1')]);

        return new TokenUse(self::int($fields['account_id'] ?? null), self::text($fields['scope'] ?? null), self::time($fields['expires_at'] ?? null) ?? 0, self::int($fields['id'] ?? null));
    }

    public function working(TokenKind $kind, ?string $scope = null): array
    {
        $rows = $this->stillWorking()
            ->join('accounts', 'accounts.id', '=', self::TABLE.'.account_id')
            ->where(self::TABLE.'.kind', $kind->value)
            ->when($scope !== null, static fn (Builder $query) => $query->where(self::TABLE.'.scope', $scope))
            ->orderByDesc(self::TABLE.'.id')
            ->get([self::TABLE.'.id', self::TABLE.'.account_id', self::TABLE.'.scope', self::TABLE.'.created_at', self::TABLE.'.expires_at', self::TABLE.'.last_used_at', 'accounts.status']);

        return array_values($rows->map(static function (object $row): ScopedToken {
            $fields = get_object_vars($row);

            return new ScopedToken(
                self::int($fields['id'] ?? null),
                self::int($fields['account_id'] ?? null),
                self::text($fields['scope'] ?? null),
                self::time($fields['created_at'] ?? null) ?? 0,
                self::time($fields['expires_at'] ?? null) ?? 0,
                self::time($fields['last_used_at'] ?? null),
                ($fields['status'] ?? null) === AccountStatus::Active->value,
            );
        })->all());
    }

    public function issueOnly(int $account, TokenKind $kind, string $scope, string $label): IssuedToken
    {
        return DB::transaction(function () use ($account, $kind, $scope, $label): IssuedToken {
            $this->revokeScope($kind, $scope);

            return $this->issue($account, $kind, $scope, $label);
        });
    }

    public function revokeScope(TokenKind $kind, string $scope): int
    {
        return DB::transaction(function () use ($kind, $scope): int {
            $ids = array_map(self::int(...), $this->stillWorking()->where('kind', $kind->value)->where('scope', $scope)->pluck('id')->all());
            if ($ids === []) {
                return 0;
            }
            DB::table(self::TABLE)->whereIn('id', $ids)->update(['revoked_at' => $this->clock->now()]);
            foreach ($ids as $id) {
                $this->audit->record('tokens.revoked', 'access_token', $id, null, ['by' => 'scope', 'kind' => $kind->value]);
            }

            return count($ids);
        });
    }

    public function personalPageDays(): int
    {
        $days = $this->settings->get(self::PERSONAL_PAGE_DAYS);

        return $days !== null && self::validDays((int) $days) ? (int) $days : self::DEFAULT_PERSONAL_PAGE_DAYS;
    }

    public function setPersonalPageDays(int $days): bool
    {
        if (! self::validDays($days)) {
            return false;
        }
        $this->settings->put(self::PERSONAL_PAGE_DAYS, (string) $days);

        return true;
    }

    public function of(int $account): array
    {
        return array_values(DB::table(self::TABLE)
            ->where('account_id', $account)
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $row): TokenSummary => $this->summary($row))
            ->all());
    }

    public function revoke(int $account, int $token): bool
    {
        return DB::transaction(function () use ($account, $token): bool {
            $revoked = $this->stillWorking()->where('account_id', $account)->where('id', $token)->update(['revoked_at' => $this->clock->now()]) === 1;
            if ($revoked) {
                $this->audit->record('tokens.revoked', 'access_token', $token, null, ['by' => 'holder']);
            }

            return $revoked;
        });
    }

    public function rotate(int $account, int $token): ?IssuedToken
    {
        return DB::transaction(function () use ($account, $token): ?IssuedToken {
            $row = $this->stillWorking()->where('account_id', $account)->where('id', $token)->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }
            $fields = get_object_vars($row);
            $kind = TokenKind::from(is_string($fields['kind'] ?? null) ? $fields['kind'] : '');
            $issued = $this->insert($account, $kind, self::text($fields['scope'] ?? null), self::text($fields['label'] ?? null));
            $now = $this->clock->now();
            $overlap = $kind->overlapSeconds();
            $ends = $now->modify("+{$overlap} seconds");
            $expires = self::time($fields['expires_at'] ?? null) ?? 0;
            DB::table(self::TABLE)->where('id', $token)->update([
                'replaced_by' => $issued->id,
                ...($overlap === 0 ? ['revoked_at' => $now] : ['expires_at' => $ends->getTimestamp() < $expires ? $ends : self::at($expires)]),
            ]);
            $this->audit->record('tokens.rotated', 'access_token', $token, null, ['kind' => $kind->value, 'replaced_by' => $issued->id]);

            return $issued;
        });
    }

    public function revokeAll(int $account): int
    {
        return DB::transaction(function () use ($account): int {
            $ids = array_map(self::int(...), $this->stillWorking()->where('account_id', $account)->pluck('id')->all());
            if ($ids === []) {
                return 0;
            }
            DB::table(self::TABLE)->whereIn('id', $ids)->update(['revoked_at' => $this->clock->now()]);
            $this->audit->record('tokens.revoked', 'account', $account, null, ['by' => 'administrator', 'tokens' => $ids]);

            return count($ids);
        });
    }

    public function activeCount(int $account): int
    {
        return $this->stillWorking()->where('account_id', $account)->count();
    }

    private function insert(int $account, TokenKind $kind, string $scope, string $label): IssuedToken
    {
        $value = self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = $this->clock->now();
        // A personal page lives as long as the tenant allows (ADR-0084 item 5), the other kinds as ADR-0046 says.
        $expires = $now->modify($kind === TokenKind::PersonalPage ? '+'.$this->personalPageDays().' days' : $kind->lifetime());
        $id = DB::table(self::TABLE)->insertGetId([
            'account_id' => $account,
            'kind' => $kind->value,
            'scope' => $scope,
            'label' => $label,
            'token_hash' => self::hash($value),
            'created_at' => $now,
            'expires_at' => $expires,
        ]);

        return new IssuedToken($id, $value, $expires->getTimestamp());
    }

    /** Tokens that still work: neither revoked nor expired. */
    private function stillWorking(): Builder
    {
        return DB::table(self::TABLE)
            ->whereNull(self::TABLE.'.revoked_at')
            ->where(self::TABLE.'.expires_at', '>', $this->clock->now());
    }

    private function summary(object $row): TokenSummary
    {
        $fields = get_object_vars($row);
        $expires = self::time($fields['expires_at'] ?? null) ?? 0;
        $state = match (true) {
            ($fields['revoked_at'] ?? null) !== null => TokenState::Revoked,
            $expires <= $this->clock->now()->getTimestamp() => TokenState::Expired,
            default => TokenState::Active,
        };

        return new TokenSummary(
            self::int($fields['id'] ?? null),
            TokenKind::from(self::text($fields['kind'] ?? null)),
            self::text($fields['label'] ?? null),
            self::time($fields['created_at'] ?? null) ?? 0,
            $expires,
            self::time($fields['last_used_at'] ?? null),
            $state,
            self::text($fields['scope'] ?? null),
            self::int($fields['use_count'] ?? null),
        );
    }

    private static function validDays(int $days): bool
    {
        return $days >= 1 && $days <= self::MAX_PERSONAL_PAGE_DAYS;
    }

    private static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function time(mixed $value): ?int
    {
        return is_string($value) ? (new DateTimeImmutable($value, new DateTimeZone('UTC')))->getTimestamp() : null;
    }

    private static function at(int $timestamp): DateTimeImmutable
    {
        return (new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('UTC'));
    }
}
