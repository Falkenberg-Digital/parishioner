<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use App\Modules\Scheduling\Contracts\BuildingSummary;
use App\Modules\Scheduling\Contracts\CouplingSummary;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomGroupSummary;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Platform\Localisation\ContentTranslations;

/**
 * The resource catalog as a reader sees it (ADR-0060 item 2, ADR-0062 item 4): every building, room
 * group, room and piece of equipment with its name in the request's language; without one, the first
 * translation in the order English, German, French, Italian; otherwise the entered name. Codes,
 * order and everything else stay as the catalog holds them.
 */
final class ResourceNames
{
    public const string FIELD = 'name';

    /** @var array<string, array<int, string>> the translations by kind and language, read once per request */
    private array $translations = [];

    public function __construct(private readonly ResourceCatalog $catalog, private readonly ContentTranslations $content) {}

    /** The type under which translations of a kind of resource are kept. */
    public static function type(ResourceKind $kind): string
    {
        return $kind === ResourceKind::Group ? 'room_group' : $kind->value;
    }

    /** @return list<BuildingSummary> */
    public function buildings(): array
    {
        return array_map(fn (BuildingSummary $building): BuildingSummary => new BuildingSummary(
            $building->id,
            $building->parishId,
            $this->of(ResourceKind::Building, $building->id, $building->name),
            $building->site,
            $building->colour,
            $building->active,
        ), $this->catalog->buildings());
    }

    /** @return list<RoomGroupSummary> */
    public function groups(): array
    {
        return array_map(fn (RoomGroupSummary $group): RoomGroupSummary => new RoomGroupSummary(
            $group->id,
            $group->name === null ? null : $this->of(ResourceKind::Group, $group->id, $group->name),
            $group->kind,
            $group->active,
        ), $this->catalog->groups());
    }

    /** @return list<RoomSummary> */
    public function rooms(): array
    {
        return array_map(fn (RoomSummary $room): RoomSummary => new RoomSummary(
            $room->id,
            $room->buildingId,
            $room->groupId,
            $room->shortCode,
            $this->of(ResourceKind::Room, $room->id, $room->name),
            $room->bufferDaysBefore,
            $room->bufferDaysAfter,
            $room->colour,
            $room->approvalRequired,
            $room->active,
        ), $this->catalog->rooms());
    }

    /** @return list<EquipmentSummary> */
    public function equipment(): array
    {
        return array_map(fn (EquipmentSummary $piece): EquipmentSummary => new EquipmentSummary(
            $piece->id,
            $piece->roomId,
            $this->of(ResourceKind::Equipment, $piece->id, $piece->name),
            $piece->colour,
            $piece->approvalRequired,
            $piece->active,
        ), $this->catalog->equipment());
    }

    /** @return list<CouplingSummary> */
    public function couplings(): array
    {
        return $this->catalog->couplings();
    }

    public function of(ResourceKind $kind, int $id, string $entered): string
    {
        return $this->resolve($kind, $id, $entered)['text'];
    }

    /**
     * The name a reader sees and the language of the translation it comes from, or null when it is
     * the entered name.
     *
     * @return array{text: string, locale: ?string}
     */
    public function resolve(ResourceKind $kind, int $id, string $entered): array
    {
        foreach (array_unique([app()->getLocale(), ...CatalogNames::FALLBACK]) as $locale) {
            $text = $this->in(self::type($kind), $locale)[$id] ?? null;
            if ($text !== null) {
                return ['text' => $text, 'locale' => $locale];
            }
        }

        return ['text' => $entered, 'locale' => null];
    }

    /** @return array<int, string> */
    private function in(string $type, string $locale): array
    {
        if (count($this->translations) > 16) {
            $this->translations = [];
        }
        // A controller outlives its request in a long-running process; the key starts anew with each request.
        $key = spl_object_id(request()).":{$type}:{$locale}";

        return $this->translations[$key] ??= $this->content->in($type, self::FIELD, $locale);
    }
}
