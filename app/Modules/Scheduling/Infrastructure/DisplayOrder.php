<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;

/**
 * The display order of a table's rows (ADR-0047 item 10, ADR-0049 item 3): by `display_order`,
 * then by a second column, then by id. An order that was never set becomes the one lists showed
 * before the first move.
 */
final readonly class DisplayOrder
{
    public function __construct(private string $table, private string $then = 'name') {}

    /** @return list<array<mixed>> the rows in display order */
    public function rows(ConnectionInterface $db, bool $lock = false): array
    {
        $query = $db->table($this->table)
            ->orderByRaw('display_order IS NULL')
            ->orderBy('display_order')
            ->orderBy($this->then)
            ->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return array_values(array_map(static fn (object $row): array => get_object_vars($row), $query->get()->all()));
    }

    /** The position a new row takes: after every row there is, which are numbered 1 to n first. */
    public function next(ConnectionInterface $db): int
    {
        return count($this->numbered($db)) + 1;
    }

    /**
     * Swaps a row with its neighbour and returns its positions before and after, counted from 1, or
     * null when it is already first or last. Runs inside the caller's transaction.
     *
     * @return array{int, int}|null
     */
    public function move(ConnectionInterface $db, int $id, int $step): ?array
    {
        if ($step !== -1 && $step !== 1) {
            throw new InvalidArgumentException('An entry moves one place at a time.');
        }
        $ids = $this->numbered($db);
        $from = array_search($id, $ids, true);
        if ($from === false) {
            throw new InvalidArgumentException("No row {$id} in {$this->table}.");
        }
        $to = $from + $step;
        if ($to < 0 || $to >= count($ids)) {
            return null;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        $this->store($db, array_values($ids));

        return [$from + 1, $to + 1];
    }

    /** @return list<int> */
    private function numbered(ConnectionInterface $db): array
    {
        $ids = array_map(static fn (array $row): int => is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0, $this->rows($db, true));
        $this->store($db, $ids);

        return $ids;
    }

    /** @param list<int> $ids */
    private function store(ConnectionInterface $db, array $ids): void
    {
        foreach ($ids as $index => $id) {
            $db->table($this->table)->where('id', $id)->update(['display_order' => $index + 1]);
        }
    }
}
