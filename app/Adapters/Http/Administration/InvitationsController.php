<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Invitations for holders of administer tenant (FR-USR-029, ADR-0037 items 1 and 3): invite a new
 * person, withdraw an open invitation, send one again.
 */
final readonly class InvitationsController
{
    public function __construct(private Invitations $invitations) {}

    public function create(): Response
    {
        return Inertia::render('admin/Invite', ['languages' => Invitations::LANGUAGES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'language' => ['required', 'string', Rule::in(Invitations::LANGUAGES)],
        ])->validate();
        $this->invitations->inviteNewPerson(
            self::text($input['first_name']),
            self::text($input['last_name']),
            self::text($input['email']),
            self::text($input['language']),
            SignedIn::account($request),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.invitations.sent')]);

        return to_route('admin.accounts.index');
    }

    public function withdraw(int $invitation): RedirectResponse
    {
        $this->invitations->withdraw($invitation);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.invitations.withdrawn')]);

        return to_route('admin.accounts.index');
    }

    public function sendAgain(Request $request, int $invitation): RedirectResponse
    {
        try {
            $this->invitations->sendAgain($invitation, SignedIn::account($request));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['invitation' => __('admin.invitations.cannot_send')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.invitations.sent')]);

        return to_route('admin.accounts.index');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
