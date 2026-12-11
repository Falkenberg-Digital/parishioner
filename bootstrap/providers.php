<?php

declare(strict_types=1);

use App\Adapters\Http\HttpServiceProvider;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\Communication\Infrastructure\CommunicationServiceProvider;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Modules\Metrics\Infrastructure\MetricsServiceProvider;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Modules\Registration\Infrastructure\RegistrationServiceProvider;
use App\Modules\Scheduling\Infrastructure\SchedulingServiceProvider;
use App\Platform\PlatformServiceProvider;

return [
    PlatformServiceProvider::class,
    AccountsServiceProvider::class,
    PeopleServiceProvider::class,
    SchedulingServiceProvider::class,
    ListsServiceProvider::class,
    CommunicationServiceProvider::class,
    MetricsServiceProvider::class,
    RegistrationServiceProvider::class,
    HttpServiceProvider::class,
];
