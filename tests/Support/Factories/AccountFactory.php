<?php

declare(strict_types=1);

namespace Tests\Support\Factories;

use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Infrastructure\Account;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Accounts of the current tenant with the password "password", each with a person of its own. The
 * factory writes the table directly; the password policy applies to what users choose, not to tests.
 *
 * @extends Factory<Account>
 */
final class AccountFactory extends Factory
{
    /** @var class-string<Account> */
    protected $model = Account::class;

    private static ?string $hash = null;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'person_id' => static fn (): int => PersonFactory::new()->create()->id,
            'username' => Str::lower(fake()->unique()->userName()),
            'password' => self::$hash ??= Hash::make('password'),
            'status' => AccountStatus::Active,
            'must_change_password' => false,
        ];
    }

    public function withStatus(AccountStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    /** An account with a confirmed second factor. */
    public function withTwoFactor(): static
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
