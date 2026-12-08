<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Publication;

use App\Platform\Publication\SendWebsiteNotice;
use App\Platform\Publication\WebsiteEndpoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** Which address of a parish website takes notifications, and how often one is tried (ADR-0100 item 10). */
#[CoversClass(WebsiteEndpoint::class)]
#[CoversClass(SendWebsiteNotice::class)]
final class WebsiteAddressTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function addresses(): iterable
    {
        yield 'https with a path' => ['https://www.pfarrei.ch/hooks/parishioner', true];
        yield 'https without a path' => ['https://pfarrei.ch', true];
        yield 'https with a port' => ['https://pfarrei.ch:8443/hook', true];
        yield 'https with a query' => ['https://pfarrei.ch/hook?site=2', true];
        yield 'an international host' => ['https://xn--pfarri-fva.ch/hook', true];
        yield 'upper-case scheme' => ['HTTPS://pfarrei.ch/hook', false];
        yield 'plain http' => ['http://pfarrei.ch/hook', false];
        yield 'another scheme' => ['ftp://pfarrei.ch/hook', false];
        yield 'no scheme' => ['pfarrei.ch/hook', false];
        yield 'a relative path' => ['/hook', false];
        yield 'no host' => ['https:///hook', false];
        yield 'a user name' => ['https://admin@pfarrei.ch/hook', false];
        yield 'a user and password' => ['https://admin:geheim@pfarrei.ch/hook', false];
        yield 'a fragment' => ['https://pfarrei.ch/hook#part', false];
        yield 'an empty fragment' => ['https://pfarrei.ch/hook#', false];
        yield 'empty' => ['', false];
        yield 'not an address' => ['https://', false];
        yield 'exactly 500 characters' => ['https://pfarrei.ch/'.str_repeat('a', 481), true];
        yield 'one character too long' => ['https://pfarrei.ch/'.str_repeat('a', 482), false];
    }

    #[DataProvider('addresses')]
    #[Requirement('INT-WEB-002')]
    public function test_only_an_https_address_without_sign_in_data_or_fragment_takes_notifications(string $address, bool $valid): void
    {
        self::assertSame($valid, WebsiteEndpoint::valid($address));
    }

    #[Requirement('INT-WEB-002')]
    public function test_a_notification_is_tried_eight_times_over_about_a_day(): void
    {
        $notice = new SendWebsiteNotice('booking', 7, '2026-12-10T09:00:00+01:00');

        self::assertSame(8, $notice->tries);
        self::assertSame([60, 300, 900, 3600, 10800, 21600, 43200], $notice->backoff());
        self::assertSame(80_460, array_sum($notice->backoff()));
    }
}
