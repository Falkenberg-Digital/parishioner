<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Communication;

use App\Modules\Communication\Domain\VideoAddresses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** Which video a typed reference means (FR-PUB-023, ADR-0099 item 11). */
#[CoversClass(VideoAddresses::class)]
final class VideoAddressesTest extends TestCase
{
    /** @return iterable<string, array{string, ?array{platform: string, id: string}}> */
    public static function references(): iterable
    {
        $youtube = ['platform' => 'youtube', 'id' => 'dQw4w9WgXcQ'];
        yield 'bare identifier' => ['dQw4w9WgXcQ', $youtube];
        yield 'watch address' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10', $youtube];
        yield 'without scheme' => ['youtube.com/watch?v=dQw4w9WgXcQ', $youtube];
        yield 'mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', $youtube];
        yield 'short link' => ['https://youtu.be/dQw4w9WgXcQ', $youtube];
        yield 'embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $youtube];
        yield 'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ', $youtube];
        yield 'vimeo' => ['https://vimeo.com/76979871', ['platform' => 'vimeo', 'id' => '76979871']];
        yield 'vimeo player' => ['https://player.vimeo.com/video/76979871', ['platform' => 'vimeo', 'id' => '76979871']];
        yield 'other site' => ['https://example.org/watch?v=dQw4w9WgXcQ', null];
        yield 'identifier too short' => ['dQw4w9WgXc', null];
        yield 'watch without id' => ['https://www.youtube.com/watch', null];
        yield 'vimeo without number' => ['https://vimeo.com/channels/staffpicks', null];
        yield 'empty' => ['', null];
        yield 'with spaces around' => [' dQw4w9WgXcQ ', $youtube];
        yield 'scheme and host in capitals' => ['HTTPS://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ', $youtube];
        yield 'an address in the query of one without scheme' => ['youtu.be/dQw4w9WgXcQ?from=https://example.org', $youtube];
        yield 'vimeo channel' => ['https://vimeo.com/channels/76979871', null];
        yield 'vimeo with more path' => ['https://vimeo.com/76979871/extra', null];
        yield 'no address at all' => ['https://', null];
    }

    /** @param array{platform: string, id: string}|null $expected */
    #[DataProvider('references')]
    #[Requirement('FR-PUB-023')]
    public function test_a_reference_names_its_platform_and_video(string $reference, ?array $expected): void
    {
        self::assertSame($expected, VideoAddresses::parse($reference));
    }
}
