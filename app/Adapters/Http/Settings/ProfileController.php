<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\People\Contracts\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The profile page: the person's name and the account's username, which the user may change (FR-USR-034). */
final readonly class ProfileController
{
    public function __construct(private Accounts $accounts, private People $people) {}

    public function edit(Request $request): Response
    {
        $account = $this->accounts->find(SignedIn::account($request));

        return Inertia::render('settings/Profile', [
            'username' => $account?->username,
            'name' => $account === null ? null : $this->people->displayName($account->personId),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $username = Validator::make($request->all(), ['username' => ['required', 'string', 'max:64']])->validate()['username'];
        $problem = $this->accounts->changeUsername(SignedIn::account($request), is_string($username) ? $username : '');
        if ($problem !== null) {
            throw ValidationException::withMessages(['username' => __($problem->message())]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('profile.updated')]);

        return to_route('profile.edit');
    }
}
