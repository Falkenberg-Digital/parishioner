<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\VideoLookup;
use App\Modules\Communication\Contracts\VideoReference;
use App\Modules\Communication\Domain\VideoAddresses;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/**
 * Confirms a video through the public oEmbed endpoint of its platform (FR-PUB-023, ADR-0099 item 11).
 * Only the video's address is sent; a video the platform does not answer for is not resolved.
 */
final readonly class OEmbedVideos implements VideoLookup
{
    private const int TIMEOUT_SECONDS = 5;

    public function __construct(private Factory $http) {}

    public function resolve(string $reference): ?VideoReference
    {
        $video = VideoAddresses::parse($reference);
        if ($video === null) {
            return null;
        }
        [$endpoint, $address] = $video['platform'] === VideoAddresses::YOUTUBE
            ? ['https://www.youtube.com/oembed', 'https://www.youtube.com/watch?v='.$video['id']]
            : ['https://vimeo.com/api/oembed.json', 'https://vimeo.com/'.$video['id']];
        try {
            $response = $this->http->createPendingRequest()->timeout(self::TIMEOUT_SECONDS)->acceptJson()->get($endpoint, ['url' => $address, 'format' => 'json']);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() && is_array($response->json()) ? new VideoReference($video['platform'], $video['id']) : null;
    }
}
