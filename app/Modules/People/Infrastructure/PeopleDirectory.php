<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\ContactData;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\PersonProfile;
use Illuminate\Contracts\Container\Container;

/** The people of the current tenant's database (ADR-0032 item 2). */
final readonly class PeopleDirectory implements HolderIdentity, People
{
    /** Accounts is resolved when needed, because the account store itself needs this directory. */
    public function __construct(private Permissions $permissions, private Container $container) {}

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

    public function names(array $personIds): array
    {
        $names = [];
        foreach (Person::query()->whereKey($personIds)->get(['id', 'first_name', 'last_name']) as $person) {
            $names[$person->id] = new PersonName($person->first_name, $person->last_name);
        }

        return $names;
    }

    public function everyone(): array
    {
        $people = Person::query()->get(['id', 'first_name', 'last_name'])->all();
        usort($people, static fn (Person $a, Person $b): int => [$a->last_name, $a->first_name, $a->id] <=> [$b->last_name, $b->first_name, $b->id]);
        $names = [];
        foreach ($people as $person) {
            $names[$person->id] = new PersonName($person->first_name, $person->last_name);
        }

        return $names;
    }

    public function profile(int $personId, int $viewer): ?PersonProfile
    {
        $person = Person::query()->find($personId);
        if ($person === null) {
            return null;
        }
        $mayContact = $this->container->make(Accounts::class)->find($viewer)?->personId === $personId
            || in_array(Permission::ViewContactData, $this->permissions->held($viewer), true);

        return new PersonProfile(
            $person->id,
            new PersonName($person->first_name, $person->last_name),
            $mayContact ? new ContactData($person->email !== '' ? $person->email : null) : null,
        );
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
