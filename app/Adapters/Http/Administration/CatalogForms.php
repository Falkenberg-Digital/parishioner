<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\SignedIn;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Platform\Localisation\ContentTranslations;
use App\Platform\Localisation\Translation;
use App\Platform\Localisation\TranslationSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What the forms of every catalog share (ADR-0060, ADR-0062, ADR-0066): the entries with the name
 * each reader sees and their translations, the Name field in the editor's language, and the optional
 * names per language saved with it.
 */
final readonly class CatalogForms
{
    public function __construct(
        private BookingCatalogs $catalogs,
        private ContentTranslations $translations,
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
        $translations = $this->translations->of(CatalogNames::type($kind), CatalogNames::FIELD, $originals);

        return array_map(fn (CatalogEntry $entry): array => [
            'id' => $entry->id,
            'name' => $this->names->of($entry),
            'original' => CatalogNames::original($entry),
            'translations' => (object) array_map(static fn (Translation $translation): array => [
                'text' => $translation->text,
                'current' => $translation->current,
                'source' => $translation->source->value,
            ], $translations[$entry->id] ?? []),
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
        $input = Validator::make($request->all(), ['translations' => ['sometimes', 'array'], 'translations.*' => ['nullable', 'string']])->validate();
        $sent = is_array($input['translations'] ?? null) ? $input['translations'] : [];
        $entry = null;
        foreach ($this->catalogs->entries($kind) as $candidate) {
            $entry = $candidate->id === $id ? $candidate : $entry;
        }
        if ($sent === [] || $entry === null) {
            return;
        }
        // What the form was filled from: a field left as it was does not undo the Name field's edit.
        $stored = $before;
        $problems = [];
        foreach ($sent as $locale => $text) {
            $text = trim(self::text($text));
            if (! is_string($locale) || $text === ($stored[$locale]->text ?? '')) {
                continue;
            }
            $problem = $this->translations->save(CatalogNames::type($kind), $id, CatalogNames::FIELD, $locale, $text, $entry->name, TranslationSource::Person, SignedIn::account($request));
            if ($problem !== null) {
                $problems["translations.{$locale}"] = __($problem->message());
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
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
                return $this->translations->of(CatalogNames::type($kind), CatalogNames::FIELD, [$id => $entry->name])[$id] ?? [];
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
            $shown = $this->names->resolve($entry);
            if (trim($name) === $shown['text']) {
                return null;
            }
            $locale = app()->getLocale();
            if ($shown['locale'] !== null) {
                $problem = $this->translations->save(CatalogNames::type($kind), $id, CatalogNames::FIELD, $locale, trim($name), $entry->name, TranslationSource::Person, SignedIn::account($request));
                if ($problem !== null) {
                    throw ValidationException::withMessages(['name' => __($problem->message())]);
                }

                return null;
            }
        }

        return $this->catalogs->rename($kind, $id, $name);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
