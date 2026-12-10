<?php

declare(strict_types=1);

namespace App\Adapters\Http\Middleware;

use App\Adapters\Http\Lists\FavouriteLists;
use App\Adapters\Http\Lists\TrafficLightViews;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\Sessions;
use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Contracts\ReleaseNotes;
use App\Modules\People\Contracts\People;
use App\Platform\Export\ExportFiles;
use App\Platform\Infrastructure\Settings\TenantName;
use App\Platform\Localisation\Messages;
use App\Platform\Localisation\Regional;
use App\Platform\Release\ReleaseVersion;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Time\Clock;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * The props every page receives: the signed-in account's name and username, the tenant and the
 * parishes in reach, the interface texts and languages, and the formatting context.
 */
final class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    public function __construct(private readonly Accounts $accounts, private readonly People $people, private readonly Sessions $sessions, private readonly Permissions $permissions, private readonly Clock $clock, private readonly Regional $regional, private readonly CurrentTenant $tenant, private readonly TenantName $tenantName, private readonly Parishes $parishes, private readonly FavouriteLists $favourites, private readonly TrafficLightViews $lights, private readonly Notices $notices, private readonly ReleaseNotes $releaseNotes, private readonly ExportFiles $exports, private readonly ReleaseVersion $version) {}

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $this->user($request),
            ],
            'i18n' => [
                'locale' => str_replace('_', '-', app()->getLocale()),
                'messages' => Messages::forLocale(app()->getLocale()),
                'language' => substr(app()->getLocale(), 0, 2),
                'languages' => $this->tenant->find() === null ? [] : $this->regional->current()->enabled,
            ],
            'tenant' => $this->tenantIdentity($request),
            // The tenant of the host is known before sign-in; its name stands on the sign-in pages (ADR-0091).
            'tenantName' => $this->tenant->find() === null ? null : $this->tenantName->current(),
            // The lists the account marked as favourites stand in its navigation (FR-LST-021).
            'favourites' => fn (): array => $this->tenant->find() === null ? [] : $this->favourites->of($request),
            // The traffic lights of the account stand in a bar of the header (FR-LST-071).
            'trafficLights' => fn (): array => $this->tenant->find() === null ? [] : $this->lights->bar($request),
            // The unread notices, the release notes not yet seen and the exports ready to download stand beside their
            // entries of the navigation (FR-NTF-013, FR-NTF-027, INT-EXP-020).
            'waiting' => fn (): ?array => $this->waiting($request),
            'formatting' => $this->formatting(),
            'session' => $this->session($request),
            // The version of the running release stands in the sidebar footer (ADR-0107 item 5).
            'version' => $this->version->current(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{notices: int, releaseNotes: int, exports: int}|null */
    private function waiting(Request $request): ?array
    {
        $id = $request->user()?->getAuthIdentifier();

        return $this->tenant->find() === null || ! is_int($id) ? null : ['notices' => $this->notices->unread($id), 'releaseNotes' => $this->releaseNotes->unseen($id), 'exports' => $this->exports->waiting($id)];
    }

    /**
     * How the browser formats dates and times (ADR-0038 item 4): the formatting locale, the tenant's
     * time zone, date order and first day of the week.
     *
     * @return array{locale: string, timeZone: string, dateOrder: string, weekStart: int}
     */
    private function formatting(): array
    {
        $regional = $this->regional->current();

        return [
            'locale' => $regional->formattingLocale(app()->getLocale()),
            'timeZone' => $regional->timeZone,
            'dateOrder' => $regional->dateOrder,
            'weekStart' => $regional->weekStart,
        ];
    }

    /**
     * The tenant's name and the parishes the account's grants reach (NFR-TEN-012, ADR-0041 item 2).
     *
     * @return array{name: string, allParishes: bool, parishes: list<string>}|null
     */
    private function tenantIdentity(Request $request): ?array
    {
        $id = $request->user()?->getAuthIdentifier();
        if ($this->tenant->find() === null || ! is_int($id)) {
            return null;
        }
        $grants = $this->permissions->grantsOf($id);
        $whole = array_any($grants, static fn (Grant $grant): bool => $grant->wholeTenant());
        $listed = $whole ? [] : array_merge([], ...array_map(static fn (Grant $grant): array => $grant->parishes, $grants));
        $names = array_map(
            static fn (ParishSummary $parish): string => $parish->name,
            array_values(array_filter($this->parishes->all(), static fn (ParishSummary $parish): bool => in_array($parish->id, $listed, true))),
        );

        return ['name' => $this->tenantName->current(), 'allParishes' => $whole, 'parishes' => $names];
    }

    /**
     * When the signed-in session ends, with the server's time to measure it against (NFR-A11Y-014).
     *
     * @return array{now: int, idleEndsAt: int, lifetimeEndsAt: int}|null
     */
    private function session(Request $request): ?array
    {
        $deadlines = $request->hasSession() && $request->user() !== null ? $this->sessions->deadlines($request->session()->all()) : null;

        return $deadlines === null ? null : [
            'now' => $this->clock->now()->getTimestamp(),
            'idleEndsAt' => $deadlines->idleEndsAt,
            'lifetimeEndsAt' => $deadlines->lifetimeEndsAt,
        ];
    }

    /** @return array{username: string, name: string, permissions: list<string>}|null */
    private function user(Request $request): ?array
    {
        $id = $request->user()?->getAuthIdentifier();
        $account = is_int($id) ? $this->accounts->find($id) : null;
        if ($account === null) {
            return null;
        }

        return [
            'username' => $account->username,
            'name' => $this->people->displayName($account->personId) ?? $account->username,
            // What the interface may offer; the server checks every action again (NFR-SEC-015).
            'permissions' => array_map(static fn (Permission $permission): string => $permission->value, $this->permissions->held($account->id)),
        ];
    }
}
