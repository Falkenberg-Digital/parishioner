<?php

/*
 * Checks KEY=VALUE lines with the dotenv parser the application reads its settings file with,
 * before bin/deploy sends them to the server (ADR-0026). A line the parser refuses would otherwise
 * be found only when the release starts.
 *
 *   php bin/check-settings.php <path to vendor/autoload.php>  < lines
 *
 * Exit 0 when every line parses. Otherwise it names each refused line by number and key, with the
 * parser's reason. It never prints a value: the parser's message quotes the offending text, which
 * may be part of a password, so that part is cut off.
 */

declare(strict_types=1);

use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;

$autoload = $argv[1] ?? '';
if ($autoload === '' || ! is_file($autoload)) {
    fwrite(STDERR, "check-settings: no autoloader at '{$autoload}'\n");
    exit(2);
}
require_once $autoload;

$content = (string) stream_get_contents(STDIN);

$reason = static function (InvalidFileException $exception): string {
    $message = preg_replace('/^Failed to parse dotenv file\.\s*/', '', $exception->getMessage()) ?? '';

    return preg_replace('/ at \[.*\]\.?$/s', '', $message) ?? 'refused';
};

try {
    Dotenv::parse($content);
    exit(0);
} catch (InvalidFileException $exception) {
    // Find the lines: each one is checked on its own (a quoted value across lines is not supported).
}

$refused = 0;
foreach (preg_split('/\R/', $content) ?: [] as $index => $line) {
    if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
        continue;
    }
    try {
        Dotenv::parse($line);
    } catch (InvalidFileException $exception) {
        $key = preg_match('/^\s*([A-Za-z0-9_.]+)\s*=/', $line, $match) === 1 ? $match[1] : '?';
        $why = $reason($exception);
        $hint = str_contains($why, 'whitespace') ? sprintf('; quote a value with spaces, as in %s="two words"', $key) : '';
        fwrite(STDERR, sprintf("check-settings: line %d (%s): %s%s\n", $index + 1, $key, $why, $hint));
        $refused++;
    }
}
if ($refused === 0) {
    fwrite(STDERR, "check-settings: the dotenv parser refuses the lines: {$reason($exception)}\n");
}
exit(1);
