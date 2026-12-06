<?php

declare(strict_types=1);

use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Platform\PlatformServiceProvider;

return [
    PlatformServiceProvider::class,
    AccountsServiceProvider::class,
    PeopleServiceProvider::class,
];
