<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

use App\Platform\Localisation\PersonNames;

/** A person's given and family name (ADR-0043). */
final readonly class PersonName
{
    public function __construct(public string $given, public string $family) {}

    /** The name as the active locale writes it. */
    public function display(): string
    {
        return PersonNames::display($this->given, $this->family);
    }
}
