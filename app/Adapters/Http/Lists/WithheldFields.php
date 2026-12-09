<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

/** Whether an export withheld a field from its reader on some row; known once the rows were written. */
final class WithheldFields
{
    public bool $any = false;
}
