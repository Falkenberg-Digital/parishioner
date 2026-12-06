<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/** The account of a signed-in request, by its identifier only: adapters reach accounts through Accounts' contracts. */
final class SignedIn
{
    public static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : throw new AuthenticationException;
    }
}
