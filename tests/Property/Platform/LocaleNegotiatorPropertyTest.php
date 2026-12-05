<?php

declare(strict_types=1);

namespace Tests\Property\Platform;

use App\Platform\Localisation\LocaleNegotiator;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

#[CoversClass(LocaleNegotiator::class)]
#[Requirement('NFR-I18N-002')]
final class LocaleNegotiatorPropertyTest extends TestCase
{
    use TestTrait;

    private const array AVAILABLE = ['en', 'de', 'fr', 'it'];

    public function test_the_result_is_always_an_available_locale_or_the_fallback(): void
    {
        $negotiator = new LocaleNegotiator(self::AVAILABLE, 'en');

        $this->limitTo(PropertyRuns::count())->forAll(Generators::string())
            ->then(function (string $header) use ($negotiator): void {
                self::assertContains($negotiator->negotiate($header), self::AVAILABLE);
            });
    }

    public function test_a_shipped_locale_with_the_highest_quality_wins(): void
    {
        $negotiator = new LocaleNegotiator(self::AVAILABLE, 'en');
        $language = Generators::elements(...self::AVAILABLE);
        $quality = Generators::choose(1, 999);

        $this->limitTo(PropertyRuns::count())->forAll($language, $language, $quality, $quality)
            ->then(function (string $a, string $b, int $qa, int $qb) use ($negotiator): void {
                $header = sprintf('%s;q=0.%03d, %s;q=0.%03d', $a, $qa, $b, $qb);
                $expected = $qb > $qa ? $b : $a;

                self::assertSame($expected, $negotiator->negotiate($header));
            });
    }

    public function test_the_order_of_ranges_with_distinct_qualities_does_not_matter(): void
    {
        $negotiator = new LocaleNegotiator(self::AVAILABLE, 'en');

        $this->limitTo(PropertyRuns::count())->forAll(Generators::elements(...self::AVAILABLE), Generators::elements(...self::AVAILABLE), Generators::choose(1, 498))
            ->then(function (string $a, string $b, int $q) use ($negotiator): void {
                $low = sprintf('%s;q=0.%03d', $a, $q);
                $high = sprintf('%s;q=0.%03d', $b, $q + 500);

                self::assertSame($negotiator->negotiate("{$low}, {$high}"), $negotiator->negotiate("{$high}, {$low}"));
            });
    }
}
