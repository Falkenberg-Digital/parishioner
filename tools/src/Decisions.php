<?php

declare(strict_types=1);

namespace Tooling;

/**
 * D3: decisions are referenced by identifier only, every referenced decision exists in the pinned
 * catalog with status proposed or accepted, and a change to a protected file carries a
 * `Decision:` trailer naming one.
 */
final class Decisions
{
    /** Files whose change needs a Decision: trailer (guardrails D3). Lock files are exempt. */
    public const array PROTECTED = ['composer.json', 'package.json', 'modules.json', 'guardrails.json', 'scope.json', 'tools/src/Modules.php', 'docs/interfaces/surface.json'];

    public const array PROTECTED_PREFIXES = ['app/Adapters/Mcp/', 'app/Adapters/Interfaces/'];

    /** @param array<string, string> $catalogDecisions id => status */
    public function __construct(private readonly string $root, private readonly array $catalogDecisions) {}

    /** @param list<string> $files */
    public function references(array $files): Result
    {
        $result = new Result('D3 referenced decisions exist and are in force');
        $ids = [];
        foreach ($files as $file) {
            // Gate self-tests use made-up decision ids on purpose.
            if (preg_match('#^(vendor|node_modules|\.catalog|tests/Gates)/#', $file) === 1 || ! is_file($this->root.'/'.$file)) {
                continue;
            }
            preg_match_all('/\bADR-\d{4}\b/', Files::read($this->root, $file), $m);
            foreach ($m[0] as $id) {
                $ids[$id][] = $file;
            }
        }
        ksort($ids);
        foreach ($ids as $id => $where) {
            $status = $this->catalogDecisions[$id] ?? null;
            $first = $where[0];
            if ($status === null) {
                $result->fail("{$id} (in {$first}) does not exist in the pinned catalog.");
            } elseif (! in_array($status, ['proposed', 'accepted'], true)) {
                $result->fail("{$id} (in {$first}) is {$status}; refer to the decision that replaced it.");
            }
        }

        return $result->metric('decisions referenced', count($ids));
    }

    /** @param list<string> $changedFiles */
    public function trailer(array $changedFiles, string $commitMessages): Result
    {
        $result = new Result('D3 protected files change with a Decision: trailer');
        $protected = array_values(array_filter($changedFiles, static function (string $file): bool {
            if (in_array($file, self::PROTECTED, true)) {
                return true;
            }
            foreach (self::PROTECTED_PREFIXES as $prefix) {
                if (str_starts_with($file, $prefix)) {
                    return true;
                }
            }

            return false;
        }));
        $result->metric('protected files changed', count($protected));
        if ($protected === []) {
            return $result;
        }

        preg_match_all('/^Decision:\s*(ADR-\d{4})\s*$/m', $commitMessages, $m);
        $named = array_values(array_filter($m[1], fn (string $id): bool => in_array($this->catalogDecisions[$id] ?? '', ['proposed', 'accepted'], true)));
        if ($named === []) {
            $result->fail('Changed '.implode(', ', $protected).' without a commit trailer `Decision: ADR-NNNN` naming a proposed or accepted decision.');
        }

        return $result;
    }
}
