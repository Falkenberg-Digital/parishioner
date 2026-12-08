<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\People;

use App\Modules\People\Contracts\ContactDetails;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\PersonDraft;
use App\Modules\People\Contracts\PersonProblem;
use App\Modules\People\Contracts\PersonRefusal;
use App\Modules\People\Contracts\Visibility;
use App\Modules\People\Domain\PersonRules;
use App\Modules\People\Infrastructure\PersonChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(PersonRules::class)]
#[CoversClass(PersonChecks::class)]
#[UsesClass(PersonDraft::class)]
#[UsesClass(ContactDetails::class)]
#[UsesClass(Visibility::class)]
#[UsesClass(PersonRefusal::class)]
#[UsesClass(PersonProblem::class)]
final class PersonRulesTest extends TestCase
{
    #[Requirement('FR-DIR-001')]
    #[Requirement('FR-DIR-003')]
    #[Requirement('FR-DIR-007')]
    #[Requirement('FR-DIR-023')]
    public function test_a_draft_is_stored_trimmed_with_white_space_collapsed_and_empty_values_as_none(): void
    {
        $checked = PersonChecks::draft(new PersonDraft(
            "  Anna \t Maria ",
            ' Zürcher ',
            '  AZ ',
            8,
            '   ',
            " Pastoral\n assistant ",
            new ContactDetails(' 079 123 45 67 ', '', null, null, []),
            new Visibility(false, true, true),
            true,
            [3, 1, 3],
        ));

        self::assertInstanceOf(PersonDraft::class, $checked);
        self::assertSame('Anna Maria', $checked->given);
        self::assertSame('Zürcher', $checked->family);
        self::assertSame('AZ', $checked->abbreviation);
        self::assertSame(8, $checked->colourTag);
        self::assertNull($checked->function);
        self::assertSame('Pastoral assistant', $checked->profession);
        self::assertSame('079 123 45 67', $checked->contact->businessPhone);
        self::assertNull($checked->contact->privatePhone);
        self::assertSame([false, true, true], [$checked->visibility->listInternally, $checked->visibility->listPublicly, $checked->visibility->showOnWebsite]);
        self::assertTrue($checked->archived);
        self::assertSame([3, 1], $checked->groups);
    }

    #[Requirement('FR-DIR-001')]
    public function test_both_names_are_required_and_limited(): void
    {
        self::assertSame(['given' => PersonProblem::InvalidName, 'family' => PersonProblem::InvalidName], self::problems(new PersonDraft(' ', '')));
        self::assertSame(['family' => PersonProblem::InvalidName], self::problems(new PersonDraft(str_repeat('ä', 100), str_repeat('ö', 101))));
        self::assertInstanceOf(PersonDraft::class, PersonChecks::draft(new PersonDraft(str_repeat('ä', 100), str_repeat('ö', 100))));
    }

    #[Requirement('FR-DIR-007')]
    public function test_an_abbreviation_has_at_most_ten_characters(): void
    {
        self::assertInstanceOf(PersonDraft::class, PersonChecks::draft(new PersonDraft('A', 'B', str_repeat('Ü', 10))));
        self::assertSame(['abbreviation' => PersonProblem::InvalidAbbreviation], self::problems(new PersonDraft('A', 'B', str_repeat('Ü', 11))));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function colours(): iterable
    {
        yield 'below' => [0, false];
        yield 'first' => [1, true];
        yield 'last' => [8, true];
        yield 'above' => [9, false];
    }

    #[DataProvider('colours')]
    #[Requirement('FR-DIR-001')]
    #[Requirement('FR-DIR-008')]
    public function test_a_colour_tag_is_one_of_the_eight_value_colours(int $colour, bool $accepted): void
    {
        $checked = PersonChecks::draft(new PersonDraft('A', 'B', null, $colour));

        self::assertSame($accepted, $checked instanceof PersonDraft);
        if (! $accepted) {
            self::assertSame(['colourTag' => PersonProblem::InvalidColour], self::problems(new PersonDraft('A', 'B', null, $colour)));
        }
    }

    #[Requirement('FR-DIR-001')]
    #[Requirement('FR-DIR-003')]
    public function test_function_and_profession_have_at_most_a_hundred_characters(): void
    {
        self::assertInstanceOf(PersonDraft::class, PersonChecks::draft(new PersonDraft('A', 'B', null, null, str_repeat('é', 100), str_repeat('é', 100))));
        self::assertSame(
            ['function' => PersonProblem::InvalidText, 'profession' => PersonProblem::InvalidText],
            self::problems(new PersonDraft('A', 'B', null, null, str_repeat('é', 101), str_repeat('é', 101))),
        );
    }

    #[Requirement('FR-DIR-002')]
    public function test_problems_of_the_record_and_of_its_contact_are_reported_together(): void
    {
        self::assertSame(
            ['given' => PersonProblem::InvalidName, 'privateMobile' => PersonProblem::InvalidPhone],
            self::problems(new PersonDraft('', 'B', contact: new ContactDetails(privateMobile: 'call me'))),
        );
        self::assertSame(['emails' => PersonProblem::InvalidEmail], self::problems(new PersonDraft('A', 'B', contact: new ContactDetails(emails: ['nope']))));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function phones(): iterable
    {
        yield 'swiss' => ['+41 79 123 45 67', true];
        yield 'separators' => ['(044) 123/45.67-8', true];
        yield 'three digits' => ['117', true];
        yield 'two digits' => ['11', false];
        yield 'letters' => ['079 CALL ME', false];
        yield 'plus inside' => ['079+123', false];
        yield 'leading separator' => [' -079 123', false];
        yield 'forty' => [str_repeat('1', 40), true];
        yield 'forty one' => [str_repeat('1', 41), false];
    }

    #[DataProvider('phones')]
    #[Requirement('FR-DIR-002')]
    public function test_a_phone_number_holds_digits_and_the_usual_separators(string $number, bool $accepted): void
    {
        self::assertSame($accepted, PersonRules::phone($number));
    }

    #[Requirement('FR-DIR-002')]
    public function test_each_phone_field_is_checked_on_its_own(): void
    {
        $contact = PersonChecks::contact(new ContactDetails('x', '061 111 11 11', 'y', 'z'));

        self::assertInstanceOf(PersonRefusal::class, $contact);
        self::assertSame(['businessPhone', 'businessMobile', 'privateMobile'], array_keys($contact->problems));
    }

    #[Requirement('FR-DIR-002')]
    public function test_e_mail_addresses_are_kept_in_order_each_once_whatever_the_case(): void
    {
        $contact = PersonChecks::contact(new ContactDetails(emails: [' b@example.ch ', 'A@example.ch', '', 'B@EXAMPLE.CH', 'a@example.ch']));

        self::assertInstanceOf(ContactDetails::class, $contact);
        self::assertSame(['b@example.ch', 'A@example.ch'], $contact->emails);
    }

    #[Requirement('FR-DIR-002')]
    public function test_at_most_ten_e_mail_addresses(): void
    {
        $ten = array_map(static fn (int $n): string => "p{$n}@example.ch", range(1, 10));

        self::assertInstanceOf(ContactDetails::class, PersonChecks::contact(new ContactDetails(emails: $ten)));
        $refused = PersonChecks::contact(new ContactDetails(emails: [...$ten, 'p11@example.ch']));
        self::assertInstanceOf(PersonRefusal::class, $refused);
        self::assertSame(['emails' => PersonProblem::TooManyEmails], $refused->problems);
    }

    #[Requirement('FR-DIR-002')]
    public function test_an_e_mail_address_is_valid_and_not_longer_than_the_standard_allows(): void
    {
        $local = str_repeat('a', 64);
        $domain = implode('.', [str_repeat('b', 63), str_repeat('c', 63), str_repeat('d', 50), 'ch']);
        $address = "{$local}@{$domain}";

        self::assertSame(64 + 1 + strlen($domain), strlen($address));
        self::assertTrue(PersonRules::email('anna@example.ch'));
        self::assertFalse(PersonRules::email('anna@'));
        self::assertSame(strlen($address) <= 254, PersonRules::email($address));
        self::assertFalse(PersonRules::email($local.'@'.str_repeat('e', 63).'.'.str_repeat('f', 63).'.'.str_repeat('g', 63).'.ch'));
    }

    public function test_text_is_trimmed_collapsed_and_none_when_empty(): void
    {
        self::assertNull(PersonRules::text(null));
        self::assertNull(PersonRules::text(" \t\n "));
        self::assertSame('a b c', PersonRules::text(" a \n\n b\t c "));
    }

    #[Requirement('FR-DIR-001')]
    public function test_the_directory_names_the_limits_the_rules_apply(): void
    {
        self::assertSame(
            [PersonRules::NAME_LENGTH, PersonRules::ABBREVIATION_LENGTH, PersonRules::TEXT_LENGTH, PersonRules::PHONE_LENGTH],
            [Directory::NAME_LENGTH, Directory::ABBREVIATION_LENGTH, Directory::TEXT_LENGTH, Directory::PHONE_LENGTH],
        );
    }

    /** @return array<string, PersonProblem> */
    private static function problems(PersonDraft $draft): array
    {
        $checked = PersonChecks::draft($draft);
        self::assertInstanceOf(PersonRefusal::class, $checked);

        return $checked->problems;
    }
}
