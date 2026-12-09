<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Registration;

use App\Modules\Registration\Contracts\RegistrationProblem;
use App\Modules\Registration\Contracts\Registrations;
use App\Modules\Registration\Contracts\RegistrationStatus;
use App\Modules\Registration\Domain\RegistrationRules;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(RegistrationRules::class)]
#[CoversClass(RegistrationProblem::class)]
final class RegistrationRulesTest extends TestCase
{
    #[Requirement('FR-REG-007')]
    public function test_a_request_needs_a_name_and_keeps_its_details_trimmed(): void
    {
        self::assertSame(['name' => 'Carla', 'email' => null, 'phone' => null], RegistrationRules::values(' Carla ', ' ', ''));
        self::assertSame(['name' => 'Carla', 'email' => 'c@example.ch', 'phone' => '044'], RegistrationRules::values('Carla', ' c@example.ch ', ' 044 '));
        self::assertSame(RegistrationRules::NAME_REQUIRED, RegistrationRules::values('  ', 'c@example.ch', ''));
        self::assertSame(RegistrationRules::INVALID_EMAIL, RegistrationRules::values('Carla', 'carla', ''));
        $domain = str_repeat('b', 62).'.'.str_repeat('b', 62).'.'.str_repeat('b', 60);
        self::assertIsArray(RegistrationRules::values('Carla', str_repeat('a', 64).'@'.$domain.'.ch', ''));
        self::assertSame(RegistrationRules::INVALID_EMAIL, RegistrationRules::values('Carla', str_repeat('a', 64).'@'.$domain.'b.ch', ''));
        self::assertSame(RegistrationRules::TOO_LONG, RegistrationRules::values(str_repeat('ä', 201), '', ''));
        self::assertIsArray(RegistrationRules::values(str_repeat('ä', 200), '', str_repeat('1', 50)));
        self::assertSame(RegistrationRules::TOO_LONG, RegistrationRules::values('Carla', '', str_repeat('1', 51)));
        // Characters count, not bytes.
        self::assertIsArray(RegistrationRules::values('Carla', '', str_repeat('é', 50)));
    }

    #[Requirement('FR-REG-010')]
    public function test_a_late_request_is_refused_only_to_an_account_that_may_not_edit_the_booking(): void
    {
        $deadline = new DateTimeImmutable('2027-03-20 17:00:00 UTC');

        self::assertFalse(RegistrationRules::late(null, new DateTimeImmutable('2030-01-01 UTC'), false));
        self::assertFalse(RegistrationRules::late($deadline, $deadline, false));
        self::assertTrue(RegistrationRules::late($deadline, $deadline->modify('+1 second'), false));
        self::assertFalse(RegistrationRules::late($deadline, $deadline->modify('+1 second'), true));
    }

    #[Requirement('FR-REG-011')]
    public function test_the_counts_name_every_status_in_order(): void
    {
        self::assertSame(['requested' => 0, 'confirmed' => 0, 'cancelled' => 0, 'waitlisted' => 0], RegistrationRules::counts([]));
        self::assertSame(['requested' => 2, 'confirmed' => 1, 'cancelled' => 0, 'waitlisted' => 1], RegistrationRules::counts(['requested', 'waitlisted', 'requested', 'confirmed', 'other']));
    }

    #[Requirement('FR-REG-008')]
    public function test_the_rules_and_the_contract_agree(): void
    {
        self::assertSame(RegistrationRules::STATUSES, array_map(static fn (RegistrationStatus $status): string => $status->value, RegistrationStatus::cases()));
        self::assertSame([RegistrationRules::NAME_LENGTH, RegistrationRules::EMAIL_LENGTH, RegistrationRules::PHONE_LENGTH], [Registrations::NAME_LENGTH, Registrations::EMAIL_LENGTH, Registrations::PHONE_LENGTH]);
        foreach ([RegistrationRules::NAME_REQUIRED, RegistrationRules::TOO_LONG, RegistrationRules::INVALID_EMAIL] as $problem) {
            self::assertNotSame('registration', RegistrationProblem::from($problem)->field());
        }
        self::assertSame(['contact_name', 'contact_name', 'contact_email', 'person', 'registration'], array_map(
            static fn (RegistrationProblem $problem): string => $problem->field(),
            [RegistrationProblem::NameRequired, RegistrationProblem::TooLong, RegistrationProblem::InvalidEmail, RegistrationProblem::UnknownPerson, RegistrationProblem::DeadlinePassed],
        ));
    }
}
