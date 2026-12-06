<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use Closure;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a signed-in session that the tenant's idle period or absolute lifetime no longer allows, and
 * records every other request of it (FR-USR-006, NFR-SEC-003, ADR-0033 item 1).
 */
final readonly class EnforceSessionLimits
{
    public function __construct(private SessionTable $sessions, private AuthManager $auth) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->auth->guard('web');
        if ($guard instanceof StatefulGuard && $request->hasSession() && $guard->check() && ! $this->sessions->touch($request->session())) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->noContent(401) : redirect()->route('login');
        }

        return $next($request);
    }
}
