<?php

declare(strict_types=1);

namespace App\Modules\People\Domain;

/**
 * The rules of a person record, on plain values (FR-DIR-001 to FR-DIR-007, ADR-0092 item 1): text is
 * trimmed and runs of white space become one space, an empty optional value is none, both names are
 * required, a colour tag is one of the eight value colours, a phone number holds digits and the
 * usual separators, and the e-mail addresses are valid, at most ten, each once in the order entered.
 * A refused field is named with the code of its problem.
 */
final class PersonRules
{
    public const int NAME_LENGTH = 100;

    public const int ABBREVIATION_LENGTH = 10;

    public const int TEXT_LENGTH = 100;

    public const int PHONE_LENGTH = 40;

    public const int EMAIL_LENGTH = 254;

    public const int EMAILS = 10;

    public const int COLOURS = 8;

    /** The four phone fields of FR-DIR-002, by their field name. */
    public const array PHONES = ['businessPhone', 'privatePhone', 'businessMobile', 'privateMobile'];

    /**
     * The attributes of a record as they are stored, and every field that is refused.
     *
     * @return array{values: array{given: string, family: string, abbreviation: string|null, colourTag: int|null, function: string|null, profession: string|null}, problems: array<string, string>}
     */
    public static function record(string $given, string $family, ?string $abbreviation, ?int $colourTag, ?string $function, ?string $profession): array
    {
        $problems = [];
        $given = self::text($given);
        $family = self::text($family);
        foreach (['given' => $given, 'family' => $family] as $field => $value) {
            if ($value === null || mb_strlen($value) > self::NAME_LENGTH) {
                $problems[$field] = 'invalid_name';
            }
        }
        $abbreviation = self::text($abbreviation);
        if ($abbreviation !== null && mb_strlen($abbreviation) > self::ABBREVIATION_LENGTH) {
            $problems['abbreviation'] = 'invalid_abbreviation';
        }
        if ($colourTag !== null && ($colourTag < 1 || $colourTag > self::COLOURS)) {
            $problems['colourTag'] = 'invalid_colour';
        }
        $function = self::text($function);
        $profession = self::text($profession);
        foreach (['function' => $function, 'profession' => $profession] as $field => $value) {
            if ($value !== null && mb_strlen($value) > self::TEXT_LENGTH) {
                $problems[$field] = 'invalid_text';
            }
        }

        return [
            'values' => ['given' => (string) $given, 'family' => (string) $family, 'abbreviation' => $abbreviation, 'colourTag' => $colourTag, 'function' => $function, 'profession' => $profession],
            'problems' => $problems,
        ];
    }

    /**
     * The contact details as they are stored, and every field that is refused (FR-DIR-002, FR-DIR-025).
     *
     * @param  array<string, string|null>  $phones  by the field names of {@see PHONES}
     * @param  list<string>  $emails
     * @return array{phones: array<string, string|null>, emails: list<string>, problems: array<string, string>}
     */
    public static function contact(array $phones, array $emails): array
    {
        $problems = [];
        $kept = [];
        foreach (self::PHONES as $field) {
            $kept[$field] = self::text($phones[$field] ?? null);
            if ($kept[$field] !== null && ! self::phone($kept[$field])) {
                $problems[$field] = 'invalid_phone';
            }
        }
        $addresses = [];
        $seen = [];
        foreach ($emails as $email) {
            $email = self::text($email);
            if ($email === null || isset($seen[mb_strtolower($email)])) {
                continue;
            }
            $seen[mb_strtolower($email)] = true;
            $addresses[] = $email;
            if (! self::email($email)) {
                $problems['emails'] = 'invalid_email';
            }
        }
        if (count($addresses) > self::EMAILS) {
            $problems['emails'] = 'too_many_emails';
        }

        return ['phones' => $kept, 'emails' => $addresses, 'problems' => $problems];
    }

    /** A phone number: an optional plus, then a digit or an opening bracket, then digits with spaces, brackets, slashes, dots and hyphens. */
    public static function phone(string $value): bool
    {
        return strlen($value) <= self::PHONE_LENGTH
            && preg_match('/^\+?[0-9(][0-9 ()\/.\-]*$/', $value) === 1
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
