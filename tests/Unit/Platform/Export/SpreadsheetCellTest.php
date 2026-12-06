<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Export;

use App\Platform\Export\SpreadsheetCell;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(SpreadsheetCell::class)]
#[Requirement('NFR-SEC-027')]
final class SpreadsheetCellTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function cells(): iterable
    {
        yield 'a formula' => ['=HYPERLINK("http://x")', '\'=HYPERLINK("http://x")'];
        yield 'a plus' => ['+41 56 000 00 00', '\'+41 56 000 00 00'];
        yield 'a minus' => ['-2+3', '\'-2+3'];
        yield 'an at' => ['@SUM(A1)', '\'@SUM(A1)'];
        yield 'a tab' => ["\t=1", "'\t=1"];
        yield 'a carriage return' => ["\r=1", "'\r=1"];
        yield 'plain text' => ['Maria Muster', 'Maria Muster'];
        yield 'a sign later on' => ['a=b', 'a=b'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('cells')]
    public function test_a_value_a_spreadsheet_would_run_stays_text(string $value, string $cell): void
    {
        self::assertSame($cell, SpreadsheetCell::text($value));
    }
}
