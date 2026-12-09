<?php

declare(strict_types=1);

namespace App\Modules\Registration\Domain;

use DateTimeImmutable;

/** The rules of a registration request that need no storage (FR-REG-007, FR-REG-010, ADR-0104 item 5). */
final class RegistrationRules
{
    public const int NAME_LENGTH = 200;

    public const int EMAIL_LENGTH = 254;

    public const int PHONE_LENGTH = 50;

    /** The statuses of a request in their order (FR-REG-008); a new request has the first. */
    public const array STATUSES = ['requested', 'confirmed', 'cancelled', 'waitlisted'];

    public const string NAME_REQUIRED = 'name_required';

    public const string TOO_LONG = 'too_long';

    public const string INVALID_EMAIL = 'invalid_email';

    /**
     * The trimmed values of a request, empty ones as null, or the name of its first problem.
     *
     * @return array{name: string, email: ?string, phone: ?string}|string
     */
    public static function values(string $name, string $email, string $phone): array|string
    {
        $name = trim($name);
        $email = trim($email);
        $phone = trim($phone);

        return match (true) {
            $name === '' => self::NAME_REQUIRED,
            mb_strlen($name) > self::NAME_LENGTH, mb_strlen($phone) > self::PHONE_LENGTH => self::TOO_LONG,
            // The filter refuses an address longer than EMAIL_LENGTH.
            $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false => self::INVALID_EMAIL,
            default => ['name' => $name, 'email' => $email === '' ? null : $email, 'phone' => $phone === '' ? null : $phone],
        };
    }

    /** Whether a new request is refused for its deadline: once it passed, for an account that may not edit the booking (FR-REG-010). */
    public static function late(?DateTimeImmutable $deadline, DateTimeImmutable $now, bool $editor): bool
    {
        return $deadline !== null && $now > $deadline && ! $editor;
    }

    /**
     * The number of requests per status, every status named, in the order of STATUSES.
     *
     * @param  list<string>  $statuses
     * @return array<string, int>
     */
    public static function counts(array $statuses): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($statuses as $status) {
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        return $counts;
    }
}
