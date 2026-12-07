<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\People\Contracts\Absences;

/** The absences until package C arrives in phase P4 (ADR-0085 item 15): no staff group, no absence. */
final class NoAbsences implements Absences
{
    public function groups(): array
    {
        return [];
    }

    public function groupsOf(int $person): array
    {
        return [];
    }

    public function during(array $groups, string $first, string $last): array
    {
        return [];
    }
}
