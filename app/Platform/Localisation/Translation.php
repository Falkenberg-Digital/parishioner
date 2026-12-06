<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/**
 * One translation of a user-entered text (ADR-0060 item 3). It is current while the original it was
 * made from is unchanged; an outdated one still shows (item 4).
 */
final readonly class Translation
{
    public function __construct(
        public string $locale,
        public string $text,
        public TranslationSource $source,
        public bool $current,
    ) {}

    /** The hash of the original a translation was made from; a shipped default without one hashes as the empty text. */
    public static function hashOf(?string $original): string
    {
        return hash('sha256', $original ?? '');
    }
}
