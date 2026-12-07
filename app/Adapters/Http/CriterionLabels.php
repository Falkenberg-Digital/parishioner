<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use App\Modules\Lists\Contracts\Criterion;

/**
 * The label a reader sees for an entry of the criteria catalog (ADR-0076 item 5): the tenant's label
 * in the reader's language, otherwise the shipped name in that language.
 */
final readonly class CriterionLabels
{
    public const string TYPE = 'criterion';

    public const string FIELD = 'label';

    public function __construct(private TranslatedNames $names) {}

    public function of(Criterion $entry): string
    {
        return $this->names->resolve(self::TYPE, $entry->id, null, self::shipped($entry), self::FIELD)['text'];
    }

    /** The shipped name of the attribute in the reader's language. */
    public static function shipped(Criterion $entry): string
    {
        $text = __('criteria.attribute.'.$entry->name);

        return is_string($text) ? $text : $entry->name;
    }
}
