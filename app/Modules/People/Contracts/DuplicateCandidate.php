<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** A person a draft resembles, and why (FR-DIR-026): the same family name and initial, or the same e-mail address. */
final readonly class DuplicateCandidate
{
    public const string BY_NAME = 'name';

    public const string BY_EMAIL = 'email';

    public function __construct(public int $id, public int $number, public PersonName $name, public string $reason) {}
}
