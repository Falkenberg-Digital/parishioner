<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tooling\Json;
use Tooling\Modules;
use Tooling\Result;

#[CoversClass(Modules::class)]
#[CoversClass(Result::class)]
#[CoversClass(Json::class)]
final class ModulesTest extends TestCase
{
    use TemporaryProject;

    /** @param array<string, list<string>> $uses */
    private static function modules(array $uses, array $optional = []): Modules
    {
        $flags = [];
        foreach (array_keys($uses) as $name) {
            $flags[$name] = ['readOnly' => false, 'optional' => in_array($name, $optional, true)];
        }

        return new Modules($uses, $flags, ['Http'], ['App\\Http\\'], 'ADR-0014');
    }

    #[Requirement('NFR-MNT-001')]
    public function test_the_committed_module_graph_passes(): void
    {
        $modules = Modules::load(dirname(__DIR__, 2).'/modules.json');

        self::assertTrue($modules->check()->passed(), $modules->check()->render());
        self::assertCount(8, $modules->uses);
    }

    /** @return iterable<string, array{array<string, list<string>>, list<string>, string}> */
    public static function brokenGraphs(): iterable
    {
        yield 'unknown module' => [['A' => ['Ghost']], [], "A uses unknown module 'Ghost'."];
        yield 'self reference' => [['A' => ['A']], [], 'A lists itself.'];
        yield 'dependency on an optional module' => [['A' => [], 'B' => ['A']], ['A'], "B uses optional module 'A'"];
        yield 'two-module cycle' => [['A' => ['B'], 'B' => ['A']], [], 'Dependency cycle: A -> B -> A'];
        yield 'three-module cycle' => [['A' => ['B'], 'B' => ['C'], 'C' => ['A']], [], 'Dependency cycle: A -> B -> C -> A'];
        yield 'bad module name' => [['lower_case' => []], [], "Module name 'lower_case' must be one StudlyCase word."];
    }

    /**
     * @param  array<string, list<string>>  $uses
     * @param  list<string>  $optional
     */
    #[DataProvider('brokenGraphs')]
    #[Requirement('NFR-MNT-002')]
    public function test_a_broken_module_graph_fails(array $uses, array $optional, string $message): void
    {
        $result = self::modules($uses, $optional)->check();

        self::assertFalse($result->passed());
        self::assertStringContainsString($message, implode("\n", $result->violations()));
    }

    #[Requirement('NFR-MNT-002')]
    public function test_modules_are_ordered_after_their_dependencies(): void
    {
        $modules = self::modules(['C' => ['B', 'A'], 'B' => ['A'], 'A' => []]);

        self::assertSame(['A', 'B', 'C'], $modules->order());
        self::assertNull($modules->findCycle());
    }

    #[Requirement('NFR-MNT-002')]
    public function test_a_cyclic_graph_still_lists_every_module(): void
    {
        $modules = self::modules(['A' => ['B'], 'B' => ['A'], 'C' => []]);

        self::assertEqualsCanonicalizing(['A', 'B', 'C'], $modules->order());
    }

    #[Requirement('NFR-MNT-001')]
    public function test_the_deptrac_rules_follow_the_graph(): void
    {
        $yaml = self::modules(['A' => [], 'B' => ['A']])->deptracYaml();

        self::assertStringContainsString("    BContracts:\n      - Platform\n      - AContracts\n      - Vendor", $yaml);
        self::assertStringContainsString("    ADomain:\n      - Platform\n      - Vendor", $yaml);
        self::assertStringNotContainsString("ADomain:\n      - Platform\n      - Framework", $yaml);
        self::assertStringContainsString("    AdapterHttp:\n      - AContracts\n      - BContracts", $yaml);
        self::assertMatchesRegularExpression('/BInfrastructure:\n(      - \w+\n)*      - FrameworkIo/', $yaml);
        self::assertDoesNotMatchRegularExpression('/BApplication:\n(      - \w+\n)*      - FrameworkIo/', $yaml);
        self::assertStringContainsString("value: '^(App\\\\Http\\\\).*'", $yaml);
    }

    #[Requirement('NFR-MNT-001')]
    public function test_the_module_table_names_every_module(): void
    {
        $markdown = self::modules(['A' => [], 'B' => ['A']])->markdown();

        self::assertStringContainsString('| `B` | A |', $markdown);
        self::assertStringContainsString('B --> A', $markdown);
    }

    #[Requirement('NFR-MNT-002')]
    public function test_modules_json_is_loaded_with_flags_and_shell(): void
    {
        $root = $this->project(['modules.json' => (string) json_encode([
            'decision' => 'ADR-0014',
            'modules' => ['A' => ['uses' => [], 'optional' => true], 'B' => ['uses' => [], 'readOnly' => true]],
            'adapters' => ['Http'],
            'shell' => ['namespaces' => ['App\\Http\\']],
        ])]);

        $modules = Modules::load($root.'/modules.json');

        self::assertTrue($modules->flags['A']['optional']);
        self::assertTrue($modules->flags['B']['readOnly']);
        self::assertSame(['App\\Http\\'], $modules->shell);
    }
}
