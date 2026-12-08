<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\PostStatus;
use App\Platform\Audit\AuditTrail;
use App\Platform\Schedule\ScheduledTask;
use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;

/**
 * Sets every finished post whose period has ended to archived, without an editor, and audits each
 * with the time (FR-PUB-013, ADR-0099 item 4). Public output never waits for it: whether a post is
 * published is answered from its period when it is read.
 */
final readonly class PostArchiving implements ScheduledTask
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(private DatabaseManager $databases, private Clock $clock, private AuditTrail $audit) {}

    public function name(): string
    {
        return 'posts.archiving';
    }

    public function intervalMinutes(): int
    {
        return 60;
    }

    public function windowMinutes(): int
    {
        return 60;
    }

    public function run(): void
    {
        $this->archive();
    }

    /** The number of posts archived. */
    public function archive(): int
    {
        $now = $this->clock->now();
        $ended = fn () => $this->databases->connection()->table(PostTable::TABLE)->where('status', PostStatus::Finished->value)->where('ends_at', '<=', $now->format(self::FORMAT));
        $archived = 0;
        foreach ($ended()->orderBy('id')->pluck('id') as $id) {
            // One statement that names the status it starts from: a post set to draft meanwhile is left alone.
            if (is_numeric($id) && $ended()->where('id', $id)->update(['status' => PostStatus::Archived->value]) === 1) {
                $this->audit->record('posts.archived', 'news_post', (int) $id, ['status' => PostStatus::Finished->value], ['status' => PostStatus::Archived->value, 'at' => $now->format(DATE_ATOM)]);
                $archived++;
            }
        }

        return $archived;
    }
}
