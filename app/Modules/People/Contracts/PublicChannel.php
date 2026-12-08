<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** A public output channel and the flag of a person that governs it (FR-DIR-031, NFR-PRIV-005). */
enum PublicChannel: string
{
    case PublicListing = 'public_listing';
    case Website = 'website';
}
