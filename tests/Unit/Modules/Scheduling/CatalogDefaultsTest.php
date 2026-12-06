<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Modules\Scheduling\Contracts\ServiceCarries;
use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Domain\ResourceRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The shipped roles and services and the rule of their names (ADR-0049). */
#[CoversClass(CatalogDefaults::class)]
#[CoversClass(CatalogProblem::class)]
#[CoversClass(CatalogEntry::class)]
final class CatalogDefaultsTest extends TestCase
{
    #[Requirement('FR-EVT-043')]
    #[Requirement('FR-EVT-044')]
    public function test_the_defaults_are_the_ones_of_the_requirements(): void
    {
        self::assertSame(['reader', 'sacristan', 'organist', 'altar_server', 'childcare_person', 'catering_contact', 'collection_responsible'], CatalogDefaults::ROLES);
        self::assertSame(['catering' => 'person', 'childcare' => 'team', 'collection' => 'person'], CatalogDefaults::SERVICES);
        foreach (CatalogDefaults::SERVICES as $carries) {
            self::assertNotNull(ServiceCarries::tryFrom($carries));
        }
    }

    /** @return iterable<string, array{string, list<string>, bool}> */
    public static function names(): iterable
    {
        yield 'the same in lower case, not first' => ['Kantor', ['Lektorin', 'kantor'], true];
        yield 'an umlaut in upper case given' => ['ÄPFEL', ['äpfel'], true];
        yield 'an umlaut in upper case stored' => ['äpfel', ['ÄPFEL'], true];
        yield 'a longer name' => ['Kantor', ['Kantorin'], false];
        yield 'no other name' => ['Kantor', [], false];
        yield 'another accent' => ['Apéro', ['Apero'], false];
    }

    /** @param list<string> $others */
    #[DataProvider('names')]
    #[Requirement('FR-ADM-021')]
    public function test_a_name_is_taken_by_another_ignoring_case(string $name, array $others, bool $taken): void
    {
        self::assertSame($taken, CatalogDefaults::taken($name, $others));
    }

    public function test_the_limit_is_the_one_of_resource_names(): void
    {
        self::assertSame(BookingCatalogs::NAME_LENGTH, ResourceRules::NAME_LENGTH);
    }

    public function test_every_problem_names_its_text(): void
    {
        self::assertSame(['catalogs.problem.invalid_name', 'catalogs.problem.name_taken', 'catalogs.problem.needed', 'catalogs.problem.invalid_parent'], array_map(static fn (CatalogProblem $problem): string => $problem->message(), CatalogProblem::cases()));
    }

    /** @return iterable<string, array{CatalogEntry, ?string}> */
    public static function entries(): iterable
    {
        yield 'an unnamed default service' => [new CatalogEntry(1, CatalogKind::Service, 'catering', null, true, ServiceCarries::Person), 'catalogs.default.service.catering'];
        yield 'an unnamed default role' => [new CatalogEntry(2, CatalogKind::Role, 'reader', null, false), 'catalogs.default.role.reader'];
        yield 'a renamed default' => [new CatalogEntry(3, CatalogKind::Role, 'reader', 'Lektorin', true), null];
        yield 'an added entry' => [new CatalogEntry(4, CatalogKind::Role, null, 'Kantor', true), null];
    }

    #[DataProvider('entries')]
    public function test_only_an_unnamed_default_shows_its_interface_text(CatalogEntry $entry, ?string $label): void
    {
        self::assertSame($label, $entry->defaultLabel());
    }
}
