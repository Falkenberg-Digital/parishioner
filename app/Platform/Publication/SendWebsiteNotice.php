<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use RuntimeException;
use Throwable;

/**
 * Sends one change notice to the tenant's website (FR-PUB-060, INT-WEB-002, ADR-0100 item 12): a
 * `POST` of `{"kind", "id", "changedAt"}` with the public identifier, signed with HMAC-SHA256 of
 * the body in `X-Parishioner-Signature`. A failed attempt is recorded with its reason and tried again
 * with growing delays for about a day, then given up.
 */
final class SendWebsiteNotice implements ShouldQueue
{
    use Queueable;

    /** Seconds before each further attempt: together about a day. */
    public const array DELAYS = [60, 300, 900, 3600, 10800, 21600, 43200];

    public const string SIGNATURE = 'X-Parishioner-Signature';

    public const int TIMEOUT = 10;

    public int $tries = 8;

    public function __construct(public readonly string $kind, public readonly int $record, public readonly string $changedAt) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return self::DELAYS;
    }

    public function handle(WebsiteEndpoint $endpoint, WebsiteDeliveries $deliveries, PublicIdentifiers $ids, Factory $http): void
    {
        $address = $endpoint->address();
        $key = $endpoint->key();
        if ($address === null || $key === null) {
            // The address or the key was removed after the change: nothing to send.
            return;
        }
        $body = json_encode(['kind' => $this->kind, 'id' => $ids->of($this->kind, $this->record), 'changedAt' => $this->changedAt], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        try {
            $response = $http->createPendingRequest()->timeout(self::TIMEOUT)->withoutRedirecting()
                ->withHeaders([self::SIGNATURE => 'sha256='.hash_hmac('sha256', $body, $key)])
                ->withBody($body, 'application/json')
                ->post($address);
            $reason = $response->successful() ? null : 'HTTP '.$response->status();
        } catch (ConnectionException) {
            $reason = 'connection_failed';
        }
        if ($reason === null) {
            $deliveries->delivered($this->kind, $this->record);

            return;
        }
        $deliveries->failed($this->kind, $this->record, $reason);

        throw new RuntimeException("The website refused the change notice of {$this->kind} {$this->record}: {$reason}.");
    }

    public function failed(?Throwable $error): void
    {
        app(WebsiteDeliveries::class)->gaveUp($this->kind, $this->record);
    }
}
