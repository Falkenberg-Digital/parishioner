<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tooling\Audit;
use Tooling\Decisions;
use Tooling\DomainModel;
use Tooling\Files;
use Tooling\Json;
use Tooling\Ratchet;
use Tooling\Result;

/** Decision references (D3), the threshold ratchet, the domain model check (D2) and the dependency audit. */
#[CoversClass(Decisions::class)]
#[CoversClass(Ratchet::class)]
#[CoversClass(DomainModel::class)]
#[CoversClass(Audit::class)]
#[CoversClass(Files::class)]
#[CoversClass(Json::class)]
#[CoversClass(Result::class)]
final class RecordsTest extends TestCase
{
    use TemporaryProject;

    private const array CATALOG = ['ADR-0007' => 'accepted', 'ADR-0008' => 'superseded', 'ADR-0016' => 'accepted', 'ADR-0017' => 'proposed', 'ADR-0018' => 'rejected'];

    /** @return iterable<string, array{string, ?string}> */
    public static function references(): iterable
    {
        yield 'accepted decision' => ['// Decision: ADR-0016', null];
        yield 'proposed decision' => ['// see ADR-0017', null];
        yield 'unknown decision' => ['// see ADR-0099', 'ADR-0099 (in app/X.php) does not exist in the pinned catalog.'];
        yield 'superseded decision' => ['// see ADR-0008', 'ADR-0008 (in app/X.php) is superseded'];
        yield 'rejected decision' => ['// see ADR-0018', 'is rejected'];
    }

    #[DataProvider('references')]
    #[Requirement('NFR-MNT-017')]
    public function test_referenced_decisions_exist_and_are_in_force(string $line, ?string $message): void
    {
        $root = $this->project(['app/X.php' => "<?php\n{$line}\n", 'tests/Gates/fixtures/y.php' => '// ADR-0098']);

        $result = (new Decisions($root, self::CATALOG))->references(['app/X.php', 'tests/Gates/fixtures/y.php', 'missing.php']);

        self::assertSame($message === null ? [] : [$message], array_map(static fn (string $v): string => $message !== null && str_contains($v, $message) ? $message : $v, $result->violations()));
        self::assertSame(1, $result->metrics()['decisions referenced']);
    }

    /** @return iterable<string, array{list<string>, string, bool}> */
    public static function trailers(): iterable
    {
        yield 'no protected file' => [['app/X.php'], '', true];
        yield 'protected file with trailer' => [['composer.json'], "Pin versions\n\nDecision: ADR-0016\n", true];
        yield 'protected file without trailer' => [['guardrails.json'], 'Loosen a threshold', false];
        yield 'trailer names an unknown decision' => [['modules.json'], "x\n\nDecision: ADR-0099\n", false];
        yield 'trailer names a superseded decision' => [['scope.json'], "x\n\nDecision: ADR-0008\n", false];
        yield 'MCP adapter is protected' => [['app/Adapters/Mcp/Tool.php'], 'Add a tool', false];
        yield 'lock file is not protected' => [['composer.lock'], '', true];
    }

    /** @param list<string> $files */
    #[DataProvider('trailers')]
    #[Requirement('NFR-MNT-013')]
    public function test_protected_files_change_with_a_decision_trailer(array $files, string $messages, bool $passes): void
    {
        $result = (new Decisions('/nonexistent', self::CATALOG))->trailer($files, $messages);

        self::assertSame($passes, $result->passed(), $result->render());
    }

    /**
     * @param  array<string, array<string, mixed>>  $thresholds
     * @param  array<string, list<array<string, string>>>  $exclusions
     * @return array<string, mixed>
     */
    private static function guardrails(array $thresholds, array $exclusions = []): array
    {
        return ['thresholds' => $thresholds, 'exclusions' => $exclusions];
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>, bool}> */
    public static function ratchets(): iterable
    {
        $base = ['coverage.Domain' => ['value' => 95, 'decision' => 'ADR-0007'], 'timeout' => ['value' => 10, 'decision' => 'ADR-0007', 'lowerIsStricter' => true]];
        yield 'unchanged' => [self::guardrails($base), self::guardrails($base), true];
        yield 'tightened' => [self::guardrails($base), self::guardrails(['coverage.Domain' => ['value' => 97, 'decision' => 'ADR-0007'], 'timeout' => ['value' => 5, 'decision' => 'ADR-0007', 'lowerIsStricter' => true]]), true];
        yield 'loosened without decision' => [self::guardrails($base), self::guardrails([...$base, 'coverage.Domain' => ['value' => 90, 'decision' => 'ADR-0007']]), false];
        yield 'loosened with a newer decision' => [self::guardrails($base), self::guardrails([...$base, 'coverage.Domain' => ['value' => 90, 'decision' => 'ADR-0016']]), true];
        yield 'loosened naming a superseded decision' => [self::guardrails($base), self::guardrails([...$base, 'coverage.Domain' => ['value' => 90, 'decision' => 'ADR-0008']]), false];
        yield 'lower-is-stricter loosened' => [self::guardrails($base), self::guardrails([...$base, 'timeout' => ['value' => 20, 'decision' => 'ADR-0007', 'lowerIsStricter' => true]]), false];
        yield 'threshold removed' => [self::guardrails($base), self::guardrails(['coverage.Domain' => $base['coverage.Domain']]), false];
        yield 'exclusion added with reason and decision' => [self::guardrails($base), self::guardrails($base, ['coverage' => [['file' => 'a', 'reason' => 'r', 'decision' => 'ADR-0016']]]), true];
        yield 'exclusion added without reason' => [self::guardrails($base), self::guardrails($base, ['coverage' => [['file' => 'a', 'decision' => 'ADR-0016']]]), false];
        yield 'exclusion added with an old decision' => [self::guardrails($base), self::guardrails($base, ['coverage' => [['file' => 'a', 'reason' => 'r', 'decision' => 'ADR-0007']]]), false];
        yield 'existing exclusion kept' => [self::guardrails($base, ['coverage' => [['file' => 'a']]]), self::guardrails($base, ['coverage' => [['file' => 'a']]]), true];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $head
     */
    #[DataProvider('ratchets')]
    #[Requirement('NFR-MNT-016')]
    public function test_thresholds_only_tighten(array $base, array $head, bool $passes): void
    {
        $result = (new Ratchet(self::CATALOG))->compare($base, $head);

        self::assertSame($passes, $result->passed(), $result->render());
    }

    /** @return iterable<string, array{string, array<string, string>, ?string}> */
    public static function enumerations(): iterable
    {
        $enum = static fn (string $cases): string => "<?php\n#[CatalogEnumeration('BookingStatus')]\nenum BookingStatus: string\n{\n{$cases}}\n";
        yield 'same values in the same order' => [$enum("    case Planned = 'planned';\n    case Confirmed = 'confirmed';\n"), [], null];
        yield 'value missing' => [$enum("    case Planned = 'planned';\n"), [], "values [planned] differ from the catalog's 'BookingStatus' [planned, confirmed]"];
        yield 'order differs' => [$enum("    case Confirmed = 'confirmed';\n    case Planned = 'planned';\n"), [], 'differ from the catalog'];
        yield 'difference allowed by scope.json' => [$enum("    case Planned = 'planned';\n"), ['BookingStatus' => 'ADR-0016'], null];
        yield 'unknown enumeration' => [str_replace('BookingStatus', 'Ghost', $enum('')), [], "catalog enumeration 'Ghost' does not exist"];
        yield 'enum without attribute is ignored' => ["<?php\nenum Other: string { case A = 'a'; }\n", [], null];
    }

    /** @param array<string, string> $allowed */
    #[DataProvider('enumerations')]
    #[Requirement('NFR-MNT-014')]
    public function test_enumerations_match_the_catalog(string $php, array $allowed, ?string $message): void
    {
        $result = (new DomainModel(['BookingStatus' => ['planned', 'confirmed']], $allowed))->check(['app/E.php' => $php, 'app/Plain.php' => '<?php class Plain {}']);

        if ($message === null) {
            self::assertTrue($result->passed(), $result->render());
        } else {
            self::assertStringContainsString($message, implode("\n", $result->violations()));
        }
    }

    /** @return iterable<string, array{string, string, int, list<string>}> */
    public static function audits(): iterable
    {
        yield 'no advisories' => ['{"advisories": []}', '{"vulnerabilities": {}}', 3, []];
        yield 'empty reports' => ['', '', 3, []];
        yield 'moderate below high' => ['{"advisories": {"a/b": [{"severity": "medium", "advisoryId": "X"}]}}', '{"vulnerabilities": {"x": {"severity": "moderate"}}}', 3, []];
        yield 'high composer advisory' => ['{"advisories": {"a/b": [{"severity": "high", "advisoryId": "PKSA-1"}]}}', '{}', 3, ['composer: a/b PKSA-1 (high)']];
        yield 'critical npm advisory' => ['{}', '{"vulnerabilities": {"x": {"severity": "critical"}}}', 3, ['npm: x (critical)']];
        yield 'unknown severity counts as high' => ['{"advisories": {"a/b": [{"cve": "CVE-1"}]}}', '{}', 3, ['composer: a/b CVE-1 (high)']];
        yield 'stricter setting' => ['{}', '{"vulnerabilities": {"x": {"severity": "low"}}}', 1, ['npm: x (low)']];
    }

    /** @param list<string> $violations */
    #[DataProvider('audits')]
    #[Requirement('NFR-SEC-041')]
    public function test_the_audit_fails_from_the_configured_severity(string $composer, string $npm, int $failAt, array $violations): void
    {
        self::assertSame($violations, (new Audit($failAt))->check($composer, $npm)->violations());
    }

    /** @return iterable<string, array{?list<string>, bool}> */
    public static function auditScopes(): iterable
    {
        yield 'no base: main, nightly, release' => [null, true];
        yield 'composer lock changed' => [['app/X.php', 'composer.lock'], true];
        yield 'npm lock changed' => [['package-lock.json'], true];
        yield 'no lock file changed' => [['app/X.php', 'composer.json'], false];
        yield 'nothing changed' => [[], false];
    }

    /** @param ?list<string> $changed */
    #[DataProvider('auditScopes')]
    #[Requirement('NFR-SEC-041')]
    public function test_a_pull_request_audits_when_it_changes_a_lock_file(?array $changed, bool $runs): void
    {
        self::assertSame($runs, Audit::runs($changed));
    }
}
