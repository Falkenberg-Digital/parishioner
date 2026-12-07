<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * A tenant generated at the reference scale (NFR-PERF-001): 5 parishes, 6 buildings with 40 rooms
 * in one room group, 30 pieces of equipment, 350 directory entries and 20,000 bookings, about 1,500
 * of them current (from the day given on) and the rest history over the five years before it. The
 * month after the day holds about 200 bookings. Bookings are written row by row in bulk: the
 * response-time tests read them, and the booking guard is measured by its own tests.
 */
final class ReferenceTenant
{
    public const int BOOKINGS = 20_000;

    public const int CURRENT = 1_500;

    /** Bookings added to the month after the day, so that a month view holds about 200. */
    private const int BUSY = 90;

    /** @var list<int> */
    public array $parishes = [];

    /** @var list<int> */
    public array $rooms = [];

    /** @var list<int> */
    public array $equipment = [];

    /** @var list<int> */
    public array $people = [];

    public int $group = 0;

    public static function build(string $today, int $account): self
    {
        $tenant = new self;
        $parishes = app(Parishes::class);
        foreach (['St. Martin', 'Baden', 'Wettingen', 'Ennetbaden', 'Turgi'] as $index => $name) {
            $id = $parishes->add($name, sprintf('P%02d', $index));
            self::int($id);
            $tenant->parishes[] = $id;
        }
        $catalog = app(ResourceCatalog::class);
        $group = $catalog->addGroup('Alle Räume');
        self::int($group);
        $tenant->group = $group;
        $buildings = [];
        for ($index = 0; $index < 6; $index++) {
            $building = $catalog->addBuilding(new BuildingDetails($tenant->parishes[$index % 5], "Haus {$index}", "Kirchplatz {$index}"));
            self::int($building);
            $buildings[] = $building;
        }
        for ($index = 0; $index < 40; $index++) {
            $room = $catalog->addRoom(new RoomDetails($buildings[$index % 6], $group, sprintf('P%02d-R%02d', $index % 6 % 5, $index), "Raum {$index}"));
            self::int($room);
            $tenant->rooms[] = $room;
        }
        for ($index = 0; $index < 30; $index++) {
            $piece = $catalog->addEquipment(new EquipmentDetails("Gerät {$index}"));
            self::int($piece);
            $tenant->equipment[] = $piece;
        }
        $people = app(People::class);
        for ($index = 0; $index < 350; $index++) {
            $tenant->people[] = $people->register("Vorname{$index}", "Nachname{$index}", null);
        }
        $tenant->bookings($today, $account);

        return $tenant;
    }

    /** @phpstan-assert int $value */
    private static function int(mixed $value): void
    {
        if (! is_int($value)) {
            throw new \RuntimeException('The reference tenant could not be built: '.var_export($value, true));
        }
    }

    private function bookings(string $today, int $account): void
    {
        $utc = new DateTimeZone('UTC');
        $day = new DateTimeImmutable("{$today} 00:00", $utc);
        $history = $day->modify('-5 years');
        $historyDays = (int) $history->diff($day)->days;
        $starts = [];
        for ($index = 0; $index < self::BOOKINGS - self::CURRENT - self::BUSY; $index++) {
            $starts[] = $history->modify('+'.intdiv($index * $historyDays, self::BOOKINGS - self::CURRENT - self::BUSY).' days');
        }
        for ($index = 0; $index < self::CURRENT; $index++) {
            $starts[] = $day->modify('+'.intdiv($index * 365, self::CURRENT).' days');
        }
        $busy = $day->modify('first day of next month');
        for ($index = 0; $index < self::BUSY; $index++) {
            $starts[] = $busy->modify('+'.($index % 28).' days');
        }
        $titles = ['Gottesdienst', 'Chorprobe', 'Sitzung', 'Konzert', 'Vesper', 'Taufe', 'Jugendtreff', 'Kurs', 'Vermietung', 'Seniorenessen'];
        $now = $day->format('Y-m-d H:i:s');
        $requested = DB::table('rental_statuses')->where('default_key', 'requested')->value('id');
        foreach (array_chunk($starts, 1000, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $index => $start) {
                $begin = $start->setTime(8 + $index % 13, ($index % 4) * 15);
                $rows[] = [
                    'kind' => $index % 10 === 8 ? 'rental' : 'event',
                    'title' => $titles[$index % 10].' '.$index,
                    'topic' => $index % 3 === 0 ? 'Thema '.($index % 50) : null,
                    'starts_at' => $begin->format('Y-m-d H:i:s'),
                    'ends_at' => $begin->modify('+'.(60 + ($index % 4) * 30).' minutes')->format('Y-m-d H:i:s'),
                    'status' => $index % 10 === 8 ? null : ($index % 17 === 0 ? 'cancelled' : ($index % 3 === 0 ? 'planned' : 'confirmed')),
                    'rental_status_id' => $index % 10 === 8 ? $requested : null,
                    'organizer_person_id' => $index % 10 === 8 ? null : $this->people[$index % count($this->people)],
                    'external_party_name' => $index % 10 === 8 ? 'Familie '.$index : null,
                    'created_by' => $account,
                    'created_at' => $now,
                    'last_changed_by' => $account,
                    'last_changed_at' => $now,
                ];
            }
            DB::table('bookings')->insert($rows);
        }
        $ids = DB::table('bookings')->orderBy('id')->pluck('id')->all();
        foreach (array_chunk($ids, 1000) as $chunk) {
            $parishes = $rooms = $equipment = [];
            foreach ($chunk as $id) {
                $id = is_numeric($id) ? (int) $id : 0;
                $parishes[] = ['booking_id' => $id, 'parish_id' => $this->parishes[$id % 5]];
                $rooms[] = ['booking_id' => $id, 'room_id' => $this->rooms[$id % 40]];
                if ($id % 3 === 0) {
                    $equipment[] = ['booking_id' => $id, 'equipment_id' => $this->equipment[$id % 30]];
                }
            }
            DB::table('booking_parishes')->insert($parishes);
            DB::table('booking_rooms')->insert($rooms);
            DB::table('booking_equipment')->insert($equipment);
        }
    }
}
