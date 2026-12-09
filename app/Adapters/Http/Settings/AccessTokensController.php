<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\Lists\ListReaders;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\TokenSummary;
use App\Modules\Lists\Contracts\CalendarFeeds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The account's own access tokens (NFR-SEC-017, NFR-SEC-019, ADR-0045 item 6): listed without their
 * values, revoked, and rotated; a new value is shown in the response to the rotation only, never kept
 * in the session.
 */
final readonly class AccessTokensController
{
    public function __construct(private AccessTokens $tokens, private CalendarFeeds $feeds, private ListReaders $readers) {}

    public function edit(Request $request): Response
    {
        return $this->page($request, null);
    }

    public function destroy(Request $request, int $accessToken): RedirectResponse
    {
        if ($this->tokens->revoke(SignedIn::account($request), $accessToken)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.tokens.revoked')]);
        }

        return to_route('tokens.edit');
    }

    public function rotate(Request $request, int $accessToken): Response|RedirectResponse
    {
        $issued = $this->tokens->rotate(SignedIn::account($request), $accessToken);

        return $issued === null ? to_route('tokens.edit') : $this->page($request, $issued);
    }

    private function page(Request $request, ?IssuedToken $issued): Response
    {
        $formats = [];
        foreach ($this->feeds->feeds($this->readers->of($request)) as $feed) {
            $formats[$feed->token] = $feed->format->value;
        }
        $feed = $issued !== null && isset($formats[$issued->id]);

        return Inertia::render('settings/AccessTokens', [
            'tokens' => array_map(static fn (TokenSummary $token): array => [
                'id' => $token->id,
                'kind' => $token->kind->value,
                'label' => $token->label,
                'createdAt' => $token->createdAt,
                'expiresAt' => $token->expiresAt,
                'lastUsedAt' => $token->lastUsedAt,
                'state' => $token->state->value,
                'uses' => $token->uses,
                'format' => $formats[$token->id] ?? null,
            ], $this->tokens->of(SignedIn::account($request))),
            // A rotated feed is shown as its new address, ready for the calendar application (ADR-0102 item 3).
            'issued' => $issued === null ? null : [
                'id' => $issued->id,
                'value' => $issued->value,
                'url' => $feed ? route('feeds.show', ['token' => $issued->value]) : null,
                'expiresAt' => $issued->expiresAt,
            ],
        ]);
    }
}
