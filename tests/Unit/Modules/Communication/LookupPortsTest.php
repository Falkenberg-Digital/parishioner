<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Communication;

use App\Modules\Communication\Contracts\MapLocation;
use App\Modules\Communication\Contracts\VideoReference;
use App\Modules\Communication\Domain\VideoAddresses;
use App\Modules\Communication\Infrastructure\GeoAdminMaps;
use App\Modules\Communication\Infrastructure\OEmbedVideos;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The ports that resolve videos and maps while a post is saved, against stand-ins of the services (ADR-0099 item 11). */
#[CoversClass(OEmbedVideos::class)]
#[CoversClass(GeoAdminMaps::class)]
#[UsesClass(VideoAddresses::class)]
#[UsesClass(VideoReference::class)]
#[UsesClass(MapLocation::class)]
final class LookupPortsTest extends TestCase
{
    #[Requirement('FR-PUB-023')]
    public function test_a_video_is_confirmed_through_the_oembed_endpoint_of_its_platform(): void
    {
        $http = new Factory;
        $http->preventStrayRequests();
        $http->fake([
            'www.youtube.com/oembed*' => $http->response(['title' => 'Fest', 'type' => 'video']),
            'vimeo.com/api/oembed.json*' => $http->response([], 404),
        ]);
        $videos = new OEmbedVideos($http);

        self::assertEquals(new VideoReference('youtube', 'dQw4w9WgXcQ'), $videos->resolve('https://youtu.be/dQw4w9WgXcQ'));
        self::assertNull($videos->resolve('https://vimeo.com/76979871'), 'A video the platform does not know is not resolved.');
        self::assertNull($videos->resolve('https://example.org/video'), 'An address of no platform is not sent anywhere.');
        $http->assertSent(static fn (Request $request): bool => $request->url() === 'https://www.youtube.com/oembed?url=https%3A%2F%2Fwww.youtube.com%2Fwatch%3Fv%3DdQw4w9WgXcQ&format=json');
        $http->assertSentCount(2);
    }

    #[Requirement('FR-PUB-023')]
    public function test_a_platform_that_cannot_be_reached_resolves_nothing(): void
    {
        $http = new Factory;
        $http->fake(static fn () => throw new ConnectionException('down'));

        self::assertNull((new OEmbedVideos($http))->resolve('dQw4w9WgXcQ'));
        self::assertNull((new GeoAdminMaps($http))->resolve('Erlenweg 3, Stetten'));
    }

    #[Requirement('FR-PUB-024')]
    public function test_an_address_is_resolved_by_the_federal_location_search(): void
    {
        $http = new Factory;
        $http->preventStrayRequests();
        $http->fake([
            'api3.geo.admin.ch/*' => $http->sequence()
                ->push(['results' => [['attrs' => ['label' => 'Kirchweg 1 <b>5600 Lenzburg</b>', 'lat' => 47.3877, 'lon' => 8.1802]]]])
                ->push(['results' => []]),
        ]);
        $maps = new GeoAdminMaps($http);

        self::assertEquals(new MapLocation('Kirchweg 1 5600 Lenzburg', 47.3877, 8.1802), $maps->resolve('Kirchweg 1, Lenzburg'));
        self::assertNull($maps->resolve('Nirgendwo 99'));
        $http->assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://api3.geo.admin.ch/rest/services/api/SearchServer?')
            && $request['searchText'] === 'Kirchweg 1, Lenzburg' && $request['type'] === 'locations' && $request['sr'] === '4326');
    }
}
