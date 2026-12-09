<?php

declare(strict_types=1);

namespace Tooling;

/**
 * Gate D4, the interface surface (ADR-0105 items 1 to 3): `docs/interfaces/surface.json` against the
 * router and against the file on the base branch, and the fingerprint of a response's shape.
 */
final class Surface
{
    public const string FILE = 'docs/interfaces/surface.json';

    private const array AUTH = ['none', 'token', 'session'];

    /**
     * @param  list<array<string, mixed>>  $routes  `php artisan route:list --json`
     * @param  array<string, mixed>  $surface  the surface file
     * @param  array<string, mixed>|null  $base  the surface file on the base branch, if it has one
     */
    public static function check(array $routes, array $surface, ?array $base): Result
    {
        $result = new Result('D4 interface surface');
        $listed = self::entries($surface, $result);
        $shell = Json::strings($surface, 'staffShell');
        $router = [];
        foreach ($routes as $route) {
            $id = self::identifier($route);
            $router[$id] = $route;
            if (! self::signedIn($route) && ! isset($listed[$id]) && ! in_array($id, $shell, true)) {
                $result->fail(sprintf('%s (%s) needs no session and is not listed in %s.', $id, Json::string($route, 'uri'), self::FILE));
            }
        }
        foreach ($listed as $name => $entry) {
            $route = $router[$name] ?? null;
            if ($route === null) {
                $result->fail(sprintf('%s is listed in %s but the router has no such route.', $name, self::FILE));
            } elseif (Json::string($route, 'uri') !== $entry['uri']) {
                $result->fail(sprintf('%s is listed with the path %s but the router serves %s.', $name, $entry['uri'], Json::string($route, 'uri')));
            }
        }
        if ($base !== null) {
            self::compare($listed, self::entries($base, new Result('base')), $result);
        }

        return $result->metric('routes listed', count($listed))->metric('routes in the router', count($routes));
    }

    /**
     * The fingerprint of a JSON answer: every key path with its JSON types, list items merged
     * (ADR-0105 item 3).
     */
    public static function jsonFingerprint(mixed $value): string
    {
        $paths = [];
        self::walk($value, '$', $paths);

        return self::hash($paths);
    }

    /** The fingerprint of an iCalendar answer: the property names of each component (ADR-0105 item 3). */
    public static function calendarFingerprint(string $calendar): string
    {
        $unfolded = preg_replace("/\r?\n[ \t]/", '', $calendar) ?? $calendar;
        $paths = [];
        $stack = [];
        $lines = preg_split("/\r?\n/", $unfolded);
        foreach ($lines === false ? [] : $lines as $line) {
            if ($line === '') {
                continue;
            }
            $name = strtoupper(preg_replace('/[;:].*$/s', '', $line) ?? '');
            $value = substr($line, strlen($name) + 1);
            if ($name === 'BEGIN') {
                $stack[] = strtoupper($value);
                $paths[implode('/', $stack)] ??= [];
            } elseif ($name === 'END') {
                array_pop($stack);
            } elseif ($stack !== []) {
                $paths[implode('/', $stack)][$name] = true;
            }
        }

        return self::hash($paths);
    }

    /**
     * The listed routes by name, each checked for its fields.
     *
     * @param  array<string, mixed>  $surface
     * @return array<string, array{uri: string, version: int, fingerprint: string|null}>
     */
    private static function entries(array $surface, Result $result): array
    {
        $entries = [];
        foreach (Json::list($surface, 'routes') as $entry) {
            $name = Json::string($entry, 'name');
            if (isset($entries[$name])) {
                $result->fail(sprintf('%s is listed twice.', $name));
            }
            $version = $entry['version'] ?? null;
            if (! is_int($version) || $version < 1) {
                $result->fail(sprintf('%s needs a version, a whole number from 1.', $name));
            }
            if (! in_array($entry['auth'] ?? null, self::AUTH, true)) {
                $result->fail(sprintf('%s needs its authentication: %s.', $name, implode(', ', self::AUTH)));
            }
            if (Json::string($entry, 'interface') === '') {
                $result->fail(sprintf('%s needs the catalog interface it implements.', $name));
            }
            $fingerprint = $entry['fingerprint'] ?? null;
            if ($fingerprint !== null && (! is_string($fingerprint) || preg_match('/^[0-9a-f]{64}$/', $fingerprint) !== 1)) {
                $result->fail(sprintf('%s has a fingerprint that is not a SHA-256 in hexadecimal.', $name));
            }
            $entries[$name] = ['uri' => Json::string($entry, 'uri'), 'version' => is_int($version) ? $version : 0, 'fingerprint' => is_string($fingerprint) ? $fingerprint : null];
        }

        return $entries;
    }

    /**
     * A removed route fails, and so does a changed shape or a lower version without a higher one.
     *
     * @param  array<string, array{uri: string, version: int, fingerprint: string|null}>  $now
     * @param  array<string, array{uri: string, version: int, fingerprint: string|null}>  $before
     */
    private static function compare(array $now, array $before, Result $result): void
    {
        foreach ($before as $name => $old) {
            $new = $now[$name] ?? null;
            if ($new === null) {
                $result->fail(sprintf('%s was removed; an external route stays served until its version runs out (ADR-0105 item 4).', $name));
            } elseif ($new['version'] < $old['version']) {
                $result->fail(sprintf('%s went from version %d down to %d.', $name, $old['version'], $new['version']));
            } elseif ($new['fingerprint'] !== $old['fingerprint'] && $new['version'] === $old['version']) {
                $result->fail(sprintf('%s changed its shape but kept version %d; a changed shape needs a higher version.', $name, $old['version']));
            }
        }
    }

    /** @param array<string, mixed> $route */
    private static function identifier(array $route): string
    {
        $name = $route['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : Json::string($route, 'uri');
    }

    /** @param array<string, mixed> $route */
    private static function signedIn(array $route): bool
    {
        $middleware = $route['middleware'] ?? [];
        foreach (is_array($middleware) ? $middleware : [] as $entry) {
            if (is_string($entry) && ($entry === 'auth' || str_starts_with($entry, 'auth:') || str_starts_with($entry, 'Illuminate\\Auth\\Middleware\\Authenticate'))) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, array<string, true>> $paths */
    private static function walk(mixed $value, string $path, array &$paths): void
    {
        $paths[$path][self::type($value)] = true;
        if (is_array($value) && array_is_list($value)) {
            foreach ($value as $item) {
                self::walk($item, $path.'[]', $paths);
            }
        } elseif (is_array($value)) {
            foreach ($value as $key => $item) {
                self::walk($item, $path.'.'.$key, $paths);
            }
        }
    }

    private static function type(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value), is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) && array_is_list($value) => 'array',
            default => 'object',
        };
    }

    /** @param array<string, array<string, true>> $paths */
    private static function hash(array $paths): string
    {
        ksort($paths);
        $lines = [];
        foreach ($paths as $path => $types) {
            $names = array_keys($types);
            sort($names);
            $lines[] = $path.' '.implode('|', $names);
        }

        return hash('sha256', implode("\n", $lines));
    }
}
