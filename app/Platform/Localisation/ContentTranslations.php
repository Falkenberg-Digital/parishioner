<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/**
 * Optional translations of user-entered text into the tenant's enabled languages (ADR-0060). The
 * original stays in its module's table; a reader sees the translation of the request's language or
 * the original.
 */
interface ContentTranslations
{
    /**
     * The translations of a field into one language, by entity id.
     *
     * @return array<int, string>
     */
    public function in(string $type, string $field, string $locale): array;

    /**
     * Every translation of a field for these entities, by entity id and language, each marked current
     * or outdated against the original given for it.
     *
     * @param  array<int, ?string>  $originals
     * @return array<int, array<string, Translation>>
     */
    public function of(string $type, string $field, array $originals): array;

    /**
     * Saves a translation made from the given original, or removes it when the text is empty. A
     * machine never overwrites a person's translation (item 7).
     */
    public function save(string $type, int $id, string $field, string $locale, string $text, ?string $original, TranslationSource $source, ?int $account): ?TranslationProblem;

    /**
     * The registered texts that have no translation into the language, or an outdated one (item 7).
     *
     * @return list<array{type: string, field: string, id: int, original: string, outdated: bool}>
     */
    public function missing(string $locale): array;
}
