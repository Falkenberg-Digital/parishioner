<?php

/*
 * The probe of ADR-0021 item 5.2: does this PHP have what the release needs? Loads nothing but the
 * one class it uses, so it runs before the release's settings and caches exist.
 *
 * Command line: php bin/platform-probe.php [release directory]  (exit 0 when nothing is missing)
 * Web server:   bin/deploy serves a one-off file that sets $probeRelease and includes this one.
 */

declare(strict_types=1);

use App\Platform\Release\PlatformRequirements;

$release = $probeRelease ?? $argv[1] ?? dirname(__DIR__);
require_once $release.'/app/Platform/Release/PlatformRequirements.php';

$requirements = PlatformRequirements::fromJson((string) file_get_contents($release.'/PLATFORM.json'));
$missing = $requirements->missing(PHP_VERSION, get_loaded_extensions());

echo $missing === []
    ? sprintf("platform ok (%s, PHP %s)\n", PHP_SAPI, PHP_VERSION)
    : sprintf("platform missing (%s, PHP %s): %s\n", PHP_SAPI, PHP_VERSION, implode(', ', $missing));

if (PHP_SAPI === 'cli') {
    exit($missing === [] ? 0 : 1);
}
