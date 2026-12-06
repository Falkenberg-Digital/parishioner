<?php

declare(strict_types=1);

namespace App\Adapters\Http\Middleware;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\People\Contracts\People;
use App\Platform\Localisation\Messages;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** The props every page receives: the signed-in account's name and username, and the interface texts. */
final class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    public function __construct(private readonly Accounts $accounts, private readonly People $people) {}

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
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{username: string, name: string}|null */
    private function user(Request $request): ?array
    {
        $id = $request->user()?->getAuthIdentifier();
        $account = is_int($id) ? $this->accounts->find($id) : null;
        if ($account === null) {
            return null;
        }

        return ['username' => $account->username, 'name' => $this->people->displayName($account->personId) ?? $account->username];
    }
}
