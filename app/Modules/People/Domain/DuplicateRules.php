<?php

declare(strict_types=1);

namespace App\Modules\People\Domain;

use Normalizer;

/**
 * When two person records look like the same person (FR-DIR-026, the default of OQ-062): the same
 * family name and the same initial of the given name, both compared without case, accents,
 * spaces, hyphens or apostrophes; or one e-mail address in common, compared without case.
 */
final class DuplicateRules
{
    /** The key two records share when their names match; empty when the family name has no letter. */
    public static function nameKey(string $family, string $given): string
    {
        $family = self::letters($family);
        if ($family === '') {
            return '';
        }

        return $family.'|'.mb_substr(self::letters($given), 0, 1);
    }

    /** The letters and digits of a text in lower case, accents removed. */
    public static function letters(string $text): string
    {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        $plain = (string) preg_replace('/\p{Mn}+/u', '', is_string($decomposed) ? $decomposed : $text);

        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $plain));
    }

    /**
     * The addresses as they are compared: trimmed, in lower case, each once.
     *
     * @param  list<string>  $emails
     * @return list<string>
     */
    public static function emailKeys(array $emails): array
    {
        return array_values(array_unique(array_map(static fn (string $email): string => mb_strtolower(trim($email)), $emails)));
    }
}
