<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Lists\Application\InfoMonitorKeeping;
use App\Modules\Lists\Contracts\InfoMonitorAddress;
use App\Modules\Lists\Contracts\InfoMonitors;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Who issues the address of an info monitor, and which bookings it opens (ADR-0101). It is 10 December 2026, 08:00 UTC. */
#[CoversClass(InfoMonitorKeeping::class)]
final class InfoMonitorsTest extends TestCase
{
    use TenantDatabases;

    private InfoMonitors $monitors;

    private ListReader $anna;

    private ListReader $ada;

    private int $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 08:00:00 UTC')));
        $this->monitors = $this->app->make(InfoMonitors::class);
        $anna = AccountFactory::new()->create();
        $ada = AccountFactory::new()->create();
        $this->anna = new ListReader($anna->id, $anna->person_id, false);
        $this->ada = new ListReader($ada->id, $ada->person_id, true);
        $list = $this->app->make(SavedLists::class)->add($this->ada, new ListDetails('Anlässe', null, null, ListVisibility::AllUsers, new ListDefinition([BookingKind::Event])));
        self::assertIsInt($list);
        $this->list = $list;
    }

    /** Inserts events that start at the given instants and last an hour; returns their ids. */
    private function events(DateTimeImmutable ...$starts): array
    {
        $ids = [];
        foreach ($starts as $start) {
            $ids[] = (int) DB::table('bookings')->insertGetId([
                'kind' => 'event', 'title' => 'Anlass', 'status' => 'planned',
                'starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => $start->add(new DateInterval('PT1H'))->format('Y-m-d H:i:s'),
                'created_by' => 999, 'created_at' => '2026-11-01 08:00:00', 'last_changed_by' => 999, 'last_changed_at' => '2026-11-01 08:00:00',
            ]);
        }

        return $ids;
    }

    #[Requirement('FR-PUB-059')]
    public function test_only_an_administrator_issues_and_revokes_and_one_address_works_per_list(): void
    {
        self::assertNull($this->monitors->issue($this->anna, $this->list));
        self::assertNull($this->monitors->issue($this->ada, 999_999));
        self::assertNull($this->monitors->revoke($this->anna, $this->list));
        self::assertSame([], $this->monitors->addresses());

        $first = $this->monitors->issue($this->ada, $this->list);
        $second = $this->monitors->issue($this->ada, $this->list);
        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertNull($this->monitors->open($first->value));
        self::assertSame([], $this->monitors->open($second->value));
        self::assertSame((new DateTimeImmutable('2027-12-10 08:00:00 UTC'))->getTimestamp(), $second->expiresAt);

        $addresses = $this->monitors->addresses();
        self::assertCount(1, $addresses);
        self::assertEquals(new InfoMonitorAddress($this->list, $this->ada->account, $addresses[0]->issuedAt, $second->expiresAt, $addresses[0]->lastUsedAt, true), $addresses[0]);

        self::assertSame(1, $this->monitors->revoke($this->ada, $this->list));
        self::assertSame(0, $this->monitors->revoke($this->ada, $this->list));
        self::assertNull($this->monitors->open($second->value));
        self::assertNull($this->monitors->open(''));
    }

    #[Requirement('FR-LST-065')]
    public function test_the_address_opens_at_most_fifty_bookings_that_have_not_ended_in_the_order_of_the_list(): void
    {
        $past = array_map(static fn (int $day): DateTimeImmutable => (new DateTimeImmutable('2025-01-01 10:00:00 UTC'))->add(new DateInterval('PT'.$day.'H')), range(0, 519));
        $this->events(...$past);
        // Under way now, then sixty to come.
        $running = $this->events(new DateTimeImmutable('2026-12-10 07:30:00 UTC'));
        $coming = $this->events(...array_map(static fn (int $day): DateTimeImmutable => (new DateTimeImmutable('2026-12-11 10:00:00 UTC'))->add(new DateInterval('P'.$day.'D')), range(0, 59)));
        $issued = $this->monitors->issue($this->ada, $this->list);
        self::assertNotNull($issued);

        self::assertSame([...$running, ...array_slice($coming, 0, InfoMonitors::MAX_SHOWN - 1)], $this->monitors->open($issued->value));

        // An archived list opens nothing.
        self::assertNull($this->app->make(SavedLists::class)->setArchived($this->ada, $this->list, true));
        self::assertNull($this->monitors->open($issued->value));
    }
}
