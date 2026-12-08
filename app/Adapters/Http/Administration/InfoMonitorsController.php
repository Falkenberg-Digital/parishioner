<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\Lists\ListNames;
use App\Adapters\Http\Lists\ListReaders;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Lists\Contracts\InfoMonitorAddress;
use App\Modules\Lists\Contracts\InfoMonitors;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\People\Contracts\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The info monitors of the tenant (FR-PUB-059, FR-LST-065, ADR-0100 item 13, ADR-0101), for holders
 * of administer tenant: the addresses in use with their lists, one issued per list and shown once,
 * and revoked at any time.
 */
final readonly class InfoMonitorsController
{
    public function __construct(
        private InfoMonitors $monitors,
        private SavedLists $lists,
        private ListReaders $readers,
        private ListNames $names,
        private Accounts $accounts,
        private People $people,
    ) {}

    public function index(Request $request): Response
    {
        return $this->page($request, null, null);
    }

    public function store(Request $request): Response
    {
        $list = $request->integer('list');
        $issued = $this->monitors->issue($this->readers->of($request), $list);
        if ($issued === null) {
            throw ValidationException::withMessages(['list' => __('monitor.admin.list_required')]);
        }

        return $this->page($request, $issued, $list);
    }

    public function destroy(Request $request, int $list): RedirectResponse
    {
        if ($this->monitors->revoke($this->readers->of($request), $list) > 0) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('monitor.admin.revoked')]);
        }

        return to_route('admin.info-monitors.index');
    }

    private function page(Request $request, ?IssuedToken $issued, ?int $list): Response
    {
        $names = [];
        foreach ($this->lists->visible($this->readers->of($request)) as $saved) {
            if ($saved->definition !== null && ! $saved->archived) {
                $names[$saved->id] = $this->names->of($saved);
            }
        }
        asort($names);

        $addresses = $this->monitors->addresses();
        $issuers = [];
        foreach ($addresses as $address) {
            $issuers[$address->issuer] ??= $this->accounts->find($address->issuer)?->personId;
        }
        $people = $this->people->names(array_values(array_unique(array_filter($issuers, is_int(...)))));

        return Inertia::render('admin/InfoMonitors', [
            'addresses' => array_map(static fn (InfoMonitorAddress $address): array => [
                'list' => $address->list,
                'name' => $names[$address->list] ?? null,
                'issuer' => ($people[$issuers[$address->issuer] ?? 0] ?? null)?->display(),
                'issuedAt' => $address->issuedAt,
                'expiresAt' => $address->expiresAt,
                'lastUsedAt' => $address->lastUsedAt,
                'works' => $address->works,
            ], $addresses),
            'lists' => array_map(static fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($names), array_values($names)),
            'issued' => $issued === null ? null : [
                'url' => route('monitor.show', ['token' => $issued->value]),
                'expiresAt' => $issued->expiresAt,
                'name' => $names[$list ?? 0] ?? null,
            ],
        ]);
    }
}
