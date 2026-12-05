<?php

declare(strict_types=1);

namespace Tooling;

use SimpleXMLElement;

/**
 * Line coverage per layer, each layer measured only from the test kinds meant to cover it
 * (guardrails gate 3, "Coverage metadata"). Reads Clover reports.
 */
final class Coverage
{
    /** Layer => [path regex, report names that may count]. */
    public const array LAYERS = [
        'Domain' => ['#^app/Modules/[^/]+/Domain/#', ['phpunit-fast']],
        'Application' => ['#^app/Modules/[^/]+/Application/#', ['phpunit-fast', 'phpunit-integration']],
        'Infrastructure' => ['#^app/Modules/[^/]+/Infrastructure/#', ['phpunit-integration']],
        'Adapters' => ['#^app/Adapters/#', ['phpunit-adapter']],
        'Platform' => ['#^app/Platform/#', ['phpunit-fast', 'phpunit-integration']],
        'lib' => ['#^resources/js/lib/#', ['vitest']],
        'components' => ['#^resources/js/components/#', ['vitest']],
    ];

    /** @var array<string, array<string, array<int, bool>>> report => file => line => covered */
    private array $reports = [];

    /** @param list<string> $excluded files that no layer counts, from exclusions.coverage in guardrails.json */
    public function __construct(private readonly string $root, private readonly array $excluded = []) {}

    public function load(string $report, string $cloverFile): void
    {
        $xml = is_file($cloverFile) ? simplexml_load_file($cloverFile) : false;
        if (! $xml instanceof SimpleXMLElement) {
            return;
        }
        $files = $xml->xpath('//file');
        foreach (is_array($files) ? $files : [] as $file) {
            $path = (string) ($file['path'] ?? $file['name']);
            $relative = str_starts_with($path, $this->root.'/') ? substr($path, strlen($this->root) + 1) : (string) preg_replace('#^(/var/www/html|/app)/#', '', $path);
            foreach ($file->line as $line) {
                if ((string) $line['type'] !== 'stmt') {
                    continue;
                }
                $number = (int) $line['num'];
                $covered = (int) $line['count'] > 0;
                $this->reports[$report][$relative][$number] = ($this->reports[$report][$relative][$number] ?? false) || $covered;
            }
        }
    }

    /** @param array<string, float> $thresholds coverage.<Layer> => percent */
    public function check(array $thresholds): Result
    {
        $result = new Result('Line coverage per layer');
        foreach (self::LAYERS as $layer => [$pattern, $sources]) {
            $lines = [];
            foreach ($sources as $source) {
                foreach ($this->reports[$source] ?? [] as $file => $fileLines) {
                    if (preg_match($pattern, $file) !== 1 || in_array($file, $this->excluded, true)) {
                        continue;
                    }
                    foreach ($fileLines as $n => $covered) {
                        $lines[$file.':'.$n] = ($lines[$file.':'.$n] ?? false) || $covered;
                    }
                }
            }
            $total = count($lines);
            $threshold = $thresholds['coverage.'.$layer] ?? 0.0;
            if ($total === 0) {
                $result->metric($layer, "no code yet (threshold {$threshold} %)");

                continue;
            }
            $percent = count(array_filter($lines)) * 100 / $total;
            $result->metric($layer, sprintf('%.1f %% of %d lines (threshold %s %%)', $percent, $total, (string) $threshold));
            if ($percent < $threshold) {
                $result->fail(sprintf('%s line coverage %.1f %% is below %s %%.', $layer, $percent, (string) $threshold));
            }
        }

        return $result;
    }
}
