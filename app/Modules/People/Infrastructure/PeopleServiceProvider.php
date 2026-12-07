<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\People;
use Illuminate\Support\ServiceProvider;

/** The People module (ADR-0032 item 2): the directory, and use cases that need a person and an account. */
final class PeopleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PeopleDirectory::class);
        $this->app->alias(PeopleDirectory::class, People::class);
        $this->app->alias(PeopleDirectory::class, HolderIdentity::class);
        // Staff groups and absences arrive with package C in phase P4 (ADR-0085 item 15).
        $this->app->singleton(Absences::class, NoAbsences::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdministratorCommand::class]);
        }
    }
}
