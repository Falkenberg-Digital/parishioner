<?php

declare(strict_types=1);

namespace Tooling;

final class Git
{
    /** @return list<string> */
    public static function trackedFiles(string $root): array
    {
        $out = self::run($root, ['ls-files', '-z', '--cached', '--others', '--exclude-standard']);

        return $out === null ? [] : array_values(array_filter(explode("\0", $out), static fn (string $f): bool => $f !== ''));
    }

    /** Content of $path at $ref, or null when it does not exist there. */
    public static function show(string $root, string $ref, string $path): ?string
    {
        return self::run($root, ['show', "{$ref}:{$path}"]);
    }

    public static function refExists(string $root, string $ref): bool
    {
        return self::run($root, ['rev-parse', '--verify', '--quiet', $ref.'^{commit}']) !== null;
    }

    /** Commit messages of HEAD that are not on $base. */
    public static function messagesSince(string $root, string $base): string
    {
        return self::run($root, ['log', '--format=%B', "{$base}..HEAD"]) ?? '';
    }

    /** @param list<string> $args */
    public static function run(string $root, array $args): ?string
    {
        $command = array_merge(['git', '-c', 'safe.directory=*', '-C', $root], $args);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return null;
        }
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process) === 0 ? $out : null;
    }
}
