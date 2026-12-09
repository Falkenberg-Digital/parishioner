<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\ExportProfile;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Platform\Time\Clock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** The tenant's `export_profiles` (ADR-0102 item 1): one row per profile, at most one default per account. */
final readonly class ExportProfileTable implements ExportProfiles
{
    private const string TABLE = 'export_profiles';

    public function __construct(private Clock $clock) {}

    public function of(int $account): array
    {
        return array_values(DB::table(self::TABLE)->where('account_id', $account)->orderBy('name')->orderBy('id')->get()
            ->map(static fn (object $row): ExportProfile => self::profile($row))->all());
    }

    public function find(int $account, int $profile): ?ExportProfile
    {
        $row = DB::table(self::TABLE)->where('account_id', $account)->where('id', $profile)->first();

        return $row === null ? null : self::profile($row);
    }

    public function add(int $account, string $name, FeedFormat $format, bool $default, array $file = []): ?int
    {
        try {
            return DB::transaction(function () use ($account, $name, $format, $default, $file): int {
                $this->clearDefault($account, $default);
                $now = $this->clock->now();

                return DB::table(self::TABLE)->insertGetId([
                    'account_id' => $account, 'name' => $name, 'feed_format' => $format->value,
                    'options' => json_encode($file, JSON_THROW_ON_ERROR), 'is_default' => $default, 'created_at' => $now, 'changed_at' => $now,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function change(int $account, int $profile, string $name, FeedFormat $format, bool $default, array $file = []): bool
    {
        try {
            return DB::transaction(function () use ($account, $profile, $name, $format, $default, $file): bool {
                if (! DB::table(self::TABLE)->where('account_id', $account)->where('id', $profile)->lockForUpdate()->exists()) {
                    return false;
                }
                $this->clearDefault($account, $default);
                DB::table(self::TABLE)->where('id', $profile)->update([
                    'name' => $name, 'feed_format' => $format->value, 'options' => json_encode($file, JSON_THROW_ON_ERROR),
                    'is_default' => $default, 'changed_at' => $this->clock->now(),
                ]);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    public function delete(int $account, int $profile): bool
    {
        return DB::table(self::TABLE)->where('account_id', $account)->where('id', $profile)->delete() === 1;
    }

    public function default(int $account): ?ExportProfile
    {
        $row = DB::table(self::TABLE)->where('account_id', $account)->where('is_default', true)->first();

        return $row === null ? null : self::profile($row);
    }

    public function feedFormat(int $account, ?int $profile = null): FeedFormat
    {
        $chosen = $profile === null ? null : $this->find($account, $profile);
        if ($chosen !== null) {
            return $chosen->feedFormat;
        }
        $value = DB::table(self::TABLE)->where('account_id', $account)->where('is_default', true)->value('feed_format');

        return FeedFormat::tryFrom(is_string($value) ? $value : '') ?? FeedFormat::Standard;
    }

    private function clearDefault(int $account, bool $default): void
    {
        if ($default) {
            DB::table(self::TABLE)->where('account_id', $account)->update(['is_default' => false]);
        }
    }

    private static function profile(object $row): ExportProfile
    {
        $fields = get_object_vars($row);
        $id = $fields['id'] ?? null;
        $name = $fields['name'] ?? null;
        $format = $fields['feed_format'] ?? null;
        $options = is_string($fields['options'] ?? null) ? json_decode($fields['options'], true) : null;
        $file = [];
        foreach (is_array($options) ? $options : [] as $key => $value) {
            if (is_string($key) && (is_scalar($value) || $value === null)) {
                $file[$key] = is_float($value) ? (int) $value : $value;
            }
        }

        return new ExportProfile(
            is_numeric($id) ? (int) $id : 0,
            is_string($name) ? $name : '',
            FeedFormat::tryFrom(is_string($format) ? $format : '') ?? FeedFormat::Standard,
            (bool) ($fields['is_default'] ?? false),
            $file,
        );
    }
}
