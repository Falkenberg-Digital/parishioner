<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\ReleaseNote;
use App\Modules\Communication\Contracts\ReleaseNotes;
use App\Modules\Communication\Domain\ReleaseNoteCatalog;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The release notes with what each account has seen (FR-NTF-026 to FR-NTF-029, ADR-0096 item 14):
 * the notes come from the code; the tenant holds only the newest day each account has seen.
 */
final readonly class ReleaseNoteTable implements ReleaseNotes
{
    public const string TABLE = 'release_note_views';

    public function __construct(private DatabaseManager $databases) {}

    public function all(int $account): array
    {
        $seen = $this->seenThrough($account);
        $notes = [];
        foreach (ReleaseNoteCatalog::NOTES as $key => $date) {
            $notes[] = new ReleaseNote($key, $date, $seen === null || $date > $seen);
        }

        return $notes;
    }

    public function find(string $key, int $account): ?ReleaseNote
    {
        foreach ($this->all($account) as $note) {
            if ($note->key === $key) {
                return $note;
            }
        }

        return null;
    }

    public function unseen(int $account): int
    {
        return count(array_filter($this->all($account), static fn (ReleaseNote $note): bool => $note->new));
    }

    public function seen(int $account): void
    {
        $newest = max(ReleaseNoteCatalog::NOTES);
        $this->db()->table(self::TABLE)->upsert([['account_id' => $account, 'seen_through' => $newest]], ['account_id'], ['seen_through']);
    }

    private function seenThrough(int $account): ?string
    {
        $day = $this->db()->table(self::TABLE)->where('account_id', $account)->value('seen_through');

        return is_string($day) ? substr($day, 0, 10) : null;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
