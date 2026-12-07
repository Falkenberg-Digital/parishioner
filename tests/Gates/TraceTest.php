<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tooling\Coverage;
use Tooling\Files;
use Tooling\Result;
use Tooling\Trace;

/** Traceability (D1), the test shape and coverage per layer. */
#[CoversClass(Trace::class)]
#[CoversClass(Coverage::class)]
#[CoversClass(Files::class)]
#[CoversClass(Result::class)]
final class TraceTest extends TestCase
{
    use TemporaryProject;

    private const array REQUIREMENTS = [
        'NFR-MNT-005' => ['id' => 'NFR-MNT-005', 'priority' => 'Must', 'status' => 'Agreed', 'phase' => 'P0', 'owner' => null],
        'NFR-MNT-012' => ['id' => 'NFR-MNT-012', 'priority' => 'Should', 'status' => 'Agreed', 'phase' => 'P0', 'owner' => null],
        'FR-SCH-001' => ['id' => 'FR-SCH-001', 'priority' => 'Must', 'status' => 'Agreed', 'phase' => 'P2', 'owner' => 'Owner'],
        'FR-OLD-001' => ['id' => 'FR-OLD-001', 'priority' => 'Must', 'status' => 'Withdrawn', 'phase' => 'P0', 'owner' => null],
    ];

    private const string PHP_TEST = <<<'PHP'
        <?php

        namespace Tests\Unit;

        #[Requirement('NFR-MNT-005')]
        final class SampleTest extends TestCase
        {
            #[Requirement('NFR-MNT-012')]
            public function test_one(): void {}

            public function test_two(): void {}
        }
        PHP;

    private static function junit(string $cases): string
    {
        return "<?xml version=\"1.0\"?>\n<testsuites><testsuite name=\"all\">{$cases}</testsuite></testsuites>\n";
    }

    #[Requirement('NFR-MNT-006')]
    public function test_requirement_attributes_are_read_per_class_and_method(): void
    {
        $root = $this->project(['tests/Unit/SampleTest.php' => self::PHP_TEST]);

        self::assertSame([
            'Tests\Unit\SampleTest::*' => ['NFR-MNT-005'],
            'Tests\Unit\SampleTest::test_one' => ['NFR-MNT-012'],
        ], Trace::phpAttributes($root, ['tests/Unit/SampleTest.php']));
    }

    /** @param list<string> $deferred */
    private function trace(string $phpCases, string $vitestCases = '', array $phases = ['P0'], array $deferred = []): Trace
    {
        $root = $this->project([
            'tests/Unit/SampleTest.php' => self::PHP_TEST,
            'phpunit.xml' => self::junit($phpCases),
            'vitest.xml' => self::junit($vitestCases),
        ]);
        $trace = new Trace(self::REQUIREMENTS, $phases, array_fill_keys($deferred, 'Later, see ADR-0016.'));
        $ids = Trace::phpAttributes($root, ['tests/Unit/SampleTest.php']);
        $trace->readJunit($root.'/phpunit.xml', 'phpunit', $ids);
        $trace->readJunit($root.'/vitest.xml', 'vitest', []);
        $trace->readJunit($root.'/missing.xml', 'vitest', []);

        return $trace;
    }

    #[Requirement('NFR-MNT-006')]
    public function test_every_must_and_should_of_the_phase_has_a_passing_test(): void
    {
        $trace = $this->trace('<testcase class="Tests\Unit\SampleTest" name="test_one" time="0.01"/><testcase class="Tests\Unit\SampleTest" name="test_two with data set #0" time="0.01"/>');

        $result = $trace->traceability();

        self::assertTrue($result->passed(), $result->render());
        self::assertSame(1, $result->metrics()['Must requirements traced']);
        self::assertStringContainsString('| NFR-MNT-005 | Must | Agreed | P0 |  | 2 | complete |', $trace->markdown());
        self::assertStringContainsString('| FR-SCH-001 | Must | Agreed | P2 | Owner | 0 | not implemented |', $trace->markdown());
    }

    #[Requirement('NFR-MNT-006')]
    public function test_a_must_without_a_passing_test_fails(): void
    {
        $trace = $this->trace('<testcase class="Tests\Unit\SampleTest" name="test_two" time="0.01"><failure>x</failure></testcase>');

        self::assertSame([
            'Must requirement NFR-MNT-005 (phase P0) has no passing test.',
            'Should requirement NFR-MNT-012 (phase P0) has no passing test and no deferral in scope.json.',
        ], $trace->traceability()->violations());
        self::assertStringContainsString('| NFR-MNT-005 | Must | Agreed | P0 |  | 0 | not implemented |', $trace->markdown());
    }

    #[Requirement('NFR-MNT-006')]
    public function test_a_deferred_should_and_a_later_phase_pass(): void
    {
        $trace = $this->trace('', '<testcase classname="lib/a.test.ts" name="works @NFR-MNT-005" time="0.01"/>', deferred: ['NFR-MNT-012']);

        self::assertTrue($trace->traceability()->passed());
        self::assertStringContainsString('| NFR-MNT-012 | Should | Agreed | P0 |  | 0 | deferred |', $trace->markdown());
    }

    #[Requirement('NFR-MNT-006')]
    public function test_the_named_requirements_are_read_from_the_test_sources(): void
    {
        $root = $this->project([
            'tests/Unit/SampleTest.php' => self::PHP_TEST,
            'resources/js/lib/a.test.ts' => "it('works @FR-SCH-001', () => {});\nit('also @NFR-MNT-005', () => {});\n",
        ]);

        self::assertSame(
            ['FR-SCH-001', 'NFR-MNT-005', 'NFR-MNT-012'],
            Trace::namedIds($root, ['tests/Unit/SampleTest.php'], ['resources/js/lib/a.test.ts']),
        );
    }

    #[Requirement('NFR-MNT-006')]
    public function test_the_committed_table_gives_each_state_without_test_counts(): void
    {
        $table = (new Trace(self::REQUIREMENTS, ['P0'], ['NFR-MNT-012' => 'Later, see ADR-0016.']))->committed(['NFR-MNT-005']);

        self::assertStringContainsString("| Requirement | Priority | Status | Phase | Owner | State |\n", $table);
        self::assertStringContainsString("| NFR-MNT-005 | Must | Agreed | P0 |  | complete |\n", $table);
        self::assertStringContainsString("| NFR-MNT-012 | Should | Agreed | P0 |  | deferred |\n", $table);
        self::assertStringContainsString("| FR-SCH-001 | Must | Agreed | P2 | Owner | not implemented |\n", $table);
        self::assertStringContainsString('Phases in scope: P0.', $table);
    }

    #[Requirement('NFR-MNT-006')]
    public function test_the_run_agrees_with_the_named_requirements(): void
    {
        $trace = $this->trace('<testcase class="Tests\Unit\SampleTest" name="test_one" time="0.01"/>');

        $result = $trace->agreement(['NFR-MNT-005', 'NFR-MNT-012', 'NFR-XYZ-001']);

        self::assertTrue($result->passed(), $result->render());
        self::assertSame(['NFR-MNT-005', 'NFR-MNT-012'], $trace->passedIds());
    }

    #[Requirement('NFR-MNT-006')]
    public function test_a_named_requirement_whose_test_fails_or_does_not_run_disagrees(): void
    {
        $trace = $this->trace('<testcase class="Tests\Unit\SampleTest" name="test_one" time="0.01"><failure>x</failure></testcase>');

        self::assertSame([
            'NFR-MNT-005 is named by a test, but no test of the run names it or one that does failed or was skipped.',
            'NFR-MNT-012 is named by a test, but no test of the run names it or one that does failed or was skipped.',
            'FR-SCH-001 is named by a test, but no test of the run names it or one that does failed or was skipped.',
        ], $trace->agreement(['NFR-MNT-005', 'NFR-MNT-012', 'FR-SCH-001'])->violations());
    }

    #[Requirement('NFR-MNT-006')]
    public function test_a_passing_requirement_the_sources_do_not_show_disagrees(): void
    {
        $trace = $this->trace('', '<testcase classname="lib/a.test.ts" name="works @FR-SCH-001" time="0.01"/>');

        self::assertSame(
            ['FR-SCH-001 is named by a passing test of the run that its source tags do not show; run `make generate`.'],
            $trace->agreement([])->violations(),
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function badReferences(): iterable
    {
        yield 'unknown requirement' => ['<testcase classname="a.test.ts" name="x @NFR-XYZ-001" time="0"/>', 'names NFR-XYZ-001, which does not exist in the pinned catalog.'];
        yield 'withdrawn requirement' => ['<testcase classname="a.test.ts" name="x @FR-OLD-001" time="0"/>', 'names FR-OLD-001, which is Withdrawn / Must.'];
    }

    #[DataProvider('badReferences')]
    #[Requirement('NFR-MNT-006')]
    public function test_tests_name_only_live_requirements(string $case, string $message): void
    {
        $violations = $this->trace('', $case, phases: [])->traceability()->violations();

        self::assertCount(1, $violations);
        self::assertStringEndsWith($message, $violations[0]);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function kinds(): iterable
    {
        yield 'playwright' => ['playwright', 'sign-in.spec.ts', '', 'e2e'];
        yield 'vitest property' => ['vitest', 'resources/js/lib/i18n.property.test.ts', '', 'property'];
        yield 'vitest component' => ['vitest', 'resources/js/components/ui/button/button.test.ts', '', 'component'];
        yield 'vitest unit' => ['vitest', 'resources/js/lib/i18n.test.ts', '', 'unit'];
        yield 'phpunit property' => ['phpunit', 'Tests\Property\X', '', 'property'];
        yield 'phpunit integration' => ['phpunit', 'Tests\Integration\X', '', 'integration'];
        yield 'phpunit adapter' => ['phpunit', 'Tests\Adapter\Http\X', '', 'adapter'];
        yield 'phpunit unit' => ['phpunit', 'Tests\Unit\X', '', 'unit'];
        yield 'gate self-test' => ['phpunit', 'Tests\Gates\X', '', 'unit'];
    }

    #[DataProvider('kinds')]
    #[Requirement('NFR-MNT-005')]
    public function test_each_test_has_a_kind(string $runner, string $class, string $file, string $kind): void
    {
        self::assertSame($kind, Trace::kind($runner, $class, $file));
    }

    /** @return array<string, float> */
    private static function thresholds(): array
    {
        return ['shape.unitAndPropertyShareMin' => 60, 'shape.endToEndShareMax' => 5, 'shape.endToEndSuiteSecondsMax' => 600, 'shape.endToEndTestSecondsMax' => 60];
    }

    private function shape(int $unit, int $adapter, int $e2e, float $e2eSeconds = 1, string $extra = ''): Result
    {
        $root = $this->project([
            'phpunit.xml' => self::junit(str_repeat('<testcase class="Tests\Unit\A" name="u" time="0"/>', $unit).str_repeat('<testcase class="Tests\Adapter\A" name="a" time="0"/>', $adapter).$extra),
            'playwright.xml' => self::junit(str_repeat("<testcase classname=\"e2e\" name=\"e\" time=\"{$e2eSeconds}\"/>", $e2e)),
        ]);
        $trace = new Trace([], [], []);
        $trace->readJunit($root.'/phpunit.xml', 'phpunit', []);
        $trace->readJunit($root.'/playwright.xml', 'playwright', []);

        return $trace->shape(self::thresholds());
    }

    #[Requirement('NFR-MNT-005')]
    public function test_a_pyramid_shaped_suite_passes(): void
    {
        $result = $this->shape(70, 28, 2);

        self::assertTrue($result->passed(), $result->render());
        self::assertSame(100, $result->metrics()['all tests']);
        self::assertSame(2, $result->metrics()['e2e tests']);
    }

    /** @return iterable<string, array{int, int, int, float, string, string}> */
    public static function badShapes(): iterable
    {
        yield 'too few unit tests' => [50, 48, 2, 1.0, '', 'Unit and property tests are 50.0 % of all tests; at least 60 % required.'];
        yield 'too many end-to-end tests' => [80, 10, 10, 1.0, '', 'End-to-end tests are 10.0 % of all tests; at most 5 % allowed.'];
        yield 'slow end-to-end test' => [99, 0, 1, 61.0, '', 'e2e e took 61.0 s.'];
        yield 'skipped test' => [99, 0, 0, 1.0, '<testcase class="Tests\Unit\A" name="s" time="0"><skipped/></testcase>', 'Tests\Unit\A s is skipped'];
    }

    #[DataProvider('badShapes')]
    #[Requirement('NFR-MNT-005')]
    public function test_a_misshaped_suite_fails(int $unit, int $adapter, int $e2e, float $seconds, string $extra, string $message): void
    {
        $violations = $this->shape($unit, $adapter, $e2e, $seconds, $extra)->violations();

        self::assertStringContainsString($message, implode("\n", $violations));
    }

    #[Requirement('NFR-MNT-005')]
    public function test_no_test_results_fail(): void
    {
        self::assertSame(['No test results found in build/junit.'], (new Trace([], [], []))->shape(self::thresholds())->violations());
    }

    private static function clover(string $root, string $file, string $lines): string
    {
        return "<?xml version=\"1.0\"?>\n<coverage><project><file name=\"{$root}/{$file}\">{$lines}</file></project></coverage>\n";
    }

    #[Requirement('NFR-MNT-016')]
    public function test_coverage_is_measured_per_layer_from_the_allowed_test_kinds(): void
    {
        $root = $this->project([]);
        $covered = '<line num="1" type="stmt" count="1"/><line num="2" type="stmt" count="1"/><line num="3" type="method" count="0"/>';
        $half = '<line num="1" type="stmt" count="1"/><line num="2" type="stmt" count="0"/>';
        file_put_contents($root.'/fast.xml', self::clover($root, 'app/Platform/A.php', $covered));
        file_put_contents($root.'/adapter.xml', self::clover('/var/www/html', 'app/Modules/X/Domain/D.php', $covered));
        file_put_contents($root.'/vitest.xml', self::clover($root, 'resources/js/lib/a.ts', $half));
        file_put_contents($root.'/excluded.xml', self::clover($root, 'resources/js/lib/shell.ts', '<line num="1" type="stmt" count="0"/>'));

        $coverage = new Coverage($root, ['resources/js/lib/shell.ts']);
        $coverage->load('phpunit-fast', $root.'/fast.xml');
        $coverage->load('phpunit-adapter', $root.'/adapter.xml');
        $coverage->load('vitest', $root.'/vitest.xml');
        $coverage->load('vitest', $root.'/excluded.xml');
        $coverage->load('vitest', $root.'/missing.xml');
        $result = $coverage->check(['coverage.Platform' => 90, 'coverage.lib' => 90, 'coverage.Domain' => 95]);

        self::assertSame(['lib line coverage 50.0 % is below 90 %.'], $result->violations());
        self::assertSame('100.0 % of 2 lines (threshold 90 %)', $result->metrics()['Platform']);
        // Adapter tests do not count for Domain.
        self::assertSame('no code yet (threshold 95 %)', $result->metrics()['Domain']);
    }
}
