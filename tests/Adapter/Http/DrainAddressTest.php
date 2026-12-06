<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use App\Adapters\Http\Release\DrainController;
use App\Platform\Infrastructure\Queue\DrainAddress;
use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Jobs\RecordOrder;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The task planner's address starts a drain after its answer; a wrong signature finds nothing (ADR-0036 item 7). */
#[CoversClass(DrainController::class)]
final class DrainAddressTest extends TestCase
{
    use TenantDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        RecordOrder::$ran = [];
    }

    public function test_the_signed_address_drains_after_its_answer(): void
    {
        dispatch(new RecordOrder('a1'))->onConnection('database');
        $this->app->forgetInstance(DrainAfterResponse::class);

        $this->get($this->app->make(DrainAddress::class)->path())
            ->assertStatus(202)
            ->assertSee('draining')
            ->assertHeader('Cache-Control', 'no-store, private');

        self::assertSame(['tenant-a:a1'], RecordOrder::$ran);
    }

    public function test_a_wrong_signature_is_not_found_and_drains_nothing(): void
    {
        dispatch(new RecordOrder('a1'))->onConnection('database');
        // Queued by the test, not by the requests below, which therefore have nothing to drain.
        $this->app->forgetInstance(DrainAfterResponse::class);

        $this->get('/_drain/'.str_repeat('0', 40))->assertNotFound();
        $this->get('/_drain/not-hex')->assertNotFound();

        self::assertSame([], RecordOrder::$ran);
    }
}
