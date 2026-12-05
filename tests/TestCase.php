<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /** A test of a Fortify feature fails, never skips, when the feature is switched off. */
    protected function requireFortifyFeature(string $feature): void
    {
        $this->assertTrue(Features::enabled($feature), "Fortify feature [{$feature}] is not enabled.");
    }
}
