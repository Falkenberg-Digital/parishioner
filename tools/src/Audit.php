<?php

declare(strict_types=1);

namespace Tooling;

/**
 * NFR-SEC-041: the build fails when a dependency has a known vulnerability at or above the
 * agreed severity. Reads the JSON reports of `composer audit` and `npm audit`.
 */
final class Audit
{
    public const array SEVERITY = ['info' => 0, 'low' => 1, 'moderate' => 2, 'medium' => 2, 'high' => 3, 'critical' => 4];

    public function __construct(private readonly int $failAt) {}

    /** The lock files whose change makes a pull request run the audit (ADR-0087). */
    public const array LOCK_FILES = ['composer.lock', 'package-lock.json'];

    /**
     * Whether the audit runs (ADR-0087): always without a base to compare with (main, the nightly,
     * a release), and on a pull request only when it changes a lock file, because an advisory
     * against unchanged dependencies is not caused by the pull request and is found on main.
     *
     * @param  ?list<string>  $changed  files changed against the base; null without a base
     */
    public static function runs(?array $changed): bool
    {
        return $changed === null || array_intersect(self::LOCK_FILES, $changed) !== [];
    }

    public function check(string $composerJson, string $npmJson): Result
    {
        $result = new Result('NFR-SEC-041 dependency audit');
        $count = 0;

        $composer = $composerJson === '' ? [] : Json::decode($composerJson, 'composer audit report');
        foreach (Json::map($composer, 'advisories') as $package => $advisories) {
            foreach (is_array($advisories) ? $advisories : [] as $advisory) {
                $advisory = is_array($advisory) ? $advisory : [];
                $count++;
                $severity = strtolower(Json::nullableString($advisory, 'severity') ?? 'high');
                if ((self::SEVERITY[$severity] ?? 3) >= $this->failAt) {
                    $result->fail(sprintf('composer: %s %s (%s)', $package, Json::nullableString($advisory, 'advisoryId') ?? Json::nullableString($advisory, 'cve') ?? '', $severity));
                }
            }
        }

        $npm = $npmJson === '' ? [] : Json::decode($npmJson, 'npm audit report');
        foreach (Json::map($npm, 'vulnerabilities') as $package => $vulnerability) {
            $vulnerability = is_array($vulnerability) ? $vulnerability : [];
            $count++;
            $severity = strtolower(Json::nullableString($vulnerability, 'severity') ?? 'high');
            if ((self::SEVERITY[$severity] ?? 3) >= $this->failAt) {
                $result->fail(sprintf('npm: %s (%s)', $package, $severity));
            }
        }

        return $result->metric('advisories found', $count)->metric('fail at severity', self::severityName($this->failAt));
    }

    private static function severityName(int $level): string
    {
        $name = array_search($level, self::SEVERITY, true);

        return is_string($name) ? $name : (string) $level;
    }
}
