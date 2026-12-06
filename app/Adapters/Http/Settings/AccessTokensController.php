<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\TokenSummary;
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
    public function __construct(private AccessTokens $tokens) {}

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
        return Inertia::render('settings/AccessTokens', [
            'tokens' => array_map(static fn (TokenSummary $token): array => [
                'id' => $token->id,
                'kind' => $token->kind->value,
                'label' => $token->label,
                'createdAt' => $token->createdAt,
                'expiresAt' => $token->expiresAt,
                'lastUsedAt' => $token->lastUsedAt,
                'state' => $token->state->value,
            ], $this->tokens->of(SignedIn::account($request))),
            'issued' => $issued === null ? null : ['id' => $issued->id, 'value' => $issued->value, 'expiresAt' => $issued->expiresAt],
        ]);
    }
}
