<?php

declare(strict_types=1);

namespace App\Platform\Release;

/**
 * The name of the running release, `<UTC time>-<short commit>`, written into the file RELEASE at
 * the root of every release by bin/release-build (ADR-0021 item 2). A checkout that is not a
 * release reports `development`. The health address names it, so a deploy can tell which release
 * a site serves (NFR-OPS-011).
 */
final readonly class ReleaseName
{
    public const string DEVELOPMENT = 'development';

    public function __construct(private string $root) {}

    public function current(): string
    {
        $file = $this->root.'/RELEASE';
        if (! is_file($file)) {
            return self::DEVELOPMENT;
        }
        $name = trim((string) file_get_contents($file));

        return preg_match('/^[0-9]{8}T[0-9]{6}Z-[0-9a-f]{7,40}$/', $name) === 1 ? $name : self::DEVELOPMENT;
    }
}
