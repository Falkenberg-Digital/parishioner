<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

/**
 * Marks a queued job as platform work that runs without a tenant: only the relay and the drain of
 * ADR-0020 (ADR-0031 item 7). Every other job carries the tenant that queued it.
 */
interface RunsWithoutTenant {}
