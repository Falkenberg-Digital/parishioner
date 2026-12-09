<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\People\Contracts\ContactData;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\PersonProfile;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/** The people of the current tenant's database, as other modules read them (ADR-0032 item 2, ADR-0092). */
final readonly class PeopleDirectory implements HolderIdentity, People
{
    /** The directory is resolved when needed, because the account store itself needs this class. */
    public function __construct(private Container $container) {}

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

    public function abbreviations(array $personIds): array
    {
        $short = [];
        foreach (Person::query()->whereKey($personIds)->get(['id', 'first_name', 'last_name', 'abbreviation']) as $person) {
            $abbreviation = $person->abbreviation;
            $short[$person->id] = is_string($abbreviation) && $abbreviation !== '' ? $abbreviation : (new PersonName($person->first_name, $person->last_name))->display();
        }

        return $short;
    }

    public function everyone(): array
    {
        return $this->ordered(array_values(Person::query()->get(['id', 'first_name', 'last_name'])->all()));
    }

    public function selectable(array $keep = []): array
    {
        $current = Person::query()->where('archived', false)->get(['id', 'first_name', 'last_name'])->all();
        // A person the record already names stays selectable after they were archived (FR-DIR-027).
        $kept = $keep === [] ? [] : Person::query()->whereKey($keep)->where('archived', true)->get(['id', 'first_name', 'last_name'])->all();

        return $this->ordered([...array_values($current), ...array_values($kept)]);
    }

    public function profile(int $personId, int $viewer): ?PersonProfile
    {
        $person = Person::query()->find($personId);
        if ($person === null) {
            return null;
        }
        $mayContact = $this->container->make(Directory::class)->mayReadContact($viewer, $personId);

        return new PersonProfile(
            $person->id,
            new PersonName($person->first_name, $person->last_name),
            $mayContact ? new ContactData($this->emailOf($personId)) : null,
        );
    }

    public function nameOf(int $personId): ?string
    {
        return $this->displayName($personId);
    }

    public function emailOf(int $personId): ?string
    {
        $email = DB::table('person_emails')->where('person_id', $personId)->orderBy('position')->value('address');

        return is_string($email) && $email !== '' ? $email : null;
    }

    public function identifiersOf(int $personId): array
    {
        $person = Person::query()->find($personId);
        if ($person === null) {
            return [];
        }
        $emails = DB::table('person_emails')->where('person_id', $personId)->orderBy('position')->pluck('address')->all();

        return array_values(array_filter([$person->displayName(), ...$emails], static fn (mixed $value): bool => is_string($value) && $value !== ''));
    }

    /**
     * @param  list<Person>  $people
     * @return array<int, PersonName>
     */
    private function ordered(array $people): array
    {
        usort($people, static fn (Person $a, Person $b): int => [$a->last_name, $a->first_name, $a->id] <=> [$b->last_name, $b->first_name, $b->id]);
        $names = [];
        foreach ($people as $person) {
            $names[$person->id] = new PersonName($person->first_name, $person->last_name);
        }

        return $names;
    }
}
