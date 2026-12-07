<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\Lists\ListReaders;
use App\Adapters\Http\PersonalPages\PersonalPageViews;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Lists\Contracts\PersonalPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The address of the account's own personal page (FR-USR-024, FR-USR-026, ADR-0084 items 2 to 4):
 * issued, replaced and revoked by the person; the address is shown in the response that issued it
 * only, never kept in the session.
 */
final readonly class PersonalPageController
{
    public function __construct(private PersonalPages $pages, private ListReaders $readers, private PersonalPageViews $views) {}

    public function edit(Request $request): Response
    {
        return $this->page($request, null);
    }

    public function store(Request $request): Response|RedirectResponse
    {
        $reader = $this->readers->of($request);
        $issued = $this->pages->issue($reader, $reader->person);

        return $issued === null ? to_route('personal-page.edit') : $this->page($request, $issued);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $reader = $this->readers->of($request);
        if ($this->pages->revoke($reader, $reader->person) > 0) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('personal.revoked')]);
        }

        return to_route('personal-page.edit');
    }

    private function page(Request $request, ?IssuedToken $issued): Response
    {
        return Inertia::render('settings/PersonalPage', [
            'address' => $this->views->address($this->pages->address($this->readers->of($request)->person)),
            'issued' => $issued === null ? null : PersonalPageViews::issued($issued),
            'days' => $this->views->days(),
        ]);
    }
}
