<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Application\BuiltInNames;
use App\Modules\Lists\Contracts\BuiltInList;
use Illuminate\Contracts\Translation\Translator;

/** The names of the built-in lists in every shipped language, read from the catalogues of the interface. */
final readonly class ShippedListNames implements BuiltInNames
{
    /** The catalogue key of the name of a built-in list; the list of a parish takes `:parish`. */
    public const string KEY = 'lists.builtin.';

    private const array LOCALES = ['en', 'de', 'fr', 'it'];

    public function __construct(private Translator $translator) {}

    public function all(array $parishes): array
    {
        $names = [];
        foreach (self::LOCALES as $locale) {
            foreach (BuiltInList::cases() as $list) {
                foreach ($list === BuiltInList::Parish ? $parishes : [''] as $parish) {
                    $name = $this->translator->get(self::KEY.$list->value, ['parish' => $parish], $locale);
                    if (is_string($name)) {
                        $names[] = $name;
                    }
                }
            }
        }

        return array_values(array_unique($names));
    }
}
