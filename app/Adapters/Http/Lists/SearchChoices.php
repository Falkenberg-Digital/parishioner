<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\ResourceNames;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\Series;
use IntlDateFormatter;

/**
 * What the value of a criterion is chosen from (FR-SRC-006, ADR-0078 items 6 and 7): the fixed values
 * of an enumeration with their labels, the entries of a catalog of the tenant, or the records a
 * reference points to. Deactivated entries stay on offer, because bookings still carry them.
 *
 * @phpstan-type Choice array{value: int|string, label: string}
 */
final readonly class SearchChoices
{
    /** The enumerations whose values have an interface text, with the prefix of its key. */
    private const array LABELLED = [
        'booking_kind' => 'bookings.kind.',
        'status' => 'bookings.status.',
        'room_approval_state' => 'bookings.approval.state.',
        'equipment_approval_state' => 'bookings.approval.state.',
        'occurrence_position' => 'series.position.',
        'web_publication' => 'bookings.web_publication.',
        'start_date_holiday' => 'search.holiday.',
        'room_conflict' => 'search.conflict.',
        'equipment_conflict' => 'search.conflict.',
    ];

    /** The enumerations that name an entry of a catalog of the tenant. */
    private const array CATALOGS = [
        'assigned_role' => CatalogKind::Role,
        'service_kind' => CatalogKind::Service,
        'rental_status' => CatalogKind::RentalStatus,
        'blocked_reason' => CatalogKind::BlockReason,
    ];

    public function __construct(
        private People $people,
        private Parishes $parishes,
        private ResourceNames $resources,
        private BookingCatalogs $catalogs,
        private CatalogNames $names,
        private Series $series,
    ) {}

    /** The name of the set an entry chooses its values from, or null when it takes typed values. */
    public static function set(Criterion $entry): ?string
    {
        return match (true) {
            $entry->reference !== null => $entry->reference,
            isset(self::CATALOGS[$entry->name]) => self::CATALOGS[$entry->name]->value,
            $entry->type === CriterionType::Enumeration => $entry->name,
            default => null,
        };
    }

    /**
     * The sets the given entries choose from, by name, each read once.
     *
     * @param  list<Criterion>  $entries
     * @return array<string, list<Choice>>
     */
    public function of(array $entries): array
    {
        $sets = ['role' => $this->entries(CatalogKind::Role)];
        foreach ($entries as $entry) {
            $set = self::set($entry);
            if ($set !== null && ! isset($sets[$set])) {
                $sets[$set] = $entry->values === null ? $this->records($set) : self::fixed($entry->name, $entry->values);
            }
        }

        return $sets;
    }

    /**
     * @param  list<int|string>  $values
     * @return list<Choice>
     */
    private static function fixed(string $attribute, array $values): array
    {
        $weekdays = new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, 'EEEE');

        return array_map(static fn (int|string $value): array => ['value' => $value, 'label' => match (true) {
            // 1609761600 is noon of Monday, 4 January 2021.
            $attribute === 'weekday_of_start' => (string) $weekdays->format(1609761600 + ((int) $value - 1) * 86400),
            isset(self::LABELLED[$attribute]) => self::text(self::LABELLED[$attribute].$value),
            default => strtoupper((string) $value),
        }], $values);
    }

    /** @return list<Choice> */
    private function records(string $set): array
    {
        $kind = CatalogKind::tryFrom($set);
        if ($kind !== null) {
            return $this->entries($kind);
        }
        $labels = [];
        match ($set) {
            // The reader stands first, so that a search or a list can follow whoever reads it (ADR-0079 item 4).
            'person' => $labels = [ListCriterion::READER => self::text('search.me')] + array_map(static fn (PersonName $name): string => $name->display(), $this->people->everyone()),
            'series' => $labels = $this->series->titles(),
            default => null,
        };
        foreach ($set === 'parish' ? $this->parishes->all() : [] as $parish) {
            $labels[$parish->id] = $parish->name;
        }
        foreach ($set === 'building' ? $this->resources->buildings() : [] as $building) {
            $labels[$building->id] = $building->name;
        }
        foreach ($set === 'room' ? $this->resources->rooms() : [] as $room) {
            $labels[$room->id] = "{$room->shortCode} {$room->name}";
        }
        foreach ($set === 'room_group' ? $this->resources->groups() : [] as $group) {
            // The group without a name of its own is the one of the equipment, which holds no room.
            if ($group->name !== null) {
                $labels[$group->id] = $group->name;
            }
        }
        foreach ($set === 'equipment' ? $this->resources->equipment() : [] as $piece) {
            $labels[$piece->id] = $piece->name;
        }
        $choices = [];
        foreach ($labels as $id => $label) {
            $choices[] = ['value' => $id, 'label' => $label];
        }

        return $choices;
    }

    /** @return list<Choice> */
    private function entries(CatalogKind $kind): array
    {
        return array_map(fn (CatalogEntry $entry): array => ['value' => $entry->id, 'label' => $this->names->of($entry)], $this->catalogs->entries($kind));
    }

    private static function text(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
