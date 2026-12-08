<?php

declare(strict_types=1);

namespace App\Modules\Communication\Domain;

/**
 * Reads a video reference as an editor types it (FR-PUB-023, ADR-0099 item 11): a YouTube address
 * (watch, short, embed or youtu.be), a bare YouTube identifier, or a Vimeo address. The platform's
 * own check follows; this only says which video is meant.
 */
final class VideoAddresses
{
    public const string YOUTUBE = 'youtube';

    public const string VIMEO = 'vimeo';

    private const string YOUTUBE_ID = '[A-Za-z0-9_-]{11}';

    /** @return array{platform: string, id: string}|null */
    public static function parse(string $reference): ?array
    {
        $reference = trim($reference);
        if (preg_match('/^'.self::YOUTUBE_ID.'$/', $reference) === 1) {
            return ['platform' => self::YOUTUBE, 'id' => $reference];
        }
        $parts = parse_url(preg_match('#^https?://#i', $reference) === 1 ? $reference : 'https://'.$reference);
        $parts = is_array($parts) ? $parts : [];
        $host = strtolower(preg_replace('/^(www\.|m\.)/i', '', $parts['host'] ?? '') ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        return match ($host) {
            'youtube.com', 'youtube-nocookie.com' => self::youtube(is_string($query['v'] ?? null) && $path === '/watch' ? $query['v'] : self::after($path, ['/embed/', '/shorts/', '/live/'])),
            'youtu.be' => self::youtube(ltrim($path, '/')),
            'vimeo.com', 'player.vimeo.com' => self::vimeo(preg_replace('#^/video/#', '/', $path) ?? ''),
            default => null,
        };
    }

    /** @param list<string> $prefixes */
    private static function after(string $path, array $prefixes): string
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return substr($path, strlen($prefix));
            }
        }

        return '';
    }

    /** @return array{platform: string, id: string}|null */
    private static function youtube(string $id): ?array
    {
        return preg_match('/^'.self::YOUTUBE_ID.'$/', $id) === 1 ? ['platform' => self::YOUTUBE, 'id' => $id] : null;
    }

    /** @return array{platform: string, id: string}|null */
    private static function vimeo(string $path): ?array
    {
        return preg_match('#^/(\d{1,12})/?$#', $path, $match) === 1 ? ['platform' => self::VIMEO, 'id' => $match[1]] : null;
    }
}
