<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Domain\Username;
use App\Platform\Audit\AuditTrail;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checks a sign-in by username and password (FR-USR-004, ADR-0032 items 4 and 8). An unknown
 * username, a wrong password and an account that is not active get the same answer after the same
 * work (FR-USR-010); failures are counted per username and per address, and while either count asks
 * for a delay the attempt is refused before the password is checked (NFR-SEC-034).
 */
final class SignIn
{
    private ?string $unknownHash = null;

    public function __construct(private readonly SignInAttempts $attempts, private readonly Hasher $hasher, private readonly AuditTrail $audit) {}

    public function attempt(Request $request): ?Account
    {
        $given = $request->input('username');
        $password = $request->input('password');
        $given = is_string($given) ? $given : '';
        $password = is_string($password) ? $password : '';
        $address = (string) $request->ip();

        $wait = $this->attempts->wait($given, $address);
        if ($wait > 0) {
            $this->audit->record('accounts.sign-in-failed', 'account', null, null, ['username' => $given, 'reason' => 'delayed']);
            throw ValidationException::withMessages(['username' => __('auth.throttle', ['seconds' => $wait])]);
        }

        $name = Username::normalise($given);
        $account = $name === null ? null : Account::query()->where('username', $name)->first();
        // An unknown username is checked against a hash of the same kind, so both take as long.
        $this->unknownHash ??= $this->hasher->make(Str::random(40));
        $matches = $this->hasher->check($password, $account->password ?? $this->unknownHash);

        if ($account === null || ! $matches || ! $account->status->maySignIn()) {
            $this->attempts->failed($given, $address);
            // The username tried, never the password; the reason is for the trail, not the answer (FR-USR-010).
            $this->audit->record('accounts.sign-in-failed', 'account', $account?->id, null, ['username' => $given, 'reason' => $account === null ? 'unknown' : ($matches ? 'not-active' : 'password')]);

            return null;
        }

        $this->attempts->clear($given);
        if ($this->hasher->needsRehash($account->password)) {
            $account->forceFill(['password' => $password])->save();
        }

        return $account;
    }
}
