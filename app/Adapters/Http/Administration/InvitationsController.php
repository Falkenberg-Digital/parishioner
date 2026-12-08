<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Invitations;
use App\Platform\Localisation\Messages;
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

    public function create(Request $request): Response
    {
        return Inertia::render('admin/Invite', [
            'languages' => Invitations::LANGUAGES,
            'preview' => $this->preview($request),
        ]);
    }

    /**
     * The invitation mail in every language the page offers, so the page can show it while the form is
     * filled in: the name stays `:name`, and the link is a placeholder, because a real link exists only
     * once the invitation is sent.
     *
     * @return array{host: string, days: int, link: string, mails: array<string, array{subject: string, greeting: string, invited: string, link: string, unexpected: string}>}
     */
    private function preview(Request $request): array
    {
        $host = $request->getHost();
        $days = $this->invitations->lifetimeDays();
        $mails = [];
        foreach (Invitations::LANGUAGES as $language) {
            $locale = Messages::catalogueFor($language);
            $mails[$language] = [
                'subject' => __('mail.invitation.subject', ['host' => $host], $locale),
                'greeting' => __('mail.invitation.greeting', ['name' => ':name'], $locale),
                'invited' => __('mail.invitation.invited', ['host' => $host], $locale),
                'link' => trans_choice('mail.invitation.link', $days, ['days' => $days], $locale),
                'unexpected' => __('mail.invitation.unexpected', [], $locale),
            ];
        }

        return ['host' => $host, 'days' => $days, 'link' => $request->getScheme()."://{$host}/invitation/", 'mails' => $mails];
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
