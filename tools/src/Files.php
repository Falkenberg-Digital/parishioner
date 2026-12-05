<?php

declare(strict_types=1);

namespace Tooling;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class Files
{
    /**
     * Files under $dirs (relative to $root) whose name matches $pattern, as sorted relative paths.
     *
     * @param  list<string>  $dirs
     * @param  list<string>  $excludePrefixes
     * @return list<string>
     */
    public static function find(string $root, array $dirs, string $pattern, array $excludePrefixes = []): array
    {
        $found = [];
        foreach ($dirs as $dir) {
            $path = $root.'/'.$dir;
            if (is_file($path)) {
                $found[] = $dir;

                continue;
            }
            if (! is_dir($path)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (! $file instanceof SplFileInfo || ! $file->isFile() || preg_match($pattern, $file->getFilename()) !== 1) {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($root) + 1);
                foreach ($excludePrefixes as $prefix) {
                    if (str_starts_with($relative, $prefix)) {
                        continue 2;
                    }
                }
                $found[] = $relative;
            }
        }
        sort($found);

        return array_values(array_unique($found));
    }

    /** @return list<string> glob() without its false. */
    public static function glob(string $pattern, int $flags = 0): array
    {
        $found = glob($pattern, $flags);

        return $found === false ? [] : $found;
    }

    /** An environment variable, or the default when it is unset or empty. */
    public static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    public static function read(string $root, string $relative): string
    {
        return (string) file_get_contents($root.'/'.$relative);
    }
}
