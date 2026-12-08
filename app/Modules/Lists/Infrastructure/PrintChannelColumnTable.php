<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Contracts\PrintChannelColumns;
use App\Modules\Lists\Domain\PresentationRules;
use App\Platform\Audit\AuditTrail;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/** The `print_channel_columns` table of the current tenant (ADR-0098 item 7); a change is audited (ADR-0035). */
final readonly class PrintChannelColumnTable implements PrintChannelColumns
{
    private const string TABLE = 'print_channel_columns';

    public function __construct(private DatabaseManager $databases, private AuditTrail $audit) {}

    public function of(int $channel): ?array
    {
        $stored = $this->db()->table(self::TABLE)->where('print_channel_id', $channel)->value('columns');
        $columns = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($columns) ? array_values(array_filter($columns, is_string(...))) : null;
    }

    public function set(int $channel, ?array $columns): bool
    {
        if ($columns !== null && ! PresentationRules::chosen($columns)) {
            return false;
        }
        $this->db()->transaction(function () use ($channel, $columns): void {
            $before = $this->of($channel);
            if ($before === $columns) {
                return;
            }
            if ($columns === null) {
                $this->db()->table(self::TABLE)->where('print_channel_id', $channel)->delete();
            } else {
                $this->db()->table(self::TABLE)->updateOrInsert(['print_channel_id' => $channel], ['columns' => json_encode($columns, JSON_THROW_ON_ERROR)]);
            }
            $this->audit->record('print_channels.columns-changed', 'print_channel', $channel, ['columns' => $before], ['columns' => $columns]);
        });

        return true;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
