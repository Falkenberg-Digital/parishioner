<?php

declare(strict_types=1);

namespace App\Platform\Export;

/**
 * A text written into a spreadsheet cell (NFR-SEC-027, ADR-0042 item 7): a value that a spreadsheet
 * would read as a formula gets a leading apostrophe, so it stays text.
 */
final class SpreadsheetCell
{
    /** The characters that start a formula or a command in common spreadsheet programs. */
    public const array TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    public static function text(string $value): string
    {
        return $value !== '' && in_array($value[0], self::TRIGGERS, true) ? "'".$value : $value;
    }
}
