<?php

declare(strict_types=1);

namespace App\Adapters\Http\Middleware;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\Sessions;
use App\Modules\People\Contracts\People;
use App\Platform\Localisation\Messages;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** The props every page receives: the signed-in account's name and username, the interface texts and the formatting context. */
final class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    public function __construct(private readonly Accounts $accounts, private readonly People $people, private readonly Sessions $sessions, private readonly Permissions $permissions, private readonly Clock $clock, private readonly Regional $regional) {}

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
            ],
            'formatting' => $this->formatting(),
            'session' => $this->session($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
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
