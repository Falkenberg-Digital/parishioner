<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Contracts;

use App\Modules\Lists\Contracts\ListReader;

/**
 * The key figures of the moment for the account that reads (ADR-0108): every figure counts only
 * what the account may already see.
 */
interface Dashboard
{
    public function figures(ListReader $reader): DashboardFigures;

    public function trends(ListReader $reader): Trends;
}
