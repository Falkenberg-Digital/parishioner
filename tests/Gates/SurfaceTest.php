<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tooling\Json;
use Tooling\Result;
use Tooling\Surface;

/** Gate D4: the interface surface against the router and the base branch (ADR-0105 items 1 to 3). */
#[CoversClass(Surface::class)]
#[CoversClass(Json::class)]
#[CoversClass(Result::class)]
final class SurfaceTest extends TestCase
{
    private const string PRINT = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    /**
     * @param  list<string>  $middleware
     * @return array<string, mixed>
     */
    private static function route(?string $name, string $uri, array $middleware = ['web']): array
    {
        return ['name' => $name, 'uri' => $uri, 'middleware' => $middleware];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function entry(string $name, string $uri, array $changes = []): array
    {
        return ['name' => $name, 'uri' => $uri, 'version' => 1, 'auth' => 'none', 'interface' => 'INT-WEB', 'fingerprint' => self::PRINT, ...$changes];
    }

    /**
     * @param  list<array<string, mixed>>  $routes
     * @param  list<array<string, mixed>>  $entries
     * @param  list<array<string, mixed>>|null  $base
     * @param  list<string>  $shell
     * @return list<string>
     */
    private static function violations(array $routes, array $entries, ?array $base = null, array $shell = ['login']): array
    {
        return Surface::check($routes, ['routes' => $entries, 'staffShell' => $shell], $base === null ? null : ['routes' => $base, 'staffShell' => []])->violations();
    }

    #[Requirement('NFR-MNT-011')]
    public function test_a_route_without_a_session_is_listed_or_belongs_to_the_staff_shell(): void
    {
        $routes = [
            self::route('public.home', 'public/v1/home', ['ResolveTenant']),
            self::route('login', 'login', ['web', 'guest:web']),
            self::route(null, 'up', []),
            self::route('bookings.index', 'bookings', ['web', 'auth']),
            self::route('admin.index', 'admin', ['web', 'auth:web']),
            self::route('lists.index', 'lists', ['web', 'Illuminate\Auth\Middleware\Authenticate:web']),
        ];

        self::assertSame([], self::violations($routes, [self::entry('public.home', 'public/v1/home')], null, ['login', 'up']));
        self::assertSame([
            'public.home (public/v1/home) needs no session and is not listed in docs/interfaces/surface.json.',
            'up (up) needs no session and is not listed in docs/interfaces/surface.json.',
        ], self::violations($routes, []));
        $result = Surface::check($routes, ['routes' => [self::entry('public.home', 'public/v1/home')], 'staffShell' => ['login', 'up']], null);
        self::assertTrue($result->passed());
        self::assertSame(['routes listed' => 1, 'routes in the router' => 6], $result->metrics());
        self::assertSame('D4 interface surface', $result->gate);
    }

    #[Requirement('NFR-MNT-011')]
    public function test_a_listed_route_exists_with_its_path_and_carries_its_fields(): void
    {
        $routes = [self::route('public.home', 'public/v1/home', []), self::route('exports.show', 'exports/{file}', ['auth'])];

        self::assertSame([
            'public.gone is listed in docs/interfaces/surface.json but the router has no such route.',
            'exports.show is listed with the path exports/{id} but the router serves exports/{file}.',
        ], self::violations($routes, [
            self::entry('public.home', 'public/v1/home'),
            self::entry('public.gone', 'public/v1/gone'),
            self::entry('exports.show', 'exports/{id}', ['auth' => 'session', 'fingerprint' => null, 'export' => true]),
        ]));
        self::assertSame([
            'public.home is listed twice.',
            'public.home needs a version, a whole number from 1.',
            'public.home needs its authentication: none, token, session.',
            'public.home needs the catalog interface it implements.',
            'public.home has a fingerprint that is not a SHA-256 in hexadecimal.',
        ], self::violations([$routes[0]], [
            self::entry('public.home', 'public/v1/home'),
            self::entry('public.home', 'public/v1/home', ['version' => 0, 'auth' => 'cookie', 'interface' => '', 'fingerprint' => 'ABC']),
        ]));
        self::assertSame(['public.home needs a version, a whole number from 1.'], self::violations([$routes[0]], [self::entry('public.home', 'public/v1/home', ['version' => '2'])]));
        self::assertSame(['public.home has a fingerprint that is not a SHA-256 in hexadecimal.'], self::violations([$routes[0]], [self::entry('public.home', 'public/v1/home', ['fingerprint' => 7])]));
        self::assertSame(['public.home has a fingerprint that is not a SHA-256 in hexadecimal.'], self::violations([$routes[0]], [self::entry('public.home', 'public/v1/home', ['fingerprint' => strtoupper(self::PRINT)])]));
        self::assertSame(['public.home has a fingerprint that is not a SHA-256 in hexadecimal.'], self::violations([$routes[0]], [self::entry('public.home', 'public/v1/home', ['fingerprint' => self::PRINT.'0'])]));
    }

    #[Requirement('INT-WEB-008')]
    #[Requirement('NFR-MNT-011')]
    public function test_against_the_base_a_changed_shape_needs_a_higher_version_and_nothing_is_removed(): void
    {
        $routes = [self::route('public.home', 'public/v1/home', []), self::route('public.post', 'public/v1/posts/{post}', [])];
        $before = [self::entry('public.home', 'public/v1/home'), self::entry('public.post', 'public/v1/posts/{post}', ['version' => 2])];
        $other = str_repeat('f', 64);

        self::assertSame([], self::violations($routes, $before, $before));
        self::assertSame([], self::violations($routes, [self::entry('public.home', 'public/v1/home', ['version' => 2, 'fingerprint' => $other]), $before[1]], $before));
        self::assertSame(['public.home changed its shape but kept version 1; a changed shape needs a higher version.'], self::violations($routes, [self::entry('public.home', 'public/v1/home', ['fingerprint' => $other]), $before[1]], $before));
        self::assertSame(['public.post went from version 2 down to 1.'], self::violations($routes, [$before[0], self::entry('public.post', 'public/v1/posts/{post}')], $before));
        self::assertSame(['public.post was removed; an external route stays served until its version runs out (ADR-0105 item 4).'], self::violations([$routes[0]], [$before[0]], $before));
        // A route new on this branch, or a version raised without a change, is fine.
        self::assertSame([], self::violations($routes, [$before[0], self::entry('public.post', 'public/v1/posts/{post}', ['version' => 3])], [$before[0]]));
    }

    #[Requirement('NFR-MNT-011')]
    public function test_the_json_fingerprint_names_each_key_path_with_its_types_and_merges_list_items(): void
    {
        $one = Surface::jsonFingerprint(['data' => [['id' => 'a', 'end' => null], ['id' => 'b', 'end' => '2027-03-01', 'n' => 1]]]);

        self::assertSame(hash('sha256', implode("\n", ['$ object', '$.data array', '$.data[] object', '$.data[].end null|string', '$.data[].id string', '$.data[].n number'])), $one);
        self::assertSame($one, Surface::jsonFingerprint(['data' => [['end' => '2027-03-02', 'id' => 'c', 'n' => 2.5], ['id' => 'd', 'end' => null]]]), 'values and key order do not count');
        self::assertNotSame($one, Surface::jsonFingerprint(['data' => [['id' => 'a', 'end' => null]]]), 'a missing key counts');
        self::assertNotSame($one, Surface::jsonFingerprint(['data' => [['id' => 1, 'end' => null, 'n' => 1]]]), 'a type counts');
        self::assertSame(hash('sha256', implode("\n", ['$ object', '$.a boolean', '$.b array', '$.c object', '$.c.x null'])), Surface::jsonFingerprint(['a' => true, 'b' => [], 'c' => ['x' => null]]));
    }

    #[Requirement('NFR-MNT-011')]
    public function test_the_calendar_fingerprint_names_the_properties_of_each_component(): void
    {
        $calendar = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//x\r\nBEGIN:VEVENT\r\nUID:1\r\nSUMMARY;LANGUAGE=de:Konzert\r\nDESCRIPTION:Alle sind\r\n  willkommen\r\nEND:VEVENT\r\n\r\nBEGIN:VEVENT\r\nUID:2\r\nLOCATION:Saal\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        self::assertSame(hash('sha256', implode("\n", ['VCALENDAR PRODID|VERSION', 'VCALENDAR/VEVENT DESCRIPTION|LOCATION|SUMMARY|UID'])), Surface::calendarFingerprint($calendar));
        self::assertSame(Surface::calendarFingerprint($calendar), Surface::calendarFingerprint(str_replace("\r\n", "\n", $calendar)));
        self::assertSame(hash('sha256', implode("\n", ['VCALENDAR '])), Surface::calendarFingerprint("begin:vcalendar\nEND:VCALENDAR\nX-OUTSIDE:1\n"));
    }
}
