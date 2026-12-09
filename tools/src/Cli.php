<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;
use Throwable;

/**
 * Entry point of every bin/ gate. Runs inside the application container (ADR-0011), so local runs
 * and continuous integration execute the same commands with the same thresholds.
 */
final class Cli
{
    private const string REPORTS = 'build';

    public function __construct(private readonly string $root) {}

    /** @param list<string> $argv */
    public function main(array $argv): int
    {
        $command = $argv[1] ?? 'help';
        $args = array_slice($argv, 2);

        try {
            $ok = match ($command) {
                'static' => $this->static(),
                'fast' => $this->fast(),
                'db' => $this->db(),
                'mutation' => $this->mutation(),
                'e2e-prepare' => $this->e2ePrepare(),
                'e2e-finish' => $this->e2eFinish(),
                'report' => $this->report(),
                'generate' => $this->generate(in_array('--check', $args, true)),
                'modules' => $this->gate($this->modules()->check()),
                'images' => $this->gate($this->gates()->images()),
                'pins' => $this->gate($this->gates()->pins()),
                'suppressions' => $this->gate($this->gates()->suppressions()),
                'deprecations' => $this->gate($this->gates()->deprecations()),
                'tokens' => $this->tokens(),
                'staff-api' => $this->gate($this->gates()->staffApi()),
                'routes' => $this->routes(),
                'leaks' => $this->gate($this->gates()->secrets()),
                'ui-tests' => $this->gate($this->gates()->uiTests()),
                'translations' => $this->translations(in_array('--release', $args, true)),
                'decisions' => $this->decisions(),
                'ratchet' => $this->ratchet(),
                'domain-model' => $this->domainModel(),
                'audit' => $this->audit(),
                'trace' => $this->trace(),
                default => $this->help(),
            };
        } catch (Throwable $e) {
            fwrite(STDERR, "ERROR {$command}: {$e->getMessage()}\n");

            return 2;
        }

        return $ok ? 0 : 1;
    }

    private function help(): bool
    {
        echo "Usage: bin/check <static|fast|db|mutation|e2e-prepare|e2e-finish|report> or one gate:\n"
            ."  modules images pins deprecations suppressions tokens staff-api routes leaks ui-tests translations [--release]\n"
            ."  decisions ratchet domain-model audit trace generate [--check]\n";

        return false;
    }

    // --- Stages ------------------------------------------------------------------------------

    /** Stage 1: every static gate, cheapest first. All gates run; the stage fails if any failed. */
    private function static(): bool
    {
        @unlink($this->root.'/build/summary-rows.md');
        $steps = [
            'S6 pint' => fn (): bool => $this->exec('vendor/bin/pint --test'),
            'D5 generated files' => fn (): bool => $this->generate(true),
            'B2 modules' => fn (): bool => $this->gate($this->modules()->check()),
            'B1 B3 B4 B5 deptrac' => fn (): bool => $this->exec('vendor/bin/deptrac analyse --config-file=deptrac.yaml --fail-on-uncovered --report-uncovered --no-progress --cache-file=build/cache/deptrac.cache'),
            'S1 S3 B3 B4 B6 phpstan' => fn (): bool => $this->exec('vendor/bin/phpstan analyse --no-progress --memory-limit=1G'),
            'L1 images' => fn (): bool => $this->gate($this->gates()->images()),
            'NFR-MNT-008 pins' => fn (): bool => $this->gate($this->gates()->pins()),
            'D6 deprecations' => fn (): bool => $this->gate($this->gates()->deprecations()),
            'S2 suppressions' => fn (): bool => $this->gate($this->gates()->suppressions()),
            'U1 U3 U4 tokens' => fn (): bool => $this->tokens(),
            'B7 staff api' => fn (): bool => $this->gate($this->gates()->staffApi()),
            'U5 ui tests' => fn (): bool => $this->gate($this->gates()->uiTests()),
            'NFR-SEC-040 secrets' => fn (): bool => $this->gate($this->gates()->secrets()),
            'U7 U8 U9 translations' => fn (): bool => $this->translations(false),
            'D3 decisions' => fn (): bool => $this->decisions(),
            'D2 domain model' => fn (): bool => $this->domainModel(),
            'Ratchet' => fn (): bool => $this->ratchet(),
            'S4 svelte-check' => fn (): bool => $this->exec('npx svelte-check --tsconfig ./tsconfig.json --fail-on-warnings --threshold warning'),
            'S6 vite+ lint and format' => fn (): bool => $this->exec('npx vp check'),
            'B8 U2 dependency-cruiser' => fn (): bool => $this->exec('npx depcruise --config .dependency-cruiser.cjs resources/js'),
            'NFR-SEC-041 audit' => fn (): bool => $this->audit(),
        ];

        return $this->steps('Stage 1: static gates', $steps);
    }

    /** Stage 2: unit, property and component tests with coverage. */
    private function fast(): bool
    {
        $this->prepareReports();

        return $this->steps('Stage 2: fast tests', [
            'phpunit unit, property, gates' => fn (): bool => $this->exec('php -d pcov.enabled=1 vendor/bin/phpunit -c phpunit.xml --log-junit build/junit/phpunit-fast.xml --coverage-clover build/coverage/phpunit-fast.xml --coverage-xml build/coverage/infection/coverage-xml'),
            'vitest components and lib' => fn (): bool => $this->exec('npx vitest run --coverage'),
        ]);
    }

    /** Stage 3: integration and adapter tests against MariaDB. */
    private function db(): bool
    {
        $this->prepareReports();

        return $this->steps('Stage 3: database tests', [
            'phpunit integration' => fn (): bool => $this->exec('php -d pcov.enabled=1 vendor/bin/phpunit -c phpunit.db.xml --testsuite Integration --log-junit build/junit/phpunit-integration.xml --coverage-clover build/coverage/phpunit-integration.xml'),
            'phpunit adapter' => fn (): bool => $this->exec('php -d pcov.enabled=1 vendor/bin/phpunit -c phpunit.db.xml --testsuite Adapter --log-junit build/junit/phpunit-adapter.xml --coverage-clover build/coverage/phpunit-adapter.xml'),
            'interface surface (D4)' => fn (): bool => $this->routes(),
        ]);
    }

    /**
     * D4: the surface file against the router and against the file on the base branch (ADR-0105
     * item 2); the adapter tests hold its fingerprints.
     */
    private function routes(): bool
    {
        $base = Files::env('GATE_BASE_REF', 'origin/main');
        $before = Git::refExists($this->root, $base) ? Git::show($this->root, $base, Surface::FILE) : null;
        $routes = [];
        foreach (Json::decode($this->capture('php artisan route:list --json'), 'route list') as $route) {
            if (is_array($route)) {
                /** @var array<string, mixed> $route */
                $routes[] = $route;
            }
        }

        return $this->gate(Surface::check($routes, Json::read($this->root.'/'.Surface::FILE), $before === null ? null : Json::decode($before, 'base '.Surface::FILE)));
    }

    /**
     * Stage 4: Infection on changed lines of Domain, Application and Platform; Stryker on lib,
     * incremental from build/cache/stryker-incremental.json, in full without a base (ADR-0094).
     */
    private function mutation(): bool
    {
        $this->prepareReports();
        $t = $this->thresholds();
        $base = Files::env('GATE_BASE_REF', 'origin/main');
        $diff = Git::refExists($this->root, $base) ? sprintf(' --git-diff-lines --git-diff-base=%s', escapeshellarg($base)) : '';

        return $this->steps('Stage 4: test effectiveness', [
            'infection (PHP)' => fn (): bool => $this->exec(sprintf(
                'vendor/bin/infection --configuration=infection.json5 --threads=max --no-progress --show-mutations=10 --min-covered-msi=%d --min-msi=%d --ignore-msi-with-no-mutations%s',
                (int) ($diff === '' ? $t['msi.covered.Platform'] : $t['msi.covered.changedLines']),
                (int) ($diff === '' ? $t['msi.covered.Platform'] - 5 : $t['msi.changedLines']),
                $diff,
            )),
            'stryker (TypeScript lib)' => fn (): bool => $this->exec('npx stryker run --incremental'.($diff === '' ? ' --force' : '')),
        ]);
    }

    private function e2ePrepare(): bool
    {
        return $this->steps('Stage 5: prepare the running system', [
            'build assets' => fn (): bool => $this->exec('npm run build'),
            'migrate' => fn (): bool => $this->exec('php artisan platform:migrate --no-interaction'),
            'seed the sign-in accounts' => fn (): bool => $this->exec('php artisan db:seed --class=EndToEndSeeder --force --no-interaction'),
        ]);
    }

    private function e2eFinish(): bool
    {
        return is_file($this->root.'/build/junit/playwright.xml');
    }

    /** Stage 6: traceability, test shape and coverage per layer; writes the build summary. */
    private function report(): bool
    {
        $ok = $this->trace();
        $excluded = array_map(
            static fn (array $entry): string => Json::string($entry, 'file'),
            Json::list(Json::map(Json::read($this->root.'/guardrails.json'), 'exclusions'), 'coverage'),
        );
        $coverage = new Coverage($this->root, $excluded);
        $reports = [];
        foreach (Coverage::LAYERS as [, $sources]) {
            array_push($reports, ...$sources);
        }
        foreach (array_unique($reports) as $report) {
            $coverage->load($report, "{$this->root}/build/coverage/{$report}.xml");
        }
        $ok = $this->gate($coverage->check($this->thresholds())) && $ok;
        $this->summary();

        return $ok;
    }

    // --- Gates -------------------------------------------------------------------------------

    private function generate(bool $check): bool
    {
        $modules = $this->modules();
        $translations = new Translations($this->root);
        $files = [
            'deptrac.yaml' => $modules->deptracYaml(),
            'docs/architecture/modules.md' => $modules->markdown(),
        ];
        foreach ($translations->generated() as $file => $messages) {
            $files[$file] = json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        }
        $files['docs/traceability.md'] = $this->traceTable()->committed($this->namedIds());
        $logo = new Logo($this->root);
        $files['public/favicon.svg'] = $logo->svg();
        $rasters = $logo->rasters();

        $result = new Result('D5 generated files are current');
        foreach ($files as $file => $content) {
            $path = $this->root.'/'.$file;
            if ($check) {
                if (! is_file($path) || file_get_contents($path) !== $content) {
                    $result->fail("{$file} differs from a fresh generation; run `make generate`.");
                }
            } else {
                @mkdir(dirname($path), 0777, true);
                file_put_contents($path, $content);
            }
        }
        // Raster icons: compared by pixels, because PNG bytes depend on the zlib version (ADR-0029).
        foreach ($rasters as $file => $content) {
            $path = $this->root.'/'.$file;
            if ($check) {
                if (! is_file($path) || ! Logo::samePixels((string) file_get_contents($path), $content)) {
                    $result->fail("{$file} differs from a fresh generation; run `make generate`.");
                }
            } else {
                file_put_contents($path, $content);
            }
        }
        $result->metric('generated files', count($files) + count($rasters));

        return $this->gate($result);
    }

    /** U1 and U3 over the code, U4 over the logo's tokens (ADR-0029) and the value colours (ADR-0080). */
    private function tokens(): bool
    {
        $ok = $this->gate($this->gates()->tokens());
        $ok = $this->gate($this->gates()->statusColours()) && $ok;
        $ok = $this->gate($this->gates()->valueColours()) && $ok;

        return $this->gate((new Logo($this->root))->contrast()) && $ok;
    }

    private function translations(bool $release): bool
    {
        $translations = new Translations($this->root);
        // Test fixtures are not interface text.
        $svelte = array_values(array_filter(
            Files::find($this->root, ['resources/js/pages', 'resources/js/components', 'resources/js/layouts'], '/\.svelte$/'),
            static fn (string $file): bool => ! str_ends_with($file, '.fixture.svelte'),
        ));
        $code = array_values(array_filter(
            Files::find($this->root, ['resources/js', 'app', 'routes', 'resources/views'], '/\.(svelte|ts|php)$/', ['resources/js/actions', 'resources/js/routes', 'resources/js/wayfinder']),
            static fn (string $file): bool => ! str_ends_with($file, '.test.ts'),
        ));
        $ok = $this->gate($translations->literals($svelte, $code));
        $ok = $this->gate($translations->completeness()) && $ok;

        return $this->gate($translations->review($this->catalog()->glossaryTerms(), $release ? date('Y-m-d') : null, (int) $this->thresholds()['translations.unreviewedDaysAtRelease'])) && $ok;
    }

    private function decisions(): bool
    {
        $decisions = new Decisions($this->root, $this->catalog()->decisions());
        $ok = $this->gate($decisions->references(Git::trackedFiles($this->root)));
        $base = Files::env('GATE_BASE_REF', 'origin/main');
        if (Git::refExists($this->root, $base)) {
            $changed = array_values(array_filter(explode("\n", Git::run($this->root, ['diff', '--name-only', $base.'...HEAD']) ?? ''), static fn (string $file): bool => $file !== ''));
            $ok = $this->gate($decisions->trailer($changed, Git::messagesSince($this->root, $base))) && $ok;
        }

        return $ok;
    }

    private function ratchet(): bool
    {
        $base = Files::env('GATE_BASE_REF', 'origin/main');
        $old = Git::refExists($this->root, $base) ? Git::show($this->root, $base, 'guardrails.json') : null;
        $head = Json::read($this->root.'/guardrails.json');
        $ratchet = new Ratchet($this->catalog()->decisions());

        return $this->gate($old === null
            ? (new Result('Ratchet: thresholds only tighten'))->metric('baseline', "none on {$base}; this change sets it")
            : $ratchet->compare(Json::decode($old, "guardrails.json on {$base}"), $head));
    }

    private function domainModel(): bool
    {
        $sources = [];
        foreach (Files::find($this->root, ['app'], '/\.php$/') as $file) {
            $sources[$file] = Files::read($this->root, $file);
        }
        $differences = [];
        foreach (Json::map(Json::read($this->root.'/scope.json'), 'domainModelDifferences') as $name => $decision) {
            $differences[$name] = is_string($decision) ? $decision : '';
        }

        return $this->gate((new DomainModel($this->catalog()->enumerations(), $differences))->check($sources));
    }

    private function audit(): bool
    {
        $base = Files::env('GATE_BASE_REF', 'origin/main');
        $changed = Git::refExists($this->root, $base)
            ? array_values(array_filter(explode("\n", Git::run($this->root, ['diff', '--name-only', $base.'...HEAD']) ?? ''), static fn (string $file): bool => $file !== ''))
            : null;
        if (! Audit::runs($changed)) {
            return $this->gate((new Result('NFR-SEC-041 dependency audit'))->metric('skipped', "no lock file changed against {$base}; main and the nightly audit (ADR-0087)"));
        }
        $composer = $this->capture('composer audit --format=json --no-interaction --locked');
        $npm = $this->capture('npm audit --json --package-lock-only');

        return $this->gate((new Audit((int) $this->thresholds()['audit.failOnSeverity']))->check($composer, $npm));
    }

    /** The trace of the pinned catalog and scope.json, before any test report is read. */
    private function traceTable(): Trace
    {
        $scope = Json::read($this->root.'/scope.json');
        $deferred = [];
        foreach (Json::map($scope, 'deferred') as $id => $reason) {
            $deferred[$id] = is_string($reason) ? $reason : '';
        }

        return new Trace($this->catalog()->requirements(), Json::strings($scope, 'phases'), $deferred);
    }

    /** @return list<string> */
    private function phpTestFiles(): array
    {
        return Files::find($this->root, ['tests'], '/Test\.php$/', ['tests/Gates/fixtures']);
    }

    /**
     * Requirement identifiers named in the test sources (D1 in stage 1, ADR-0087).
     *
     * @return list<string>
     */
    private function namedIds(): array
    {
        $tagFiles = [
            ...Files::find($this->root, ['resources/js'], '/\.test\.ts$/'),
            ...Files::find($this->root, ['tests/e2e'], '/\.spec\.ts$/'),
        ];

        return Trace::namedIds($this->root, $this->phpTestFiles(), $tagFiles);
    }

    private function trace(): bool
    {
        $trace = $this->traceTable();
        $phpIds = Trace::phpAttributes($this->root, $this->phpTestFiles());
        $runners = ['phpunit-fast' => 'phpunit', 'phpunit-integration' => 'phpunit', 'phpunit-adapter' => 'phpunit', 'vitest' => 'vitest', 'playwright' => 'playwright'];
        foreach ($runners as $file => $runner) {
            $path = "{$this->root}/build/junit/{$file}.xml";
            if (! is_file($path)) {
                throw new RuntimeException("Missing test report build/junit/{$file}.xml; run the earlier stages first.");
            }
            $trace->readJunit($path, $runner, $phpIds);
        }

        file_put_contents($this->root.'/build/traceability.md', $trace->markdown());
        $ok = $this->gate($trace->traceability());
        $ok = $this->gate($trace->shape($this->thresholds())) && $ok;

        // The committed file itself is checked in stage 1 (D5, ADR-0087); here the run must agree with it.
        return $this->gate($trace->agreement($this->namedIds())) && $ok;
    }

    // --- Helpers -----------------------------------------------------------------------------

    private function gates(): StaticGates
    {
        return new StaticGates($this->root);
    }

    private function modules(): Modules
    {
        return Modules::load($this->root.'/modules.json');
    }

    private function catalog(): Catalog
    {
        return Catalog::fromLock($this->root);
    }

    /** @return array<string, float> */
    private function thresholds(): array
    {
        $values = [];
        foreach (Json::map(Json::read($this->root.'/guardrails.json'), 'thresholds') as $name => $entry) {
            $values[$name] = Json::number(is_array($entry) ? $entry : [], 'value');
        }

        return $values;
    }

    private function gate(Result $result): bool
    {
        echo $result->render().PHP_EOL;
        $this->appendSummary($result);

        return $result->passed();
    }

    /** @param array<string, callable(): bool> $steps */
    private function steps(string $title, array $steps): bool
    {
        echo "== {$title}\n";
        $failed = [];
        foreach ($steps as $name => $step) {
            echo "-- {$name}\n";
            if (! $step()) {
                $failed[] = $name;
            }
        }
        echo $failed === [] ? "== {$title}: all passed\n" : "== {$title}: FAILED: ".implode(', ', $failed)."\n";

        return $failed === [];
    }

    private function exec(string $command): bool
    {
        passthru('cd '.escapeshellarg($this->root).' && '.$command, $code);

        return $code === 0;
    }

    private function capture(string $command): string
    {
        $out = shell_exec('cd '.escapeshellarg($this->root).' && '.$command.' 2>/dev/null');

        return is_string($out) ? $out : '';
    }

    private function prepareReports(): void
    {
        foreach (['junit', 'coverage', 'cache', 'mutation'] as $dir) {
            @mkdir($this->root.'/'.self::REPORTS.'/'.$dir, 0777, true);
        }
    }

    private function appendSummary(Result $result): void
    {
        $this->prepareReports();
        $lines = [sprintf('| %s | %s | %s |', $result->passed() ? 'pass' : '**FAIL**', $result->gate, implode('; ', array_map(
            static fn (string $k, int|float|string $v): string => "{$k}: {$v}",
            array_keys($result->metrics()),
            array_values($result->metrics()),
        )))];
        file_put_contents($this->root.'/'.self::REPORTS.'/summary-rows.md', implode("\n", $lines)."\n", FILE_APPEND);
    }

    private function summary(): void
    {
        $rows = is_file($this->root.'/build/summary-rows.md') ? (string) file_get_contents($this->root.'/build/summary-rows.md') : '';
        $markdown = "## Build summary\n\n| Result | Gate | Counts |\n|---|---|---|\n".$rows;
        file_put_contents($this->root.'/build/summary.md', $markdown);
        echo PHP_EOL.$markdown;
    }
}
