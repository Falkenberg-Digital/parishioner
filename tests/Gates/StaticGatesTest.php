<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tooling\Files;
use Tooling\Git;
use Tooling\Json;
use Tooling\Result;
use Tooling\StaticGates;

#[CoversClass(StaticGates::class)]
#[CoversClass(Files::class)]
#[CoversClass(Git::class)]
#[CoversClass(Json::class)]
#[CoversClass(Result::class)]
final class StaticGatesTest extends TestCase
{
    use TemporaryProject;

    private const string GUARDRAILS = '{"images": {"php": "php:8.4.28-fpm", "db": "mariadb:10.11.20"}, "exclusions": {"staffJsonRoutes": [{"file": "resources/js/lib/allowed.ts", "reason": "r", "decision": "ADR-0016"}]}}';

    /** @param array<string, string> $files */
    private function gates(array $files, bool $git = false): StaticGates
    {
        return new StaticGates($this->project(['guardrails.json' => self::GUARDRAILS, ...$files], $git));
    }

    private static function assertFails(Result $result, string $message): void
    {
        self::assertFalse($result->passed(), 'The gate passed, but should report: '.$message);
        self::assertStringContainsString($message, implode("\n", $result->violations()));
    }

    #[Requirement('NFR-MNT-008')]
    public function test_pinned_images_pass(): void
    {
        $result = $this->gates([
            'compose.yaml' => "services:\n  db:\n    image: mariadb:10.11.20\n  app:\n    image: parishioner/app:dev\n",
            'docker/php/Dockerfile' => "FROM php:8.4.28-fpm\n",
        ])->images();

        self::assertTrue($result->passed(), $result->render());
        self::assertSame(2, $result->metrics()['images']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function badImages(): iterable
    {
        yield 'latest tag' => ['mariadb:latest', 'php:8.4.28-fpm', 'is not pinned'];
        yield 'minor only' => ['mariadb:10.11', 'php:8.4.28-fpm', 'is not pinned'];
        yield 'no tag' => ['mariadb', 'php:8.4.28-fpm', 'is not pinned'];
        yield 'not in guardrails' => ['mariadb:10.11.19', 'php:8.4.28-fpm', 'which guardrails.json does not list'];
        yield 'Dockerfile differs' => ['mariadb:10.11.20', 'php:8.4.27-fpm', 'docker/php/Dockerfile uses php:8.4.27-fpm'];
    }

    #[DataProvider('badImages')]
    #[Requirement('NFR-MNT-008')]
    public function test_unpinned_or_unlisted_images_fail(string $db, string $php, string $message): void
    {
        $result = $this->gates([
            'compose.yaml' => "services:\n  db:\n    image: {$db}\n",
            'docker/php/Dockerfile' => "FROM {$php}\n",
        ])->images();

        self::assertFails($result, $message);
    }

    #[Requirement('NFR-MNT-008')]
    public function test_exact_dependency_versions_pass(): void
    {
        $result = $this->gates([
            'composer.json' => '{"require": {"php": "~8.4.0", "ext-intl": "*", "laravel/framework": "v13.45.0"}, "require-dev": {"a/b": "1.2.3-beta.1"}}',
            'package.json' => '{"dependencies": {"x": "1.0.0"}, "devDependencies": {"y": "npm:@scope/y@2.3.4"}}',
            'composer.lock' => '{}',
            'package-lock.json' => '{}',
        ])->pins();

        self::assertTrue($result->passed(), $result->render());
        self::assertSame(4, $result->metrics()['declared dependencies']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function looseVersions(): iterable
    {
        yield 'caret in composer' => ['{"require": {"a/b": "^1.2"}}', '{}', "composer.json require.a/b is '^1.2'"];
        yield 'wildcard in composer dev' => ['{"require-dev": {"a/b": "1.*"}}', '{}', 'require-dev.a/b'];
        yield 'tilde in npm' => ['{}', '{"dependencies": {"x": "~1.0.0"}}', "package.json dependencies.x is '~1.0.0'"];
        yield 'range in npm dev' => ['{}', '{"devDependencies": {"x": ">=1"}}', 'devDependencies.x'];
        yield 'latest in npm optional' => ['{}', '{"optionalDependencies": {"x": "latest"}}', 'optionalDependencies.x'];
    }

    #[DataProvider('looseVersions')]
    #[Requirement('NFR-MNT-008')]
    public function test_version_ranges_fail(string $composer, string $package, string $message): void
    {
        $result = $this->gates(['composer.json' => $composer, 'package.json' => $package, 'composer.lock' => '{}', 'package-lock.json' => '{}'])->pins();

        self::assertFails($result, $message);
    }

    #[Requirement('NFR-MNT-008')]
    public function test_a_missing_lock_file_fails(): void
    {
        self::assertFails($this->gates(['composer.json' => '{}', 'package.json' => '{}', 'composer.lock' => '{}'])->pins(), 'package-lock.json is missing.');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function suppressions(): iterable
    {
        yield 'identifier and reason' => ['// @phpstan-ignore argument.type (the framework stub is too wide)', true];
        yield 'two identifiers and reason' => ['// @phpstan-ignore argument.type, return.type (stub)', true];
        yield 'no reason' => ['// @phpstan-ignore argument.type', false];
        yield 'no identifier' => ['// @phpstan-ignore (because)', false];
        yield 'ignore-line' => ['// @phpstan-ignore-line', false];
        yield 'ignore-next-line with identifier' => ['// @phpstan-ignore-next-line argument.type (reason)', false];
    }

    #[DataProvider('suppressions')]
    #[Requirement('NFR-MNT-012')]
    public function test_suppressions_need_identifier_and_reason(string $comment, bool $passes): void
    {
        $result = $this->gates(['app/Example.php' => "<?php\n\n{$comment}\n\$x = 1;\n"])->suppressions();

        self::assertSame($passes, $result->passed(), $result->render());
        self::assertSame(1, $result->metrics()['suppressions']);
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function styles(): iterable
    {
        yield 'token classes' => ['<div class="bg-background text-foreground p-4 ring-3"></div>', null];
        yield 'token calc' => ['<div class="w-[calc(var(--sidebar-width)-1rem)]"></div>', null];
        yield 'data attribute variant' => ['<div class="data-[state=open]:bg-accent"></div>', null];
        yield 'hex literal' => ['<div style="color: #ff0000"></div>', 'colour literal'];
        yield 'oklch literal' => ['<style>.x { color: oklch(0.5 0.1 20); }</style>', 'colour literal'];
        yield 'arbitrary length' => ['<div class="p-[13px]"></div>', 'arbitrary Tailwind value'];
        yield 'arbitrary colour' => ['<div class="bg-[#123456]"></div>', 'arbitrary Tailwind value'];
        yield 'palette colour' => ['<div class="text-red-600"></div>', 'palette colour'];
        yield 'palette colour with variant and opacity' => ['<div class="dark:bg-slate-900/50"></div>', 'palette colour'];
    }

    #[DataProvider('styles')]
    #[Requirement('NFR-MNT-012')]
    public function test_only_design_tokens_are_used(string $markup, ?string $message): void
    {
        $result = $this->gates([
            'resources/css/tokens.css' => ':root { --background: oklch(1 0 0); }',
            'resources/js/pages/Page.svelte' => $markup,
        ])->tokens();

        if ($message === null) {
            self::assertTrue($result->passed(), $result->render());
        } else {
            self::assertFails($result, $message);
        }
    }

    #[Requirement('NFR-MNT-012')]
    public function test_status_colours_are_used_only_in_the_status_badge(): void
    {
        $gates = $this->gates([
            'resources/js/components/ui/status-badge/StatusBadge.svelte' => '<span class="bg-status-info"></span>',
            'resources/js/pages/Page.svelte' => '<span class="text-status-danger"></span>',
        ]);

        self::assertFails($gates->statusColours(), 'resources/js/pages/Page.svelte:1: status colour text-status-danger outside StatusBadge.');
    }

    #[Requirement('NFR-A11Y-009')]
    #[Requirement('FR-LST-017')]
    public function test_value_colours_reach_their_contrast_and_are_used_only_in_the_value_marker(): void
    {
        $tokens = static fn (string $light, string $dark): string => ":root {\n    --background: oklch(1 0 0);\n    --card: oklch(0.98 0 0);\n    --value-1: {$light};\n}\n\n.dark {\n    --background: oklch(0.145 0 0);\n    --card: oklch(0.2 0 0);\n    --value-1: {$dark};\n}\n";
        $passing = $this->gates([
            'resources/css/tokens.css' => $tokens('oklch(0.55 0.17 255)', 'oklch(0.72 0.14 255)'),
            'resources/js/components/ui/value-marker/ValueMarker.svelte' => '<span class="bg-value-1"></span>',
            'resources/js/pages/Page.svelte' => '<span class="text-value"></span>',
        ])->valueColours();
        self::assertTrue($passing->passed(), $passing->render());
        self::assertStringContainsString('pairs checked: 4', $passing->render());

        $failing = $this->gates([
            'resources/css/tokens.css' => $tokens('oklch(0.9 0.05 255)', 'oklch(0.3 0.05 255)'),
            'resources/js/pages/Page.svelte' => "<span class=\"bg-value-none\"></span>\n<span class=\"border-value-3\"></span>",
        ])->valueColours();
        self::assertFails($failing, 'light theme: --value-1 against --background is');
        self::assertFails($failing, 'light theme: --value-1 against --card is');
        self::assertFails($failing, 'dark theme: --value-1 against --card is');
        self::assertFails($failing, 'resources/js/pages/Page.svelte:1: value colour bg-value-none outside ValueMarker.');
        self::assertFails($failing, 'resources/js/pages/Page.svelte:2: value colour border-value-3 outside ValueMarker.');
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function clientCalls(): iterable
    {
        yield 'Inertia router' => ['resources/js/pages/A.svelte', "router.visit('/x');", true];
        yield 'fetch' => ['resources/js/pages/A.svelte', "fetch('/api/x');", false];
        yield 'axios' => ['resources/js/lib/a.ts', "import axios from 'axios';", false];
        yield 'XMLHttpRequest' => ['resources/js/lib/a.ts', 'new XMLHttpRequest();', false];
        yield 'EventSource' => ['resources/js/lib/a.ts', "new EventSource('/s');", false];
        yield 'useHttp' => ['resources/js/lib/a.ts', 'const http = useHttp();', false];
        yield 'useHttp in an excluded file' => ['resources/js/lib/allowed.ts', 'const http = useHttp();', true];
        yield 'fetch in a test' => ['resources/js/lib/a.test.ts', "fetch('/x');", true];
        yield 'generated routes' => ['resources/js/routes/index.ts', "fetch('/x');", true];
    }

    #[DataProvider('clientCalls')]
    #[Requirement('NFR-MNT-004')]
    public function test_the_staff_interface_has_no_json_api(string $file, string $code, bool $passes): void
    {
        $result = $this->gates([$file => $code])->staffApi();

        self::assertSame($passes, $result->passed(), $result->render());
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function files(): iterable
    {
        $value = 'hunter2'.'hunter2';
        yield 'empty environment value' => ['.env.example', "DB_PASSWORD=\n", true];
        yield 'harmless setting' => ['.env.example', "MAIL_MAILER=smtp\n", true];
        yield 'variable reference' => ['compose.yaml', "      MARIADB_PASSWORD: \${DB_PASSWORD}\n", true];
        yield 'password value' => ['.env.example', "DB_PASSWORD={$value}\n", false];
        yield 'application key' => ['config/x.php', 'APP_KEY=base64:'.str_repeat('Ab1', 12)."\n", false];
        yield 'private key' => ['deploy.pem', '-----BEGIN '.'OPENSSH PRIVATE KEY-----'."\n", false];
        yield 'GitHub token' => ['ci.sh', 'X=gh'.'p_'.str_repeat('a1B2', 9)."\n", false];
        yield 'AWS key' => ['ci.sh', 'key AK'.'IA'.str_repeat('A1', 8)."\n", false];
        yield 'gate fixture' => ['tests/Gates/fixtures/x.env', "DB_PASSWORD={$value}\n", true];
    }

    #[DataProvider('files')]
    #[Requirement('NFR-SEC-040')]
    public function test_no_secret_is_tracked(string $file, string $content, bool $passes): void
    {
        $result = $this->gates([$file => $content], git: true)->secrets();

        self::assertSame($passes, $result->passed(), $result->render());
    }

    #[Requirement('NFR-SEC-040')]
    public function test_a_tracked_environment_file_fails(): void
    {
        self::assertFails($this->gates(['.env' => "APP_ENV=local\n"], git: true)->secrets(), '.env is tracked');
    }

    #[Requirement('NFR-MNT-005')]
    public function test_every_ui_component_needs_a_test_with_axe(): void
    {
        $result = $this->gates([
            'resources/js/components/ui/button/Button.svelte' => '',
            'resources/js/components/ui/button/button.test.ts' => 'await expectNoAxeViolations(container);',
            'resources/js/components/ui/card/Card.svelte' => '',
            'resources/js/components/ui/badge/Badge.svelte' => '',
            'resources/js/components/ui/badge/badge.test.ts' => 'render(Badge);',
        ])->uiTests();

        self::assertSame([
            'components/ui/badge: the test does not run axe (expectNoAxeViolations).',
            'components/ui/card has no *.test.ts.',
        ], $result->violations());
        self::assertSame(3, $result->metrics()['ui components']);
    }

    private const string NPM_LOCK = '{"packages": {"": {"name": "app"}, "node_modules/old": {"version": "1.2.3", "deprecated": "Use new instead."}, "node_modules/a/node_modules/@s/pkg": {"version": "2.0.0", "deprecated": "Gone."}, "node_modules/fine": {"version": "1.0.0"}}}';

    private function deprecations(string $npm, string $composer, ?string $accepted): Result
    {
        $files = ['package-lock.json' => $npm, 'composer.lock' => $composer];
        if ($accepted !== null) {
            $files['deprecations.json'] = $accepted;
        }

        return $this->gates($files)->deprecations();
    }

    #[Requirement('NFR-MNT-008')]
    public function test_clean_locks_pass(): void
    {
        $result = $this->deprecations('{"packages": {"": {}, "node_modules/x": {"version": "1.0.0"}}}', '{"packages": [{"name": "a/b", "abandoned": false}], "packages-dev": [{"name": "c/d"}]}', null);

        self::assertTrue($result->passed(), $result->render());
        self::assertSame(0, $result->metrics()['deprecated or abandoned']);
    }

    #[Requirement('NFR-MNT-008')]
    public function test_deprecated_npm_packages_fail_with_their_notice(): void
    {
        $result = $this->deprecations(self::NPM_LOCK, '{}', null);

        self::assertFails($result, 'npm:old@1.2.3 is deprecated: Use new instead.');
        self::assertFails($result, 'npm:@s/pkg@2.0.0 is deprecated: Gone.');
        self::assertCount(2, $result->violations());
    }

    #[Requirement('NFR-MNT-008')]
    public function test_abandoned_composer_packages_fail(): void
    {
        $lock = '{"packages": [{"name": "a/b", "abandoned": "c/d"}], "packages-dev": [{"name": "e/f", "abandoned": true}]}';
        $result = $this->deprecations('{}', $lock, null);

        self::assertFails($result, 'composer:a/b is deprecated: abandoned, use c/d instead');
        self::assertFails($result, 'composer:e/f is deprecated: abandoned, no replacement named');
    }

    #[Requirement('NFR-MNT-008')]
    public function test_accepted_entries_pass_and_are_counted(): void
    {
        $accepted = '{"accepted": [{"package": "npm:old@1.2.3", "reason": "No replacement yet", "decision": "ADR-0075"}, {"package": "npm:@s/pkg@2.0.0", "reason": "r", "decision": "ADR-0075"}]}';
        $result = $this->deprecations(self::NPM_LOCK, '{}', $accepted);

        self::assertTrue($result->passed(), $result->render());
        self::assertSame(2, $result->metrics()['accepted']);
    }

    #[Requirement('NFR-MNT-008')]
    public function test_an_accepted_entry_for_another_version_still_fails(): void
    {
        $accepted = '{"accepted": [{"package": "npm:old@1.2.2", "reason": "r", "decision": "ADR-0075"}]}';
        $result = $this->deprecations('{"packages": {"node_modules/old": {"version": "1.2.3", "deprecated": "x"}}}', '{}', $accepted);

        self::assertFails($result, 'npm:old@1.2.3 is deprecated');
        self::assertFails($result, 'npm:old@1.2.2 is no longer deprecated; remove the entry.');
    }

    /** @return iterable<string, array{string}> */
    public static function incompleteEntries(): iterable
    {
        yield 'no package' => ['{"accepted": [{"reason": "r", "decision": "ADR-0075"}]}'];
        yield 'no reason' => ['{"accepted": [{"package": "npm:x@1", "decision": "ADR-0075"}]}'];
        yield 'blank reason' => ['{"accepted": [{"package": "npm:x@1", "reason": "  ", "decision": "ADR-0075"}]}'];
        yield 'no decision' => ['{"accepted": [{"package": "npm:x@1", "reason": "r"}]}'];
        yield 'malformed decision' => ['{"accepted": [{"package": "npm:x@1", "reason": "r", "decision": "75"}]}'];
    }

    #[DataProvider('incompleteEntries')]
    #[Requirement('NFR-MNT-008')]
    public function test_an_entry_needs_package_reason_and_decision(string $accepted): void
    {
        self::assertFails($this->deprecations('{}', '{}', $accepted), 'every entry needs package, reason and decision');
    }
}
