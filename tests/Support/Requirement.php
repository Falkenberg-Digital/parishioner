<?php

declare(strict_types=1);

namespace Tests\Support;

use Attribute;

/**
 * Names the catalog requirement a test verifies (NFR-MNT-006). bin/trace reads it from the test
 * source and joins it with the JUnit report. On a class it applies to every test method.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class Requirement
{
    public function __construct(public string $id) {}
}
