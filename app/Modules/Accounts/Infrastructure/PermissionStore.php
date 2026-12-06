<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Domain\Grants;
use App\Platform\Audit\AuditTrail;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The grants of the current tenant (ADR-0034 items 2 and 3), read from the database on every call so
 * that a change applies to the next request (NFR-SEC-014).
 */
final readonly class PermissionStore implements Permissions
{
    public function __construct(private DatabaseManager $databases, private AuditTrail $audit) {}

    public function allows(int $account, Permission $permission, ?int $parish = null): bool
    {
        return $this->evaluation($account)->allows($permission->value, $parish);
    }

    /** In the order of the catalogue. */
    public function held(int $account): array
    {
        $held = $this->evaluation($account)->held();

        return array_values(array_filter(Permission::cases(), static fn (Permission $permission): bool => in_array($permission->value, $held, true)));
    }

    public function grantsOf(int $account): array
    {
        $grants = [];
        foreach ($this->stored($account) as $key => $parishes) {
            $permission = Permission::tryFrom($key);
            if ($permission !== null) {
                $grants[$permission->value] = new Grant($permission, $parishes);
            }
        }

        return array_values(array_filter(array_map(
            static fn (Permission $permission): ?Grant => $grants[$permission->value] ?? null,
            Permission::cases(),
        )));
    }

    public function replace(int $account, array $grants): void
    {
        $this->db()->transaction(function () use ($account, $grants): void {
            $parishes = array_values(array_unique(array_merge(...array_map(static fn (Grant $grant): array => $grant->parishes, $grants))));
            $active = $this->db()->table('parishes')->whereIn('id', $parishes)->pluck('active', 'id')->all();
            if (count($active) !== count($parishes)) {
                throw new InvalidArgumentException('A grant names a parish that does not exist.');
            }
            $before = $this->stored($account);
            foreach ($grants as $grant) {
                // A deactivated parish stays on a grant that names it, and is never added (ADR-0039 item 6).
                foreach (array_diff($grant->parishes, $before[$grant->permission->value] ?? []) as $added) {
                    if (! (bool) $active[$added]) {
                        throw new InvalidArgumentException('A grant adds a deactivated parish.');
                    }
                }
            }
            $this->db()->table('account_permissions')->where('account_id', $account)->delete();
            foreach ($grants as $grant) {
                $id = $this->db()->table('account_permissions')->insertGetId(['account_id' => $account, 'permission' => $grant->permission->value]);
                $this->db()->table('account_permission_parishes')->insert(array_map(
                    static fn (int $parish): array => ['account_permission_id' => $id, 'parish_id' => $parish],
                    array_values(array_unique($grant->parishes)),
                ));
            }
            $after = $this->stored($account);
            ksort($before);
            ksort($after);
            if ($before !== $after) {
                // Each permission with its parishes, empty for the whole tenant (FR-ADM-029).
                $this->audit->record('accounts.permissions-changed', 'account', $account, ['grants' => $before], ['grants' => $after]);
            }
        });
    }

    private function evaluation(int $account): Grants
    {
        $status = $this->db()->table('accounts')->where('id', $account)->value('status');

        return new Grants($status === AccountStatus::Active->value, $status === null ? [] : $this->stored($account));
    }

    /** @return array<string, list<int>> permission key to its parishes, empty for the whole tenant */
    private function stored(int $account): array
    {
        $rows = $this->db()->table('account_permissions')
            ->leftJoin('account_permission_parishes', 'account_permission_parishes.account_permission_id', '=', 'account_permissions.id')
            ->where('account_permissions.account_id', $account)
            ->orderBy('account_permission_parishes.parish_id')
            ->get(['account_permissions.permission', 'account_permission_parishes.parish_id']);
        $grants = [];
        foreach ($rows as $row) {
            $fields = get_object_vars($row);
            $key = is_string($fields['permission'] ?? null) ? $fields['permission'] : '';
            $grants[$key] ??= [];
            if (is_numeric($fields['parish_id'] ?? null)) {
                $grants[$key][] = (int) $fields['parish_id'];
            }
        }

        return $grants;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
