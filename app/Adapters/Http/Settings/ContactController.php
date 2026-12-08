<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\Directory\DirectoryController;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Domain\PersonRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A person keeps their own phone numbers and e-mail addresses, and nothing else of their record,
 * without the directory permission (FR-DIR-025, the default of OQ-061).
 */
final readonly class ContactController
{
    public function __construct(private Directory $directory, private Accounts $accounts) {}

    public function edit(Request $request): Response
    {
        $account = SignedIn::account($request);
        $person = $this->person($account);

        return Inertia::render('settings/Contact', [
            'contact' => $this->directory->details($person, $account)?->contact?->toArray(),
            'limits' => ['phone' => PersonRules::PHONE_LENGTH, 'emails' => Directory::MAX_EMAILS],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $account = SignedIn::account($request);
        $refusal = $this->directory->changeContact($this->person($account), DirectoryController::contact($request), $account);
        if ($refusal !== null) {
            DirectoryController::refuse($refusal);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.contact.saved')]);

        return to_route('contact.edit');
    }

    private function person(int $account): int
    {
        return $this->accounts->find($account)?->personId ?? throw new NotFoundHttpException;
    }
}
