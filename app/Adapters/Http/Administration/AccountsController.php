<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Invitations;
use App\Modules\Accounts\Contracts\InvitationSummary;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\RegionSummary;
use App\Modules\Accounts\Contracts\Sessions;
use App\Modules\People\Contracts\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * The tenant's accounts for holders of administer tenant (ADR-0034 item 4): grants with their parish
 * scope, deactivation and reactivation, a one-time password, ending every session, the pending
 * invitations and deleting a deactivated account (ADR-0037).
 */
final readonly class AccountsController
{
    public function __construct(
        private Accounts $accounts,
        private Permissions $permissions,
        private Parishes $parishes,
        private Sessions $sessions,
        private People $people,
        private Invitations $invitations,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/Accounts', [
            'accounts' => array_map(fn (AccountSummary $account): array => [
                ...$this->row($account),
                'permissions' => array_map(static fn (Permission $permission): string => $permission->value, $this->permissions->held($account->id)),
            ], $this->accounts->all()),
            'invitations' => array_map(fn (InvitationSummary $invitation): array => [
                'id' => $invitation->id,
                'name' => $this->people->displayName($invitation->personId),
                'language' => $invitation->language,
                'state' => $invitation->state->value,
                'createdAt' => $invitation->createdAt,
                'expiresAt' => $invitation->expiresAt,
                'sentAt' => $invitation->sentAt,
            ], $this->invitations->pending()),
        ]);
    }

    public function show(Request $request, int $account): Response
    {
        $summary = $this->find($account);
        $grants = [];
        foreach ($this->permissions->grantsOf($account) as $grant) {
            $grants[$grant->permission->value] = $grant->parishes;
        }

        return Inertia::render('admin/Account', [
            'account' => [...$this->row($summary), 'self' => $account === SignedIn::account($request)],
            'permissions' => array_map(static fn (Permission $permission): array => [
                'key' => $permission->value,
                'granted' => array_key_exists($permission->value, $grants),
                'parishes' => $grants[$permission->value] ?? [],
            ], Permission::cases()),
            'parishes' => array_map(static fn (ParishSummary $parish): array => ['id' => $parish->id, 'name' => $parish->name, 'active' => $parish->active, 'region' => $parish->regionId], $this->parishes->all()),
            'regions' => array_values(array_map(
                static fn (RegionSummary $region): array => ['id' => $region->id, 'name' => $region->name],
                array_filter($this->parishes->regions(), static fn (RegionSummary $region): bool => $region->active),
            )),
        ]);
    }

    public function updatePermissions(Request $request, int $account): RedirectResponse
    {
        $this->find($account);
        $keys = array_map(static fn (Permission $permission): string => $permission->value, Permission::cases());
        $input = Validator::make($request->all(), [
            'grants' => ['present', 'array'],
            'grants.*.permission' => ['required', 'string', 'in:'.implode(',', $keys)],
            'grants.*.parishes' => ['present', 'array'],
            'grants.*.parishes.*' => ['integer'],
        ])->validate();
        $grants = [];
        foreach (is_array($input['grants']) ? $input['grants'] : [] as $grant) {
            $permission = Permission::from(is_array($grant) && is_string($grant['permission']) ? $grant['permission'] : '');
            $parishes = is_array($grant) && is_array($grant['parishes']) ? array_values(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $grant['parishes'])) : [];
            $grants[$permission->value] = new Grant($permission, $parishes);
        }
        if ($account === SignedIn::account($request) && ($grants[Permission::AdministerTenant->value] ?? null)?->wholeTenant() !== true) {
            throw ValidationException::withMessages(['grants' => __('admin.accounts.keep_own_administration')]);
        }
        try {
            $this->permissions->replace($account, array_values($grants));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['grants' => __('admin.accounts.unknown_parish')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.accounts.permissions_saved')]);

        return to_route('admin.accounts.show', ['account' => $account]);
    }

    public function deactivate(Request $request, int $account): RedirectResponse
    {
        $this->find($account);
        if ($account === SignedIn::account($request)) {
            throw ValidationException::withMessages(['status' => __('admin.accounts.keep_own_account')]);
        }
        $this->accounts->deactivate($account);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.accounts.deactivated')]);

        return to_route('admin.accounts.show', ['account' => $account]);
    }

    public function reactivate(int $account): RedirectResponse
    {
        $this->find($account);
        $this->accounts->reactivate($account);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.accounts.reactivated')]);

        return to_route('admin.accounts.show', ['account' => $account]);
    }

    /** The one-time password is shown in this response only and never stored in a session (NFR-SEC-044). */
    public function resetPassword(Request $request, int $account): Response
    {
        $summary = $this->find($account);
        if ($account === SignedIn::account($request)) {
            throw ValidationException::withMessages(['password' => __('admin.accounts.own_password')]);
        }

        return Inertia::render('admin/AccountPassword', [
            'account' => $this->row($summary),
            'password' => $this->accounts->issueOneTimePassword($account),
        ]);
    }

    /** Only a deactivated account is deleted, so never one's own; the person stays (ADR-0037 item 5). */
    public function destroy(int $account): RedirectResponse
    {
        $this->find($account);
        try {
            $this->accounts->delete($account);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['status' => __('admin.accounts.delete_deactivated_only')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.accounts.deleted')]);

        return to_route('admin.accounts.index');
    }

    public function endSessions(int $account): RedirectResponse
    {
        $this->find($account);
        $this->sessions->endAll($account);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.accounts.sessions_ended')]);

        return to_route('admin.accounts.show', ['account' => $account]);
    }

    private function find(int $account): AccountSummary
    {
        return $this->accounts->find($account) ?? abort(404);
    }

    /** @return array{id: int, username: string, name: string|null, status: string, twoFactor: bool} */
    private function row(AccountSummary $account): array
    {
        return [
            'id' => $account->id,
            'username' => $account->username,
            'name' => $this->people->displayName($account->personId),
            'status' => $account->status->value,
            'twoFactor' => $account->twoFactorEnabled,
        ];
    }
}
