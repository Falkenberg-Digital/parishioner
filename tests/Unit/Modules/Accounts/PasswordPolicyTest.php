<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Contracts\PasswordLength;
use App\Modules\Accounts\Contracts\PasswordProblem;
use App\Modules\Accounts\Domain\PasswordPolicy;
use App\Modules\Accounts\Domain\PasswordRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(PasswordPolicy::class)]
#[CoversClass(PasswordProblem::class)]
#[CoversClass(PasswordRule::class)]
#[CoversClass(PasswordLength::class)]
#[Requirement('NFR-SEC-007')]
final class PasswordPolicyTest extends TestCase
{
    private function policy(): PasswordPolicy
    {
        return new PasswordPolicy(['correcthorsebatterystaple', 'iloveyouforever']);
    }

    public function test_a_long_password_that_is_on_no_list_and_names_nobody_is_accepted(): void
    {
        self::assertSame([], $this->policy()->problems('Kirchturm-Glocke-7', ['anna.muster', 'anna@example.ch', 'Pfarrei Baden']));
    }

    /** @return iterable<string, array{string, list<PasswordRule>}> */
    public static function lengths(): iterable
    {
        yield 'empty' => ['', [PasswordRule::TooShort]];
        yield 'eleven characters' => [str_repeat('k', 11), [PasswordRule::TooShort]];
        yield 'twelve characters' => [str_repeat('k', 12), []];
        yield 'eleven characters with umlauts counted once each' => ['äöüäöüäöüäö', [PasswordRule::TooShort]];
        yield 'twelve umlauts' => [str_repeat('ü', 12), []];
        yield '128 characters' => [str_repeat('k', 128), []];
        yield '129 characters' => [str_repeat('k', 129), [PasswordRule::TooLong]];
    }

    /** @param list<PasswordRule> $expected */
    #[DataProvider('lengths')]
    public function test_a_password_has_12_to_128_characters(string $password, array $expected): void
    {
        self::assertSame($expected, $this->policy()->problems($password, []));
    }

    public function test_a_password_on_the_compromised_list_is_refused_in_any_case(): void
    {
        self::assertSame([PasswordRule::Compromised], $this->policy()->problems('CorrectHorseBatteryStaple', []));
        self::assertSame([PasswordRule::Compromised], $this->policy()->problems('iloveyouforever', []));
        self::assertSame([], $this->policy()->problems('iloveyouforever!', []));
    }

    public function test_a_password_equal_to_the_username_an_address_or_the_tenant_name_is_refused(): void
    {
        $identifiers = ['sacristan-baden', 'sacristan@pfarrei-baden.ch', 'Pfarrei Baden-Wettingen'];

        foreach (['sacristan-baden', 'SACRISTAN@pfarrei-baden.ch', ' pfarrei baden-wettingen '] as $password) {
            self::assertContains(PasswordRule::MatchesIdentity, $this->policy()->problems($password, $identifiers), $password);
        }
        self::assertNotContains(PasswordRule::MatchesIdentity, $this->policy()->problems('sacristan-baden-2', $identifiers));
    }

    public function test_case_is_ignored_beyond_ascii_and_a_match_is_reported_once(): void
    {
        $identifiers = ['grüezi-öpfelbaum-zürich', 'GRÜEZI-ÖPFELBAUM-ZÜRICH'];

        self::assertSame([PasswordRule::MatchesIdentity], $this->policy()->problems('Grüezi-Öpfelbaum-Zürich', $identifiers));
    }

    public function test_every_problem_is_reported_at_once(): void
    {
        $policy = new PasswordPolicy(['short']);

        self::assertSame([PasswordRule::TooShort, PasswordRule::Compromised, PasswordRule::MatchesIdentity], $policy->problems('Short', ['short']));
    }

    public function test_an_empty_identifier_matches_nothing(): void
    {
        self::assertSame([], $this->policy()->problems('Kirchturm-Glocke-7', ['', '  ']));
    }

    public function test_each_problem_names_its_message(): void
    {
        self::assertSame(
            ['password.too_short', 'password.too_long', 'password.compromised', 'password.matches_identity'],
            array_map(static fn (PasswordProblem $problem): string => $problem->message(), PasswordProblem::cases()),
        );
    }

    public function test_the_contract_states_the_rules_of_the_domain(): void
    {
        self::assertSame(
            array_map(static fn (PasswordRule $rule): string => $rule->value, PasswordRule::cases()),
            array_map(static fn (PasswordProblem $problem): string => $problem->value, PasswordProblem::cases()),
        );
        self::assertSame([PasswordPolicy::MIN, PasswordPolicy::MAX], [PasswordLength::MIN, PasswordLength::MAX]);
        self::assertSame('minlength: 12; maxlength: 128;', PasswordLength::rules());
    }
}
