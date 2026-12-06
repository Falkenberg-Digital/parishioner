<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishProblem;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\RegionSummary;
use App\Modules\Accounts\Domain\ParishNames;
use App\Modules\Accounts\Infrastructure\ParishTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The tenant's parishes and regions (FR-ADM-003, ADR-0039). */
#[CoversClass(ParishTable::class)]
#[CoversClass(ParishProblem::class)]
#[CoversClass(ParishSummary::class)]
#[CoversClass(RegionSummary::class)]
#[UsesClass(ParishNames::class)]
#[Requirement('FR-ADM-003')]
final class ParishTableTest extends TestCase
{
    use TenantDatabases;

    private Parishes $parishes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parishes = $this->app->make(Parishes::class);
    }

    private function parish(string $name, string $code, ?int $region = null): int
    {
        $id = $this->parishes->add($name, $code, $region);
        self::assertIsInt($id);

        return $id;
    }

    private function region(string $name): int
    {
        $id = $this->parishes->addRegion($name);
        self::assertIsInt($id);

        return $id;
    }

    /** @return list<array{string, string|int|null, mixed, mixed}> action, subject, before and after of each record, oldest first */
    private function audited(): array
    {
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records;

        return array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->subjectId, $record->before, $record->after], $records));
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_map(static fn (ParishSummary $parish): string => $parish->name, $this->parishes->all());
    }

    public function test_a_parish_is_added_at_the_end_with_its_code_in_upper_case_and_audited(): void
    {
        $north = $this->region('North');
        $baden = $this->parish(' Baden ', 'bad', $north);
        $wettingen = $this->parish('Wettingen', 'WET');

        self::assertEquals([new ParishSummary($baden, 'Baden', 'BAD', true, $north), new ParishSummary($wettingen, 'Wettingen', 'WET', true)], $this->parishes->all());
        self::assertSame([1, 2], DB::table('parishes')->orderBy('id')->pluck('display_order')->map(static fn ($order): int => (int) $order)->all());
        self::assertSame([
            ['regions.added', (string) $north, null, ['name' => 'North']],
            ['parishes.added', (string) $baden, null, ['name' => 'Baden', 'short_code' => 'BAD', 'region' => $north]],
            ['parishes.added', (string) $wettingen, null, ['name' => 'Wettingen', 'short_code' => 'WET', 'region' => null]],
        ], $this->audited());
    }

    /** @return iterable<string, array{string, string, ?int, ParishProblem}> */
    public static function refusedParishes(): iterable
    {
        yield 'an empty name' => [' ', 'NEW', null, ParishProblem::InvalidName];
        yield 'a short code with a hyphen' => ['Neu', 'N-1', null, ParishProblem::InvalidShortCode];
        yield 'a short code taken in another case' => ['Neu', 'bad', null, ParishProblem::ShortCodeTaken];
        yield 'a region that does not exist' => ['Neu', 'NEW', 999, ParishProblem::UnknownRegion];
    }

    #[DataProvider('refusedParishes')]
    public function test_a_parish_that_is_not_valid_is_refused_and_nothing_is_written(string $name, string $code, ?int $region, ParishProblem $problem): void
    {
        $this->parish('Baden', 'BAD');

        self::assertSame($problem, $this->parishes->add($name, $code, $region));
        self::assertSame(['Baden'], $this->names());
        self::assertCount(1, $this->audited());
        self::assertStringStartsWith('admin.parishes.problem.', $problem->message());
    }

    public function test_a_parish_is_renamed_and_put_into_a_region_but_its_code_stays(): void
    {
        $north = $this->region('North');
        $baden = $this->parish('Baden', 'BAD');

        self::assertNull($this->parishes->change($baden, 'Baden-Ennetbaden', $north));
        self::assertNull($this->parishes->change($baden, 'Baden-Ennetbaden', $north));
        self::assertSame(ParishProblem::InvalidName, $this->parishes->change($baden, '', null));
        self::assertSame(ParishProblem::UnknownRegion, $this->parishes->change($baden, 'Baden', 999));
        self::assertNull($this->parishes->change($baden, 'Baden-Ennetbaden', null));

        self::assertEquals([new ParishSummary($baden, 'Baden-Ennetbaden', 'BAD', true)], $this->parishes->all());
        self::assertSame([
            ['parishes.changed', (string) $baden, ['name' => 'Baden', 'region' => null], ['name' => 'Baden-Ennetbaden', 'region' => $north]],
            ['parishes.changed', (string) $baden, ['name' => 'Baden-Ennetbaden', 'region' => $north], ['name' => 'Baden-Ennetbaden', 'region' => null]],
        ], array_slice($this->audited(), 2));
    }

    public function test_a_parish_is_deactivated_and_reactivated_but_the_last_active_one_stays(): void
    {
        $baden = $this->parish('Baden', 'BAD');
        $wettingen = $this->parish('Wettingen', 'WET');

        self::assertNull($this->parishes->setActive($baden, false));
        self::assertNull($this->parishes->setActive($baden, false));
        self::assertSame(ParishProblem::LastActiveParish, $this->parishes->setActive($wettingen, false));
        self::assertNull($this->parishes->setActive($baden, true));
        self::assertNull($this->parishes->setActive($baden, true));

        self::assertSame([true, true], array_map(static fn (ParishSummary $parish): bool => $parish->active, $this->parishes->all()));
        self::assertSame([['parishes.deactivated', (string) $baden, null, null], ['parishes.reactivated', (string) $baden, null, null]], array_slice($this->audited(), 2));
    }

    public function test_parishes_move_one_place_at_a_time_and_an_order_never_set_is_kept(): void
    {
        $a = $this->parish('Aarau', 'AAR');
        $b = $this->parish('Baden', 'BAD');
        $c = $this->parish('Cham', 'CHA');
        DB::table('parishes')->update(['display_order' => null]);
        $this->parish('Zug', 'ZUG');

        self::assertSame(['Aarau', 'Baden', 'Cham', 'Zug'], $this->names());
        $this->parishes->move($c, -1);
        self::assertSame(['Aarau', 'Cham', 'Baden', 'Zug'], $this->names());
        $this->parishes->move($a, 1);
        self::assertSame(['Cham', 'Aarau', 'Baden', 'Zug'], $this->names());
        $this->parishes->move($c, -1);
        $this->parishes->move($b, 1);
        $this->parishes->move($b, 1);
        self::assertSame(['Cham', 'Aarau', 'Zug', 'Baden'], $this->names());
        self::assertSame(['parishes.moved', (string) $b, ['position' => 3], ['position' => 4]], $this->audited()[count($this->audited()) - 1]);
        self::assertCount(4 + 3, $this->audited());
    }

    /** @return iterable<string, array{int}> */
    public static function steps(): iterable
    {
        yield 'zero' => [0];
        yield 'two' => [2];
        yield 'minus two' => [-2];
    }

    #[DataProvider('steps')]
    public function test_an_entry_moves_one_place_only(int $step): void
    {
        $baden = $this->parish('Baden', 'BAD');
        $north = $this->region('North');

        foreach ([fn () => $this->parishes->move($baden, $step), fn () => $this->parishes->moveRegion($north, $step)] as $move) {
            try {
                $move();
                self::fail('An entry moved by more than one place.');
            } catch (InvalidArgumentException) {
                self::assertCount(2, $this->audited());
            }
        }
    }

    public function test_regions_are_added_renamed_reordered_deactivated_and_reactivated(): void
    {
        $north = $this->region('North');
        $south = $this->region(' South  Valley ');

        self::assertSame(ParishProblem::RegionNameTaken, $this->parishes->addRegion('North'));
        self::assertSame(ParishProblem::InvalidName, $this->parishes->addRegion(''));
        self::assertSame(ParishProblem::RegionNameTaken, $this->parishes->renameRegion($south, 'North'));
        self::assertSame(ParishProblem::InvalidName, $this->parishes->renameRegion($south, str_repeat('x', 101)));
        self::assertNull($this->parishes->renameRegion($north, 'North'));
        self::assertNull($this->parishes->renameRegion($north, 'Limmat'));
        $this->parishes->moveRegion($south, -1);
        $this->parishes->moveRegion($south, -1);
        $this->parishes->setRegionActive($north, false);
        $this->parishes->setRegionActive($north, false);

        self::assertEquals([new RegionSummary($south, 'South Valley', true), new RegionSummary($north, 'Limmat', false)], $this->parishes->regions());
        $this->parishes->setRegionActive($north, true);
        self::assertSame([
            ['regions.added', (string) $north, null, ['name' => 'North']],
            ['regions.added', (string) $south, null, ['name' => 'South Valley']],
            ['regions.renamed', (string) $north, ['name' => 'North'], ['name' => 'Limmat']],
            ['regions.moved', (string) $south, ['position' => 2], ['position' => 1]],
            ['regions.deactivated', (string) $north, null, null],
            ['regions.reactivated', (string) $north, null, null],
        ], $this->audited());
    }

    public function test_a_parish_or_region_that_does_not_exist_is_refused(): void
    {
        $changes = [
            fn () => $this->parishes->change(999, 'X', null),
            fn () => $this->parishes->setActive(999, false),
            fn () => $this->parishes->move(999, 1),
            fn () => $this->parishes->renameRegion(999, 'X'),
            fn () => $this->parishes->setRegionActive(999, false),
            fn () => $this->parishes->moveRegion(999, 1),
        ];
        foreach ($changes as $change) {
            try {
                $change();
                self::fail('A change of an entry that does not exist went through.');
            } catch (InvalidArgumentException) {
                self::assertSame([], $this->audited());
            }
        }
    }

    #[Requirement('NFR-TEN-001')]
    public function test_regions_stay_in_their_tenant(): void
    {
        $this->region('North');

        $this->asTenantB(function (): void {
            self::assertSame([], $this->parishes->regions());
            self::assertIsInt($this->parishes->addRegion('North'));
        });
    }
}
