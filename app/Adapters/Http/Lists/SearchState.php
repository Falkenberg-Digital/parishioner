<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The state of an ad-hoc search as its address writes it (FR-SRC-018, ADR-0078 item 2): `kinds`,
 * the rows `c` with attribute `a`, operator `o`, linkage `l`, values `v` and role `r`, `page` and
 * `size`. Everything is kept as the text the address holds; what it means is judged afterwards.
 *
 * @phpstan-type Row array{a: string, o: string, l: string, v: list<string>, r: ?string}
 */
final readonly class SearchState
{
    public const array SIZES = [25, 50, 100, 200];

    public const int DEFAULT_SIZE = 50;

    /** More rows than a definition may have are not read at all. */
    private const int ROWS = 51;

    private const int VALUES = 201;

    private const array KINDS = ['event', 'rental', 'blocked_period'];

    /**
     * @param  list<string>  $kinds
     * @param  list<Row>  $rows
     */
    public function __construct(public array $kinds, public array $rows, public int $page, public int $size) {}

    /**
     * @param  array<array-key, mixed>  $query
     *
     * @throws BadRequestHttpException for a parameter the page does not know
     */
    public static function read(array $query): self
    {
        if (array_diff(array_map(strval(...), array_keys($query)), ['kinds', 'c', 'page', 'size']) !== []) {
            throw new BadRequestHttpException;
        }
        [$kinds, $rows] = self::parts($query['kinds'] ?? null, $query['c'] ?? null);
        $page = self::number($query['page'] ?? null);
        $size = self::number($query['size'] ?? null);

        return new self($kinds, $rows, max(1, $page ?? 1), in_array($size, self::SIZES, true) ? $size : self::DEFAULT_SIZE);
    }

    /**
     * The kinds and the rows as an address or a form sends them: the kinds as a comma separated
     * text or a list, all three when none is named.
     *
     * @return array{list<string>, list<Row>}
     */
    public static function parts(mixed $kinds, mixed $given): array
    {
        $named = is_string($kinds) ? explode(',', $kinds) : (is_array($kinds) ? array_map(self::text(...), $kinds) : self::KINDS);
        $rows = [];
        foreach (array_slice(is_array($given) ? $given : [], 0, self::ROWS) as $row) {
            $row = is_array($row) ? $row : [];
            $values = is_array($row['v'] ?? null) ? $row['v'] : (is_string($row['v'] ?? null) ? [$row['v']] : []);
            $rows[] = [
                'a' => self::text($row['a'] ?? null),
                'o' => self::text($row['o'] ?? null),
                'l' => self::text($row['l'] ?? null) === '' ? 'and' : self::text($row['l'] ?? null),
                // A value left empty is a value not given.
                'v' => array_values(array_filter(array_map(self::text(...), array_slice($values, 0, self::VALUES)), static fn (string $value): bool => $value !== '')),
                'r' => self::text($row['r'] ?? null) === '' ? null : self::text($row['r'] ?? null),
            ];
        }

        return [array_values(array_unique(array_filter($named, static fn (string $kind): bool => $kind !== ''))), $rows];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : (is_int($value) ? (string) $value : '');
    }

    private static function number(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) && strlen($value) < 10 ? (int) $value : null;
    }
}
