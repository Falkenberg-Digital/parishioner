<?php

declare(strict_types=1);

namespace Tooling;

use SimpleXMLElement;

/**
 * D1 traceability and the test-shape gate. Reads the requirement identifiers that tests name
 * (`#[Requirement('…')]` in PHP, `@ID` in TypeScript and end-to-end test titles) and the JUnit
 * reports of the run, and writes docs/traceability.md.
 */
final class Trace
{
    private const string ID = '(?:FR|NFR|INT)-[A-Z0-9]+-\d{3}';

    /** @var list<array{name: string, ids: list<string>, kind: string, passed: bool, skipped: bool, seconds: float}> */
    private array $cases = [];

    /**
     * @param  array<string, array{id: string, priority: string, status: string, phase: ?string, owner: ?string}>  $requirements
     * @param  list<string>  $phasesInScope
     * @param  array<string, string>  $deferred  requirement id => reason
     */
    public function __construct(
        private readonly array $requirements,
        private readonly array $phasesInScope,
        private readonly array $deferred,
    ) {}

    /**
     * Requirement ids named by PHP tests, keyed by "Class::method" (class-level ids under "Class::*").
     *
     * @param  list<string>  $files  PHP test files
     * @return array<string, list<string>>
     */
    public static function phpAttributes(string $root, array $files): array
    {
        $map = [];
        foreach ($files as $file) {
            $text = Files::read($root, $file);
            if (preg_match('/^namespace\s+([^;]+);/m', $text, $ns) !== 1) {
                continue;
            }
            $class = null;
            $pending = [];
            foreach (explode("\n", $text) as $line) {
                if (preg_match_all("/#\[Requirement\('(".self::ID.")'\)\]/", $line, $m) > 0) {
                    array_push($pending, ...$m[1]);
                }
                // One class per test file; a class inside a string (a fixture) is not the test class.
                if ($class === null && preg_match('/^\s*(?:final\s+|abstract\s+|readonly\s+)*class\s+(\w+)/', $line, $c) === 1) {
                    $class = $ns[1].'\\'.$c[1];
                    if ($pending !== []) {
                        $map[$class.'::*'] = $pending;
                        $pending = [];
                    }
                } elseif ($class !== null && preg_match('/^\s*public\s+function\s+(\w+)\s*\(/', $line, $f) === 1) {
                    if ($pending !== []) {
                        $map[$class.'::'.$f[1]] = $pending;
                    }
                    $pending = [];
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, list<string>>  $phpIds
     */
    public function readJunit(string $file, string $runner, array $phpIds): void
    {
        $xml = is_file($file) ? simplexml_load_file($file) : false;
        if (! $xml instanceof SimpleXMLElement) {
            return;
        }
        $cases = $xml->xpath('//testcase');
        foreach (is_array($cases) ? $cases : [] as $case) {
            $name = (string) $case['name'];
            $class = (string) ($case['class'] ?? $case['classname']);
            $ids = [];
            if ($runner === 'phpunit') {
                $method = (string) preg_replace('/ with data set .*$/', '', $name);
                $ids = [...($phpIds[$class.'::*'] ?? []), ...($phpIds[$class.'::'.$method] ?? [])];
            }
            preg_match_all('/@('.self::ID.')\b/', $name, $m);
            $ids = array_values(array_unique([...$ids, ...$m[1]]));

            $this->cases[] = [
                'name' => trim($class.' '.$name),
                'ids' => $ids,
                'kind' => self::kind($runner, $class, (string) $case['file']),
                'passed' => ! isset($case->failure) && ! isset($case->error) && ! isset($case->skipped),
                'skipped' => isset($case->skipped),
                'seconds' => (float) $case['time'],
            ];
        }
    }

    public static function kind(string $runner, string $class, string $file): string
    {
        return match (true) {
            $runner === 'playwright' => 'e2e',
            $runner === 'vitest' && (str_contains($class.$file, '.property.test.')) => 'property',
            $runner === 'vitest' && str_contains($class.$file, 'components/') => 'component',
            $runner === 'vitest' => 'unit',
            str_starts_with($class, 'Tests\\Property\\') => 'property',
            str_starts_with($class, 'Tests\\Integration\\') => 'integration',
            str_starts_with($class, 'Tests\\Adapter\\') => 'adapter',
            default => 'unit',
        };
    }

    /** @return list<array{name: string, ids: list<string>, kind: string, passed: bool, skipped: bool, seconds: float}> */
    public function cases(): array
    {
        return $this->cases;
    }

    public function traceability(): Result
    {
        $result = new Result('D1 traceability');
        $passing = [];
        foreach ($this->cases as $case) {
            foreach ($case['ids'] as $id) {
                $requirement = $this->requirements[$id] ?? null;
                if ($requirement === null) {
                    $result->fail("{$case['name']} names {$id}, which does not exist in the pinned catalog.");

                    continue;
                }
                if ($requirement['status'] === 'Withdrawn' || $requirement['priority'] === "Won't") {
                    $result->fail("{$case['name']} names {$id}, which is {$requirement['status']} / {$requirement['priority']}.");
                }
                if ($case['passed']) {
                    $passing[$id][] = $case['name'];
                }
            }
        }

        $must = 0;
        foreach ($this->inScope() as $id => $requirement) {
            if (isset($passing[$id])) {
                if ($requirement['priority'] === 'Must') {
                    $must++;
                }

                continue;
            }
            if ($requirement['priority'] === 'Must') {
                $result->fail("Must requirement {$id} (phase {$requirement['phase']}) has no passing test.");
            } elseif ($requirement['priority'] === 'Should' && ! isset($this->deferred[$id])) {
                $result->fail("Should requirement {$id} (phase {$requirement['phase']}) has no passing test and no deferral in scope.json.");
            }
        }
        foreach ($this->deferred as $id => $reason) {
            if (trim($reason) === '') {
                $result->fail("Deferral of {$id} in scope.json has no reason.");
            }
        }

        return $result->metric('phases in scope', implode(', ', $this->phasesInScope))->metric('Must requirements traced', $must);
    }

    /** @param array<string, float> $thresholds */
    public function shape(array $thresholds): Result
    {
        $result = new Result('Test shape');
        $count = count($this->cases);
        $byKind = array_count_values(array_column($this->cases, 'kind'));
        ksort($byKind);
        foreach ($byKind as $kind => $n) {
            $result->metric("{$kind} tests", $n);
        }
        if ($count === 0) {
            return $result->fail('No test results found in build/junit.');
        }

        $fast = (($byKind['unit'] ?? 0) + ($byKind['property'] ?? 0)) * 100 / $count;
        $e2e = ($byKind['e2e'] ?? 0) * 100 / $count;
        if ($fast < $thresholds['shape.unitAndPropertyShareMin']) {
            $result->fail(sprintf('Unit and property tests are %.1f %% of all tests; at least %s %% required.', $fast, (string) $thresholds['shape.unitAndPropertyShareMin']));
        }
        if ($e2e > $thresholds['shape.endToEndShareMax']) {
            $result->fail(sprintf('End-to-end tests are %.1f %% of all tests; at most %s %% allowed.', $e2e, (string) $thresholds['shape.endToEndShareMax']));
        }
        $suite = 0.0;
        foreach ($this->cases as $case) {
            if ($case['skipped']) {
                $result->fail("{$case['name']} is skipped; a test that cannot run yet does not exist yet.");
            }
            if ($case['kind'] === 'e2e') {
                $suite += $case['seconds'];
                if ($case['seconds'] > $thresholds['shape.endToEndTestSecondsMax']) {
                    $result->fail(sprintf('%s took %.1f s.', $case['name'], $case['seconds']));
                }
            }
        }
        if ($suite > $thresholds['shape.endToEndSuiteSecondsMax']) {
            $result->fail(sprintf('The end-to-end suite took %.0f s.', $suite));
        }

        return $result->metric('all tests', $count);
    }

    /**
     * Requirement identifiers that tests name in their source: PHP attributes, and `@ID` tags in
     * TypeScript and end-to-end test files. Read without running anything (stage 1, ADR-0087).
     *
     * @param  list<string>  $phpFiles
     * @param  list<string>  $tagFiles
     * @return list<string>
     */
    public static function namedIds(string $root, array $phpFiles, array $tagFiles): array
    {
        $ids = [];
        foreach (self::phpAttributes($root, $phpFiles) as $named) {
            array_push($ids, ...$named);
        }
        foreach ($tagFiles as $file) {
            preg_match_all('/@('.self::ID.')\b/', Files::read($root, $file), $m);
            array_push($ids, ...$m[1]);
        }
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Identifiers named by at least one test of the run and only by passing tests.
     *
     * @return list<string>
     */
    public function passedIds(): array
    {
        $tests = $this->tally();
        $ids = array_keys(array_filter($tests, static fn (array $t): bool => $t['pass'] > 0 && $t['fail'] === 0));
        sort($ids);

        return $ids;
    }

    /**
     * The committed docs/traceability.md (D1, ADR-0087): one row per requirement with the state the
     * test tags give, `complete` when a test names it. It holds no test counts, so that only a
     * change to the tags or to the pinned catalog changes it, and stage 1 can check it.
     *
     * @param  list<string>  $named
     */
    public function committed(array $named): string
    {
        $named = array_fill_keys($named, true);
        $rows = [];
        foreach ($this->sortedRequirements() as $id => $r) {
            $state = match (true) {
                isset($named[$id]) => 'complete',
                isset($this->deferred[$id]) => 'deferred',
                default => 'not implemented',
            };
            $rows[] = sprintf('| %s | %s | %s | %s | %s | %s |', $id, $r['priority'], $r['status'], $r['phase'] ?? '', $r['owner'] ?? '', $state);
        }
        $scope = implode(', ', $this->phasesInScope);

        return "# Traceability\n\nGenerated by `make generate` from the pinned catalog and the requirement tags of the tests. Do not edit by hand.\n"
            ."Phases in scope: {$scope}. A requirement is `complete` when at least one test names it; the run fails when a test that names it does not pass (ADR-0087).\n"
            ."The build summary adds the number of passing tests per requirement.\n\n"
            ."| Requirement | Priority | Status | Phase | Owner | State |\n|---|---|---|---|---|---|\n"
            .implode("\n", $rows)."\n";
    }

    /**
     * D1 in stage 6: every requirement the tags name is complete in the run, and no other one is.
     *
     * @param  list<string>  $named  from {@see namedIds()}
     */
    public function agreement(array $named): Result
    {
        $result = new Result('D1 the run agrees with docs/traceability.md');
        $passed = $this->passedIds();
        foreach (array_diff($named, $passed) as $id) {
            if (isset($this->requirements[$id])) {
                $result->fail("{$id} is named by a test, but no test of the run names it or one that does failed or was skipped.");
            }
        }
        foreach (array_diff($passed, $named) as $id) {
            if (isset($this->requirements[$id])) {
                $result->fail("{$id} is named by a passing test of the run that its source tags do not show; run `make generate`.");
            }
        }

        return $result;
    }

    /** The build matrix with the number of passing tests per requirement (build/traceability.md). */
    public function markdown(): string
    {
        $tests = $this->tally();
        $rows = [];
        foreach ($this->sortedRequirements() as $id => $r) {
            $t = $tests[$id] ?? ['pass' => 0, 'fail' => 0];
            $state = match (true) {
                $t['pass'] > 0 && $t['fail'] === 0 => 'complete',
                $t['pass'] > 0 => 'partial',
                isset($this->deferred[$id]) => 'deferred',
                default => 'not implemented',
            };
            $rows[] = sprintf('| %s | %s | %s | %s | %s | %d | %s |', $id, $r['priority'], $r['status'], $r['phase'] ?? '', $r['owner'] ?? '', $t['pass'], $state);
        }
        $scope = implode(', ', $this->phasesInScope);

        return "# Traceability\n\nGenerated by `bin/trace` from the pinned catalog and the test reports. Do not edit by hand.\n"
            ."Phases in scope: {$scope}. A requirement is `complete` when at least one test names it and every test that names it passes.\n\n"
            ."| Requirement | Priority | Status | Phase | Owner | Passing tests | State |\n|---|---|---|---|---|---|---|\n"
            .implode("\n", $rows)."\n";
    }

    /** @return array<string, array{pass: int, fail: int}> */
    private function tally(): array
    {
        $tests = [];
        foreach ($this->cases as $case) {
            foreach ($case['ids'] as $id) {
                $tests[$id] ??= ['pass' => 0, 'fail' => 0];
                $tests[$id][$case['passed'] ? 'pass' : 'fail']++;
            }
        }

        return $tests;
    }

    /** @return array<string, array{id: string, priority: string, status: string, phase: ?string, owner: ?string}> */
    private function sortedRequirements(): array
    {
        $requirements = $this->requirements;
        ksort($requirements, SORT_NATURAL);

        return $requirements;
    }

    /** @return array<string, array{id: string, priority: string, status: string, phase: ?string, owner: ?string}> */
    private function inScope(): array
    {
        return array_filter($this->requirements, fn (array $r): bool => in_array($r['phase'], $this->phasesInScope, true) && $r['status'] !== 'Withdrawn');
    }
}
