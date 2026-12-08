<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * How a reader looks at a result, as its address writes it (FR-LST-062, ADR-0080 item 5): `sort`
 * (attributes separated by commas, a leading `-` for descending), `page`, `size`, `past`, the
 * narrowing `q`, `parish`, `from` and `until`, the separators `sep`, the column `stat` whose micro
 * statistic is open, the colour rule `colour` the reader chose, and for a search the columns `cols`. A value that
 * cannot be read is refused; what a sort key means is judged against the result afterwards.
 */
final readonly class ViewState
{
    public const array KEYS = ['sort', 'page', 'size', 'past', 'q', 'parish', 'from', 'until', 'sep', 'stat', 'colour', 'cols'];

    public const array SEPARATORS = ['week', 'month', 'week,month'];

    public const array SIZES = [25, 50, 100, 200];

    public const int DEFAULT_SIZE = 50;

    private const int TEXT = 200;

    /**
     * @param  list<array{attribute: string, descending: bool}>  $sort
     * @param  list<string>  $columns
     * @param  list<string>  $separators  `week`, `month` or both
     * @param  string  $statistic  the attribute of the column whose statistic is open; empty for none
     * @param  string  $colour  the colour rule the reader chose in place of the one of the list; empty for none
     */
    public function __construct(
        public array $sort,
        public int $page,
        public int $size,
        public bool $past,
        public string $text,
        public ?int $parish,
        public ?string $from,
        public ?string $until,
        public array $columns,
        public array $separators = [],
        public string $statistic = '',
        public string $colour = '',
        public bool $limited = false,
    ) {}

    /**
     * @param  array<array-key, mixed>  $query
     * @param  bool  $past  whether the result includes past bookings when the address does not say
     *
     * @throws BadRequestHttpException for a value that cannot be read
     */
    public static function read(array $query, bool $past): self
    {
        $given = [];
        foreach (self::KEYS as $key) {
            $value = $query[$key] ?? '';
            if (! is_string($value)) {
                throw new BadRequestHttpException;
            }
            $given[$key] = trim($value);
        }
        $names = static fn (string $list): bool => preg_match('/^-?[a-z_]{1,40}(,-?[a-z_]{1,40}){0,19}$/D', $list) === 1;
        $number = static fn (string $digits): bool => ctype_digit($digits) && strlen($digits) < 10;
        $day = static fn (string $date): bool => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
        $valid = ($given['sort'] === '' || $names($given['sort']))
            && ($given['cols'] === '' || ($names($given['cols']) && ! str_contains($given['cols'], '-')))
            && ($given['page'] === '' || $number($given['page']))
            // A size above the largest is read as the largest, and the page says so (NFR-PERF-012).
            && ($given['size'] === '' || $number($given['size']) && (in_array((int) $given['size'], self::SIZES, true) || (int) $given['size'] > max(self::SIZES)))
            && in_array($given['past'], ['', '0', '1'], true)
            && mb_strlen($given['q']) <= self::TEXT
            && ($given['parish'] === '' || $number($given['parish']))
            && ($given['from'] === '' || $day($given['from']))
            && ($given['until'] === '' || $day($given['until']))
            && ($given['sep'] === '' || in_array($given['sep'], self::SEPARATORS, true))
            && ($given['stat'] === '' || preg_match('/^[a-z_]{1,40}$/D', $given['stat']) === 1)
            && ($given['colour'] === '' || preg_match('/^[a-z_]{1,40}$/D', $given['colour']) === 1);
        if (! $valid) {
            throw new BadRequestHttpException;
        }
        $sort = [];
        foreach ($given['sort'] === '' ? [] : explode(',', $given['sort']) as $key) {
            $sort[] = ['attribute' => ltrim($key, '-'), 'descending' => str_starts_with($key, '-')];
        }

        return new self(
            $sort,
            max(1, (int) $given['page']),
            $given['size'] === '' ? self::DEFAULT_SIZE : min((int) $given['size'], max(self::SIZES)),
            $given['past'] === '' ? $past : $given['past'] === '1',
            $given['q'],
            $given['parish'] === '' ? null : (int) $given['parish'],
            $given['from'] === '' ? null : $given['from'],
            $given['until'] === '' ? null : $given['until'],
            $given['cols'] === '' ? [] : explode(',', $given['cols']),
            array_values(array_intersect(['week', 'month'], explode(',', $given['sep']))),
            $given['stat'],
            $given['colour'],
            $given['size'] !== '' && (int) $given['size'] > max(self::SIZES),
        );
    }

    /**
     * The state as the page writes addresses from it.
     *
     * @param  bool  $past  whether the result includes past bookings when the address does not say
     * @return array<string, mixed>
     */
    public function props(bool $past): array
    {
        return [
            'sort' => implode(',', array_map(static fn (array $sort): string => ($sort['descending'] ? '-' : '').$sort['attribute'], $this->sort)),
            'page' => $this->page,
            'size' => $this->size,
            'past' => $this->past,
            'pastDefault' => $past,
            'q' => $this->text,
            'parish' => $this->parish,
            'from' => $this->from,
            'until' => $this->until,
            'cols' => implode(',', $this->columns),
            'sep' => implode(',', $this->separators),
            'stat' => $this->statistic,
            'colour' => $this->colour,
            'sizes' => self::SIZES,
            'limited' => $this->limited,
        ];
    }
}
