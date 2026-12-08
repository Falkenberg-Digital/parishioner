<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\TokenKind;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(TokenKind::class)]
#[CoversClass(IssuedToken::class)]
final class TokenKindTest extends TestCase
{
    /** @return iterable<string, array{TokenKind, string, string}> */
    public static function lifetimes(): iterable
    {
        yield 'a feed, over a leap day' => [TokenKind::Feed, '2027-03-01T00:00:00Z', '2028-03-01T00:00:00Z'];
        yield 'a personal page' => [TokenKind::PersonalPage, '2027-03-01T00:00:00Z', '2027-05-30T00:00:00Z'];
        yield 'a machine client' => [TokenKind::Machine, '2027-03-01T00:00:00Z', '2027-03-31T00:00:00Z'];
        yield 'an info monitor' => [TokenKind::InfoMonitor, '2027-03-01T00:00:00Z', '2028-03-01T00:00:00Z'];
    }

    #[DataProvider('lifetimes')]
    #[Requirement('NFR-SEC-019')]
    public function test_each_kind_has_its_own_lifetime(TokenKind $kind, string $issued, string $expires): void
    {
        self::assertSame($expires, (new DateTimeImmutable($issued))->modify($kind->lifetime())->format('Y-m-d\TH:i:s\Z'));
    }

    /** @return iterable<string, array{TokenKind, int}> */
    public static function overlaps(): iterable
    {
        yield 'a feed' => [TokenKind::Feed, 86_400];
        yield 'a personal page' => [TokenKind::PersonalPage, 0];
        yield 'a machine client' => [TokenKind::Machine, 86_400];
        yield 'an info monitor' => [TokenKind::InfoMonitor, 0];
    }

    #[DataProvider('overlaps')]
    #[Requirement('NFR-SEC-019')]
    public function test_a_replaced_token_works_for_the_overlap_of_its_kind(TokenKind $kind, int $seconds): void
    {
        self::assertSame($seconds, $kind->overlapSeconds());
    }

    public function test_each_kind_is_named_by_an_interface_text(): void
    {
        self::assertSame(['tokens.kind.feed', 'tokens.kind.personal_page', 'tokens.kind.machine', 'tokens.kind.info_monitor'], array_map(static fn (TokenKind $kind): string => $kind->label(), TokenKind::cases()));
    }

    #[Requirement('NFR-SEC-017')]
    public function test_an_issued_token_never_prints_its_value(): void
    {
        $issued = new IssuedToken(7, 'pt_value-that-must-not-show', 1_800_000_000);

        self::assertSame(['id' => 7, 'expiresAt' => 1_800_000_000], $issued->__debugInfo());
        self::assertStringNotContainsString('value-that-must-not-show', print_r($issued, true));
        self::assertStringNotContainsString('value-that-must-not-show', var_export($issued->__debugInfo(), true));
    }
}
