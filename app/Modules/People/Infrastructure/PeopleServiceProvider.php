<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\Accounts\Contracts\ParishListener;
use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonGroups;
use Illuminate\Support\ServiceProvider;

/**
 * The People module (ADR-0032 item 2, ADR-0092): the directory with its person groups, and use cases
 * that need a person and an account.
 */
final class PeopleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PeopleDirectory::class);
        $this->app->alias(PeopleDirectory::class, People::class);
        $this->app->alias(PeopleDirectory::class, HolderIdentity::class);
        $this->app->singleton(DirectoryTable::class);
        $this->app->alias(DirectoryTable::class, Directory::class);
        $this->app->singleton(PersonGroupTable::class);
        $this->app->alias(PersonGroupTable::class, PersonGroups::class);
        // A new parish receives the groups of the template (FR-DIR-011, FR-ADM-024).
        $this->app->tag([PersonGroupTable::class], ParishListener::TAG);
        // Staff groups, absence types and absences (ADR-0093).
        $this->app->singleton(AbsenceSetupTable::class);
        $this->app->alias(AbsenceSetupTable::class, AbsenceSetup::class);
        $this->app->singleton(AbsenceTable::class);
        $this->app->alias(AbsenceTable::class, AbsenceBook::class);
        $this->app->alias(AbsenceTable::class, Absences::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdministratorCommand::class]);
        }
    }
}
