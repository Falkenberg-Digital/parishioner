<?php

declare(strict_types=1);

namespace App\Adapters\Http\Home;

use App\Modules\Accounts\Contracts\StartPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home address that sign-in, the logo and `/` lead to (ADR-0097 item 3): it sends the account
 * to its start page on every visit, so a saved choice applies from the next request, and shows the
 * home page when the start page comes to the system's default.
 */
final readonly class HomeController
{
    public function __construct(private StartPages $pages) {}

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $id = $request->user()?->getAuthIdentifier();
        $address = StartPageRoutes::address($this->pages->landing(is_numeric($id) ? (int) $id : 0));

        return $address === null ? Inertia::render('Dashboard') : redirect($address);
    }
}
