<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\Lists\ListReaders;
use App\Adapters\Http\PersonalPages\PersonalPageViews;
use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Lists\Contracts\PersonalPages;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The personal pages of the tenant, for holders of administer tenant (FR-LST-076, FR-LST-078,
 * FR-LST-080, ADR-0084 items 2 to 6): the addresses that are in use, an address for any person of
 * the directory, its revocation, and the days an address works.
 */
final readonly class PersonalPagesController
{
    public function __construct(private PersonalPages $pages, private ListReaders $readers, private PersonalPageViews $views, private People $people, private AccessTokens $tokens) {}

    public function index(): Response
    {
        return $this->page(null);
    }

    public function store(Request $request): Response
    {
        $person = $request->integer('person');
        $issued = $this->pages->issue($this->readers->of($request), $person);
        if ($issued === null) {
            throw ValidationException::withMessages(['person' => __('personal.admin.person_required')]);
        }

        return $this->page($issued, $person);
    }

    public function destroy(Request $request, int $person): RedirectResponse
    {
        if ($this->pages->revoke($this->readers->of($request), $person) > 0) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('personal.revoked')]);
        }

        return to_route('admin.personal-pages.index');
    }

    public function lifetime(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'days' => ['required', 'integer', 'between:1,'.AccessTokens::MAX_PERSONAL_PAGE_DAYS],
        ], [
            'days.*' => __('personal.admin.days_invalid', ['max' => (string) AccessTokens::MAX_PERSONAL_PAGE_DAYS]),
        ])->validate();
        $this->tokens->setPersonalPageDays(is_numeric($input['days']) ? (int) $input['days'] : 0);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.personal-pages.index');
    }

    private function page(?IssuedToken $issued, ?int $person = null): Response
    {
        $people = $this->people->everyone();

        return Inertia::render('admin/PersonalPages', [
            'addresses' => $this->views->addresses($this->pages->addresses()),
            'people' => array_map(static fn (int $id, PersonName $name): array => ['id' => $id, 'name' => $name->display()], array_keys($people), array_values($people)),
            'issued' => $issued === null ? null : [...PersonalPageViews::issued($issued), 'name' => ($people[$person ?? 0] ?? null)?->display()],
            'days' => $this->views->days(),
            'maxDays' => AccessTokens::MAX_PERSONAL_PAGE_DAYS,
        ]);
    }
}
