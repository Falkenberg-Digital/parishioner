<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\RentalStatus;
use RuntimeException;

/**
 * Finds the identifier of a shipped block reason or rental status in the catalog of the current
 * tenant, which a booking stores since ADR-0057.
 */
trait CatalogIds
{
    /** @param BlockReason|RentalStatus|string $shipped a string names a shipped rental status, such as `cancelled` */
    protected function catalogId(BlockReason|RentalStatus|string $shipped): int
    {
        $kind = $shipped instanceof BlockReason ? CatalogKind::BlockReason : CatalogKind::RentalStatus;
        $key = is_string($shipped) ? $shipped : $shipped->value;
        foreach ($this->app->make(BookingCatalogs::class)->entries($kind) as $entry) {
            if ($entry->key === $key) {
                return $entry->id;
            }
        }

        throw new RuntimeException("The catalog has no {$key}.");
    }
}
