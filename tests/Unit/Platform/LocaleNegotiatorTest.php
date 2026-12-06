<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Platform\Localisation\LocaleNegotiator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(LocaleNegotiator::class)]
#[Requirement('NFR-I18N-002')]
#[Requirement('NFR-I18N-003')]
final class LocaleNegotiatorTest extends TestCase
{
    /** @return iterable<string, array{?string, string}> */
    public static function headers(): iterable
    {
        yield 'no header falls back to English' => [null, 'en'];
        yield 'empty header falls back' => ['', 'en'];
        yield 'wildcard only falls back' => ['*', 'en'];
        yield 'exact shipped locale' => ['de', 'de'];
        yield 'upper case range' => ['FR', 'fr'];
        yield 'region subtag matches the language' => ['de-CH', 'de'];
        yield 'unknown language falls back' => ['es', 'en'];
        yield 'highest quality wins' => ['fr;q=0.5, it;q=0.9', 'it'];
        yield 'ties go to the earlier range' => ['it, fr', 'it'];
        yield 'quality zero is never chosen' => ['de;q=0, es', 'en'];
        yield 'unknown first, shipped later' => ['es-ES, es;q=0.9, de;q=0.8', 'de'];
        yield 'malformed quality counts as one' => ['fr;q=abc, de;q=0.9', 'fr'];
        yield 'spaces around parameters' => [' it ; q = 0.4 , fr ; q = 0.3 ', 'it'];
        yield 'pseudo-locale with hyphen' => ['en-XA', 'en_XA'];
        yield 'pseudo-locale with underscore' => ['en_xa', 'en_XA'];
        yield 'quality one wins over lower' => ['de;q=1.0, fr;q=0.999', 'de'];
        yield 'empty parts are ignored' => [',,de', 'de'];
        yield 'a parameter that only ends in q= is not a weight' => ['de;xq=0.1, fr;q=0.5', 'de'];
        yield 'a weight with trailing text is not a weight' => ['de;q=0.1x, fr;q=0.5', 'de'];
        yield 'the weight name is case-insensitive' => ['de;Q=0.1, fr;q=0.5', 'fr'];
        yield 'the last weight of a range counts' => ['de;q=0.9;q=0.1, fr;q=0.5', 'fr'];
    }

    #[DataProvider('headers')]
    public function test_it_negotiates_the_interface_language(?string $header, string $expected): void
    {
        $negotiator = new LocaleNegotiator(['en', 'de', 'fr', 'it', 'en_XA'], 'en');

        self::assertSame($expected, $negotiator->negotiate($header));
    }

    public function test_the_fallback_need_not_be_available(): void
    {
        self::assertSame('xx', (new LocaleNegotiator([], 'xx'))->negotiate('de'));
    }

    /** @return iterable<string, array{?string, ?string, string}> */
    public static function choices(): iterable
    {
        yield 'the account language wins over the header' => ['it', 'de', 'it'];
        yield 'an account language that is not available gives the fallback' => ['es', 'de', 'en'];
        yield 'without an account language the header decides' => [null, 'de', 'de'];
        yield 'without either the fallback' => [null, null, 'en'];
    }

    #[DataProvider('choices')]
    public function test_it_chooses_the_account_language_first(?string $account, ?string $header, string $expected): void
    {
        self::assertSame($expected, (new LocaleNegotiator(['en', 'de', 'it'], 'en'))->choose($account, $header));
    }
}
