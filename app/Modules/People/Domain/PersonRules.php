<?php

declare(strict_types=1);

namespace App\Modules\People\Domain;

use App\Modules\People\Contracts\ContactDetails;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\PersonDraft;
use App\Modules\People\Contracts\PersonProblem;
use App\Modules\People\Contracts\PersonRefusal;
use App\Modules\People\Contracts\Visibility;

/**
 * The rules of a person record, without storage (FR-DIR-001 to FR-DIR-007, ADR-0092 item 1): text is
 * trimmed and runs of white space become one space, an empty optional value is none, both names are
 * required, a colour tag is one of the eight value colours, a phone number holds digits and the
 * usual separators, and the e-mail addresses are valid, at most ten, each once in the order entered.
 */
final class PersonRules
{
    public const int NAME_LENGTH = 100;

    public const int ABBREVIATION_LENGTH = 10;

    public const int TEXT_LENGTH = 100;

    public const int PHONE_LENGTH = 40;

    public const int EMAIL_LENGTH = 254;

    public const int COLOURS = 8;

    /** The four phone fields of FR-DIR-002, by their field name. */
    public const array PHONES = ['businessPhone', 'privatePhone', 'businessMobile', 'privateMobile'];

    /** The draft as it is stored, or every field that is refused. */
    public static function check(PersonDraft $draft): PersonDraft|PersonRefusal
    {
        $problems = [];
        $given = self::text($draft->given);
        $family = self::text($draft->family);
        foreach (['given' => $given, 'family' => $family] as $field => $value) {
            if ($value === null || mb_strlen($value) > self::NAME_LENGTH) {
                $problems[$field] = PersonProblem::InvalidName;
            }
        }
        $abbreviation = self::text($draft->abbreviation);
        if ($abbreviation !== null && mb_strlen($abbreviation) > self::ABBREVIATION_LENGTH) {
            $problems['abbreviation'] = PersonProblem::InvalidAbbreviation;
        }
        if ($draft->colourTag !== null && ($draft->colourTag < 1 || $draft->colourTag > self::COLOURS)) {
            $problems['colourTag'] = PersonProblem::InvalidColour;
        }
        $function = self::text($draft->function);
        $profession = self::text($draft->profession);
        foreach (['function' => $function, 'profession' => $profession] as $field => $value) {
            if ($value !== null && mb_strlen($value) > self::TEXT_LENGTH) {
                $problems[$field] = PersonProblem::InvalidText;
            }
        }
        $contact = self::contact($draft->contact);
        if ($contact instanceof PersonRefusal) {
            return new PersonRefusal([...$problems, ...$contact->problems]);
        }
        if ($problems !== []) {
            return new PersonRefusal($problems);
        }

        return new PersonDraft(
            (string) $given,
            (string) $family,
            $abbreviation,
            $draft->colourTag,
            $function,
            $profession,
            $contact,
            new Visibility($draft->visibility->listInternally, $draft->visibility->listPublicly, $draft->visibility->showOnWebsite),
            $draft->archived,
            array_values(array_unique($draft->groups)),
        );
    }

    /** The contact details as they are stored, or every field that is refused (FR-DIR-002, FR-DIR-025). */
    public static function contact(ContactDetails $contact): ContactDetails|PersonRefusal
    {
        $problems = [];
        $phones = [];
        foreach (self::PHONES as $field) {
            $phones[$field] = self::text($contact->{$field});
            if ($phones[$field] !== null && ! self::phone($phones[$field])) {
                $problems[$field] = PersonProblem::InvalidPhone;
            }
        }
        $emails = [];
        $seen = [];
        foreach ($contact->emails as $email) {
            $email = self::text($email);
            if ($email === null || isset($seen[mb_strtolower($email)])) {
                continue;
            }
            $seen[mb_strtolower($email)] = true;
            $emails[] = $email;
            if (! self::email($email)) {
                $problems['emails'] = PersonProblem::InvalidEmail;
            }
        }
        if (count($emails) > Directory::MAX_EMAILS) {
            $problems['emails'] = PersonProblem::TooManyEmails;
        }
        if ($problems !== []) {
            return new PersonRefusal($problems);
        }

        return new ContactDetails($phones['businessPhone'], $phones['privatePhone'], $phones['businessMobile'], $phones['privateMobile'], $emails);
    }

    /** A phone number: an optional plus, then digits with spaces, brackets, slashes, dots and hyphens. */
    public static function phone(string $value): bool
    {
        return strlen($value) <= self::PHONE_LENGTH
            && preg_match('/^\+?[0-9][0-9 ()\/.\-]*$/', $value) === 1
            && preg_match_all('/[0-9]/', $value) >= 3;
    }

    public static function email(string $value): bool
    {
        return strlen($value) <= self::EMAIL_LENGTH && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Trimmed, with runs of white space as one space; null when nothing is left. */
    public static function text(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }
}
