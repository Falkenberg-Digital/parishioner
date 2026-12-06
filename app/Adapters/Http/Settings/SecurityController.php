<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\PasswordLength;
use App\Modules\Accounts\Contracts\PasswordProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/**
 * The security page: the password, changed only with the current one (FR-USR-009, NFR-SEC-044), and
 * the second factor (NFR-SEC-008).
 */
final readonly class SecurityController
{
    public function __construct(private Accounts $accounts) {}

    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $request->ensureStateIsValid();
        $account = $this->accounts->find(SignedIn::account($request));

        return Inertia::render('settings/Security', [
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'twoFactorEnabled' => $account !== null && $account->twoFactorEnabled,
            'requiresConfirmation' => Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm'),
            'passwordRules' => PasswordLength::rules(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed'],
        ])->validate();
        $password = is_string($input['password']) ? $input['password'] : '';

        $problems = $this->accounts->changePassword(SignedIn::account($request), $password);
        if ($problems !== []) {
            throw ValidationException::withMessages(['password' => array_map(static fn (PasswordProblem $problem): string => __($problem->message()), $problems)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('password.updated')]);

        return back();
    }
}
