<?php

declare(strict_types=1);

namespace App\Platform\Export;

/**
 * One value of an exported row (ADR-0103 items 2 and 9): a text, an instant, a local day, a span of
 * minutes or a number. The writer formats it for the reader's locale, or keeps its kind where the
 * format has one (XLSX dates and numbers).
 */
final readonly class ExportCell
{
    private function __construct(public ExportCellKind $kind, public string|int|float $value) {}

    public static function text(string $value): self
    {
        return new self(ExportCellKind::Text, $value);
    }

    /** @param  int  $seconds  a Unix time */
    public static function instant(int $seconds): self
    {
        return new self(ExportCellKind::Instant, $seconds);
    }

    /** @param  string  $day  YYYY-MM-DD */
    public static function day(string $day): self
    {
        return new self(ExportCellKind::Day, $day);
    }

    public static function minutes(int $minutes): self
    {
        return new self(ExportCellKind::Minutes, $minutes);
    }

    public static function number(int|float $value): self
    {
        return new self(ExportCellKind::Number, $value);
    }

    public static function empty(): self
    {
        return new self(ExportCellKind::Text, '');
    }
}
