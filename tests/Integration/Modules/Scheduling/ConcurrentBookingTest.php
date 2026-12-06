<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Modules\Scheduling\Infrastructure\SlotTable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;
use Throwable;

/**
 * Two saves of overlapping confirmed bookings of one room in two processes at the same moment
 * (FR-BKG-015 criterion 1, NFR-PERF-011, ADR-0054 item 6). Each process has its own connection, so
 * only the database decides which one wins.
 */
#[CoversClass(SlotTable::class)]
#[CoversClass(BookingTable::class)]
#[RequiresPhpExtension('pcntl')]
#[RequiresPhpExtension('posix')]
final class ConcurrentBookingTest extends TestCase
{
    use TenantDatabases;

    private const int ROUNDS = 5;

    #[Requirement('FR-BKG-015')]
    #[Requirement('NFR-PERF-011')]
    public function test_two_saves_at_the_same_moment_end_with_exactly_one_booking(): void
    {
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($saal);
        $accounts = [];
        foreach (['first', 'second'] as $name) {
            $accounts[$name] = AccountFactory::new()->create()->id;
            $this->app->make(Permissions::class)->replace($accounts[$name], [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        }

        for ($round = 0; $round < self::ROUNDS; $round++) {
            $day = 10 + $round;
            $results = $this->race([
                'first' => new BookingDraft(BookingKind::Event, 'Konzert', "2026-12-{$day} 17:00", "2026-12-{$day} 19:00", status: EventStatus::Confirmed, organizer: $anna, parishes: [$martin], rooms: [$saal]),
                'second' => new BookingDraft(BookingKind::Event, 'Probe', "2026-12-{$day} 18:00", "2026-12-{$day} 20:00", status: EventStatus::Confirmed, organizer: $anna, parishes: [$martin], rooms: [$saal]),
            ], $accounts);

            self::assertSame([], array_filter($results, is_string(...)), 'No save fails.');
            $saved = array_filter($results, is_int(...));
            self::assertCount(1, $saved, "Exactly one save wins in round {$round}.");
            $refused = array_values(array_filter($results, static fn (mixed $result): bool => is_array($result)));
            self::assertSame([[$saal, array_values($saved)[0]]], $refused[0] ?? null, 'The other is told which booking took the room.');
        }
        self::assertSame(self::ROUNDS, DB::table('bookings')->count());
        self::assertSame(self::ROUNDS, DB::table('booking_slots')->count());
    }

    /**
     * Runs each save in a child process of its own, all starting at the same moment, and answers the
     * new booking or the conflicts (room, holder) of each.
     *
     * @param  array<string, BookingDraft>  $drafts
     * @param  array<string, int>  $accounts
     * @return array<string, int|string|list<array{int, int}>|null>
     */
    private function race(array $drafts, array $accounts): array
    {
        foreach (array_keys(DB::getConnections()) as $connection) {
            DB::disconnect($connection);
        }
        $start = microtime(true) + 0.5;
        $children = [];
        foreach ($drafts as $name => $draft) {
            $file = (string) tempnam(sys_get_temp_dir(), 'race');
            $pid = pcntl_fork();
            if ($pid === 0) {
                $this->child($draft, $accounts[$name], $start, $file);
            }
            $children[$name] = [$pid, $file];
        }
        $results = [];
        foreach ($children as $name => [$pid, $file]) {
            pcntl_waitpid($pid, $status);
            $results[$name] = unserialize((string) file_get_contents($file));
            unlink($file);
        }

        return $results;
    }

    private function child(BookingDraft $draft, int $account, float $start, string $file): never
    {
        $bookings = $this->app->make(Bookings::class);
        DB::connection()->getPdo();
        time_sleep_until($start);
        try {
            $result = $bookings->create($draft, $account);
            $outcome = $result instanceof BookingProblems
                ? array_map(static fn ($conflict): array => [$conflict->resource, $conflict->booking], $result->conflicts)
                : $result;
        } catch (Throwable $error) {
            $outcome = $error::class.': '.$error->getMessage();
        }
        file_put_contents($file, serialize($outcome));
        // Leaves at once, so that the child neither closes the test's connections nor runs its teardown.
        posix_kill((int) getmypid(), SIGKILL);
        exit(1);
    }
}
