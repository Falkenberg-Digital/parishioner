<?php

declare(strict_types=1);

namespace Tests\Property\Modules\Scheduling;

use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Domain\ResourceRules;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/**
 * The values of the resource, role and service catalogs over random input (ADR-0047, ADR-0049): a
 * stored value keeps the rules, and storing it again changes nothing.
 */
#[CoversClass(ResourceRules::class)]
#[CoversClass(CatalogDefaults::class)]
final class CatalogValuesPropertyTest extends TestCase
{
    use TestTrait;

    #[Requirement('FR-BKG-006')]
    #[Requirement('FR-ADM-021')]
    public function test_a_stored_name_is_trimmed_within_the_limit_and_stable(): void
    {
        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::oneOf(Generators::string(), Generators::elements('  Saal  St. Martin ', "Lektor\tin", str_repeat('ä', 100), str_repeat('ä', 101), ' ')))
            ->then(static function (string $given): void {
                $stored = ResourceRules::name($given);
                if ($stored === null) {
                    return;
                }
                self::assertSame(trim($stored), $stored);
                self::assertDoesNotMatchRegularExpression('/\s{2}/u', $stored);
                self::assertNotSame('', $stored);
                self::assertLessThanOrEqual(ResourceRules::NAME_LENGTH, mb_strlen($stored));
                self::assertSame($stored, ResourceRules::name($stored));
            });
    }

    #[Requirement('FR-BKG-002')]
    public function test_a_stored_room_code_begins_with_its_parish_code_and_is_stable(): void
    {
        $this->limitTo(PropertyRuns::count())
            ->forAll(
                Generators::elements('STM', 'BAD', 'A', 'WET2'),
                Generators::oneOf(Generators::string(), Generators::elements('-saal', '.1', 'X', '', ' ', '-SÄLI', str_repeat('A', 20))),
            )
            ->then(static function (string $parish, string $rest): void {
                $stored = ResourceRules::shortCode($parish.$rest, $parish);
                if ($stored === null) {
                    return;
                }
                self::assertStringStartsWith($parish, $stored);
                self::assertGreaterThan(strlen($parish), strlen($stored));
                self::assertMatchesRegularExpression('/^[A-Z0-9.\-]{2,20}$/', $stored);
                self::assertSame($stored, ResourceRules::shortCode($stored, $parish));
            });
    }

    #[Requirement('FR-BKG-005')]
    public function test_a_stored_colour_is_six_lower_case_hexadecimal_digits_and_stable(): void
    {
        $hex = Generators::elements(...str_split('0123456789abcdefABCDEFg'));
        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::bool(), Generators::bool(), Generators::vector(6, $hex))
            ->then(/** @param list<string> $digits */ static function (bool $hash, bool $short, array $digits): void {
                $given = ($hash ? '#' : '').implode('', array_slice($digits, 0, $short ? 3 : 6));
                $stored = ResourceRules::colour($given);
                if (! is_string($stored)) {
                    self::assertFalse($stored);

                    return;
                }
                self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $stored);
                self::assertSame(strtolower($short ? '#'.$digits[0].$digits[0].$digits[1].$digits[1].$digits[2].$digits[2] : $given), $stored);
                self::assertSame($stored, ResourceRules::colour($stored));
            });
    }

    #[Requirement('FR-BKG-007')]
    public function test_a_stored_reason_is_within_the_limit_and_stable(): void
    {
        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::oneOf(Generators::string(), Generators::elements(str_repeat('é', 200), str_repeat('é ', 101), "  Gemeinsamer \n Eingang ")))
            ->then(static function (string $given): void {
                $stored = ResourceRules::reason($given);
                if (! is_string($stored)) {
                    return;
                }
                self::assertLessThanOrEqual(ResourceRules::REASON_LENGTH, mb_strlen($stored));
                self::assertSame($stored, ResourceRules::reason($stored));
            });
    }

    #[Requirement('FR-ADM-021')]
    public function test_a_name_is_taken_by_any_case_of_itself_and_not_by_other_names(): void
    {
        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::elements('Kantor', 'Lektorin', 'Apéro', 'ÄPFEL', 'Sakristan/in', 'Kollekte'), Generators::seq(Generators::elements('Organist', 'Ministrant', 'Verpflegung')))
            ->then(/** @param list<string> $others */ static function (string $name, array $others): void {
                self::assertTrue(CatalogDefaults::taken($name, [...$others, mb_strtoupper($name)]));
                self::assertTrue(CatalogDefaults::taken(mb_strtolower($name), [$name, ...$others]));
                self::assertFalse(CatalogDefaults::taken($name, $others));
                self::assertFalse(CatalogDefaults::taken($name, []));
            });
    }
}
