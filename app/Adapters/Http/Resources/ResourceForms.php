<?php

declare(strict_types=1);

namespace App\Adapters\Http\Resources;

use App\Adapters\Http\ResourceNames;
use App\Adapters\Http\TranslatedNames;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Platform\Localisation\Translation;
use Illuminate\Http\Request;

/**
 * What the forms of buildings, room groups, rooms and equipment share (ADR-0060, ADR-0062,
 * ADR-0066): the name each reader sees with its translations, the Name field in the editor's
 * language, and the optional names per language saved with it.
 */
final readonly class ResourceForms
{
    public function __construct(private TranslatedNames $translated, private ResourceNames $names) {}

    /**
     * The name as the reader sees it, the entered name and the translations, for each resource.
     *
     * @param  array<int, ?string>  $entered  the entered names by id
     * @return array<int, array{name: ?string, original: string, translations: object}>
     */
    public function rows(ResourceKind $kind, array $entered): array
    {
        $translations = $this->translated->shown(ResourceNames::type($kind), $entered, ResourceNames::FIELD);
        $rows = [];
        foreach ($entered as $id => $name) {
            $rows[$id] = [
                'name' => $name === null ? null : $this->names->of($kind, $id, $name),
                'original' => $name ?? '',
                'translations' => $translations[$id],
            ];
        }

        return $rows;
    }

    /**
     * What the form was filled from: the translations stored for the resource, by language.
     *
     * @return array<string, Translation>
     */
    public function stored(ResourceKind $kind, int $id, ?string $entered): array
    {
        return $this->translated->stored(ResourceNames::type($kind), $id, $entered, ResourceNames::FIELD);
    }

    /**
     * The entered name to store when the form sends `$name` (the Name field of ADR-0062).
     */
    public function entered(Request $request, ResourceKind $kind, int $id, ?string $entered, string $name): string
    {
        if ($entered === null) {
            return $name;
        }

        return $this->translated->entered($request, ResourceNames::type($kind), $id, $entered, '', $name, ResourceNames::FIELD) ?? $entered;
    }

    /**
     * Saves the translations the form sent that differ from the stored ones (ADR-0060 item 6).
     *
     * @param  array<string, Translation>  $before  the stored translations the form was filled from
     */
    public function translate(Request $request, ResourceKind $kind, int $id, ?string $entered, array $before): void
    {
        $this->translated->save($request, ResourceNames::type($kind), $id, $entered, $before, ResourceNames::FIELD);
    }
}
