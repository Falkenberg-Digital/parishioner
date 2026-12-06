<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** U6: the design gallery is served in the testing environment, for the end-to-end axe check. */
#[CoversNothing]
final class DesignGalleryTest extends TestCase
{
    use TenantDatabases;

    public function test_the_gallery_renders_without_signing_in(): void
    {
        $this->get('/dev/design-gallery')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('dev/DesignGallery'));
    }
}
