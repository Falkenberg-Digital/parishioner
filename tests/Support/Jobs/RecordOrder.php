<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A job of the drain tests: notes its label and its tenant's key, and can take time on a frozen clock. */
final class RecordOrder implements ShouldQueue
{
    use Queueable;

    /** @var list<string> */
    public static array $ran = [];

    public function __construct(public string $label, public int $seconds = 0) {}

    public function handle(CurrentTenant $current, Clock $clock): void
    {
        self::$ran[] = ($current->find()->key ?? 'none').':'.$this->label;
        if ($this->seconds > 0 && $clock instanceof FrozenClock) {
            $clock->advance(new DateInterval("PT{$this->seconds}S"));
        }
    }
}
