<?php

declare(strict_types=1);

namespace Tooling;

use JsonException;
use RuntimeException;

/** Typed access to decoded JSON, so the gates stay at PHPStan's highest level. */
final class Json
{
    /** @return array<string, mixed> */
    public static function read(string $file): array
    {
        if (! is_file($file)) {
            throw new RuntimeException("Missing file: {$file}");
        }

        return self::decode((string) file_get_contents($file), $file);
    }

    /** @return array<string, mixed> */
    public static function decode(string $json, string $what = 'JSON'): array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("{$what} is not valid JSON: {$e->getMessage()}", 0, $e);
        }

        if (! is_array($data)) {
            throw new RuntimeException("{$what} must hold a JSON object.");
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /** @param array<string, mixed> $data */
    public static function write(string $file, array $data): void
    {
        file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
    }

    /** @param array<array-key, mixed> $data */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value)) {
            throw new RuntimeException("Expected a string at '{$key}'.");
        }

        return $value;
    }

    /** @param array<array-key, mixed> $data */
    public static function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @param array<array-key, mixed> $data */
    public static function number(array $data, string $key): float
    {
        $value = $data[$key] ?? null;
        if (! is_int($value) && ! is_float($value)) {
            throw new RuntimeException("Expected a number at '{$key}'.");
        }

        return (float) $value;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    public static function map(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (! is_array($value)) {
            throw new RuntimeException("Expected an object at '{$key}'.");
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function list(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (! is_array($value)) {
            throw new RuntimeException("Expected a list at '{$key}'.");
        }

        $rows = [];
        foreach ($value as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (! is_array($value)) {
            throw new RuntimeException("Expected a list of strings at '{$key}'.");
        }

        return array_values(array_filter($value, is_string(...)));
    }
}
