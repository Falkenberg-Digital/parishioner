<?php

declare(strict_types=1);

namespace App\Adapters\Http\Auth;

use App\Modules\Accounts\Contracts\InvitationNotValid;
use App\Modules\Accounts\Contracts\Invitations;
use App\Modules\Accounts\Contracts\UsernameProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use SensitiveParameter;

/**
 * The page an invitation's link opens (FR-USR-030, ADR-0037 item 4): the person chooses a username
 * and a password, and the account opens. Every token that names no open invitation gets the same
 * page.
 */
final readonly class InvitationController
{
    public function __construct(private Invitations $invitations) {}

    public function show(#[SensitiveParameter] string $token): Response
    {
        return $this->page($token, $this->invitations->forToken($token) !== null);
    }

    public function accept(Request $request, #[SensitiveParameter] string $token): Response|RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'confirmed'],
        ])->validate();
        try {
            $refusals = $this->invitations->accept($token, is_string($input['username']) ? $input['username'] : '', is_string($input['password']) ? $input['password'] : '');
        } catch (InvitationNotValid) {
            return $this->page($token, false);
        }
        if ($refusals !== []) {
            $errors = [];
            foreach ($refusals as $refusal) {
                $errors[$refusal instanceof UsernameProblem ? 'username' : 'password'][] = __($refusal->message());
            }
            throw ValidationException::withMessages($errors);
        }

        return to_route('login')->with('status', __('invitation.accepted'));
    }

    private function page(string $token, bool $valid): Response
    {
        return Inertia::render('auth/AcceptInvitation', ['token' => $valid ? $token : null, 'valid' => $valid]);
    }
}
