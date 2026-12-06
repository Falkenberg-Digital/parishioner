<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\People\Contracts\People;
use Illuminate\Support\ServiceProvider;

final class PeopleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PeopleDirectory::class);
        $this->app->alias(PeopleDirectory::class, People::class);
        $this->app->alias(PeopleDirectory::class, HolderIdentity::class);
    }
}
