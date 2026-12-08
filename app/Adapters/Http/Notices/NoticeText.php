<?php

declare(strict_types=1);

namespace App\Adapters\Http\Notices;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\ResourceNames;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Communication\Contracts\Notice;
use App\Modules\Communication\Contracts\NoticeWording;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Localisation\Regional;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;

/**
 * The words of change notices in the current language (NFR-I18N-016, ADR-0096 items 4 and 7): what
 * kind of change, who made it and when, and each changed attribute the recipient may read with its
 * new value, named as the booking page names it. A booking the reader may no longer read keeps its
 * notices but shows neither its title nor what changed (NFR-PRIV-010 criterion 2).
 */
final class NoticeText implements NoticeWording
{
    /** The label of each attribute, by its name in the booking draft. */
    private const array LABELS = [
        'title' => 'bookings.field.title',
        'shortTitle' => 'bookings.field.short_title',
        'topic' => 'bookings.field.topic',
        'description' => 'bookings.field.description',
        'internalRemarks' => 'bookings.field.internal_remarks',
        'start' => 'bookings.field.start',
        'end' => 'bookings.field.end',
        'status' => 'bookings.field.status',
        'organizer' => 'bookings.field.organizer',
        'contactInternalOnly' => 'bookings.field.contact_internal_only',
        'rentalStatus' => 'bookings.field.rental_status',
        'renter' => 'bookings.field.renter',
        'externalPartyName' => 'bookings.field.external_party_name',
        'externalPartyContact' => 'bookings.field.external_party_contact',
        'blockReason' => 'bookings.field.block_reason',
        'blockNote' => 'bookings.field.block_note',
        'publishWebsite' => 'notices.attribute.publish_website',
        'publishLocalPress' => 'notices.attribute.publish_local_press',
        'publishNoticeBoard' => 'notices.attribute.publish_notice_board',
        'parishes' => 'bookings.field.parishes',
        'rooms' => 'bookings.field.rooms',
        'equipment' => 'bookings.field.equipment',
        'contributors' => 'bookings.field.contributors',
        'roles' => 'bookings.field.roles',
        'services' => 'bookings.field.services',
        'publicationAreas' => 'bookings.field.publication_areas',
        'printChannels' => 'bookings.field.print_channels',
        'advertisingChannels' => 'bookings.field.advertising_channels',
        'roomApproval' => 'notices.attribute.room_approval',
        'equipmentApproval' => 'notices.attribute.equipment_approval',
        'series' => 'notices.attribute.series',
        'document' => 'notices.attribute.document',
    ];

    /** @var array<string, array<int, string>> names by set, read once per wording */
    private array $names = [];

    public function __construct(
        private readonly Bookings $bookings,
        private readonly People $people,
        private readonly Accounts $accounts,
        private readonly Parishes $parishes,
        private readonly ResourceNames $resources,
        private readonly BookingCatalogs $catalogs,
        private readonly CatalogNames $catalogNames,
        private readonly Regional $regional,
    ) {}

    public function grouped(array $notices, int $account): array
    {
        $this->names = [];
        /** @var array<int, ?string> $titles */
        $titles = [];
        /** @var array<int, list<array{id: int, summary: string, lines: list<string>, read: bool, at: string}>> $entries */
        $entries = [];
        $readable = [];
        foreach ($notices as $notice) {
            if (! array_key_exists($notice->booking, $readable)) {
                $booking = $this->bookings->find($notice->booking);
                // A deleted booking is no longer readable, whoever deleted it (FR-NTF-023 criterion 2).
                $readable[$notice->booking] = $booking !== null && $booking->deletedAt === null ? $booking : null;
                $titles[$notice->booking] = $readable[$notice->booking]?->title;
                $entries[$notice->booking] = [];
            }
            $booking = $readable[$notice->booking];
            $entries[$notice->booking][] = [
                'id' => $notice->id,
                'summary' => $this->summary($notice),
                'lines' => $booking === null ? [] : $this->lines($notice, $booking),
                'read' => $notice->read,
                'at' => $this->instant($notice->at),
            ];
        }

        $groups = [];
        foreach ($entries as $id => $listed) {
            $groups[] = ['booking' => $id, 'title' => $titles[$id] ?? null, 'notices' => $listed];
        }

        return $groups;
    }

    /** What happened and who did it. */
    private function summary(Notice $notice): string
    {
        $who = $notice->author === null ? null : $this->accountName($notice->author);

        return self::word($who === null ? "notices.change.{$notice->change}" : "notices.change_by.{$notice->change}", ['who' => $who ?? '']);
    }

    /** @return list<string> each changed attribute with its new value */
    private function lines(Notice $notice, Booking $booking): array
    {
        $lines = [];
        foreach ($notice->changes as $attribute => $value) {
            $label = self::LABELS[$attribute] ?? null;
            if ($label === null) {
                continue;
            }
            $text = $this->value($attribute, $value);
            $lines[] = self::word('notices.line', ['label' => self::word($label), 'value' => $text === '' ? self::word('notices.empty') : $text]);
        }

        return $lines;
    }

    private function value(string $attribute, mixed $value): string
    {
        return match ($attribute) {
            'start', 'end' => is_string($value) ? $this->instant(new DateTimeImmutable($value)) : '',
            'status' => is_string($value) ? self::word("bookings.status.{$value}") : '',
            'contactInternalOnly', 'publishWebsite', 'publishLocalPress', 'publishNoticeBoard' => self::word($value === true ? 'common.yes' : 'common.no'),
            'organizer', 'renter' => is_int($value) ? $this->person($value) : '',
            'contributors' => implode(', ', array_map($this->person(...), self::ids($value))),
            'rentalStatus' => $this->entry(CatalogKind::RentalStatus, $value),
            'blockReason' => $this->entry(CatalogKind::BlockReason, $value),
            'parishes' => implode(', ', array_map(fn (int $id): string => $this->set('parish')[$id] ?? '', self::ids($value))),
            'rooms' => implode(', ', array_map(fn (int $id): string => $this->set('room')[$id] ?? '', self::ids($value))),
            'equipment' => implode(', ', array_map(fn (int $id): string => $this->set('equipment')[$id] ?? '', self::ids($value))),
            'publicationAreas' => implode(', ', array_map(fn (int $id): string => $this->entry(CatalogKind::PublicationArea, $id), self::ids($value))),
            'printChannels' => implode(', ', array_map(fn (int $id): string => $this->entry(CatalogKind::PrintChannel, $id), self::ids($value))),
            'advertisingChannels' => implode(', ', array_map(fn (int $id): string => $this->entry(CatalogKind::AdvertisingChannel, $id), self::ids($value))),
            'roles' => $this->assignments(CatalogKind::Role, $value),
            'services' => $this->assignments(CatalogKind::Service, $value),
            'roomApproval', 'equipmentApproval' => is_string($value) ? self::word("bookings.approval.state.{$value}") : '',
            'series' => self::word($value === null ? 'notices.series.detached' : 'notices.series.joined'),
            'document' => is_array($value) ? self::word(($value['removed'] ?? false) === true ? 'notices.document.removed' : 'notices.document.saved', ['file' => is_string($value['file'] ?? null) ? $value['file'] : '']) : '',
            default => is_scalar($value) ? (string) $value : '',
        };
    }

    /** Each assignment as "Role: Person", with its note when the recipient may read it. */
    private function assignments(CatalogKind $kind, mixed $value): string
    {
        $parts = [];
        foreach (is_array($value) ? $value : [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $person = is_int($entry[1] ?? null) ? $this->person($entry[1]) : self::word('lists.cell.open');
            $note = is_string($entry[2] ?? null) && $entry[2] !== '' ? " ({$entry[2]})" : '';
            $parts[] = $this->entry($kind, $entry[0] ?? null).': '.$person.$note;
        }

        return implode(', ', $parts);
    }

    private function person(int $person): string
    {
        return (string) $this->people->displayName($person);
    }

    private function accountName(int $account): ?string
    {
        $person = $this->accounts->find($account)?->personId;

        return $person === null ? null : $this->people->displayName($person);
    }

    private function entry(CatalogKind $kind, mixed $id): string
    {
        if (! is_int($id)) {
            return '';
        }
        $key = 'catalog:'.$kind->value;
        if (! isset($this->names[$key])) {
            $this->names[$key] = [];
            foreach ($this->catalogs->entries($kind) as $entry) {
                $this->names[$key][$entry->id] = $this->catalogNames->of($entry);
            }
        }

        return $this->names[$key][$id] ?? '';
    }

    /** @return array<int, string> */
    private function set(string $set): array
    {
        if (! isset($this->names[$set])) {
            $this->names[$set] = [];
            $records = match ($set) {
                'parish' => array_map(static fn ($parish): array => [$parish->id, $parish->name], $this->parishes->all()),
                'room' => array_map(static fn ($room): array => [$room->id, $room->shortCode], $this->resources->rooms()),
                default => array_map(static fn ($piece): array => [$piece->id, $piece->name], $this->resources->equipment()),
            };
            foreach ($records as [$id, $name]) {
                $this->names[$set][$id] = $name;
            }
        }

        return $this->names[$set];
    }

    private function instant(DateTimeImmutable $instant): string
    {
        $zone = $this->regional->current()->timeZone;
        $formatter = new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT, $zone);

        return (string) $formatter->format($instant->setTimezone(new DateTimeZone($zone)));
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        return array_values(array_filter(is_array($value) ? $value : [], is_int(...)));
    }

    /** @param array<string, string> $replace */
    private static function word(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
