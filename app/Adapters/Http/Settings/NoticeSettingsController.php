<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Modules\Communication\Contracts\NoticePreferences;
use App\Modules\Communication\Contracts\NoticeSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * How the signed-in account receives its change notices (FR-USR-013 to FR-USR-015, FR-NTF-011,
 * ADR-0096 item 6): in the inbox, by the daily digest, and at an alternative address. The page
 * says so when the digest is on and there is no address it may go to.
 */
final readonly class NoticeSettingsController
{
    public function __construct(private NoticePreferences $preferences) {}

    public function edit(Request $request): Response
    {
        $account = self::account($request);
        $settings = $this->preferences->of($account);

        return Inertia::render('settings/Notices', [
            'inApp' => $settings->inApp,
            'digest' => $settings->digest,
            'alternativeEmail' => $settings->alternativeEmail,
            'emailLength' => NoticeSettings::EMAIL_LENGTH,
            'noAddress' => $settings->digest && $this->preferences->digestAddress($account) === null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'in_app' => ['sometimes', 'boolean'],
            'digest' => ['sometimes', 'boolean'],
            'alternative_email' => ['nullable', 'string', 'max:'.NoticeSettings::EMAIL_LENGTH],
        ])->validate();
        $email = is_string($input['alternative_email'] ?? null) ? trim($input['alternative_email']) : '';
        $problem = $this->preferences->save(self::account($request), new NoticeSettings(
            inApp: $request->boolean('in_app'),
            digest: $request->boolean('digest'),
            alternativeEmail: $email === '' ? null : $email,
        ));
        if ($problem !== null) {
            throw ValidationException::withMessages(['alternative_email' => __($problem->message())]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notices.settings.saved')]);

        return to_route('notice-settings.edit');
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : throw new NotFoundHttpException;
    }
}
