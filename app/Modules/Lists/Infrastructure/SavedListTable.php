<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Application\SavedListStore;
use App\Modules\Lists\Application\StoredList;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\WeeklyAgenda;
use App\Modules\Lists\Domain\TrafficLightRules;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/** The saved lists and the marks of the accounts in the tenant's database (ADR-0079). */
final readonly class SavedListTable implements SavedListStore
{
    private const string TABLE = 'saved_lists';

    private const string FAVOURITES = 'list_favourites';

    private const string COLUMNS = 'list_columns';

    private const string LIGHTS = 'list_traffic_lights';

    private const string PREFERENCES = 'list_preferences';

    public function __construct(private DatabaseManager $databases, private Clock $clock) {}

    public function transaction(callable $work): mixed
    {
        return $this->db()->transaction(static fn () => $work());
    }

    public function all(): array
    {
        $rows = $this->db()->table(self::TABLE)->orderByRaw('built_in_key is null')->orderBy('id')->get()->all();

        return array_map(static fn (object $row): StoredList => self::stored(get_object_vars($row)), array_values($rows));
    }

    public function find(int $id): ?StoredList
    {
        $row = $this->db()->table(self::TABLE)->where('id', $id)->lockForUpdate()->first();

        return $row === null ? null : self::stored(get_object_vars($row));
    }

    public function names(?int $except): array
    {
        $names = $this->db()->table(self::TABLE)
            ->whereNotNull('name')
            ->when($except !== null, static fn ($query) => $query->where('id', '!=', $except))
            ->lockForUpdate()
            ->pluck('name')
            ->all();

        return array_values(array_filter($names, is_string(...)));
    }

    public function insert(array $values): int
    {
        $now = $this->clock->now();

        return $this->db()->table(self::TABLE)->insertGetId([...$values, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function update(int $id, array $values, bool $touch): void
    {
        if (array_key_exists('archived', $values)) {
            $values['archived_at'] = $values['archived'] === true ? $this->clock->now() : null;
            unset($values['archived']);
        }
        $this->db()->table(self::TABLE)->where('id', $id)->update($touch ? [...$values, 'updated_at' => $this->clock->now()] : $values);
    }

    public function delete(int $id): void
    {
        $this->db()->table(self::TABLE)->where('id', $id)->delete();
    }

    public function keepBuiltIn(array $wanted): void
    {
        $held = array_values(array_filter($this->db()->table(self::TABLE)->whereNotNull('built_in_key')->pluck('built_in_key')->all(), is_string(...)));
        $now = $this->clock->now();
        foreach (array_diff(array_keys($wanted), $held) as $key) {
            // The unique key keeps a second writer from doubling a list.
            $this->db()->table(self::TABLE)->insertOrIgnore([
                'built_in_key' => $key,
                'parish_id' => $wanted[$key],
                'visibility' => ListVisibility::AllUsers->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $gone = array_values(array_diff($held, array_keys($wanted)));
        if ($gone !== []) {
            $this->db()->table(self::TABLE)->whereIn('built_in_key', $gone)->delete();
        }
    }

    public function accounts(): array
    {
        $accounts = [
            ...$this->db()->table(self::TABLE)->whereNotNull('owner_account_id')->distinct()->pluck('owner_account_id')->all(),
            ...$this->db()->table(self::FAVOURITES)->distinct()->pluck('account_id')->all(),
            ...$this->db()->table(self::PREFERENCES)->pluck('account_id')->all(),
            ...$this->db()->table(self::COLUMNS)->distinct()->pluck('account_id')->all(),
            ...$this->db()->table(self::LIGHTS)->distinct()->pluck('account_id')->all(),
        ];

        return array_values(array_unique(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $accounts)));
    }

    public function forget(array $accounts): void
    {
        $this->db()->transaction(function () use ($accounts): void {
            $this->db()->table(self::FAVOURITES)->whereIn('account_id', $accounts)->delete();
            $this->db()->table(self::PREFERENCES)->whereIn('account_id', $accounts)->delete();
            $this->db()->table(self::COLUMNS)->whereIn('account_id', $accounts)->delete();
            $this->db()->table(self::LIGHTS)->whereIn('account_id', $accounts)->delete();
            $this->db()->table(self::TABLE)->whereIn('owner_account_id', $accounts)->where('visibility', ListVisibility::Private->value)->delete();
            $this->db()->table(self::TABLE)->whereIn('owner_account_id', $accounts)->update(['owner_account_id' => null]);
        });
    }

    public function favourites(int $account): array
    {
        return array_values(array_map(
            static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0,
            $this->db()->table(self::FAVOURITES)->where('account_id', $account)->pluck('list_id')->all(),
        ));
    }

    public function setFavourite(int $account, int $list, bool $favourite): void
    {
        if ($favourite) {
            $this->db()->table(self::FAVOURITES)->insertOrIgnore(['account_id' => $account, 'list_id' => $list]);
        } else {
            $this->db()->table(self::FAVOURITES)->where('account_id', $account)->where('list_id', $list)->delete();
        }
    }

    public function columns(int $account, int $list): ?array
    {
        $stored = $this->db()->table(self::COLUMNS)->where('account_id', $account)->where('list_id', $list)->value('columns');
        $columns = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($columns) ? array_values(array_filter($columns, is_string(...))) : null;
    }

    public function setColumns(int $account, int $list, ?array $columns): void
    {
        $chosen = $this->db()->table(self::COLUMNS)->where('account_id', $account)->where('list_id', $list);
        if ($columns === null) {
            $chosen->delete();
        } else {
            $this->db()->table(self::COLUMNS)->updateOrInsert(['account_id' => $account, 'list_id' => $list], ['columns' => json_encode($columns, JSON_THROW_ON_ERROR)]);
        }
    }

    public function lights(int $account): array
    {
        $lights = [];
        foreach ($this->db()->table(self::LIGHTS)->where('account_id', $account)->orderBy('list_id')->get() as $row) {
            $values = get_object_vars($row);
            $list = self::id($values['list_id'] ?? null);
            $stored = is_string($values['conditions'] ?? null) ? json_decode($values['conditions'], true) : null;
            $conditions = TrafficLightRules::read(is_array($stored) ? $stored : []);
            if ($list !== null && $conditions !== null && $conditions !== []) {
                $lights[$list] = ['conditions' => $conditions, 'hideAtZero' => (bool) ($values['hide_at_zero'] ?? false)];
            }
        }

        return $lights;
    }

    public function setLight(int $account, int $list, ?array $light): void
    {
        if ($light === null) {
            $this->db()->table(self::LIGHTS)->where('account_id', $account)->where('list_id', $list)->delete();
        } else {
            $this->db()->table(self::LIGHTS)->updateOrInsert(
                ['account_id' => $account, 'list_id' => $list],
                ['conditions' => json_encode($light['conditions'], JSON_THROW_ON_ERROR), 'hide_at_zero' => $light['hideAtZero']],
            );
        }
    }

    public function preferences(int $account): array
    {
        $row = $this->db()->table(self::PREFERENCES)->where('account_id', $account)->first();
        $values = $row === null ? [] : get_object_vars($row);

        return [
            'main' => self::id($values['main_list_id'] ?? null),
            'weekly' => is_string($values['weekly_agenda'] ?? null) ? $values['weekly_agenda'] : WeeklyAgenda::MAIN,
            'weeklyList' => self::id($values['weekly_list_id'] ?? null),
        ];
    }

    public function setPreferences(int $account, array $values): void
    {
        $columns = [];
        if (array_key_exists('main', $values)) {
            $columns['main_list_id'] = $values['main'];
        }
        if (array_key_exists('weekly', $values)) {
            $columns['weekly_agenda'] = $values['weekly'];
        }
        if (array_key_exists('weeklyList', $values)) {
            $columns['weekly_list_id'] = $values['weeklyList'];
        }
        $this->db()->table(self::PREFERENCES)->updateOrInsert(['account_id' => $account], $columns);
    }

    /** @param array<array-key, mixed> $row */
    private static function stored(array $row): StoredList
    {
        $text = static fn (string $column): ?string => is_string($row[$column] ?? null) ? $row[$column] : null;

        return new StoredList(
            self::id($row['id'] ?? null) ?? 0,
            $text('built_in_key'),
            self::id($row['parish_id'] ?? null),
            $text('name'),
            $text('description'),
            self::id($row['list_group_id'] ?? null),
            $text('visibility') ?? ListVisibility::Private->value,
            self::id($row['owner_account_id'] ?? null),
            $text('definition'),
            (bool) ($row['hidden'] ?? false),
            ($row['archived_at'] ?? null) !== null,
            new DateTimeImmutable($text('updated_at') ?? 'now', new DateTimeZone('UTC')),
            self::id($row['print_channel_id'] ?? null),
        );
    }

    private static function id(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
