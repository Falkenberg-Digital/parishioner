<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use Closure;
use Illuminate\Http\Request;

/** The first step of the sign-in: a remember-me field is dropped, because its cookie would outlive the session (ADR-0033 item 2). */
final class IgnoreRememberMe
{
    /**
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $request->request->remove('remember');
        $request->query->remove('remember');

        return $next($request);
    }
}
