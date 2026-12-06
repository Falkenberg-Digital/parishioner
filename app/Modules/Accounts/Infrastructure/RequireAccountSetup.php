<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a signed-in account on its security page until it has set its own password after a
 * one-time password (NFR-SEC-044), and, if it administers the tenant, enrolled a second factor
 * (NFR-SEC-009, ADR-0034 item 5).
 */
final readonly class RequireAccountSetup
{
    /** The routes an account needs to finish its setup, and to leave. */
    public const array OPEN = [
        'security.edit',
        'user-password.update',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'two-factor.*',
        'logout',
    ];

    public function __construct(private Permissions $permissions) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        if (! $account instanceof Account || $request->routeIs(...self::OPEN) || ! $this->unfinished($account)) {
            return $next($request);
        }

        return $request->expectsJson() ? response()->noContent(403) : redirect()->route('security.edit');
    }

    private function unfinished(Account $account): bool
    {
        return $account->must_change_password
            || (! $account->hasEnabledTwoFactorAuthentication() && $this->permissions->allows($account->id, Permission::AdministerTenant));
    }
}
