<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Localisation\ContentTranslations;

/**
 * The name a reader sees for a catalog entry (ADR-0060 item 2, ADR-0062 item 4): the translation into
 * the request's language; for a shipped default, its text in that language; otherwise the first
 * translation in the order English, German, French, Italian; otherwise the entered name.
 */
final class CatalogNames
{
    public const string FIELD = 'name';

    /** @var array<string, array<int, string>> the translations by kind and language, read once per request */
    private array $translations = [];

    public function __construct(private readonly ContentTranslations $content) {}

    /** The languages tried, in this order, when the reader's own has no translation (ADR-0062 item 4). */
    public const array FALLBACK = ['en', 'de', 'fr', 'it'];

    public function of(CatalogEntry $entry): string
    {
        return $this->resolve($entry)['text'];
    }

    /**
     * The name a reader sees and the language of the translation it comes from, or null when it is
     * the entered name or the shipped default.
     *
     * @return array{text: string, locale: ?string}
     */
    public function resolve(CatalogEntry $entry): array
    {
        $own = app()->getLocale();
        foreach ([$own, ...($entry->name === null ? [] : self::FALLBACK)] as $locale) {
            $text = $this->in($entry->kind->value, $locale)[$entry->id] ?? null;
            if ($text !== null) {
                return ['text' => $text, 'locale' => $locale];
            }
        }

        return ['text' => self::original($entry), 'locale' => null];
    }

    /** @return array<int, string> */
    private function in(string $kind, string $locale): array
    {
        if (count($this->translations) > 16) {
            $this->translations = [];
        }
        // A controller outlives its request in a long-running process; the key starts anew with each request.
        $key = spl_object_id(request()).":{$kind}:{$locale}";

        return $this->translations[$key] ??= $this->content->in($kind, self::FIELD, $locale);
    }

    /** The entered name, or the shipped default in the reader's language. */
    public static function original(CatalogEntry $entry): string
    {
        $label = $entry->defaultLabel();
        $shown = $label === null ? null : __($label);

        return $entry->name ?? (is_string($shown) ? $shown : '');
    }

    /** The type under which translations of a catalog are kept. */
    public static function type(CatalogKind $kind): string
    {
        return $kind->value;
    }
}
