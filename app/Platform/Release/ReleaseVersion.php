<?php

declare(strict_types=1);

namespace App\Platform\Release;

/**
 * The version of the running release, written into the file VERSION at the root of every release
 * by bin/release-build from the release tags (ADR-0107 item 3): `1.0` on a tagged commit,
 * `1.0+4.a1b2c3d` four commits after it. A checkout that is not a release reports `development`.
 */
final readonly class ReleaseVersion
{
    public const string DEVELOPMENT = 'development';

    private const string PATTERN = '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(\.(0|[1-9][0-9]*))?(\+[0-9]+\.[0-9a-f]{7,40})?$/';

    public function __construct(private string $root) {}

    public function current(): string
    {
        $file = $this->root.'/VERSION';
        if (! is_file($file)) {
            return self::DEVELOPMENT;
        }
        $version = trim((string) file_get_contents($file));

        return preg_match(self::PATTERN, $version) === 1 ? $version : self::DEVELOPMENT;
    }
}
