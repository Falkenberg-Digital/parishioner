<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\AvailabilityQuery;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Infrastructure\AvailabilityTable;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;
use Throwable;

/**
 * The response times of the availability check and of the booking save at the scale the catalog
 * names (NFR-PERF-004, NFR-PERF-006), measured in the module while other processes save bookings
 * on the same rooms. The targets are the default assumptions of OQ-146.
 */
#[CoversClass(AvailabilityTable::class)]
#[CoversClass(BookingTable::class)]
#[RequiresPhpExtension('pcntl')]
#[RequiresPhpExtension('posix')]
final class ResponseTimeTest extends TestCase
{
    use TenantDatabases;

    private const int ROOMS = 40;

    private const int EQUIPMENT = 15;

    private const int EXISTING = 220;

    private const int WRITERS = 3;

    private const int SAVES_PER_WRITER = 12;

    private const int CHECKS = 40;

    /** @var list<int> */
    private array $rooms = [];

    /** @var list<int> */
    private array $equipment = [];

    /** @var list<int> */
    private array $roles = [];

    /** @var list<int> */
    private array $services = [];

    private int $martin;

    private int $anna;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        for ($index = 0; $index < self::ROOMS; $index++) {
            if ($index % 10 === 0) {
                $building = $catalog->addBuilding(new BuildingDetails($martin, 'Haus '.($index / 10 + 1), 'Kirchplatz '.($index / 10 + 1)));
                self::assertIsInt($building);
            }
            // Every fourth room keeps a buffer day before and after, every fifth needs approval.
            $room = $catalog->addRoom(new RoomDetails($building ?? 0, $group, sprintf('STM-R%02d', $index), "Raum {$index}", $index % 4 === 1 ? 1 : 0, $index % 4 === 1 ? 1 : 0, null, $index % 5 === 0));
            self::assertIsInt($room);
            $this->rooms[] = $room;
        }
        // Ten couplings, so that the check reads them (NFR-PERF-004 criterion 1).
        for ($index = 20; $index < self::ROOMS; $index += 2) {
            self::assertIsInt($catalog->couple($this->rooms[$index], $this->rooms[$index + 1], null));
        }
        for ($index = 0; $index < self::EQUIPMENT; $index++) {
            $piece = $catalog->addEquipment(new EquipmentDetails("Gerät {$index}"));
            self::assertIsInt($piece);
            $this->equipment[] = $piece;
        }
        $catalogs = $this->app->make(BookingCatalogs::class);
        $this->roles = array_slice(array_column($catalogs->entries(CatalogKind::Role), 'id'), 0, 2);
        $this->services = array_slice(array_column($catalogs->entries(CatalogKind::Service), 'id'), 0, 2);
        self::assertCount(2, $this->roles);
        self::assertCount(2, $this->services);
        $this->account = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);

        // A month of bookings: every fifth day one on each room, on the last of those days on half of the
        // rooms only, confirmed and planned in turn.
        $bookings = $this->app->make(Bookings::class);
        for ($index = 0; $index < self::EXISTING; $index++) {
            $day = sprintf('2027-03-%02d', 1 + intdiv($index, self::ROOMS) * 5);
            $id = $bookings->create(new BookingDraft(
                BookingKind::Event,
                "Anlass {$index}",
                // The second room of a coupling is used in the afternoon, so that the pair never meets.
                $index % self::ROOMS >= 20 && $index % 2 === 1 ? "{$day} 14:00" : "{$day} 09:00",
                $index % self::ROOMS >= 20 && $index % 2 === 1 ? "{$day} 16:00" : "{$day} 11:00",
                status: $index % 3 === 0 ? EventStatus::Planned : EventStatus::Confirmed,
                organizer: $this->anna,
                parishes: [$martin],
                rooms: [$this->rooms[$index % self::ROOMS]],
                // Each piece of equipment is used once a day.
                equipment: $index % self::ROOMS < self::EQUIPMENT ? [$this->equipment[$index % self::ROOMS]] : [],
            ), $this->account);
            self::assertIsInt($id, "Existing booking {$index} is saved.");
        }
        // The day after the last of them, a room with a buffer day that is free on the day itself.
        $next = $bookings->create(new BookingDraft(BookingKind::Event, 'Tag danach', '2027-03-27 09:00', '2027-03-27 11:00', status: EventStatus::Confirmed, organizer: $this->anna, parishes: [$martin], rooms: [$this->rooms[21]]), $this->account);
        self::assertIsInt($next);
    }

    /** A save with rooms, equipment, role assignments and services (NFR-PERF-006 criterion 1). */
    private function draft(int $writer, int $number): BookingDraft
    {
        // The writers share the rooms 0 to 5 on the same days, so that they meet on the same resources.
        $day = sprintf('2027-04-%02d', 1 + $number);
        $hour = 8 + ($writer + $number) % 9;

        return new BookingDraft(
            BookingKind::Event,
            "Probe {$writer}-{$number}",
            sprintf('%s %02d:00', $day, $hour),
            sprintf('%s %02d:00', $day, $hour + 2),
            status: EventStatus::Confirmed,
            organizer: $this->anna,
            parishes: [$this->martin],
            rooms: [$this->rooms[$number % 6], $this->rooms[6 + ($number + $writer) % 6]],
            equipment: [$this->equipment[$number % self::EQUIPMENT], $this->equipment[($number + 7) % self::EQUIPMENT]],
            roles: [new BookingAssignment($this->roles[0], $this->anna), new BookingAssignment($this->roles[1], null, 'offen')],
            services: [new BookingAssignment($this->services[0], $this->anna), new BookingAssignment($this->services[1])],
        );
    }

    /**
     * Saves the drafts of one writer one after the other and answers, per save, the seconds it took
     * and its outcome: `saved`, `conflict`, or the error.
     *
     * @return list<array{float, string}>
     */
    private function write(int $writer, int $saves): array
    {
        $bookings = $this->app->make(Bookings::class);
        $results = [];
        for ($number = 0; $number < $saves; $number++) {
            $draft = $this->draft($writer, $number);
            $started = hrtime(true);
            try {
                $result = $bookings->create($draft, $this->account);
                // Another writer may add a warning between the answer and the confirmation, so the save confirms again.
                for ($confirmation = 0; $confirmation < 4 && $result instanceof BookingProblems && $result->warnings !== [] && $result->conflicts === []; $confirmation++) {
                    $result = $bookings->create(new BookingDraft(...[...get_object_vars($draft), 'confirmed' => array_map(static fn (Obstacle $warning): string => $warning->key(), $result->warnings)]), $this->account);
                }
                $outcome = match (true) {
                    is_int($result) => 'saved',
                    $result->conflicts !== [] => 'conflict',
                    default => 'refused: '.implode(', ', array_keys($result->fields)),
                };
            } catch (Throwable $error) {
                $outcome = $error::class.': '.$error->getMessage();
            }
            $results[] = [(hrtime(true) - $started) / 1e9, $outcome];
        }

        return $results;
    }

    /**
     * Starts the writers in processes of their own, all at the same moment, and answers how to
     * collect their results.
     *
     * @return array<int, array{int, string}> process and result file by writer
     */
    private function startWriters(float $start): array
    {
        foreach (array_keys(DB::getConnections()) as $connection) {
            DB::disconnect($connection);
        }
        $children = [];
        for ($writer = 1; $writer <= self::WRITERS; $writer++) {
            $file = (string) tempnam(sys_get_temp_dir(), 'load');
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::connection()->getPdo();
                time_sleep_until($start);
                file_put_contents($file, serialize($this->write($writer, self::SAVES_PER_WRITER)));
                // Leaves at once, so that the child neither closes the test's connections nor runs its teardown.
                posix_kill((int) getmypid(), SIGKILL);
                exit(1);
            }
            $children[$writer] = [$pid, $file];
        }

        return $children;
    }

    /**
     * @param  array<int, array{int, string}>  $children
     * @return list<array{float, string}>
     */
    private static function collect(array $children): array
    {
        $results = [];
        foreach ($children as [$pid, $file]) {
            pcntl_waitpid($pid, $status);
            $written = unserialize((string) file_get_contents($file));
            unlink($file);
            self::assertIsArray($written, 'A writer ended without its results.');
            foreach ($written as $result) {
                self::assertIsArray($result);
                self::assertIsFloat($result[0] ?? null);
                self::assertIsString($result[1] ?? null);
                $results[] = [$result[0], $result[1]];
            }
        }

        return $results;
    }

    /**
     * The 95th percentile by the nearest-rank method.
     *
     * @param  non-empty-list<float>  $seconds
     */
    private static function percentile95(array $seconds): float
    {
        sort($seconds);

        return $seconds[(int) ceil(0.95 * count($seconds)) - 1];
    }

    #[Requirement('NFR-PERF-004')]
    public function test_a_check_against_every_room_and_piece_of_equipment_answers_within_a_second_while_others_save(): void
    {
        $query = new AvailabilityQuery(new DateTimeImmutable('2027-03-26 08:00:00 UTC'), new DateTimeImmutable('2027-03-26 09:00:00 UTC'), $this->rooms, $this->equipment, BookingKind::Event, EventStatus::Confirmed);
        $children = $this->startWriters(microtime(true) + 0.3);
        $availability = $this->app->make(Availability::class);
        time_sleep_until(microtime(true) + 0.3);

        $seconds = [];
        $obstacles = [];
        for ($check = 0; $check < self::CHECKS; $check++) {
            $started = hrtime(true);
            $obstacles = $availability->obstacles($query);
            $seconds[] = (hrtime(true) - $started) / 1e9;
        }
        $written = self::collect($children);

        self::assertNotSame([], array_filter($written, static fn (array $result): bool => $result[1] === 'saved'), 'Other processes saved bookings meanwhile.');
        $types = array_unique(array_map(static fn (Obstacle $obstacle): string => $obstacle->type->value, $obstacles));
        self::assertContains(ObstacleType::Taken->value, $types, 'The answer names conflicts.');
        self::assertContains(ObstacleType::Soft->value, $types);
        self::assertContains(ObstacleType::Tight->value, $types, 'The answer names tight turnarounds.');
        $met = array_unique(array_map(static fn (Obstacle $obstacle): int => $obstacle->resource, array_filter($obstacles, static fn (Obstacle $obstacle): bool => $obstacle->kind->value === 'room')));
        self::assertLessThan(self::ROOMS, count($met), 'Rooms without an obstacle are free.');
        self::assertLessThan(1.0, self::percentile95($seconds), 'The 95th percentile of the availability check.');
    }

    #[Requirement('NFR-PERF-006')]
    public function test_a_save_with_rooms_equipment_roles_and_services_completes_within_two_seconds_while_others_save_on_the_same_rooms(): void
    {
        $children = $this->startWriters(microtime(true) + 0.3);
        $bookings = $this->app->make(Bookings::class);
        time_sleep_until(microtime(true) + 0.3);
        $own = $this->write(0, self::SAVES_PER_WRITER);
        $results = [...$own, ...self::collect($children)];

        $outcomes = array_count_values(array_column($results, 1));
        self::assertSame([], array_diff(array_keys($outcomes), ['saved', 'conflict']), 'Every save is saved or refused for a hard conflict: '.implode('; ', array_keys($outcomes)));
        self::assertCount((self::WRITERS + 1) * self::SAVES_PER_WRITER, $results);
        self::assertGreaterThanOrEqual(self::SAVES_PER_WRITER, $outcomes['saved'] ?? 0);
        self::assertGreaterThan(0, $outcomes['conflict'] ?? 0, 'The writers met on the same rooms.');
        self::assertLessThan(2.0, self::percentile95(array_column($results, 0)), 'The 95th percentile of the booking save.');

        // The answer of a save states the status, the approval state and the conflicts (criterion 2).
        $saved = array_values(array_filter($bookings->all(), static fn ($booking): bool => str_starts_with($booking->title, 'Probe ')));
        self::assertCount($outcomes['saved'] ?? 0, $saved);
        self::assertSame(EventStatus::Confirmed, $saved[0]->status);
        self::assertContains($saved[0]->roomApproval, [ApprovalState::NotApproved, ApprovalState::NotRequired]);
        $again = $bookings->create(new BookingDraft(...[...get_object_vars($this->draft(0, 0)), 'title' => 'Noch einmal']), $this->account);
        self::assertInstanceOf(BookingProblems::class, $again);
        self::assertNotSame([], $again->conflicts);
    }
}
