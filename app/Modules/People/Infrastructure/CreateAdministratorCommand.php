<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Platform\Infrastructure\Audit\AuditContext;
use App\Platform\Infrastructure\Tenancy\OperationLog;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * `php artisan accounts:create-administrator <tenant> --first-name=… --last-name=… --username=…
 * --operator=…`: the first administrator of a tenant (ADR-0034 item 6). Creates the person and an
 * account that administers the tenant, prints a one-time password that must be changed at the first
 * sign-in, and records the operation (NFR-OPS-020). The administrator then enrols a second factor.
 */
final class CreateAdministratorCommand extends Command
{
    /** @var string */
    protected $signature = 'accounts:create-administrator
        {tenant : The tenant key}
        {--first-name= : First name of the person}
        {--last-name= : Last name of the person}
        {--email= : E-mail address of the person (optional)}
        {--username= : Username to sign in with}
        {--operator= : Who creates the administrator, for the operation record}';

    /** @var string */
    protected $description = 'Create the first administrator of a tenant (ADR-0034)';

    public function handle(TenantRegistry $registry, Tenancy $tenancy, OperationLog $operations, AuditContext $audit, DatabaseManager $databases, People $people, Accounts $accounts, Permissions $permissions): int
    {
        $options = [];
        foreach (['first-name', 'last-name', 'username', 'operator'] as $name) {
            $value = $this->option($name);
            $options[$name] = is_string($value) ? trim($value) : '';
            if ($options[$name] === '') {
                $this->error("--{$name} is required.");

                return self::FAILURE;
            }
        }
        $email = $this->option('email');
        $email = is_string($email) && trim($email) !== '' ? trim($email) : null;
        $tenant = $registry->findByKey($this->argument('tenant'));
        if ($tenant === null) {
            $this->error('No tenant is registered under that key.');

            return self::FAILURE;
        }

        // The tenant's trail names the operator as the actor of what follows (ADR-0035 item 1).
        $audit->operator($options['operator']);
        try {
            $password = $tenancy->run($tenant, static fn (): string => $databases->connection()->transaction(static function () use ($people, $accounts, $permissions, $options, $email): string {
                $person = $people->register($options['first-name'], $options['last-name'], $email);
                $account = $accounts->open($person, $options['username'], bin2hex(random_bytes(24)), AccountStatus::Active);
                $permissions->replace($account, [new Grant(Permission::AdministerTenant)]);

                return $accounts->issueOneTimePassword($account);
            }));
        } catch (InvalidArgumentException $refused) {
            $operations->record($tenant, $options['operator'], 'accounts.create-administrator', OperationLog::FAILED);
            $this->error($refused->getMessage());

            return self::FAILURE;
        }
        $operations->record($tenant, $options['operator'], 'accounts.create-administrator', OperationLog::SUCCEEDED);
        $this->line("{$tenant->key}: administrator {$options['username']} created.");
        $this->line("One-time password, shown once: {$password}");

        return self::SUCCESS;
    }
}
