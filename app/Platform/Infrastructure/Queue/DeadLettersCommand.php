<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Artisan;

/**
 * `php artisan platform:dead-letters`: the jobs that used up their attempts, with the tenant, the
 * job, the attempts and the last error; `--replay=<uuid>` queues one again (NFR-OPS-005).
 */
final class DeadLettersCommand extends Command
{
    /** @var string */
    protected $signature = 'platform:dead-letters {--replay= : The identifier of a dead letter to queue again}';

    /** @var string */
    protected $description = 'List the jobs that used up their attempts, or queue one again (ADR-0036)';

    public function handle(JobAttempts $attempts): int
    {
        $central = $this->central();
        $replay = $this->option('replay');
        if (is_string($replay) && $replay !== '') {
            if (! $central->table('failed_jobs')->where('uuid', $replay)->exists()) {
                $this->error('No dead letter has that identifier.');

                return self::FAILURE;
            }
            Artisan::call('queue:retry', ['id' => [$replay]]);
            $this->line("Queued {$replay} again.");

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($central->table('failed_jobs')->orderBy('id')->get(['uuid', 'payload', 'exception', 'failed_at']) as $row) {
            $fields = get_object_vars($row);
            $payload = json_decode(is_string($fields['payload'] ?? null) ? $fields['payload'] : '', true);
            $payload = is_array($payload) ? $payload : [];
            $uuid = is_string($fields['uuid'] ?? null) ? $fields['uuid'] : '';
            $error = strtok(is_string($fields['exception'] ?? null) ? $fields['exception'] : '', "\n");
            $rows[] = [
                $uuid,
                is_int($payload['tenant'] ?? null) ? (string) $payload['tenant'] : '-',
                is_string($payload['displayName'] ?? null) ? $payload['displayName'] : '?',
                (string) $attempts->count($uuid),
                is_string($fields['failed_at'] ?? null) ? $fields['failed_at'] : '',
                mb_substr($error === false ? '' : $error, 0, 200),
            ];
        }
        if ($rows === []) {
            $this->line('No dead letters.');

            return self::SUCCESS;
        }
        $this->table(['Identifier', 'Tenant', 'Job', 'Attempts', 'Failed at (UTC)', 'Last error'], $rows);

        return self::SUCCESS;
    }

    private function central(): ConnectionInterface
    {
        return $this->laravel->make('db')->connection('central');
    }
}
