<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\TranslatedNames;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Platform\Localisation\Translation;
use Illuminate\Http\Request;

/**
 * What the forms of every catalog share (ADR-0060, ADR-0062, ADR-0066): the entries with the name
 * each reader sees and their translations, the Name field in the editor's language, and the optional
 * names per language saved with it.
 */
final readonly class CatalogForms
{
    public function __construct(
        private BookingCatalogs $catalogs,
        private TranslatedNames $translated,
        private CatalogNames $names,
    ) {}

    /** @return list<array<string, mixed>> */
    public function entries(CatalogKind $kind): array
    {
        $entries = $this->catalogs->entries($kind);
        $originals = [];
        foreach ($entries as $entry) {
            $originals[$entry->id] = $entry->name;
        }
        $translations = $this->translated->shown(CatalogNames::type($kind), $originals, CatalogNames::FIELD);

        return array_map(fn (CatalogEntry $entry): array => [
            'id' => $entry->id,
            'name' => $this->names->of($entry),
            'original' => CatalogNames::original($entry),
            'translations' => $translations[$entry->id],
            'default' => $entry->name === null,
            'active' => $entry->active,
            'carries' => $entry->carries?->value,
        ], $entries);
    }

    /**
     * Saves the translations the form sent that differ from the stored ones (ADR-0060 item 6); none
     * is required, and an empty one removes it.
     *
     * @param  array<string, Translation>  $before  the stored translations the form was filled from
     */
    public function translate(Request $request, CatalogKind $kind, int $id, array $before): void
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            if ($entry->id === $id) {
                $this->translated->save($request, CatalogNames::type($kind), $id, $entry->name, $before, CatalogNames::FIELD);
            }
        }
    }

    /**
     * What the form was filled from: the translations stored for the entry, by language.
     *
     * @return array<string, Translation>
     */
    public function stored(CatalogKind $kind, int $id): array
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            if ($entry->id === $id) {
                return $this->translated->stored(CatalogNames::type($kind), $id, $entry->name, CatalogNames::FIELD);
            }
        }

        return [];
    }

    /**
     * The Name field holds the name as the editor reads it. Sent back as shown, it changes nothing
     * (that keeps a default in each reader's language, ADR-0049 item 2). Changed, it is the editor's
     * language: a translation into it when the shown name is one (of any language), otherwise the entered name itself (ADR-0060, ADR-0062).
     */
    public function rename(Request $request, CatalogKind $kind, int $id, string $name): ?CatalogProblem
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            if ($entry->id !== $id) {
                continue;
            }
            // A shipped default is renamed by its first entered name; a translation shown is edited as one.
            if ($this->translated->entered($request, CatalogNames::type($kind), $id, $entry->name, CatalogNames::original($entry), $name, CatalogNames::FIELD) === null) {
                return null;
            }
        }

        return $this->catalogs->rename($kind, $id, $name);
    }
}
