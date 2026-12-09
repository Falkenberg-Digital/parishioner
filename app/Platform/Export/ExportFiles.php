<?php

declare(strict_types=1);

namespace App\Platform\Export;

use App\Platform\Time\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use RuntimeException;

/**
 * The exports made in the background (INT-EXP-020, NFR-OPS-015, ADR-0103 items 6 and 7): a row per
 * request in `export_files`, and the finished file on the tenant's disk under a random name outside
 * the document root. Only the account that asked reads its files; a file lives for the tenant's
 * period from the request, and the daily run removes it with its row.
 */
final readonly class ExportFiles
{
    private const string TABLE = 'export_files';

    private const string FOLDER = 'exports/';

    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private DatabaseManager $databases,
        private Factory $disks,
        private Clock $clock,
        private ExportSettings $settings,
    ) {}

    /** Records a request that the background will answer; returns its id. */
    public function queue(int $account, string $kind, string $title, string $format): int
    {
        $now = $this->clock->now();

        return $this->db()->table(self::TABLE)->insertGetId([
            'account_id' => $account, 'kind' => mb_substr($kind, 0, 40), 'title' => mb_substr($title, 0, 200), 'format' => $format,
            'state' => ExportFile::QUEUED, 'created_at' => self::utc($now),
            'expires_at' => self::utc($now->add(new DateInterval('P'.$this->settings->days().'D'))),
        ]);
    }

    /** Keeps the written file for the request; false when the request is gone or not waiting. */
    public function complete(int $id, string $path, string $fileName, string $contentType, int $rows): bool
    {
        $row = $this->db()->table(self::TABLE)->where('id', $id)->where('state', ExportFile::QUEUED)->first(['id']);
        $stream = $row === null ? false : fopen($path, 'rb');
        if ($stream === false) {
            return false;
        }
        $name = bin2hex(random_bytes(16)).'.bin';
        try {
            if (! $this->disk()->writeStream(self::FOLDER.$name, $stream)) {
                throw new RuntimeException('The export could not be stored.');
            }
        } finally {
            fclose($stream);
        }
        $changed = $this->db()->table(self::TABLE)->where('id', $id)->where('state', ExportFile::QUEUED)->update([
            'state' => ExportFile::READY, 'file_name' => mb_substr($fileName, 0, 255), 'stored_name' => $name, 'content_type' => $contentType,
            'row_count' => $rows, 'bytes' => (int) filesize($path), 'finished_at' => self::utc($this->clock->now()),
        ]);
        if ($changed !== 1) {
            $this->disk()->delete(self::FOLDER.$name);
        }

        return $changed === 1;
    }

    public function fail(int $id): void
    {
        $this->db()->table(self::TABLE)->where('id', $id)->where('state', ExportFile::QUEUED)->update(['state' => ExportFile::FAILED, 'finished_at' => self::utc($this->clock->now())]);
    }

    /** @return list<ExportFile> the account's exports that are not expired, newest first */
    public function of(int $account): array
    {
        return array_values(array_map(self::file(...), $this->db()->table(self::TABLE)->where('account_id', $account)
            ->where('expires_at', '>', self::utc($this->clock->now()))->orderByDesc('created_at')->orderByDesc('id')->get()->all()));
    }

    public function find(int $account, int $id): ?ExportFile
    {
        $row = $this->db()->table(self::TABLE)->where('account_id', $account)->where('id', $id)->where('expires_at', '>', self::utc($this->clock->now()))->first();

        return $row === null ? null : self::file($row);
    }

    /** How many of the account's files are ready and were not downloaded yet. */
    public function waiting(int $account): int
    {
        return $this->db()->table(self::TABLE)->where('account_id', $account)->where('state', ExportFile::READY)->whereNull('downloaded_at')
            ->where('expires_at', '>', self::utc($this->clock->now()))->count();
    }

    /**
     * The content of a ready file of the account, as a stream, and marks it downloaded.
     *
     * @return ?resource
     */
    public function open(int $account, int $id)
    {
        $file = $this->find($account, $id);
        $name = $file?->state === ExportFile::READY
            ? $this->db()->table(self::TABLE)->where('id', $id)->value('stored_name')
            : null;
        $stream = is_string($name) ? $this->disk()->readStream(self::FOLDER.$name) : null;
        if (! is_resource($stream)) {
            return null;
        }
        $this->db()->table(self::TABLE)->where('id', $id)->update(['downloaded_at' => self::utc($this->clock->now())]);

        return $stream;
    }

    /** Removes the account's export and its file; false when it has none of that id. */
    public function delete(int $account, int $id): bool
    {
        $name = $this->db()->table(self::TABLE)->where('account_id', $account)->where('id', $id)->value('stored_name');
        $removed = $this->db()->table(self::TABLE)->where('account_id', $account)->where('id', $id)->delete() === 1;
        if ($removed && is_string($name)) {
            $this->disk()->delete(self::FOLDER.$name);
        }

        return $removed;
    }

    /** Removes the expired exports and their files (NFR-OPS-015); returns how many. */
    public function removeExpired(): int
    {
        $rows = $this->db()->table(self::TABLE)->where('expires_at', '<=', self::utc($this->clock->now()))->get(['id', 'stored_name'])->all();
        foreach ($rows as $row) {
            $fields = get_object_vars($row);
            if (is_string($fields['stored_name'] ?? null)) {
                $this->disk()->delete(self::FOLDER.$fields['stored_name']);
            }
        }
        $ids = array_map(static fn (object $row): mixed => get_object_vars($row)['id'] ?? 0, $rows);

        return $ids === [] ? 0 : $this->db()->table(self::TABLE)->whereIn('id', $ids)->delete();
    }

    /** The bytes the tenant's export files take (NFR-OPS-015 criterion 3). */
    public function bytes(): int
    {
        return (int) $this->db()->table(self::TABLE)->sum('bytes');
    }

    private static function file(object $row): ExportFile
    {
        $fields = get_object_vars($row);
        $text = static fn (string $key): string => is_scalar($fields[$key] ?? null) ? (string) $fields[$key] : '';
        $number = static fn (string $key): int => is_numeric($fields[$key] ?? null) ? (int) $fields[$key] : 0;
        $instant = static fn (string $key): ?DateTimeImmutable => is_string($fields[$key] ?? null) ? new DateTimeImmutable($fields[$key], new DateTimeZone('UTC')) : null;

        return new ExportFile(
            $number('id'),
            $number('account_id'),
            $text('kind'),
            $text('title'),
            $text('format'),
            $text('state'),
            is_string($fields['file_name'] ?? null) ? $fields['file_name'] : null,
            is_string($fields['content_type'] ?? null) ? $fields['content_type'] : null,
            $number('row_count'),
            $number('bytes'),
            $instant('created_at') ?? new DateTimeImmutable('@0'),
            $instant('expires_at') ?? new DateTimeImmutable('@0'),
            $instant('downloaded_at'),
        );
    }

    private static function utc(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    private function disk(): Filesystem
    {
        return $this->disks->disk('local');
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
