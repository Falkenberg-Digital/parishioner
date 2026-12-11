<?php

declare(strict_types=1);

namespace App\Adapters\Http\Home;

use App\Modules\Accounts\Contracts\StartPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The home address that sign-in and `/` lead to (ADR-0097 item 3, ADR-0108): it sends the
 * account to its start page on every visit, so a saved choice applies from the next request, and to
 * the dashboard when the start page comes to the system's default.
 */
final readonly class HomeController
{
    public function __construct(private StartPages $pages) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $id = $request->user()?->getAuthIdentifier();
        $address = StartPageRoutes::address($this->pages->landing(is_numeric($id) ? (int) $id : 0));

        return redirect($address ?? route('dashboard', absolute: false));
    }
}
