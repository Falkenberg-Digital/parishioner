<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use App\Platform\Localisation\ContentTranslations;
use App\Platform\Localisation\Translation;
use App\Platform\Localisation\TranslationSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The one way a user-entered name with optional translations is shown and edited (ADR-0060,
 * ADR-0062), whatever it names: a reader sees the translation into the request's language; without
 * one, the first translation in the order English, German, French, Italian; otherwise the entered
 * name. A shipped default without an entered name shows a translation into the reader's language or
 * its shipped text in that language. The catalogs, the resources and the list groups all use it.
 */
final class TranslatedNames
{
    /** The languages tried, in this order, when the reader's own has no translation (ADR-0062 item 4). */
    public const array FALLBACK = ['en', 'de', 'fr', 'it'];

    /** @var array<string, array<int, string>> the translations by type, field and language, read once per request */
    private array $read = [];

    public function __construct(private readonly ContentTranslations $content) {}

    /**
     * The text a reader sees and the language of the translation it comes from, or null when it is
     * the entered name or the shipped text.
     *
     * @param  ?string  $entered  the entered name, or null for a shipped default
     * @param  string  $shipped  the shipped text in the reader's language, shown without an entered name
     * @return array{text: string, locale: ?string}
     */
    public function resolve(string $type, int $id, ?string $entered, string $shipped = '', string $field = 'name'): array
    {
        foreach (array_unique([app()->getLocale(), ...($entered === null ? [] : self::FALLBACK)]) as $locale) {
            $text = $this->in($type, $field, $locale)[$id] ?? null;
            if ($text !== null) {
                return ['text' => $text, 'locale' => $locale];
            }
        }

        return ['text' => $entered ?? $shipped, 'locale' => null];
    }

    /**
     * The stored translations as a form shows them, by entity id and language.
     *
     * @param  array<int, ?string>  $originals  the entered names by id
     * @return array<int, object>
     */
    public function shown(string $type, array $originals, string $field = 'name'): array
    {
        $translations = $this->content->of($type, $field, $originals);
        $shown = [];
        foreach (array_keys($originals) as $id) {
            $shown[$id] = (object) array_map(static fn (Translation $translation): array => [
                'text' => $translation->text,
                'current' => $translation->current,
                'source' => $translation->source->value,
            ], $translations[$id] ?? []);
        }

        return $shown;
    }

    /**
     * What a form was filled from: the translations stored for one entity, by language.
     *
     * @return array<string, Translation>
     */
    public function stored(string $type, int $id, ?string $entered, string $field = 'name'): array
    {
        return $this->content->of($type, $field, [$id => $entered])[$id] ?? [];
    }

    /**
     * What the Name field of a form means (ADR-0062). It holds the name as the editor reads it: sent
     * back as shown, it changes nothing; changed while a translation is shown, it becomes the
     * translation into the editor's language; otherwise it is the new entered name, which is
     * answered for the module to store. Null says there is nothing to store.
     */
    public function entered(Request $request, string $type, int $id, ?string $entered, string $shipped, string $name, string $field = 'name'): ?string
    {
        $shown = $this->resolve($type, $id, $entered, $shipped, $field);
        if (trim($name) === $shown['text']) {
            return null;
        }
        if ($shown['locale'] === null) {
            return $name;
        }
        $problem = $this->content->save($type, $id, $field, app()->getLocale(), trim($name), $entered, TranslationSource::Person, SignedIn::account($request));
        if ($problem !== null) {
            throw ValidationException::withMessages(['name' => __($problem->message())]);
        }

        return null;
    }

    /**
     * Saves the translations a form sent that differ from the stored ones (ADR-0060 item 6); none is
     * required, and an empty one removes it.
     *
     * @param  array<string, Translation>  $before  the stored translations the form was filled from
     */
    public function save(Request $request, string $type, int $id, ?string $entered, array $before, string $field = 'name'): void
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
            $problem = $this->content->save($type, $id, $field, $locale, $text, $entered, TranslationSource::Person, SignedIn::account($request));
            if ($problem !== null) {
                $problems["translations.{$locale}"] = __($problem->message());
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /** @return array<int, string> */
    private function in(string $type, string $field, string $locale): array
    {
        if (count($this->read) > 32) {
            $this->read = [];
        }
        // A controller outlives its request in a long-running process; the key starts anew with each request.
        $key = spl_object_id(request()).":{$type}:{$field}:{$locale}";

        return $this->read[$key] ??= $this->content->in($type, $field, $locale);
    }
}
