<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\Accounts\Contracts\PasswordProblem;
use App\Modules\Accounts\Contracts\UsernameProblem;
use App\Modules\Accounts\Domain\PasswordPolicy;
use App\Modules\Accounts\Domain\PasswordRule;
use App\Modules\Accounts\Domain\Username;
use App\Platform\Infrastructure\Settings\TenantSettings;
use InvalidArgumentException;
use SensitiveParameter;

/** The accounts of the current tenant's database (ADR-0032 items 3, 4 and 7). */
final readonly class AccountStore implements Accounts
{
    public function __construct(private PasswordPolicy $policy, private HolderIdentity $holders, private TenantSettings $settings) {}

    public function open(int $personId, string $username, #[SensitiveParameter] string $password, AccountStatus $status): int
    {
        if (Account::query()->where('person_id', $personId)->toBase()->exists()) {
            throw new InvalidArgumentException("Person {$personId} already holds an account.");
        }
        $name = Username::normalise($username);
        if ($name === null || Account::query()->where('username', $name)->toBase()->exists()) {
            throw new InvalidArgumentException('The username is refused.');
        }
        if ($this->problems($personId, $name, $password) !== []) {
            throw new InvalidArgumentException('The password breaks the password policy.');
        }

        return Account::query()->create(['person_id' => $personId, 'username' => $name, 'password' => $password, 'status' => $status])->id;
    }

    public function find(int $account): ?AccountSummary
    {
        return Account::query()->find($account)?->summary();
    }

    public function findByUsername(string $username): ?AccountSummary
    {
        $name = Username::normalise($username);

        return $name === null ? null : Account::query()->where('username', $name)->first()?->summary();
    }

    public function changeUsername(int $account, string $username): ?UsernameProblem
    {
        $name = Username::normalise($username);
        if ($name === null) {
            return UsernameProblem::Invalid;
        }
        if (Account::query()->where('username', $name)->whereKeyNot($account)->toBase()->exists()) {
            return UsernameProblem::Taken;
        }
        Account::query()->whereKey($account)->update(['username' => $name]);

        return null;
    }

    public function changePassword(int $account, #[SensitiveParameter] string $newPassword): array
    {
        $holder = Account::query()->findOrFail($account);
        $problems = $this->problems($holder->person_id, $holder->username, $newPassword);
        if ($problems === []) {
            $holder->password = $newPassword;
            $holder->must_change_password = false;
            $holder->save();
        }

        return $problems;
    }

    /** @return list<PasswordProblem> */
    private function problems(int $personId, string $username, #[SensitiveParameter] string $password): array
    {
        $identifiers = [$username, ...$this->holders->identifiersOf($personId)];
        $tenantName = $this->settings->get('tenant.name');
        if ($tenantName !== null) {
            $identifiers[] = $tenantName;
        }

        return array_map(static fn (PasswordRule $rule): PasswordProblem => PasswordProblem::from($rule->value), $this->policy->problems($password, $identifiers));
    }
}
