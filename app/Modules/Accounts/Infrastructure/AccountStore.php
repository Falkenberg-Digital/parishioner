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
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\RegionalSettings;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\AccountLanguages;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** The accounts of the current tenant's database (ADR-0032 items 3, 4 and 7); every change is audited (ADR-0035). */
final readonly class AccountStore implements AccountLanguages, Accounts
{
    public function __construct(private PasswordPolicy $policy, private HolderIdentity $holders, private TenantSettings $settings, private SessionTable $sessions, private SignInAttempts $attempts, private AuditTrail $audit) {}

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

        return DB::transaction(function () use ($personId, $name, $password, $status): int {
            $id = Account::query()->create(['person_id' => $personId, 'username' => $name, 'password' => $password, 'status' => $status])->id;
            $this->audit->record('accounts.opened', 'account', $id, null, ['username' => $name, 'status' => $status->value]);

            return $id;
        });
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
        DB::transaction(function () use ($account, $name): void {
            $previous = Account::query()->whereKey($account)->value('username');
            if (Account::query()->whereKey($account)->update(['username' => $name]) === 1 && $previous !== $name) {
                $this->audit->record('accounts.username-changed', 'account', $account, ['username' => $previous], ['username' => $name]);
            }
        });

        return null;
    }

    public function changePassword(int $account, #[SensitiveParameter] string $newPassword): array
    {
        $holder = Account::query()->findOrFail($account);
        $problems = $this->problems($holder->person_id, $holder->username, $newPassword);
        if ($problems === []) {
            DB::transaction(function () use ($holder, $newPassword): void {
                $holder->password = $newPassword;
                $holder->must_change_password = false;
                $holder->save();
                $this->audit->record('accounts.password-changed', 'account', $holder->id);
            });
        }

        return $problems;
    }

    public function changeLanguage(int $account, ?string $language): void
    {
        if ($language !== null && ! in_array($language, RegionalSettings::shipped(), true)) {
            throw new InvalidArgumentException("The language {$language} is not shipped.");
        }
        DB::transaction(function () use ($account, $language): void {
            $previous = Account::query()->whereKey($account)->value('locale');
            if ($previous !== $language && Account::query()->whereKey($account)->update(['locale' => $language]) === 1) {
                $this->audit->record('accounts.language-changed', 'account', $account, ['language' => $previous], ['language' => $language]);
            }
        });
    }

    public function languageOf(int $account): ?string
    {
        $language = Account::query()->whereKey($account)->value('locale');

        return is_string($language) ? $language : null;
    }

    public function all(): array
    {
        return array_values(Account::all()->sortBy('username')->map(static fn (Account $account): AccountSummary => $account->summary())->all());
    }

    public function deactivate(int $account): void
    {
        DB::transaction(function () use ($account): void {
            $previous = Account::query()->whereKey($account)->first()?->status;
            if ($previous !== null && $previous !== AccountStatus::Deactivated) {
                Account::query()->whereKey($account)->update(['status' => AccountStatus::Deactivated]);
                $this->audit->record('accounts.deactivated', 'account', $account, ['status' => $previous->value], ['status' => AccountStatus::Deactivated->value]);
            }
            $this->sessions->endAll($account);
        });
    }

    public function reactivate(int $account): void
    {
        DB::transaction(function () use ($account): void {
            if (Account::query()->whereKey($account)->where('status', AccountStatus::Deactivated)->update(['status' => AccountStatus::Active]) === 1) {
                $this->audit->record('accounts.reactivated', 'account', $account, ['status' => AccountStatus::Deactivated->value], ['status' => AccountStatus::Active->value]);
            }
        });
    }

    public function delete(int $account): void
    {
        $holder = Account::query()->find($account);
        if ($holder === null || $holder->status !== AccountStatus::Deactivated) {
            throw new InvalidArgumentException("Account {$account} is not deactivated.");
        }
        DB::transaction(function () use ($holder): void {
            $this->sessions->endAll($holder->id);
            // Grants go with the account (foreign keys); the person stays.
            $holder->delete();
            $this->audit->record('accounts.deleted', 'account', $holder->id, ['username' => $holder->username, 'status' => AccountStatus::Deactivated->value]);
        });
        $this->attempts->clear($holder->username);
    }

    /**
     * Why a person may not take this username and password for a new account (ADR-0037 item 4).
     *
     * @return list<UsernameProblem|PasswordProblem>
     */
    public function refusals(int $personId, string $username, #[SensitiveParameter] string $password): array
    {
        $name = Username::normalise($username);
        if ($name === null) {
            return [UsernameProblem::Invalid, ...$this->problems($personId, $username, $password)];
        }
        $taken = Account::query()->where('username', $name)->toBase()->exists() ? [UsernameProblem::Taken] : [];

        return [...$taken, ...$this->problems($personId, $name, $password)];
    }

    public function issueOneTimePassword(int $account): string
    {
        $holder = Account::query()->findOrFail($account);
        // Four groups of five letters and digits without look-alikes: about 100 bits, easy to read out.
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $groups = [];
        for ($group = 0; $group < 4; $group++) {
            $chars = '';
            for ($i = 0; $i < 5; $i++) {
                $chars .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $groups[] = $chars;
        }
        $password = implode('-', $groups);
        DB::transaction(function () use ($holder, $password, $account): void {
            $holder->password = $password;
            $holder->must_change_password = true;
            $holder->save();
            $this->audit->record('accounts.one-time-password-issued', 'account', $account);
            $this->sessions->endAll($account);
        });
        $this->attempts->clear($holder->username);

        return $password;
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
