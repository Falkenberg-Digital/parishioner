<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Lists\Contracts\CalendarWeeks;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The state of the calendar as its address holds it (FR-CAL-003, ADR-0085 item 2). The shared part
 * applies to every view; each view reads its own toggles and keeps those of the others unchanged,
 * so that moving down and back up restores them. A value equal to its default is not written.
 */
final readonly class CalendarState
{
    /** The parameters shared by every view. */
    public const array SHARED = ['date', 'list', 'parish', 'colour', 'cancelled', 'days', 'groups'];

    /** The toggles of the week view. */
    public const array WEEK = ['split', 'own', 'approvals', 'dedupe'];

    /** The parameters of the month view. */
    public const array MONTH = ['rows', 'hidden', 'titles', 'by'];

    /** The parameter of the day-by-resource view: a room group, or `equipment`. */
    public const array DAY = ['group'];

    /** The parameters of the year view (ADR-0085 item 21). */
    public const array YEAR = ['mode', 'threshold', 'labels'];

    /** The modes of the year view (FR-CAL-013). */
    public const string CALENDAR = 'calendar';

    public const string HEAT = 'heat';

    /** The threshold of the heat map unless the address names one (ADR-0085 item 21). */
    public const int THRESHOLD = 3;

    /** The group of the day-by-resource view that holds every piece of equipment (FR-CAL-051). */
    public const string EQUIPMENT = 'equipment';

    /** The most rows the month view shows: the first row and nine more (ADR-0085 item 2). */
    public const int MAX_ROWS = 10;

    /** The month view groups by list or by resource (FR-CAL-029). */
    public const string BY_LIST = 'list';

    public const string BY_RESOURCE = 'resource';

    /** The list that stands for every booking the reader may read (ADR-0085 item 5). */
    public const string ALL = 'all';

    /** The value of `days` and `groups` that selects none. */
    public const string NONE = 'none';

    /** The calendar day entries shown by default (ADR-0085 item 14). */
    public const array DEFAULT_DAYS = [CalendarDayKind::PublicHoliday, CalendarDayKind::SchoolHoliday];

    /**
     * @param  int|string|null  $list  a list, `all`, or none for the reader's default
     * @param  list<CalendarDayKind>  $days
     * @param  ?list<int>  $groups  the staff groups of the absence layer; null for the reader's own
     * @param  list<int|string>  $rows  the lists of the month view's rows after the first, each a list or `all`
     * @param  list<int>  $hidden  the hidden rows of the month view, by their number from 1
     * @param  int|string|null  $group  the room group of the day-by-resource view, `equipment`, or none for the first
     * @param  int  $threshold  the bookings that start on a day from which the heat map highlights it
     */
    public function __construct(
        public ?string $date,
        public int|string|null $list,
        public ?int $parish,
        public string $colour,
        public bool $cancelled,
        public array $days,
        public ?array $groups,
        public bool $split,
        public bool $own,
        public bool $approvals,
        public bool $dedupe,
        public array $rows,
        public array $hidden,
        public bool $titles,
        public string $by,
        public int|string|null $group,
        public string $mode,
        public int $threshold,
        public bool $labels,
    ) {}

    /**
     * @param  array<array-key, mixed>  $query
     *
     * @throws BadRequestHttpException for a parameter that is no calendar parameter, or a malformed value
     */
    public static function read(array $query): self
    {
        $known = [...self::SHARED, ...self::WEEK, ...self::MONTH, ...self::DAY, ...self::YEAR];
        $given = [];
        foreach ($query as $key => $value) {
            if (! in_array((string) $key, $known, true) || ! is_string($value)) {
                throw new BadRequestHttpException;
            }
            $given[(string) $key] = $value;
        }
        $flag = static function (string $key, bool $default) use ($given): bool {
            $value = $given[$key] ?? null;

            return match ($value) {
                null => $default,
                '1' => true,
                '0' => false,
                default => throw new BadRequestHttpException,
            };
        };
        $date = $given['date'] ?? null;
        if ($date !== null && ! CalendarWeeks::isDay($date)) {
            throw new BadRequestHttpException;
        }
        $list = $given['list'] ?? null;
        if ($list !== null && $list !== self::ALL && ! self::isId($list)) {
            throw new BadRequestHttpException;
        }
        $parish = $given['parish'] ?? null;
        if ($parish !== null && ! self::isId($parish)) {
            throw new BadRequestHttpException;
        }
        $colour = $given['colour'] ?? '';
        if ($colour !== '' && preg_match('/^[a-z_]{1,64}$/', $colour) !== 1) {
            throw new BadRequestHttpException;
        }

        $rows = self::rows($given['rows'] ?? null);
        $by = $given['by'] ?? self::BY_LIST;
        if (! in_array($by, [self::BY_LIST, self::BY_RESOURCE], true)) {
            throw new BadRequestHttpException;
        }
        $group = $given['group'] ?? null;
        if ($group !== null && $group !== self::EQUIPMENT && ! self::isId($group)) {
            throw new BadRequestHttpException;
        }
        $mode = $given['mode'] ?? self::CALENDAR;
        if (! in_array($mode, [self::CALENDAR, self::HEAT], true)) {
            throw new BadRequestHttpException;
        }
        $threshold = $given['threshold'] ?? (string) self::THRESHOLD;
        if (preg_match('/^[1-9][0-9]{0,2}$/', $threshold) !== 1) {
            throw new BadRequestHttpException;
        }

        return new self(
            $date,
            $list === null || $list === self::ALL ? $list : (int) $list,
            $parish === null ? null : (int) $parish,
            $colour,
            $flag('cancelled', false),
            self::days($given['days'] ?? null),
            self::groups($given['groups'] ?? null),
            $flag('split', true),
            $flag('own', false),
            $flag('approvals', false),
            $flag('dedupe', true),
            $rows,
            self::hidden($given['hidden'] ?? null, count($rows) + 1),
            $flag('titles', true),
            $by,
            $group === null || $group === self::EQUIPMENT ? $group : (int) $group,
            $mode,
            (int) $threshold,
            $flag('labels', false),
        );
    }

    /**
     * The address parameters of this state with some values changed, defaults left out.
     *
     * @param  array<string, mixed>  $changes  by parameter name, in the form of the properties
     * @return array<string, string>
     */
    public function query(array $changes = []): array
    {
        $state = [
            'date' => $this->date,
            'list' => $this->list,
            'parish' => $this->parish,
            'colour' => $this->colour,
            'cancelled' => $this->cancelled,
            'days' => $this->days,
            'groups' => $this->groups,
            'split' => $this->split,
            'own' => $this->own,
            'approvals' => $this->approvals,
            'dedupe' => $this->dedupe,
            'rows' => $this->rows,
            'hidden' => $this->hidden,
            'titles' => $this->titles,
            'by' => $this->by,
            'group' => $this->group,
            'mode' => $this->mode,
            'threshold' => $this->threshold,
            'labels' => $this->labels,
        ];
        foreach ($changes as $key => $value) {
            $state[$key] = $value;
        }
        $query = [];
        foreach (['date', 'list', 'parish', 'colour', 'group'] as $key) {
            if ($state[$key] !== null && $state[$key] !== '') {
                $query[$key] = is_scalar($state[$key]) ? (string) $state[$key] : '';
            }
        }
        foreach (['cancelled' => false, 'split' => true, 'own' => false, 'approvals' => false, 'dedupe' => true, 'titles' => true, 'labels' => false] as $key => $default) {
            if ($state[$key] !== $default) {
                $query[$key] = $state[$key] === true ? '1' : '0';
            }
        }
        /** @var list<CalendarDayKind> $days */
        $days = $state['days'];
        if ($days !== self::DEFAULT_DAYS) {
            $query['days'] = $days === [] ? self::NONE : implode(',', array_map(static fn (CalendarDayKind $kind): string => $kind->value, $days));
        }
        /** @var ?list<int> $groups */
        $groups = $state['groups'];
        if ($groups !== null) {
            $query['groups'] = $groups === [] ? self::NONE : implode(',', $groups);
        }

        /** @var list<int|string> $rows */
        $rows = $state['rows'];
        if ($rows !== []) {
            $query['rows'] = implode(',', $rows);
        }
        /** @var list<int> $hidden */
        $hidden = $state['hidden'];
        if ($hidden !== []) {
            $query['hidden'] = implode(',', $hidden);
        }
        if ($state['by'] !== self::BY_LIST) {
            $query['by'] = is_string($state['by']) ? $state['by'] : '';
        }
        if ($state['mode'] !== self::CALENDAR) {
            $query['mode'] = is_string($state['mode']) ? $state['mode'] : '';
        }
        if ($state['threshold'] !== self::THRESHOLD) {
            $query['threshold'] = is_int($state['threshold']) ? (string) $state['threshold'] : '';
        }

        // Sorted by name, as the browser writes it, so that one state has one address.
        ksort($query);

        return $query;
    }

    /** @return list<CalendarDayKind> */
    private static function days(?string $value): array
    {
        if ($value === null) {
            return self::DEFAULT_DAYS;
        }
        if ($value === self::NONE) {
            return [];
        }
        $kinds = [];
        foreach (explode(',', $value) as $name) {
            $kind = CalendarDayKind::tryFrom($name) ?? throw new BadRequestHttpException;
            if (in_array($kind, $kinds, true)) {
                throw new BadRequestHttpException;
            }
            $kinds[] = $kind;
        }
        // The kinds keep the order of the enumeration, so that one selection has one address.
        usort($kinds, static fn (CalendarDayKind $a, CalendarDayKind $b): int => array_search($a, CalendarDayKind::cases(), true) <=> array_search($b, CalendarDayKind::cases(), true));

        return $kinds;
    }

    /** @return ?list<int> */
    private static function groups(?string $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if ($value === self::NONE) {
            return [];
        }
        $groups = [];
        foreach (explode(',', $value) as $id) {
            if (! self::isId($id)) {
                throw new BadRequestHttpException;
            }
            $groups[] = (int) $id;
        }
        $groups = array_values(array_unique($groups));
        sort($groups);

        return $groups;
    }

    /** @return list<int|string> */
    private static function rows(?string $value): array
    {
        if ($value === null) {
            return [];
        }
        $rows = [];
        foreach (explode(',', $value) as $list) {
            if ($list !== self::ALL && ! self::isId($list)) {
                throw new BadRequestHttpException;
            }
            $rows[] = $list === self::ALL ? $list : (int) $list;
        }
        if (count($rows) >= self::MAX_ROWS) {
            throw new BadRequestHttpException;
        }

        return $rows;
    }

    /** @return list<int> */
    private static function hidden(?string $value, int $rows): array
    {
        if ($value === null) {
            return [];
        }
        $hidden = [];
        foreach (explode(',', $value) as $row) {
            if (! self::isId($row) || (int) $row > $rows || in_array((int) $row, $hidden, true)) {
                throw new BadRequestHttpException;
            }
            $hidden[] = (int) $row;
        }
        sort($hidden);

        return $hidden;
    }

    private static function isId(string $value): bool
    {
        return preg_match('/^[1-9][0-9]{0,9}$/', $value) === 1 && (int) $value <= 4_294_967_295;
    }
}
