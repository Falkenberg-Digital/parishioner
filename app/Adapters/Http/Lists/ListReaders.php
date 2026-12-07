<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\ListReader;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/** Who reads the lists in a signed-in request (ADR-0079 items 2 to 4). */
final readonly class ListReaders
{
    public function __construct(private Accounts $accounts, private Permissions $permissions) {}

    public function of(Request $request): ListReader
    {
        $account = $this->accounts->find(SignedIn::account($request)) ?? throw new AuthenticationException;

        return new ListReader($account->id, $account->personId, $this->permissions->allows($account->id, Permission::AdministerTenant));
    }
}
