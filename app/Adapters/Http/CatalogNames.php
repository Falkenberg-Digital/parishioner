<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Localisation\ContentTranslations;

/**
 * The name a reader sees for a catalog entry (ADR-0060 item 2): the translation into the request's
 * language, otherwise the entered name, otherwise the shipped default in the reader's language.
 */
final class CatalogNames
{
    public const string FIELD = 'name';

    /** @var array<string, array<int, string>> the translations by kind and language, read once per request */
    private array $translations = [];

    public function __construct(private readonly ContentTranslations $content) {}

    public function of(CatalogEntry $entry): string
    {
        $kind = $entry->kind->value;
        if (count($this->translations) > 16) {
            $this->translations = [];
        }
        $locale = app()->getLocale();
        // A controller outlives its request in a long-running process; the key starts anew with each request.
        $key = spl_object_id(request()).":{$kind}:{$locale}";
        $this->translations[$key] ??= $this->content->in($kind, self::FIELD, $locale);

        return $this->translations[$key][$entry->id] ?? self::original($entry);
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
