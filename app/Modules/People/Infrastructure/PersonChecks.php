<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\People\Contracts\ContactDetails;
use App\Modules\People\Contracts\PersonDraft;
use App\Modules\People\Contracts\PersonProblem;
use App\Modules\People\Contracts\PersonRefusal;
use App\Modules\People\Contracts\Visibility;
use App\Modules\People\Domain\PersonRules;

/** Applies the rules of a person record to a draft or to contact details (ADR-0092 item 1). */
final class PersonChecks
{
    /** The draft as it is stored, or every field that is refused. */
    public static function draft(PersonDraft $draft): PersonDraft|PersonRefusal
    {
        $record = PersonRules::record($draft->given, $draft->family, $draft->abbreviation, $draft->colourTag, $draft->function, $draft->profession);
        $contact = PersonRules::contact(self::phones($draft->contact), $draft->contact->emails);
        $problems = [...$record['problems'], ...$contact['problems']];
        if ($problems !== []) {
            return self::refusal($problems);
        }
        $values = $record['values'];

        return new PersonDraft(
            $values['given'],
            $values['family'],
            $values['abbreviation'],
            $values['colourTag'],
            $values['function'],
            $values['profession'],
            self::details($contact['phones'], $contact['emails']),
            new Visibility($draft->visibility->listInternally, $draft->visibility->listPublicly, $draft->visibility->showOnWebsite),
            $draft->archived,
            array_values(array_unique($draft->groups)),
        );
    }

    /** The contact details as they are stored, or every field that is refused (FR-DIR-025). */
    public static function contact(ContactDetails $contact): ContactDetails|PersonRefusal
    {
        $checked = PersonRules::contact(self::phones($contact), $contact->emails);

        return $checked['problems'] === [] ? self::details($checked['phones'], $checked['emails']) : self::refusal($checked['problems']);
    }

    /** @return array<string, string|null> */
    private static function phones(ContactDetails $contact): array
    {
        return [
            'businessPhone' => $contact->businessPhone,
            'privatePhone' => $contact->privatePhone,
            'businessMobile' => $contact->businessMobile,
            'privateMobile' => $contact->privateMobile,
        ];
    }

    /**
     * @param  array<string, string|null>  $phones
     * @param  list<string>  $emails
     */
    private static function details(array $phones, array $emails): ContactDetails
    {
        return new ContactDetails($phones['businessPhone'] ?? null, $phones['privatePhone'] ?? null, $phones['businessMobile'] ?? null, $phones['privateMobile'] ?? null, $emails);
    }

    /** @param non-empty-array<string, string> $problems */
    private static function refusal(array $problems): PersonRefusal
    {
        return new PersonRefusal(array_map(static fn (string $problem): PersonProblem => PersonProblem::from($problem), $problems));
    }
}
