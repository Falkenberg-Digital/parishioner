<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/** The current tenant's languages and regional formats (ADR-0038 item 1). */
interface Regional
{
    public function current(): RegionalPreferences;
}
