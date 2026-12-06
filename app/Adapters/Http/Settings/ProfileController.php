<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\People\Contracts\People;
use App\Platform\Localisation\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The profile page: the person's name, the account's username (FR-USR-034) and language, which the
 * user may change, and the tenant's time zone (NFR-I18N-014, ADR-0038).
 */
final readonly class ProfileController
{
    public function __construct(private Accounts $accounts, private People $people, private Regional $regional) {}

    public function edit(Request $request): Response
    {
        $account = $this->accounts->find(SignedIn::account($request));
        $regional = $this->regional->current();

        return Inertia::render('settings/Profile', [
            'username' => $account?->username,
            'name' => $account === null ? null : $this->people->displayName($account->personId),
            'language' => $account?->language,
            'languages' => $regional->enabled,
            'timeZone' => $regional->timeZone,
        ]);
    }

    /** An empty choice means the browser's language decides (ADR-0038 item 3). */
    public function updateLanguage(Request $request): RedirectResponse
    {
        $language = Validator::make($request->all(), [
            'language' => ['nullable', 'string', Rule::in($this->regional->current()->enabled)],
        ])->validate()['language'] ?? null;
        $this->accounts->changeLanguage(SignedIn::account($request), is_string($language) && $language !== '' ? $language : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('profile.updated')]);

        // From the account menu the user stays on the page they were on (ADR-0041 item 3).
        return back(fallback: route('profile.edit'));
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
