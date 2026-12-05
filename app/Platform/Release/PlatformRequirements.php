<?php

declare(strict_types=1);

namespace App\Platform\Release;

use InvalidArgumentException;

/**
 * The PHP minor version and the extensions a release needs, as listed in its PLATFORM.json
 * (ADR-0021 item 5, probe). Kept free of the framework: bin/platform-probe.php loads this file on
 * its own, on the command line and through the web server, before the release is switched.
 */
final readonly class PlatformRequirements
{
    /** @param  list<string>  $extensions */
    private function __construct(public string $php, public array $extensions) {}

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! isset($data['php']) || ! is_string($data['php']) || preg_match('/^\d+\.\d+$/', $data['php']) !== 1) {
            throw new InvalidArgumentException('PLATFORM.json needs "php" as major.minor, for example "8.4".');
        }
        $extensions = $data['extensions'] ?? null;
        if (! is_array($extensions) || ! array_is_list($extensions)) {
            throw new InvalidArgumentException('PLATFORM.json needs "extensions" as a list of names.');
        }
        $names = [];
        foreach ($extensions as $extension) {
            if (! is_string($extension) || $extension === '') {
                throw new InvalidArgumentException('PLATFORM.json lists an extension that is not a name.');
            }
            $names[] = strtolower($extension);
        }
        $names = array_unique($names);
        sort($names);

        return new self($data['php'], $names);
    }

    /**
     * What the running PHP lacks: a different minor version, then each missing extension.
     *
     * @param  list<string>  $loaded  as get_loaded_extensions() returns them
     * @return list<string>
     */
    public function missing(string $phpVersion, array $loaded): array
    {
        $missing = [];
        if (! str_starts_with($phpVersion.'.', $this->php.'.')) {
            $missing[] = "php {$this->php} (running {$phpVersion})";
        }
        $present = array_map(strtolower(...), $loaded);
        foreach ($this->extensions as $extension) {
            if (! in_array($extension, $present, true)) {
                $missing[] = $extension;
            }
        }

        return $missing;
    }
}
