<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceProblem;
use App\Modules\Scheduling\Domain\ResourceRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The values of the resource catalog as they are stored (ADR-0047). */
#[CoversClass(ResourceRules::class)]
#[CoversClass(ResourceProblem::class)]
final class ResourceRulesTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function names(): iterable
    {
        yield 'kept' => ['Pfarreizentrum', 'Pfarreizentrum'];
        yield 'trimmed and joined' => ["  Saal \t  St. Martin \n", 'Saal St. Martin'];
        yield 'empty' => ['   ', null];
        yield 'at the limit' => [str_repeat('ä', 100), str_repeat('ä', 100)];
        yield 'too long' => [str_repeat('ä', 101), null];
    }

    #[DataProvider('names')]
    #[Requirement('FR-BKG-006')]
    public function test_a_name_is_trimmed_and_limited(string $given, ?string $stored): void
    {
        self::assertSame($stored, ResourceRules::name($given));
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function codes(): iterable
    {
        yield 'upper case' => [' stm-saal ', 'STM', 'STM-SAAL'];
        yield 'digits and dots' => ['STM1.2', 'STM', 'STM1.2'];
        yield 'the shortest' => ['AB', 'A', 'AB'];
        yield 'the longest' => [str_repeat('A', 20), 'AAA', str_repeat('A', 20)];
        yield 'one too long' => [str_repeat('A', 21), 'AAA', null];
        yield 'no more than the parish code' => ['STM', 'STM', null];
        yield 'another parish' => ['BAD-SAAL', 'STM', null];
        yield 'the parish code inside' => ['XSTM-SAAL', 'STM', null];
        yield 'a space' => ['STM SAAL', 'STM', null];
        yield 'an umlaut' => ['STM-SÄLI', 'STM', null];
        yield 'an underscore' => ['STM_SAAL', 'STM', null];
        yield 'no parish code' => ['STM-SAAL', '', null];
        yield 'a line break at the end' => ["STM-SAAL\n", 'STM', 'STM-SAAL'];
    }

    #[DataProvider('codes')]
    #[Requirement('FR-BKG-002')]
    public function test_a_room_code_begins_with_its_parish_code(string $given, string $parish, ?string $stored): void
    {
        self::assertSame($stored, ResourceRules::shortCode($given, $parish));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function buffers(): iterable
    {
        yield 'none' => [0, true];
        yield 'a year' => [365, true];
        yield 'negative' => [-1, false];
        yield 'over a year' => [366, false];
    }

    #[DataProvider('buffers')]
    #[Requirement('FR-BKG-010')]
    #[Requirement('FR-ADM-015')]
    public function test_a_buffer_is_zero_to_365_days(int $days, bool $valid): void
    {
        self::assertSame($valid, ResourceRules::buffer($days));
    }

    /** @return iterable<string, array{?string, string|false|null}> */
    public static function colours(): iterable
    {
        yield 'none' => [null, null];
        yield 'empty' => ['  ', null];
        yield 'long form' => ['#3366CC', '#3366cc'];
        yield 'short form' => ['#36c', '#3366cc'];
        yield 'trimmed' => [' #abcdef ', '#abcdef'];
        yield 'no hash' => ['3366cc', false];
        yield 'a name' => ['red', false];
        yield 'not hexadecimal' => ['#33g6cc', false];
        yield 'four digits' => ['#3366', false];
        yield 'with alpha' => ['#3366cc80', false];
        yield 'text before a long form' => ['x#3366cc', false];
        yield 'text before a short form' => ['x#36c', false];
    }

    #[DataProvider('colours')]
    #[Requirement('FR-BKG-005')]
    public function test_a_colour_is_stored_as_six_hexadecimal_digits(?string $given, string|false|null $stored): void
    {
        self::assertSame($stored, ResourceRules::colour($given));
    }

    /** @return iterable<string, array{?string, string|false|null}> */
    public static function reasons(): iterable
    {
        yield 'none' => [null, null];
        yield 'blank' => [" \n ", null];
        yield 'trimmed and joined' => ["  Gemeinsamer \n Eingang ", 'Gemeinsamer Eingang'];
        yield 'at the limit' => [str_repeat('é', 200), str_repeat('é', 200)];
        yield 'too long' => [str_repeat('é', 201), false];
    }

    #[DataProvider('reasons')]
    #[Requirement('FR-BKG-007')]
    public function test_a_reason_is_optional_and_limited(?string $given, string|false|null $stored): void
    {
        self::assertSame($stored, ResourceRules::reason($given));
    }

    public function test_the_limits_are_the_contracts(): void
    {
        self::assertSame(ResourceCatalog::NAME_LENGTH, ResourceRules::NAME_LENGTH);
        self::assertSame(ResourceCatalog::SHORT_CODE_LENGTH, ResourceRules::SHORT_CODE_LENGTH);
        self::assertSame(ResourceCatalog::BUFFER_DAYS, ResourceRules::BUFFER_DAYS);
        self::assertSame(ResourceCatalog::REASON_LENGTH, ResourceRules::REASON_LENGTH);
    }

    public function test_every_problem_names_its_text_and_a_field(): void
    {
        $fields = [];
        foreach (ResourceProblem::cases() as $problem) {
            self::assertSame('resources.problem.'.$problem->value, $problem->message());
            $fields[$problem->value] = $problem->field();
        }
        self::assertSame([
            'invalid_name' => 'name',
            'invalid_site' => 'site',
            'invalid_colour' => 'colour',
            'unknown_parish' => 'parish',
            'inactive_parish' => 'parish',
            'unknown_building' => 'building',
            'unknown_group' => 'group',
            'unknown_room' => 'room',
            'other_parish' => 'building',
            'invalid_short_code' => 'short_code',
            'short_code_taken' => 'short_code',
            'invalid_buffer' => 'buffer_before',
            'invalid_reason' => 'reason',
            'same_room' => 'blocked',
            'coupling_exists' => 'blocked',
            'equipment_group_fixed' => 'name',
        ], $fields);
    }
}
