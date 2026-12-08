<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use App\Platform\Outbox\Outbox;
use App\Platform\Time\Clock;

/**
 * Queues a change notice to the tenant's website (FR-PUB-060, INT-WEB-002, ADR-0100 item 12), in
 * the transaction of the change, through the outbox. A record is announced while it is published,
 * and once more when it leaves publication if the website may know it; a draft that was never given
 * out announces nothing. Without an address and a key nothing is queued.
 */
final readonly class WebsiteNotices
{
    public function __construct(
        private Outbox $outbox,
        private WebsiteEndpoint $endpoint,
        private WebsiteDeliveries $deliveries,
        private PublicIdentifiers $ids,
        private Clock $clock,
    ) {}

    public function changed(string $kind, int $record, bool $published): void
    {
        if (! $this->endpoint->ready() || (! $published && ! $this->ids->issued($kind, $record))) {
            return;
        }
        $at = $this->clock->now();
        $this->deliveries->queued($kind, $record);
        $this->outbox->add(
            "website.{$kind}:{$record}:".$at->format('U.u').':'.bin2hex(random_bytes(4)),
            NotifyWebsite::class,
            ['kind' => $kind, 'record' => $record, 'changedAt' => $at->format(DATE_ATOM)],
        );
    }
}
