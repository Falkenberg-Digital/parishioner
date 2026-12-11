<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Tenancy;

use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantPrefixes;
use Illuminate\Cache\CacheManager;
use Illuminate\Config\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Foundation\Application;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Facade;

/**
 * Sets the tenant a request or a job works for (ADR-0031 items 4 and 6): points the default
 * connection `tenant` at the tenant's database with the tenant's own user, and sets the cache
 * prefix and the storage folders, also those of the file cache and of file sessions. Without a tenant, `tenant` has no database and every query on it
 * fails.
 */
final readonly class Tenancy
{
    /**
     * Services that hold a cache store or a disk of the previous tenant and are built again.
     */
    private const array BOUND = ['cache.store', 'filesystem.disk', 'filesystem.cloud'];

    /** Facade accessors whose resolved instance belongs to the previous tenant. */
    private const array FACADES = ['cache', 'cache.store', 'filesystem'];

    public function __construct(
        private Application $container,
        private Repository $config,
        private DatabaseManager $databases,
        private CurrentTenant $current,
        private TenantPrefixes $prefixes,
    ) {}

    public function set(?Tenant $tenant): void
    {
        $this->current->set($tenant);

        $this->config->set([
            'database.connections.tenant.database' => $tenant?->database,
            'database.connections.tenant.username' => $tenant?->username,
            'database.connections.tenant.password' => $tenant?->password(),
            'cache.prefix' => $this->prefixes->cache($tenant),
            // The file store and file sessions ignore the cache prefix; they get the tenant's folder.
            'cache.stores.file.path' => $this->prefixes->storage($tenant, 'cache/data'),
            'cache.stores.file.lock_path' => $this->prefixes->storage($tenant, 'cache/locks'),
            'session.files' => $this->prefixes->storage($tenant, 'sessions'),
        ]);
        foreach (['local', 'public'] as $disk) {
            $this->config->set("filesystems.disks.{$disk}.root", $this->prefixes->storage($tenant, $disk));
        }
        $this->pointConnectionAt($tenant);

        $this->container->make(CacheManager::class)->forgetDriver(array_keys($this->config->array('cache.stores')));
        $this->container->make(FilesystemManager::class)->forgetDisk(['local', 'public']);
        if ($this->config->get('session.driver') === 'file') {
            // File sessions are kept in the tenant's folder, which the handler does not create.
            $this->container->make(Filesystem::class)->ensureDirectoryExists($this->config->string('session.files'));
            $this->container->make(SessionManager::class)->forgetDrivers();
            $this->container->forgetInstance('session.store');
        }
        foreach (self::BOUND as $service) {
            $this->container->forgetInstance($service);
        }
        foreach (self::FACADES as $accessor) {
            Facade::clearResolvedInstance($accessor);
        }
    }

    /**
     * Runs work for a tenant and restores the tenant that was set before, also when the work fails.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function run(Tenant $tenant, callable $work): mixed
    {
        $previous = $this->current->find();
        $this->set($tenant);
        try {
            return $work();
        } finally {
            $this->set($previous);
        }
    }

    /**
     * Disconnects the one `tenant` connection object, which connects again with the settings above,
     * and keeps it. What outlives the switch (a cache store injected before it, for example) holds
     * that object: a second one beside it would stay connected to the previous tenant, or, when it
     * reconnects, take the connection from under a running transaction, which is then lost.
     */
    private function pointConnectionAt(?Tenant $tenant): void
    {
        $connection = $this->databases->getConnections()['tenant'] ?? null;
        $connection?->disconnect();
        $connection?->setDatabaseName($tenant->database ?? '');
    }
}
