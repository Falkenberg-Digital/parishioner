<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

/**
 * The rules a new password must meet (NFR-SEC-007, ADR-0032 item 7): 12 to 128 characters, not on
 * the list of compromised passwords, and not equal to the account's username, an e-mail address of
 * its person or the tenant's name. Comparisons ignore case and surrounding spaces.
 */
final readonly class PasswordPolicy
{
    public const int MIN = 12;

    public const int MAX = 128;

    /** @var array<string, true> */
    private array $compromised;

    /** @param iterable<string> $compromised */
    public function __construct(iterable $compromised)
    {
        $set = [];
        foreach ($compromised as $password) {
            $set[self::fold($password)] = true;
        }
        $this->compromised = $set;
    }

    /**
     * @param  list<string>  $identifiers  the username, the person's addresses, the tenant's name
     * @return list<PasswordRule> every rule the password breaks, in the order of the enum
     */
    public function problems(string $password, array $identifiers): array
    {
        $length = mb_strlen($password);
        $folded = self::fold($password);
        $problems = [];
        if ($length < self::MIN) {
            $problems[] = PasswordRule::TooShort;
        }
        if ($length > self::MAX) {
            $problems[] = PasswordRule::TooLong;
        }
        if ($this->compromised[$folded] ?? false) {
            $problems[] = PasswordRule::Compromised;
        }
        foreach ($identifiers as $identifier) {
            $identifier = self::fold($identifier);
            if ($identifier !== '' && $identifier === $folded) {
                $problems[] = PasswordRule::MatchesIdentity;
                break;
            }
        }

        return $problems;
    }

    private static function fold(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
