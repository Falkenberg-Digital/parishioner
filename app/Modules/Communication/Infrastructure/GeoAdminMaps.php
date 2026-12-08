<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\MapLocation;
use App\Modules\Communication\Contracts\MapLookup;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/**
 * Resolves an address through the public location search of the Swiss federal geoportal, without a
 * key (FR-PUB-024, ADR-0099 item 11). Only the typed address is sent; the first location found is
 * kept with its label and its coordinates in WGS 84.
 */
final readonly class GeoAdminMaps implements MapLookup
{
    private const string ENDPOINT = 'https://api3.geo.admin.ch/rest/services/api/SearchServer';

    private const int TIMEOUT_SECONDS = 5;

    public function __construct(private Factory $http) {}

    public function resolve(string $address): ?MapLocation
    {
        try {
            $response = $this->http->createPendingRequest()->timeout(self::TIMEOUT_SECONDS)->acceptJson()->get(self::ENDPOINT, [
                'searchText' => $address,
                'type' => 'locations',
                'sr' => '4326',
                'limit' => '1',
            ]);
        } catch (ConnectionException) {
            return null;
        }
        $results = $response->successful() ? $response->json('results') : null;
        $first = is_array($results) && isset($results[0]) && is_array($results[0]) ? $results[0] : null;
        $attrs = is_array($first['attrs'] ?? null) ? $first['attrs'] : null;
        if ($attrs === null || ! is_numeric($attrs['lat'] ?? null) || ! is_numeric($attrs['lon'] ?? null)) {
            return null;
        }
        $label = trim(html_entity_decode(strip_tags(is_string($attrs['label'] ?? null) ? $attrs['label'] : ''), ENT_QUOTES | ENT_HTML5));

        return new MapLocation(mb_substr($label === '' ? $address : $label, 0, 300), (float) $attrs['lat'], (float) $attrs['lon']);
    }
}
