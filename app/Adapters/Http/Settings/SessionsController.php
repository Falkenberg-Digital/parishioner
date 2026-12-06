<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Sessions;
use App\Modules\Accounts\Contracts\SessionSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The user's own sessions: listed, and ended one at a time or all but the current one (FR-USR-007, NFR-SEC-004). */
final readonly class SessionsController
{
    public function __construct(private Sessions $sessions) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Sessions', [
            'sessions' => array_map(static fn (SessionSummary $session): array => [
                'handle' => $session->handle,
                'address' => $session->address,
                'browser' => $session->browser,
                'startedAt' => $session->startedAt,
                'lastRequestAt' => $session->lastRequestAt,
                'current' => $session->current,
            ], $this->sessions->of(SignedIn::account($request), $request->session()->getId())),
        ]);
    }

    public function destroy(Request $request, string $handle): RedirectResponse
    {
        if ($this->sessions->end(SignedIn::account($request), $handle, $request->session()->getId())) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.sessions.ended')]);
        }

        return to_route('sessions.edit');
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        $this->sessions->endOthers(SignedIn::account($request), $request->session()->getId());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.sessions.others_ended')]);

        return to_route('sessions.edit');
    }
}
