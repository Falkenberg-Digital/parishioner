<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Queue\Events\JobExceptionOccurred;

/**
 * Every failed attempt of a job in the central `platform_job_attempts`, with the tenant from its
 * payload, the job and the error (NFR-OPS-003 criterion 2, ADR-0036 item 3). Error messages are cut
 * to 1,000 characters.
 */
final readonly class JobAttempts
{
    public const string TABLE = 'platform_job_attempts';

    public function __construct(private ConnectionInterface $central, private Clock $clock) {}

    public function failed(JobExceptionOccurred $event): void
    {
        $payload = $event->job->payload();
        $tenant = $payload['tenant'] ?? null;
        $this->central->table(self::TABLE)->insert([
            'tenant_id' => is_int($tenant) ? $tenant : null,
            'job_uuid' => (string) $event->job->uuid(),
            'job' => mb_substr($event->job->resolveName(), 0, 255),
            'attempt' => $event->job->attempts(),
            'error_class' => mb_substr($event->exception::class, 0, 255),
            'error_message' => mb_substr($event->exception->getMessage(), 0, 1000),
            'occurred_at' => $this->clock->now(),
        ]);
    }

    /** How many attempts of a job failed. */
    public function count(string $uuid): int
    {
        return $this->central->table(self::TABLE)->where('job_uuid', $uuid)->count();
    }
}
