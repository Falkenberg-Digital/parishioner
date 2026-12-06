<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\AccountSummary;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * The account that signs in (ADR-0032 item 3), in the tenant's database. It belongs to one person and
 * has no e-mail address of its own.
 *
 * @property int $id
 * @property int $person_id
 * @property string $username
 * @property string $password
 * @property AccountStatus $status
 * @property bool $must_change_password
 * @property string|null $locale
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('accounts')]
#[Fillable(['person_id', 'username', 'password', 'status', 'must_change_password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
final class Account extends Authenticatable
{
    use TwoFactorAuthenticatable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => AccountStatus::class,
            'must_change_password' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function summary(): AccountSummary
    {
        return new AccountSummary($this->id, $this->person_id, $this->username, $this->status, $this->hasEnabledTwoFactorAuthentication(), $this->must_change_password, $this->locale);
    }
}
