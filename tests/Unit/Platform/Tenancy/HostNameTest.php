<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Tenancy;

use App\Platform\Tenancy\HostName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(HostName::class)]
#[Requirement('NFR-TEN-001')]
final class HostNameTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function hosts(): iterable
    {
        yield 'plain' => ['baden.parishioner.ch', 'baden.parishioner.ch'];
        yield 'upper case' => ['Baden.Parishioner.CH', 'baden.parishioner.ch'];
        yield 'with port' => ['tenant-a.localhost:8080', 'tenant-a.localhost'];
        yield 'trailing dot' => ['baden.parishioner.ch.', 'baden.parishioner.ch'];
        yield 'surrounding space' => [' baden.ch ', 'baden.ch'];
        yield 'single label' => ['replica', 'replica'];
        yield 'digits' => ['10.0.0.1', '10.0.0.1'];
        yield 'longest label' => [str_repeat('a', 63).'.ch', str_repeat('a', 63).'.ch'];
    }

    #[DataProvider('hosts')]
    public function test_a_host_is_compared_in_lower_case_without_port(string $given, string $expected): void
    {
        self::assertSame($expected, HostName::normalise($given));
    }

    /** @return iterable<string, array{string}> */
    public static function notHosts(): iterable
    {
        yield 'empty' => [''];
        yield 'label too long' => [str_repeat('a', 64).'.ch'];
        yield 'name too long' => [implode('.', array_fill(0, 64, 'abc'))];
        yield 'leading hyphen' => ['-baden.ch'];
        yield 'trailing hyphen in a label' => ['baden-.ch'];
        yield 'empty label' => ['baden..ch'];
        yield 'underscore' => ['tenant_a.localhost'];
        yield 'path' => ['baden.ch/tenant-b'];
        yield 'user info' => ['tenant-b@baden.ch'];
        yield 'port only' => [':8080'];
    }

    #[DataProvider('notHosts')]
    public function test_anything_but_a_plain_host_name_identifies_no_tenant(string $given): void
    {
        self::assertNull(HostName::normalise($given));
    }

    public function test_a_name_of_253_characters_is_a_host(): void
    {
        $name = implode('.', array_fill(0, 63, 'abc')).'.a';

        self::assertSame(253, strlen($name));
        self::assertSame($name, HostName::normalise($name));
    }
}
