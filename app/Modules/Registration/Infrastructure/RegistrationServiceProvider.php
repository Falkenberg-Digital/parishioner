<?php

declare(strict_types=1);

namespace App\Modules\Registration\Infrastructure;

use App\Modules\Registration\Contracts\Registrations;
use Illuminate\Support\ServiceProvider;

/** The optional Registration module (ADR-0014, ADR-0104): the registration requests of events. */
final class RegistrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RegistrationTable::class);
        $this->app->alias(RegistrationTable::class, Registrations::class);
    }
}
