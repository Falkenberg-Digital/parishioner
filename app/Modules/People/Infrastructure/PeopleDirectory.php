<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\People\Contracts\People;

/** The people of the current tenant's database (ADR-0032 item 2). */
final class PeopleDirectory implements HolderIdentity, People
{
    public function register(string $firstName, string $lastName, ?string $email): int
    {
        $highest = Person::query()->toBase()->max('number');
        $number = (is_numeric($highest) ? (int) $highest : 0) + 1;

        return Person::query()->create(['number' => $number, 'first_name' => $firstName, 'last_name' => $lastName, 'email' => $email])->id;
    }

    public function displayName(int $personId): ?string
    {
        return Person::query()->find($personId)?->displayName();
    }

    public function nameOf(int $personId): ?string
    {
        return $this->displayName($personId);
    }

    public function emailOf(int $personId): ?string
    {
        $email = Person::query()->whereKey($personId)->value('email');

        return is_string($email) && $email !== '' ? $email : null;
    }

    public function identifiersOf(int $personId): array
    {
        $person = Person::query()->find($personId);
        if ($person === null) {
            return [];
        }

        return array_values(array_filter([$person->displayName(), $person->email], static fn (?string $value): bool => $value !== null && $value !== ''));
    }
}
