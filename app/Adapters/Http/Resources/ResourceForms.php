<?php

declare(strict_types=1);

namespace App\Adapters\Http\Resources;

use App\Adapters\Http\ResourceNames;
use App\Adapters\Http\SignedIn;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Platform\Localisation\ContentTranslations;
use App\Platform\Localisation\Translation;
use App\Platform\Localisation\TranslationSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What the forms of buildings, room groups, rooms and equipment share (ADR-0060, ADR-0062,
 * ADR-0066): the name each reader sees with its translations, the Name field in the editor's
 * language, and the optional names per language saved with it.
 */
final readonly class ResourceForms
{
    public function __construct(private ContentTranslations $translations, private ResourceNames $names) {}

    /**
     * The name as the reader sees it, the entered name and the translations, for each resource.
     *
     * @param  array<int, ?string>  $entered  the entered names by id
     * @return array<int, array{name: ?string, original: string, translations: object}>
     */
    public function rows(ResourceKind $kind, array $entered): array
    {
        $translations = $this->translations->of(ResourceNames::type($kind), ResourceNames::FIELD, $entered);
        $rows = [];
        foreach ($entered as $id => $name) {
            $rows[$id] = [
                'name' => $name === null ? null : $this->names->of($kind, $id, $name),
                'original' => $name ?? '',
                'translations' => (object) array_map(static fn (Translation $translation): array => [
                    'text' => $translation->text,
                    'current' => $translation->current,
                    'source' => $translation->source->value,
                ], $translations[$id] ?? []),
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
        return $this->translations->of(ResourceNames::type($kind), ResourceNames::FIELD, [$id => $entered])[$id] ?? [];
    }

    /**
     * The entered name to store when the form sends `$name`. The Name field holds the name as the
     * editor reads it: sent back as shown, it changes nothing; changed while a translation is shown,
     * it becomes the translation into the editor's language; otherwise it is the new entered name
     * (ADR-0062).
     */
    public function entered(Request $request, ResourceKind $kind, int $id, ?string $entered, string $name): string
    {
        if ($entered === null) {
            return $name;
        }
        $shown = $this->names->resolve($kind, $id, $entered);
        if (trim($name) === $shown['text']) {
            return $entered;
        }
        if ($shown['locale'] === null) {
            return $name;
        }
        $problem = $this->translations->save(ResourceNames::type($kind), $id, ResourceNames::FIELD, app()->getLocale(), trim($name), $entered, TranslationSource::Person, SignedIn::account($request));
        if ($problem !== null) {
            throw ValidationException::withMessages(['name' => __($problem->message())]);
        }

        return $entered;
    }

    /**
     * Saves the translations the form sent that differ from the stored ones (ADR-0060 item 6); none
     * is required, and an empty one removes it.
     *
     * @param  array<string, Translation>  $before  the stored translations the form was filled from
     */
    public function translate(Request $request, ResourceKind $kind, int $id, ?string $entered, array $before): void
    {
        $input = Validator::make($request->all(), ['translations' => ['sometimes', 'array'], 'translations.*' => ['nullable', 'string']])->validate();
        $sent = is_array($input['translations'] ?? null) ? $input['translations'] : [];
        $problems = [];
        foreach ($sent as $locale => $text) {
            $text = is_string($text) ? trim($text) : '';
            // A field left as it was does not undo what the Name field changed.
            if (! is_string($locale) || $text === ($before[$locale]->text ?? '')) {
                continue;
            }
            $problem = $this->translations->save(ResourceNames::type($kind), $id, ResourceNames::FIELD, $locale, $text, $entered, TranslationSource::Person, SignedIn::account($request));
            if ($problem !== null) {
                $problems["translations.{$locale}"] = __($problem->message());
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }
}
