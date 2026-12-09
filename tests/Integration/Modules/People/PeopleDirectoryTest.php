<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\People;

use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\People\Contracts\People;
use App\Modules\People\Infrastructure\PeopleDirectory;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Modules\People\Infrastructure\Person;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

#[CoversClass(PeopleDirectory::class)]
#[CoversClass(Person::class)]
#[CoversClass(PeopleServiceProvider::class)]
#[Requirement('FR-USR-001')]
final class PeopleDirectoryTest extends TestCase
{
    use TenantDatabases;

    public function test_a_registered_person_gets_the_next_number_and_is_named_by_first_and_last_name(): void
    {
        $people = $this->app->make(People::class);

        $anna = $people->register('Anna', 'Muster', 'anna@example.ch');
        $bruno = $people->register('Bruno', 'Beispiel', null);

        self::assertSame([1, 2], [Person::query()->findOrFail($anna)->number, Person::query()->findOrFail($bruno)->number]);
        self::assertSame('Anna Muster', $people->displayName($anna));
        self::assertNull($people->displayName($bruno + 1));
    }

    public function test_the_identifiers_of_a_holder_are_the_name_and_the_address(): void
    {
        $people = $this->app->make(People::class);
        $identity = $this->app->make(HolderIdentity::class);

        self::assertSame(['Anna Muster', 'anna@example.ch'], $identity->identifiersOf($people->register('Anna', 'Muster', 'anna@example.ch')));
        self::assertSame(['Bruno Beispiel'], $identity->identifiersOf($people->register('Bruno', 'Beispiel', '')));
        self::assertSame([], $identity->identifiersOf(999_999));
        self::assertSame($people, $identity);
    }

    #[Requirement('INT-EXP-005')]
    public function test_a_pdf_names_a_person_by_the_abbreviation_and_else_by_the_name(): void
    {
        $people = $this->app->make(People::class);
        $anna = $people->register('Anna', 'Muster', null);
        $bruno = $people->register('Bruno', 'Beispiel', null);
        Person::query()->whereKey($anna)->update(['abbreviation' => 'AMU']);

        self::assertSame([$anna => 'AMU', $bruno => 'Bruno Beispiel'], $people->abbreviations([$anna, $bruno, $bruno + 1]));
        self::assertSame([], $people->abbreviations([]));
    }
}
